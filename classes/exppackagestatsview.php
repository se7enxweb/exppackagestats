<?php
/**
 * What the page and the JSON show, built once per refresh from a source's stored document: plain PHP.
 *
 * Periods end on the source's last counted day (the document's end): day = that day, week = the 7 days, month =
 * the 30 days that end on it; each with the period just before it for the change. All time is npm's daily counts
 * summed since the first publish, and Packagist's own total.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsView
{
    const LABELS = array( 'npm' => 'npm', 'packagist' => 'Packagist' );
    const INSTALL = array( 'npm' => 'npm i %s', 'packagist' => 'composer require %s' );

    /**
     * @param array $settings MoverCount, MoverMinWeek, SparkWeeks, DescriptionLength
     */
    public static function build( array $doc, array $settings = array() ): array
    {
        $settings += array( 'MoverCount' => 3, 'MoverMinWeek' => 10, 'SparkWeeks' => 12, 'DescriptionLength' => 180 );
        $source = (string) ( $doc['source'] ?? '' );
        $end = (string) ( $doc['end'] ?? '' );
        $rows = array();
        $all = array();
        foreach ( (array) ( $doc['packages'] ?? array() ) as $name => $p )
        {
            if ( empty( $p['listed'] ) )
            {
                continue;
            }
            $series = $p['series'] ?? expPackageStatsSeries::emptySeries();
            $all[] = $series;
            $summed = expPackageStatsSeries::total( $series );
            $total = $source === 'packagist' ? max( (int) ( $p['total_reported'] ?? 0 ), 0 ) : $summed;
            $week = $end !== '' ? expPackageStatsSeries::sumWindow( $series, $end, 7 ) : 0;
            $prevWeek = $end !== '' ? expPackageStatsSeries::sumWindow( $series, expPackageStatsSeries::addDays( $end, -7 ), 7 ) : 0;
            $spark = $end !== '' ? expPackageStatsSeries::weekly( $series, $end, (int) $settings['SparkWeeks'] ) : array();
            $rows[] = array(
                'name' => (string) $name,
                'description' => self::shorten( (string) ( $p['description'] ?? '' ), (int) $settings['DescriptionLength'] ),
                'version' => (string) ( $p['version'] ?? '' ),
                'published' => (string) ( $p['published'] ?? '' ),
                'created' => (string) ( $p['created'] ?? '' ),
                'license' => (string) ( $p['license'] ?? '' ),
                'size' => isset( $p['size'] ) ? (int) $p['size'] : null,
                'size_label' => isset( $p['size'] ) ? self::bytes( (int) $p['size'] ) : '',
                'url' => (string) ( $p['url'] ?? '' ),
                'repository' => (string) ( $p['repository'] ?? '' ),
                'install' => sprintf( self::INSTALL[$source] ?? '%s', $name ),
                'stars' => isset( $p['stars'] ) ? (int) $p['stars'] : null,
                'total' => $total,
                'day' => $end !== '' ? expPackageStatsSeries::sumWindow( $series, $end, 1 ) : 0,
                'week' => $week,
                'month' => $end !== '' ? expPackageStatsSeries::sumWindow( $series, $end, 30 ) : 0,
                'prev_week' => $prevWeek,
                'delta_week' => $week - $prevWeek,
                'mover' => 0,
                'spark' => expPackageStatsSeries::sparkline( $spark ),
                'spark_last' => $spark ? (int) end( $spark ) : 0,
            );
        }
        usort( $rows, function ( $a, $b ) {
            return $b['total'] <=> $a['total'] ?: strcmp( $a['name'], $b['name'] );
        } );

        // top movers: the largest week-on-week gains, at least MoverMinWeek installs in the week
        $byDelta = array_keys( $rows );
        usort( $byDelta, function ( $a, $b ) use ( $rows ) {
            return $rows[$b]['delta_week'] <=> $rows[$a]['delta_week'];
        } );
        $place = 0;
        foreach ( $byDelta as $i )
        {
            if ( $place >= (int) $settings['MoverCount'] || $rows[$i]['delta_week'] <= 0 )
            {
                break;
            }
            if ( $rows[$i]['week'] >= (int) $settings['MoverMinWeek'] )
            {
                $rows[$i]['mover'] = ++$place;
            }
        }
        foreach ( $rows as $i => $row )
        {
            $rows[$i]['rank'] = $i + 1;
        }

        $combined = expPackageStatsSeries::combine( $all, $end );
        $totals = array( 'total' => 0 );
        foreach ( $rows as $row )
        {
            $totals['total'] += $row['total'];
        }
        $periods = array( 'day' => 1, 'week' => 7, 'month' => 30 );
        foreach ( $periods as $key => $days )
        {
            $totals[$key] = $end !== '' ? expPackageStatsSeries::sumWindow( $combined, $end, $days ) : 0;
            $totals['prev_' . $key] = $end !== '' ? expPackageStatsSeries::sumWindow( $combined, expPackageStatsSeries::addDays( $end, -$days ), $days ) : 0;
        }

        return array(
            'source' => $source,
            'label' => self::LABELS[$source] ?? $source,
            'owner' => (string) ( $doc['owner'] ?? '' ),
            'fetched_at' => (int) ( $doc['fetched_at'] ?? 0 ),
            'attempt_at' => (int) ( $doc['attempt_at'] ?? 0 ),
            'failing_since' => (int) ( $doc['failing_since'] ?? 0 ),
            'end' => $end,
            'package_count' => count( $rows ),
            'totals' => $totals,
            'rows' => $rows,
            'series' => $combined,
        );
    }

    /**
     * The change from $previous to $current.
     * @return array{dir:string,pct:?int,diff:int} dir up|down|flat|new
     */
    public static function change( int $current, int $previous ): array
    {
        $diff = $current - $previous;
        if ( $previous <= 0 )
        {
            return array( 'dir' => $current > 0 ? 'new' : 'flat', 'pct' => null, 'diff' => $diff );
        }
        $pct = (int) round( $diff * 100 / $previous );
        return array( 'dir' => $diff > 0 ? 'up' : ( $diff < 0 ? 'down' : 'flat' ), 'pct' => $pct, 'diff' => $diff );
    }

    /**
     * Headline figures of several sources together, with each source's share of all time.
     * @param list<array> $views built views
     */
    public static function combined( array $views ): array
    {
        $out = array( 'total' => 0, 'day' => 0, 'week' => 0, 'month' => 0, 'prev_day' => 0, 'prev_week' => 0, 'prev_month' => 0,
                      'package_count' => 0, 'sources' => array() );
        foreach ( $views as $view )
        {
            if ( empty( $view['source'] ) )
            {
                continue;
            }
            foreach ( array( 'total', 'day', 'week', 'month', 'prev_day', 'prev_week', 'prev_month' ) as $key )
            {
                $out[$key] += (int) ( $view['totals'][$key] ?? 0 );
            }
            $out['package_count'] += (int) ( $view['package_count'] ?? 0 );
        }
        foreach ( $views as $view )
        {
            if ( empty( $view['source'] ) )
            {
                continue;
            }
            $shares = array();
            foreach ( array( 'total', 'month', 'week', 'day' ) as $key )
            {
                $shares[$key] = $out[$key] > 0 ? (int) round( ( (int) ( $view['totals'][$key] ?? 0 ) ) * 100 / $out[$key] ) : 0;
            }
            $out['sources'][] = array( 'source' => $view['source'], 'label' => $view['label'], 'total' => (int) ( $view['totals']['total'] ?? 0 ),
                                       'month' => (int) ( $view['totals']['month'] ?? 0 ),
                                       'share' => $shares['total'], 'shares' => $shares, 'end' => $view['end'] ?? '' );
        }
        // the shares of a period add up to 100: the rounding difference goes to the largest source
        foreach ( array( 'total', 'month', 'week', 'day' ) as $key )
        {
            $sum = 0;
            $largest = null;
            foreach ( $out['sources'] as $i => $s )
            {
                $sum += $s['shares'][$key];
                if ( $largest === null || $s['shares'][$key] > $out['sources'][$largest]['shares'][$key] )
                {
                    $largest = $i;
                }
            }
            if ( $largest !== null && $out[$key] > 0 && $sum !== 100 )
            {
                $out['sources'][$largest]['shares'][$key] += 100 - $sum;
            }
        }
        foreach ( $out['sources'] as $i => $s )
        {
            $out['sources'][$i]['share'] = $s['shares']['total'];
            // a share that rounds to 0 while the source has figures reads "under 1%"
            foreach ( array( 'total', 'month' ) as $key )
            {
                $raw = (int) $s[$key];
                $out['sources'][$i]['share_' . $key . '_label'] = ( $s['shares'][$key] === 0 && $raw > 0 ) ? 'under 1%' : $s['shares'][$key] . '%';
            }
        }
        // ... and then the largest is not all of it
        foreach ( array( 'total', 'month' ) as $key )
        {
            $under = false;
            foreach ( $out['sources'] as $s )
            {
                $under = $under || $s['share_' . $key . '_label'] === 'under 1%';
            }
            foreach ( $out['sources'] as $i => $s )
            {
                if ( $under && $s['shares'][$key] === 100 )
                {
                    $out['sources'][$i]['share_' . $key . '_label'] = 'over 99%';
                }
            }
        }
        return $out;
    }

    public static function shorten( string $text, int $length ): string
    {
        $text = trim( preg_replace( '/\s+/u', ' ', $text ) );
        if ( $length <= 0 || mb_strlen( $text ) <= $length )
        {
            return $text;
        }
        $cut = mb_substr( $text, 0, $length - 1 );
        $space = mb_strrpos( $cut, ' ' );
        if ( $space !== false && $space > $length * 0.6 )
        {
            $cut = mb_substr( $cut, 0, $space );
        }
        return rtrim( $cut, " ,.;:" ) . "\u{2026}";
    }

    public static function bytes( int $bytes ): string
    {
        if ( $bytes < 1000 )
        {
            return $bytes . ' B';
        }
        if ( $bytes < 1000000 )
        {
            return round( $bytes / 1000, 1 ) . ' kB';
        }
        return round( $bytes / 1000000, 1 ) . ' MB';
    }

    /** The view without the per-day series, for templates. */
    public static function forTemplate( array $view ): array
    {
        unset( $view['series'] );
        return $view;
    }

    /**
     * The public JSON: the view with dates as ISO 8601 and no internal fields.
     */
    public static function forJson( array $view ): array
    {
        return array(
            'source' => $view['source'] ?? '',
            'owner' => $view['owner'] ?? '',
            'updated' => !empty( $view['fetched_at'] ) ? gmdate( 'c', (int) $view['fetched_at'] ) : null,
            'last_attempt' => !empty( $view['attempt_at'] ) ? gmdate( 'c', (int) $view['attempt_at'] ) : null,
            'failing_since' => !empty( $view['failing_since'] ) ? gmdate( 'c', (int) $view['failing_since'] ) : null,
            'last_day' => $view['end'] ?? '',
            'periods' => array( 'day' => 'the last day', 'week' => 'the last 7 days', 'month' => 'the last 30 days',
                                'total' => ( $view['source'] ?? '' ) === 'npm' ? 'daily counts summed since the first publish' : 'Packagist total' ),
            'package_count' => $view['package_count'] ?? 0,
            'totals' => $view['totals'] ?? array(),
            'packages' => $view['rows'] ?? array(),
            'daily' => $view['series'] ?? expPackageStatsSeries::emptySeries(),
        );
    }
}
