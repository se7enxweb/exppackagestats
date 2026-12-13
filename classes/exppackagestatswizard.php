<?php
/**
 * Setup wizard reports: what the Exponential setup wizard sends (kernel/setup, [SetupSettings] Telemetry) and how
 * the runs are counted. Plain PHP, no kernel needed; the database side is expPackageStatsWizardStore.
 *
 * A report is a small form post (application/x-www-form-urlencoded, at most MaxBodyBytes):
 *
 *   r    the run: 32 hex characters, random, made by the wizard for one run (never the same for two runs)
 *   v    the Exponential version of the wizard (lib/version.php), e.g. 6.0.15
 *   php  PHP major.minor, e.g. 8.5
 *   db   the database type chosen (mysqli, postgresql, sqlite, ...) or empty before that step
 *   k    new or reinstall (the wizard runs on a site that was installed before, or removes existing data)
 *   via  server (the wizard's PHP) or browser (a beacon of the page)
 *   e    up to 8 events, comma separated: view.<Step>, done.<Step>, result.success, result.failure
 *
 * Nothing else is read: no address, no host name, no user agent, no referrer is stored. The wizard sends each
 * page twice (server and browser); both land on the same run row, so a run counts once.
 *
 * Each run is put in one class when counted:
 *   new, reinstall   the wizard reached its last page (an installation)
 *   failed           the wizard reported that creating the site failed, and never succeeded afterwards
 *   check            only the first pages were used (Welcome, SystemCheck, SystemFinetune): a requirements check
 *   incomplete       left somewhere after the checks
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsWizard
{
    /** The wizard's steps in their order (kernel/setup/steps/ezstep_data.php), number = bit + 1. */
    const STEPS = array(
        'Welcome' => 1, 'SystemCheck' => 2, 'SystemFinetune' => 3, 'EmailSettings' => 4, 'DatabaseChoice' => 5,
        'DatabaseInit' => 6, 'LanguageOptions' => 7, 'SiteTypes' => 8, 'SiteTemplates' => 9, 'SitePackages' => 10,
        'PackageLanguageOptions' => 11, 'SiteAccess' => 12, 'SiteDetails' => 13, 'SiteAdmin' => 14, 'Security' => 15,
        'Registration' => 16, 'CreateSites' => 17, 'Final' => 18,
    );
    /** The last step of a requirements check: a run that never went further is a check only. */
    const CHECK_LAST_STEP = 3;
    const DATABASES = array( 'mysqli', 'mysql', 'postgresql', 'pgsql', 'sqlite', 'sqlite3', 'oracle', 'mongodb', 'mssql' );
    const CLASSES = array( 'new', 'reinstall', 'failed', 'check', 'incomplete' );
    const MAX_EVENTS = 8;

    /**
     * Checks a report and returns it in canonical form, or null with $error set. Never trusts a field: every value
     * is matched against a pattern or a list, and anything else in the post is ignored.
     *
     * @param array<string,mixed> $in the posted fields
     * @return array{run:string,version:string,php:string,db:string,kind:string,via:int,events:list<array{0:string,1:string}>}|null
     */
    public static function validate( array $in, ?string &$error = null ): ?array
    {
        $get = function ( string $key, int $max ) use ( $in ): string {
            $v = isset( $in[$key] ) && is_string( $in[$key] ) ? $in[$key] : '';
            return strlen( $v ) > $max ? "\0" : $v;
        };
        $run = strtolower( $get( 'r', 32 ) );
        if ( preg_match( '/^[0-9a-f]{32}$/', $run ) !== 1 )
        {
            $error = 'r: 32 hex characters';
            return null;
        }
        $version = $get( 'v', 32 );
        if ( preg_match( '/^\d{1,2}\.\d{1,3}(\.\d{1,4}){0,2}([.+-]?[0-9A-Za-z]{1,16})?$/', $version ) !== 1 )
        {
            $error = 'v: a version such as 6.0.15';
            return null;
        }
        $php = $get( 'php', 5 );
        if ( $php !== '' && preg_match( '/^\d\.\d{1,2}$/', $php ) !== 1 )
        {
            $error = 'php: major.minor';
            return null;
        }
        $db = strtolower( $get( 'db', 16 ) );
        if ( $db !== '' && !in_array( $db, self::DATABASES, true ) )
        {
            $error = 'db: one of ' . implode( ', ', self::DATABASES );
            return null;
        }
        $kind = $get( 'k', 10 );
        if ( !in_array( $kind, array( '', 'new', 'reinstall' ), true ) )
        {
            $error = 'k: new or reinstall';
            return null;
        }
        $via = $get( 'via', 8 );
        if ( !in_array( $via, array( 'server', 'browser' ), true ) )
        {
            $error = 'via: server or browser';
            return null;
        }
        $list = $get( 'e', 400 );
        $events = array();
        foreach ( $list === '' ? array() : explode( ',', $list ) as $item )
        {
            if ( preg_match( '/^(view|done)\.([A-Za-z]{1,32})$/', $item, $m ) === 1 && isset( self::STEPS[$m[2]] ) )
            {
                $events[] = array( $m[1], $m[2] );
            }
            else if ( $item === 'result.success' || $item === 'result.failure' )
            {
                $events[] = array( 'result', substr( $item, 7 ) );
            }
            else
            {
                $error = 'e: view.<Step>, done.<Step>, result.success or result.failure';
                return null;
            }
        }
        if ( !$events || count( $events ) > self::MAX_EVENTS )
        {
            $error = 'e: 1 to ' . self::MAX_EVENTS . ' events';
            return null;
        }
        return array( 'run' => $run, 'version' => $version, 'php' => $php, 'db' => $db, 'kind' => $kind,
                      'via' => $via === 'server' ? 1 : 2, 'events' => $events );
    }

    /**
     * What a report adds to its run: bits of the steps shown and completed, the furthest step, the outcome.
     * @return array{viewed:int,done:int,max_step:int,outcome:string}
     */
    public static function delta( array $report ): array
    {
        $out = array( 'viewed' => 0, 'done' => 0, 'max_step' => 0, 'outcome' => '' );
        foreach ( $report['events'] as $e )
        {
            if ( $e[0] === 'result' )
            {
                // a success wins over a failure of the same report
                if ( $out['outcome'] !== 'success' )
                {
                    $out['outcome'] = $e[1];
                }
                continue;
            }
            $n = self::STEPS[$e[1]];
            $out[$e[0] === 'view' ? 'viewed' : 'done'] |= 1 << ( $n - 1 );
            $out['max_step'] = max( $out['max_step'], $n );
        }
        if ( $out['max_step'] === self::STEPS['Final'] && $out['outcome'] === '' )
        {
            // the last page is only shown when the installation is done
            $out['outcome'] = 'success';
        }
        return $out;
    }

    /** The class a run is counted in (see the class comment). */
    public static function classify( array $run ): string
    {
        $outcome = (string) ( $run['outcome'] ?? '' );
        if ( $outcome === 'success' )
        {
            return ( $run['kind'] ?? '' ) === 'reinstall' ? 'reinstall' : 'new';
        }
        if ( $outcome === 'failure' )
        {
            return 'failed';
        }
        return (int) ( $run['max_step'] ?? 0 ) <= self::CHECK_LAST_STEP ? 'check' : 'incomplete';
    }

    /**
     * Compact rows per day, version and class: the runs of $runs plus the kept $daily rows.
     * @param list<array> $runs  run rows (day, version, kind, max_step, outcome, via)
     * @param list<array> $daily rows day, version, class, runs (older runs, compacted)
     * @return list<array{day:string,version:string,class:string,runs:int,both:int}>
     */
    public static function counts( array $runs, array $daily = array() ): array
    {
        $out = array();
        foreach ( $daily as $d )
        {
            $key = $d['day'] . '|' . $d['version'] . '|' . $d['class'];
            $out[$key] = array( 'day' => (string) $d['day'], 'version' => (string) $d['version'], 'class' => (string) $d['class'],
                                'runs' => (int) $d['runs'], 'both' => (int) ( $d['both_'] ?? $d['both'] ?? 0 ) );
        }
        foreach ( $runs as $r )
        {
            $class = self::classify( $r );
            $key = $r['day'] . '|' . $r['version'] . '|' . $class;
            if ( !isset( $out[$key] ) )
            {
                $out[$key] = array( 'day' => (string) $r['day'], 'version' => (string) $r['version'], 'class' => $class, 'runs' => 0, 'both' => 0 );
            }
            $out[$key]['runs']++;
            if ( (int) ( $r['via'] ?? 0 ) === 3 )
            {
                $out[$key]['both']++;
            }
        }
        ksort( $out );
        return array_values( $out );
    }

    /**
     * What the page and the JSON show, from the counts of counts().
     * @param list<array> $counts
     * @param string $today YYYY-MM-DD (UTC), the last day of the series
     */
    public static function build( array $counts, string $today, int $now, int $lastReport = 0, int $sparkWeeks = 12 ): array
    {
        $zero = array_fill_keys( self::CLASSES, 0 );
        $sum = function ( array $c ): array {
            $c['installs'] = $c['new'] + $c['reinstall'];
            $c['runs'] = $c['installs'] + $c['failed'] + $c['check'] + $c['incomplete'];
            return $c;
        };
        $total = $zero;
        $month = $zero;
        $prevMonth = $zero;
        $both = 0;
        $monthStart = expPackageStatsSeries::addDays( $today, -29 );
        $prevStart = expPackageStatsSeries::addDays( $today, -59 );
        $versions = array();
        $runsByDay = array();
        $installsByDay = array();
        $firstDay = '';
        foreach ( $counts as $c )
        {
            $n = (int) $c['runs'];
            if ( $n <= 0 || !in_array( $c['class'], self::CLASSES, true ) || $c['day'] > $today )
            {
                continue;
            }
            $firstDay = $firstDay === '' || $c['day'] < $firstDay ? $c['day'] : $firstDay;
            $total[$c['class']] += $n;
            $both += (int) $c['both'];
            if ( $c['day'] >= $monthStart )
            {
                $month[$c['class']] += $n;
            }
            else if ( $c['day'] >= $prevStart )
            {
                $prevMonth[$c['class']] += $n;
            }
            $v = $c['version'];
            if ( !isset( $versions[$v] ) )
            {
                $versions[$v] = $zero + array( 'version' => $v, 'first_day' => $c['day'], 'last_day' => $c['day'], 'days' => array() );
            }
            $versions[$v][$c['class']] += $n;
            $versions[$v]['first_day'] = min( $versions[$v]['first_day'], $c['day'] );
            $versions[$v]['last_day'] = max( $versions[$v]['last_day'], $c['day'] );
            $versions[$v]['days'][$c['day']] = ( $versions[$v]['days'][$c['day']] ?? 0 ) + $n;
            $runsByDay[$c['day']] = ( $runsByDay[$c['day']] ?? 0 ) + $n;
            if ( $c['class'] === 'new' || $c['class'] === 'reinstall' )
            {
                $installsByDay[$c['day']] = ( $installsByDay[$c['day']] ?? 0 ) + $n;
            }
        }
        $rows = array();
        foreach ( $versions as $v )
        {
            $series = expPackageStatsSeries::put( expPackageStatsSeries::emptySeries(), $v['days'] );
            $weekly = expPackageStatsSeries::weekly( $series, $today, $sparkWeeks );
            unset( $v['days'] );
            $v = $sum( $v );
            $v['spark'] = expPackageStatsSeries::sparkline( $weekly );
            $rows[] = $v;
        }
        usort( $rows, function ( $a, $b ) {
            $c = version_compare( $b['version'], $a['version'] );
            return $c !== 0 ? $c : strcmp( $a['version'], $b['version'] );
        } );
        $series = function ( array $byDay ) use ( $firstDay, $today ): array {
            if ( $firstDay === '' )
            {
                return expPackageStatsSeries::emptySeries();
            }
            // from the first report to today, days without runs as 0
            return expPackageStatsSeries::put( expPackageStatsSeries::emptySeries(), $byDay + array( $firstDay => 0, $today => 0 ) );
        };
        $total = $sum( $total );
        return array(
            'source' => 'setup-wizard',
            'built_at' => $now,
            'last_report' => $lastReport,
            'end' => $today,
            'first_day' => $firstDay,
            'available' => $total['runs'] > 0,
            'totals' => $total + array( 'confirmed_both' => $both ),
            'month' => $sum( $month ),
            'prev_month' => $sum( $prevMonth ),
            'versions' => $rows,
            'version_count' => count( $rows ),
            'series' => $series( $runsByDay ),
            'series_installs' => $series( $installsByDay ),
        );
    }

    /** The public JSON of the view. */
    public static function forJson( array $view ): array
    {
        $totals = $view['totals'] ?? array();
        return array(
            'source' => 'setup-wizard',
            'updated' => !empty( $view['built_at'] ) ? gmdate( 'c', (int) $view['built_at'] ) : null,
            'last_report' => !empty( $view['last_report'] ) ? gmdate( 'c', (int) $view['last_report'] ) : null,
            'last_day' => $view['end'] ?? '',
            'classes' => array( 'new' => 'new installations', 'reinstall' => 're-installations',
                                'check' => 'requirements checks only (the first pages)', 'failed' => 'creating the site failed',
                                'incomplete' => 'left after the checks', 'runs' => 'every run of the setup wizard' ),
            'totals' => $totals,
            'last_30_days' => $view['month'] ?? array(),
            'versions' => $view['versions'] ?? array(),
            'daily' => $view['series'] ?? expPackageStatsSeries::emptySeries(),
            'daily_installs' => $view['series_installs'] ?? expPackageStatsSeries::emptySeries(),
            'privacy' => 'Anonymous: a random id per run, the version, the steps, the outcome, PHP major.minor and the database type. No addresses or host names are stored.',
        );
    }
}
