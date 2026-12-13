<?php
/**
 * The setup wizard reports in the site's database (eZDB): one row per run, de-duplicated by its random id, so the
 * wizard's two reports of a page (its PHP and the browser's beacon) count once. Runs older than [WizardSettings]
 * KeepRunDays are compacted into daily counts per version and class and then deleted; the counts stay.
 *
 *   exppackagestats_wizard_run     run_id, day, created, updated, version, php, db, kind, viewed, done, max_step,
 *                                  outcome, via (1 server, 2 browser, 3 both), events
 *   exppackagestats_wizard_daily   day, version, class, runs, both
 *
 * The view the page and the JSON read is kept in ezsite_data (exppackagestats_setup-wizard_view), rebuilt after
 * reports (at most every RebuildSeconds) and by bin/php/refresh.php.
 *
 * Every write is one atomic statement (insert-if-missing, then an update with bitwise OR and CASE), so two
 * reports of the same page arriving together never lose a step. Works on MySQL/MariaDB, PostgreSQL and SQLite.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsWizardStore
{
    const RUN_TABLE = 'exppackagestats_wizard_run';
    const DAILY_TABLE = 'exppackagestats_wizard_daily';
    const VIEW = 'exppackagestats_setup-wizard_view';
    const STATE = 'exppackagestats_setup-wizard_state';

    /** @var eZDBInterface */
    private $db;
    /** @var array */
    private $settings;

    public function __construct( $db = null, ?array $settings = null )
    {
        $this->db = $db ?: eZDB::instance();
        $this->settings = $settings ?? self::settings();
    }

    /** [WizardSettings] with defaults. */
    public static function settings(): array
    {
        $defaults = array( 'Enabled' => 'enabled', 'MaxBodyBytes' => 1024, 'MaxEventsPerRun' => 400, 'NewRunsPerMinute' => 60,
                           'ReportsPerMinute' => 600, 'KeepRunDays' => 90, 'RebuildSeconds' => 30, 'SparkWeeks' => 12 );
        $ini = eZINI::instance( 'exppackagestats.ini' );
        foreach ( array_keys( $defaults ) as $key )
        {
            if ( $ini->hasVariable( 'WizardSettings', $key ) )
            {
                $defaults[$key] = $ini->variable( 'WizardSettings', $key );
            }
        }
        return $defaults;
    }

    public function enabled(): bool
    {
        return $this->settings['Enabled'] === 'enabled';
    }

    /** True when the tables exist. */
    public function ready(): bool
    {
        // eZTableList() lists only tables whose names start with "ez"; once found, the answer is kept for the process
        static $found = false;
        if ( $found )
        {
            return true;
        }
        $in = "('" . self::RUN_TABLE . "', '" . self::DAILY_TABLE . "')";
        switch ( $this->engine() )
        {
            case 'sqlite':
                $sql = "SELECT COUNT(*) AS n FROM sqlite_master WHERE type = 'table' AND name IN $in";
                break;
            case 'postgresql':
                $sql = "SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = current_schema() AND table_name IN $in";
                break;
            default:
                $sql = "SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN $in";
        }
        $rows = $this->db->arrayQuery( $sql );
        $found = is_array( $rows ) && (int) ( $rows[0]['n'] ?? 0 ) === 2;
        return $found;
    }

    /** Creates the tables when missing (sql/<engine>/wizard.sql). @return string[] the statements run */
    public function createTables( string $extensionDir ): array
    {
        $engine = $this->engine();
        $file = $extensionDir . '/sql/' . ( $engine === 'mysql' ? 'mysql' : $engine ) . '/wizard.sql';
        if ( !is_file( $file ) )
        {
            throw new RuntimeException( "no schema for $engine: $file" );
        }
        $done = array();
        foreach ( array_filter( array_map( 'trim', explode( ';', (string) file_get_contents( $file ) ) ) ) as $sql )
        {
            $sql = trim( preg_replace( '/^--.*$/m', '', $sql ) );
            if ( $sql === '' )
            {
                continue;
            }
            if ( $this->db->query( $sql ) === false )
            {
                throw new RuntimeException( 'failed: ' . strtok( $sql, "\n" ) );
            }
            $done[] = strtok( $sql, "\n" );
        }
        return $done;
    }

    /** mysql, postgresql or sqlite */
    public function engine(): string
    {
        $name = strtolower( (string) $this->db->databaseName() );
        if ( strpos( $name, 'postgres' ) !== false || $name === 'pgsql' )
        {
            return 'postgresql';
        }
        if ( strpos( $name, 'sqlite' ) !== false )
        {
            return 'sqlite';
        }
        return 'mysql';
    }

    /**
     * The receiver's limits, checked before a report is written: new runs per minute and reports per minute
     * (counted from the run rows themselves, so no address is needed and every node shares the limit).
     * @return string '' when within the limits, else the reason
     */
    public function limited( array $report, int $now ): string
    {
        $since = $now - 60;
        $exists = $this->db->arrayQuery( 'SELECT events FROM ' . self::RUN_TABLE . " WHERE run_id = '" . $this->db->escapeString( $report['run'] ) . "'" );
        if ( $exists )
        {
            if ( (int) $exists[0]['events'] >= (int) $this->settings['MaxEventsPerRun'] )
            {
                return 'run';
            }
        }
        else
        {
            $new = $this->db->arrayQuery( 'SELECT COUNT(*) AS n FROM ' . self::RUN_TABLE . ' WHERE created >= ' . (int) $since );
            if ( (int) ( $new[0]['n'] ?? 0 ) >= (int) $this->settings['NewRunsPerMinute'] )
            {
                return 'new runs';
            }
        }
        $all = $this->db->arrayQuery( 'SELECT SUM(events) AS n FROM ' . self::RUN_TABLE . ' WHERE updated >= ' . (int) $since );
        if ( (int) ( $all[0]['n'] ?? 0 ) >= (int) $this->settings['ReportsPerMinute'] )
        {
            return 'reports';
        }
        return '';
    }

    /** Writes a validated report into its run row (made when missing). */
    public function record( array $report, int $now ): void
    {
        $d = expPackageStatsWizard::delta( $report );
        $id = "'" . $this->db->escapeString( $report['run'] ) . "'";
        $s = function ( string $v ): string {
            return "'" . $this->db->escapeString( $v ) . "'";
        };
        $columns = '(run_id, day, created, updated, version, php, db, kind, viewed, done, max_step, outcome, via, events)';
        $values = '(' . implode( ', ', array( $id, $s( gmdate( 'Y-m-d', $now ) ), $now, $now, $s( $report['version'] ), $s( $report['php'] ),
                                               $s( $report['db'] ), $s( $report['kind'] ), 0, 0, 0, "''", 0, 0 ) ) . ')';
        switch ( $this->engine() )
        {
            case 'postgresql':
                $insert = 'INSERT INTO ' . self::RUN_TABLE . " $columns VALUES $values ON CONFLICT (run_id) DO NOTHING";
                break;
            case 'sqlite':
                $insert = 'INSERT OR IGNORE INTO ' . self::RUN_TABLE . " $columns VALUES $values";
                break;
            default:
                $insert = 'INSERT IGNORE INTO ' . self::RUN_TABLE . " $columns VALUES $values";
        }
        $this->db->query( $insert );
        $outcome = $d['outcome'] === '' ? 'outcome'
            : ( $d['outcome'] === 'success' ? "'success'" : "CASE WHEN outcome = 'success' THEN outcome ELSE 'failure' END" );
        $set = array(
            'updated = ' . $now,
            'viewed = viewed | ' . (int) $d['viewed'],
            'done = done | ' . (int) $d['done'],
            'max_step = CASE WHEN max_step < ' . (int) $d['max_step'] . ' THEN ' . (int) $d['max_step'] . ' ELSE max_step END',
            'outcome = ' . $outcome,
            'via = via | ' . (int) $report['via'],
            'events = events + 1',
        );
        // what a later step knows better than the first page: the database type, a re-installation
        if ( $report['db'] !== '' )
        {
            $set[] = 'db = ' . $s( $report['db'] );
        }
        if ( $report['kind'] === 'reinstall' )
        {
            $set[] = "kind = 'reinstall'";
        }
        else if ( $report['kind'] === 'new' )
        {
            $set[] = "kind = CASE WHEN kind = 'reinstall' THEN kind ELSE 'new' END";
        }
        if ( $report['php'] !== '' )
        {
            $set[] = 'php = ' . $s( $report['php'] );
        }
        $this->db->query( 'UPDATE ' . self::RUN_TABLE . ' SET ' . implode( ', ', $set ) . " WHERE run_id = $id" );
        $this->markDirty( $now );
    }

    /** The view of the page and the JSON (null: never built). */
    public function loadView(): ?array
    {
        return $this->get( self::VIEW );
    }

    /** A string that changes with the figures (template cache key). */
    public function stamp(): string
    {
        $view = $this->loadView();
        return $view ? 'w' . (int) $view['built_at'] : 'w0';
    }

    /** Rebuilds the view from the run rows and the daily counts. */
    public function rebuild( int $now ): array
    {
        $runs = $this->db->arrayQuery( 'SELECT day, version, kind, max_step, outcome, via FROM ' . self::RUN_TABLE );
        $daily = $this->db->arrayQuery( 'SELECT day, version, class, runs, both_ FROM ' . self::DAILY_TABLE );
        $last = $this->db->arrayQuery( 'SELECT MAX(updated) AS t FROM ' . self::RUN_TABLE );
        $view = expPackageStatsWizard::build( expPackageStatsWizard::counts( is_array( $runs ) ? $runs : array(), is_array( $daily ) ? $daily : array() ),
                                              gmdate( 'Y-m-d', $now ), $now, (int) ( $last[0]['t'] ?? 0 ), (int) $this->settings['SparkWeeks'] );
        $this->put( self::VIEW, $view );
        $this->put( self::STATE, array( 'dirty' => 0, 'built_at' => $now ) );
        return $view;
    }

    /** Rebuilds when reports came in since the last build and that build is RebuildSeconds old. @return bool rebuilt */
    public function rebuildIfDue( int $now ): bool
    {
        $state = $this->get( self::STATE ) ?? array( 'dirty' => 1, 'built_at' => 0 );
        if ( empty( $state['dirty'] ) || $now - (int) $state['built_at'] < (int) $this->settings['RebuildSeconds'] )
        {
            return false;
        }
        $this->rebuild( $now );
        return true;
    }

    /**
     * Moves runs older than KeepRunDays into the daily counts and deletes them (the counts stay).
     * @return int runs compacted
     */
    public function compact( int $now ): int
    {
        $cut = gmdate( 'Y-m-d', $now - max( 2, (int) $this->settings['KeepRunDays'] ) * 86400 );
        $old = $this->db->arrayQuery( 'SELECT day, version, kind, max_step, outcome, via FROM ' . self::RUN_TABLE . " WHERE day < '" . $cut . "'" );
        if ( !$old )
        {
            return 0;
        }
        $this->db->begin();
        foreach ( expPackageStatsWizard::counts( $old ) as $c )
        {
            $where = "day = '" . $this->db->escapeString( $c['day'] ) . "' AND version = '" . $this->db->escapeString( $c['version'] ) .
                     "' AND class = '" . $this->db->escapeString( $c['class'] ) . "'";
            $has = $this->db->arrayQuery( 'SELECT runs FROM ' . self::DAILY_TABLE . " WHERE $where" );
            if ( $has )
            {
                $this->db->query( 'UPDATE ' . self::DAILY_TABLE . ' SET runs = runs + ' . (int) $c['runs'] . ', both_ = both_ + ' . (int) $c['both'] . " WHERE $where" );
            }
            else
            {
                $this->db->query( 'INSERT INTO ' . self::DAILY_TABLE . " (day, version, class, runs, both_) VALUES ('" . $this->db->escapeString( $c['day'] ) . "', '" .
                                  $this->db->escapeString( $c['version'] ) . "', '" . $this->db->escapeString( $c['class'] ) . "', " . (int) $c['runs'] . ', ' . (int) $c['both'] . ')' );
            }
        }
        $this->db->query( 'DELETE FROM ' . self::RUN_TABLE . " WHERE day < '" . $cut . "'" );
        $this->db->commit();
        return count( $old );
    }

    private function markDirty( int $now ): void
    {
        $state = $this->get( self::STATE ) ?? array( 'built_at' => 0 );
        if ( empty( $state['dirty'] ) )
        {
            $state['dirty'] = $now;
            $this->put( self::STATE, $state );
        }
    }

    private function get( string $name ): ?array
    {
        $row = eZSiteData::fetchByName( $name );
        $data = $row instanceof eZSiteData ? json_decode( (string) $row->attribute( 'value' ), true ) : null;
        return is_array( $data ) ? $data : null;
    }

    private function put( string $name, array $data ): void
    {
        eZSiteData::createNew( $name, json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
    }
}
