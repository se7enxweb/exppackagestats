<?php
/**
 * Template fetch functions of the exppackagestats module (modules/exppackagestats/function_definition.php):
 *
 *   fetch( 'exppackagestats', 'view', hash( 'source', 'npm' ) )               one source: totals, rows, times
 *   fetch( 'exppackagestats', 'combined', hash( 'sources', array( ... ) ) )   the sources together, with shares
 *   fetch( 'exppackagestats', 'stamp' )                                       a string that changes with each run
 *   fetch( 'exppackagestats', 'wizard' )                                      the setup wizard's runs (classes, versions)
 *   fetch( 'exppackagestats', 'wizard_stamp' )                                a string that changes with its figures
 *   fetch( 'exppackagestats', 'releases', hash( 'families', array( ... ) ) )  release catalog: families, packages, lines
 *   fetch( 'exppackagestats', 'latest', hash( 'package', 'vendor/name', 'line', '1.3' ) )  one release, or false
 *
 * Numbers come as integers and, with the suffix _f, formatted with the thousands separator of the siteaccess's
 * locale; each period also has its change against the period before (change_day, change_week, change_month).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsFunctionCollection
{
    public function fetchView( $source )
    {
        $view = expPackageStatsStore::instance()->loadView( (string) $source );
        if ( !$view )
        {
            return array( 'result' => array( 'source' => (string) $source, 'available' => false ) );
        }
        return array( 'result' => self::decorate( expPackageStatsView::forTemplate( $view ) ) );
    }

    public function fetchCombined( $sources )
    {
        $store = expPackageStatsStore::instance();
        $views = array();
        foreach ( (array) $sources as $source )
        {
            $view = $store->loadView( (string) $source );
            if ( $view )
            {
                $views[] = $view;
            }
        }
        $combined = expPackageStatsView::combined( $views );
        $combined['available'] = count( $views ) > 0;
        return array( 'result' => self::decorate( $combined ) );
    }

    public function fetchReleases( $families )
    {
        $view = expPackageStatsStore::instance()->loadView( expPackageStatsReleaseRefresher::SOURCE );
        if ( !$view )
        {
            return array( 'result' => array( 'available' => false, 'families' => array(), 'fetched_at' => 0 ) );
        }
        $want = array_values( array_filter( (array) $families ) );
        if ( $want )
        {
            $byId = array();
            foreach ( $view['families'] as $f )
            {
                $byId[$f['id']] = $f;
            }
            $view['families'] = array();
            foreach ( $want as $id )
            {
                if ( isset( $byId[$id] ) )
                {
                    $view['families'][] = $byId[$id];
                }
            }
        }
        $view['available'] = true;
        // a cache-block key that changes with each run
        $view['stamp'] = 'r' . (int) ( expPackageStatsStore::instance()->stamp()[expPackageStatsReleaseRefresher::SOURCE]['attempt_at'] ?? 0 );
        return array( 'result' => $view );
    }

    public function fetchLatest( $package, $line )
    {
        $catalog = expPackageStatsStore::instance()->load( expPackageStatsReleaseRefresher::SOURCE );
        $release = $catalog ? expPackageStatsReleaseCatalog::latest( $catalog, (string) $package, (string) $line ) : null;
        return array( 'result' => $release ?? false );
    }

    public function fetchStamp()
    {
        $parts = array();
        foreach ( expPackageStatsStore::instance()->stamp() as $source => $times )
        {
            if ( $source === expPackageStatsReleaseRefresher::SOURCE )
            {
                continue; // the release catalog has its own key (releases.stamp), so the statistics page is not rebuilt every 15 minutes
            }
            $parts[] = $source . ':' . (int) ( $times['attempt_at'] ?? 0 );
        }
        return array( 'result' => $parts ? implode( '-', $parts ) : 'none' );
    }

    /**
     * The view the installations section shows: from the ezsite_data row [WizardSettings] ViewSiteData names, when set
     * (the one store of every install path, written by the receiver at install.exponential.earth/api/v1/telemetry:
     * extension expinstaller, expinstaller_runs_view), else from this extension's own store (1.0.1).
     */
    public static function externalView(): ?array
    {
        $ini = eZINI::instance( 'exppackagestats.ini' );
        $name = $ini->hasVariable( 'WizardSettings', 'ViewSiteData' ) ? trim( (string) $ini->variable( 'WizardSettings', 'ViewSiteData' ) ) : '';
        if ( $name === '' )
        {
            return null;
        }
        $row = eZSiteData::fetchByName( $name );
        $data = $row instanceof eZSiteData ? json_decode( (string) $row->attribute( 'value' ), true ) : null;
        return is_array( $data ) ? $data : array();
    }

    public function fetchWizard( $scope = '' )
    {
        $view = null;
        $public = $scope === 'public';
        try
        {
            $external = self::externalView();
            if ( $external !== null )
            {
                $view = $external ?: expPackageStatsWizard::build( array(), gmdate( 'Y-m-d' ), 0 );
                if ( !$public )
                {
                    $view = self::withInternal( $view );
                }
                $view['scope'] = $public ? 'public' : 'all';
                return array( 'result' => self::decorateWizard( $view ) );
            }
            $store = new expPackageStatsWizardStore();
            // reports came in since the last build: build now (at most every RebuildSeconds)
            if ( $store->ready() )
            {
                $store->rebuildIfDue( time() );
            }
            $view = $store->loadView();
        }
        catch ( Throwable $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
        }
        return array( 'result' => self::decorateWizard( $view ?: expPackageStatsWizard::build( array(), gmdate( 'Y-m-d' ), 0 ) ) );
    }

    public function fetchWizardStamp()
    {
        try
        {
            $external = self::externalView();
            if ( $external !== null )
            {
                return array( 'result' => 'w' . (int) ( $external['built_at'] ?? 0 ) );
            }
            $store = new expPackageStatsWizardStore();
            if ( $store->ready() )
            {
                $store->rebuildIfDue( time() );
            }
            return array( 'result' => $store->stamp() );
        }
        catch ( Throwable $e )
        {
            return array( 'result' => 'w0' );
        }
    }

    /**
     * The external view with our own automation counted in (scope all): built again from the receiver's rows with
     * the internal flag ignored, by the receiver's own builder (expInstallerRuns of the extension expinstaller).
     * Without that builder, or with no internal runs, the public view is returned unchanged. The upgrades and the
     * internal line stay as the receiver built them; 'includes_internal' tells the template to label the figures.
     */
    public static function withInternal( array $view ): array
    {
        $internal = $view['internal'] ?? array();
        if ( (int) ( $internal['runs'] ?? 0 ) <= 0 || !class_exists( 'expInstallerRuns' ) )
        {
            return $view;
        }
        try
        {
            $db = eZDB::instance();
            $runs = $db->arrayQuery( 'SELECT day, version, kind, max_step, outcome, via, channel, internal FROM expinstaller_run' );
            $daily = $db->arrayQuery( 'SELECT day, version, channel, internal, class, runs, both_ FROM expinstaller_run_day' );
            if ( !is_array( $runs ) || !is_array( $daily ) )
            {
                return $view;
            }
            $counts = expInstallerRuns::counts( $runs, $daily );
            foreach ( $counts as $i => $c )
            {
                $counts[$i]['internal'] = 0;
            }
            $all = expInstallerRuns::build( $counts, gmdate( 'Y-m-d' ), time(), (int) ( $view['last_report'] ?? 0 ) );
        }
        catch ( Throwable $e )
        {
            eZDebug::writeError( 'figures with our own automation not built: ' . $e->getMessage(), __METHOD__ );
            return $view;
        }
        $all['upgrades'] = $view['upgrades'] ?? null;
        if ( $all['upgrades'] === null )
        {
            unset( $all['upgrades'] );
        }
        $all['internal'] = $internal;
        $all['includes_internal'] = true;
        return $all;
    }

    /** The setup wizard view with formatted numbers (suffix _f) and shares of the runs (pct_*). */
    public static function decorateWizard( array $view, ?string $separator = null ): array
    {
        if ( $separator === null )
        {
            $separator = ',';
            if ( class_exists( 'eZLocale' ) )
            {
                $sep = eZLocale::instance()->attribute( 'thousands_separator' );
                if ( is_string( $sep ) && $sep !== '' )
                {
                    $separator = $sep;
                }
            }
        }
        $f = function ( array $c ) use ( $separator ): array {
            foreach ( array( 'runs', 'installs', 'new', 'reinstall', 'check', 'failed', 'incomplete', 'confirmed_both' ) as $k )
            {
                if ( isset( $c[$k] ) )
                {
                    $c[$k . '_f'] = number_format( (int) $c[$k], 0, '.', $separator );
                }
            }
            $c['left'] = (int) ( $c['incomplete'] ?? 0 ) + (int) ( $c['failed'] ?? 0 );
            $c['left_f'] = number_format( $c['left'], 0, '.', $separator );
            $runs = (int) ( $c['runs'] ?? 0 );
            foreach ( array( 'installs', 'check', 'failed', 'incomplete' ) as $k )
            {
                $c['pct_' . $k] = $runs > 0 ? (int) round( (int) ( $c[$k] ?? 0 ) * 100 / $runs ) : 0;
            }
            return $c;
        };
        foreach ( array( 'totals', 'month', 'prev_month' ) as $k )
        {
            $view[$k] = $f( $view[$k] ?? array() );
        }
        foreach ( array( 'runs', 'installs' ) as $k )
        {
            $view['change_' . $k] = expPackageStatsView::change( (int) ( $view['month'][$k] ?? 0 ), (int) ( $view['prev_month'][$k] ?? 0 ) );
        }
        foreach ( $view['versions'] ?? array() as $i => $row )
        {
            $view['versions'][$i] = $f( $row );
        }
        foreach ( $view['channels'] ?? array() as $i => $row )
        {
            $row = $f( $row );
            $row['month_installs_f'] = number_format( (int) ( $row['month_installs'] ?? 0 ), 0, '.', $separator );
            $row['share_installs'] = ( $view['totals']['installs'] ?? 0 ) > 0 ? (int) round( (int) $row['installs'] * 100 / (int) $view['totals']['installs'] ) : 0;
            $view['channels'][$i] = $row;
        }
        $view['wizard'] = $f( $view['wizard'] ?? array( 'runs' => 0, 'installs' => 0, 'new' => 0, 'reinstall' => 0, 'check' => 0, 'failed' => 0, 'incomplete' => 0 ) );
        $empty = array( 'runs' => 0, 'installs' => 0, 'new' => 0, 'reinstall' => 0, 'check' => 0, 'failed' => 0, 'incomplete' => 0 );
        $view['internal'] = $f( $view['internal'] ?? $empty );
        $up = $view['upgrades'] ?? array( 'rows' => array(), 'total_ok' => 0, 'total_failed' => 0, 'internal_ok' => 0 );
        foreach ( array( 'total_ok', 'total_failed', 'internal_ok' ) as $k )
        {
            $up[$k . '_f'] = number_format( (int) ( $up[$k] ?? 0 ), 0, '.', $separator );
        }
        foreach ( $up['rows'] as $i => $row )
        {
            $up['rows'][$i]['ok_f'] = number_format( (int) $row['ok'], 0, '.', $separator );
            $up['rows'][$i]['failed_f'] = number_format( (int) $row['failed'], 0, '.', $separator );
        }
        $up['available'] = count( $up['rows'] ) > 0;
        $view['upgrades'] = $up;
        unset( $view['series'], $view['series_installs'] );
        return $view;
    }

    /** Formatted numbers and changes for a view or the combined figures. */
    public static function decorate( array $data, ?string $separator = null ): array
    {
        if ( $separator === null )
        {
            $separator = ',';
            if ( class_exists( 'eZLocale' ) )
            {
                $locale = eZLocale::instance();
                $sep = $locale->attribute( 'thousands_separator' );
                if ( is_string( $sep ) && $sep !== '' )
                {
                    $separator = $sep;
                }
            }
        }
        $f = function ( $n ) use ( $separator ) {
            return number_format( (int) $n, 0, '.', $separator );
        };
        $data['available'] = $data['available'] ?? true;
        $totals = isset( $data['totals'] ) ? $data['totals'] : $data;
        foreach ( array( 'total', 'day', 'week', 'month', 'prev_day', 'prev_week', 'prev_month' ) as $key )
        {
            $totals[$key . '_f'] = $f( $totals[$key] ?? 0 );
        }
        foreach ( array( 'day', 'week', 'month' ) as $key )
        {
            $change = expPackageStatsView::change( (int) ( $totals[$key] ?? 0 ), (int) ( $totals['prev_' . $key] ?? 0 ) );
            $change['diff_f'] = ( $change['diff'] > 0 ? '+' : ( $change['diff'] < 0 ? "\u{2212}" : '' ) ) . $f( abs( $change['diff'] ) );
            $change['pct_f'] = $change['pct'] === null ? '' : ( $change['pct'] > 0 ? '+' : ( $change['pct'] < 0 ? "\u{2212}" : '' ) ) . abs( $change['pct'] ) . '%';
            $totals['change_' . $key] = $change;
        }
        // all time: what the last 30 days added to it
        $before = (int) ( $totals['total'] ?? 0 ) - (int) ( $totals['month'] ?? 0 );
        $totals['change_total'] = array( 'dir' => ( $totals['month'] ?? 0 ) > 0 ? 'up' : 'flat',
                                         'pct' => $before > 0 ? (int) round( ( $totals['month'] ?? 0 ) * 100 / $before ) : null,
                                         'diff' => (int) ( $totals['month'] ?? 0 ), 'diff_f' => '+' . $f( $totals['month'] ?? 0 ) );
        $totals['change_total']['pct_f'] = $totals['change_total']['pct'] === null ? '' : '+' . $totals['change_total']['pct'] . '%';
        if ( isset( $data['totals'] ) )
        {
            $data['totals'] = $totals;
        }
        else
        {
            $data = $totals;
        }
        if ( isset( $data['rows'] ) )
        {
            foreach ( $data['rows'] as $i => $row )
            {
                foreach ( array( 'total', 'day', 'week', 'month', 'delta_week' ) as $key )
                {
                    $data['rows'][$i][$key . '_f'] = ( $key === 'delta_week' && $row[$key] > 0 ? '+' : '' ) . ( $row[$key] < 0 ? "\u{2212}" : '' ) . $f( abs( $row[$key] ) );
                }
            }
        }
        if ( isset( $data['sources'] ) )
        {
            foreach ( $data['sources'] as $i => $s )
            {
                $data['sources'][$i]['total_f'] = $f( $s['total'] );
            }
        }
        $data['package_count_f'] = $f( $data['package_count'] ?? 0 );
        return $data;
    }
}
