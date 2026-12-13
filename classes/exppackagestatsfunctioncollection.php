<?php
/**
 * Template fetch functions of the exppackagestats module (modules/exppackagestats/function_definition.php):
 *
 *   fetch( 'exppackagestats', 'view', hash( 'source', 'npm' ) )               one source: totals, rows, times
 *   fetch( 'exppackagestats', 'combined', hash( 'sources', array( ... ) ) )   the sources together, with shares
 *   fetch( 'exppackagestats', 'stamp' )                                       a string that changes with each run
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

    public function fetchStamp()
    {
        $parts = array();
        foreach ( expPackageStatsStore::instance()->stamp() as $source => $times )
        {
            $parts[] = $source . ':' . (int) ( $times['attempt_at'] ?? 0 );
        }
        return array( 'result' => $parts ? implode( '-', $parts ) : 'none' );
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
