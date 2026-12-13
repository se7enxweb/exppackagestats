<?php
/**
 * Daily download series: plain PHP, no kernel needed.
 *
 * A series is array( 'start' => 'YYYY-MM-DD', 'd' => list of int ), one value per day from start on (UTC days).
 * An empty series is array( 'start' => '', 'd' => array() ).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsSeries
{
    /** @return array{start:string,d:list<int>} */
    public static function emptySeries(): array
    {
        return array( 'start' => '', 'd' => array() );
    }

    /** A day moved by $days (negative: back), as YYYY-MM-DD. */
    public static function addDays( string $day, int $days ): string
    {
        $date = new DateTimeImmutable( $day . ' 00:00:00', new DateTimeZone( 'UTC' ) );
        return $date->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' )->format( 'Y-m-d' );
    }

    /** Whole days from $from to $to ($to later: positive). */
    public static function daysBetween( string $from, string $to ): int
    {
        $a = new DateTimeImmutable( $from . ' 00:00:00', new DateTimeZone( 'UTC' ) );
        $b = new DateTimeImmutable( $to . ' 00:00:00', new DateTimeZone( 'UTC' ) );
        return (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / 86400 );
    }

    public static function isDay( $value ): bool
    {
        return is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) === 1;
    }

    /** The last day of a series, '' when empty. */
    public static function endDay( array $series ): string
    {
        if ( empty( $series['start'] ) || empty( $series['d'] ) )
        {
            return '';
        }
        return self::addDays( $series['start'], count( $series['d'] ) - 1 );
    }

    /**
     * Writes day values into a series (a newer answer replaces the stored value of the same day). Days between
     * the old end and a new day are filled with 0.
     * @param array<string,int> $values day => downloads
     */
    public static function put( array $series, array $values ): array
    {
        if ( !$values )
        {
            return $series;
        }
        ksort( $values );
        $days = array_keys( $values );
        $first = (string) $days[0];
        $last = (string) $days[count( $days ) - 1];
        if ( empty( $series['start'] ) || empty( $series['d'] ) )
        {
            $series = array( 'start' => $first, 'd' => array() );
        }
        elseif ( $first < $series['start'] )
        {
            $series['d'] = array_merge( array_fill( 0, self::daysBetween( $first, $series['start'] ), 0 ), $series['d'] );
            $series['start'] = $first;
        }
        $need = self::daysBetween( $series['start'], $last ) + 1;
        for ( $i = count( $series['d'] ); $i < $need; $i++ )
        {
            $series['d'][] = 0;
        }
        foreach ( $values as $day => $count )
        {
            $series['d'][self::daysBetween( $series['start'], (string) $day )] = max( 0, (int) $count );
        }
        return $series;
    }

    /** The series without the days after $day. */
    public static function trimAfter( array $series, string $day ): array
    {
        if ( empty( $series['start'] ) || empty( $series['d'] ) )
        {
            return $series;
        }
        if ( $day < $series['start'] )
        {
            return self::emptySeries();
        }
        $series['d'] = array_slice( $series['d'], 0, self::daysBetween( $series['start'], $day ) + 1 );
        return $series;
    }

    /** Sum of the $days days that end on $end (inclusive). Days outside the series count 0. */
    public static function sumWindow( array $series, string $end, int $days ): int
    {
        if ( empty( $series['start'] ) || empty( $series['d'] ) || $days <= 0 )
        {
            return 0;
        }
        $last = self::daysBetween( $series['start'], $end );
        $first = $last - $days + 1;
        $sum = 0;
        for ( $i = max( 0, $first ); $i <= $last && $i < count( $series['d'] ); $i++ )
        {
            $sum += $series['d'][$i];
        }
        return $sum;
    }

    public static function total( array $series ): int
    {
        return empty( $series['d'] ) ? 0 : (int) array_sum( $series['d'] );
    }

    /**
     * Day sums of several series, from the earliest start to $end (or the latest end).
     * @param list<array> $list
     */
    public static function combine( array $list, string $end = '' ): array
    {
        $start = '';
        $last = $end;
        foreach ( $list as $series )
        {
            if ( empty( $series['start'] ) || empty( $series['d'] ) )
            {
                continue;
            }
            if ( $start === '' || $series['start'] < $start )
            {
                $start = $series['start'];
            }
            if ( $end === '' && self::endDay( $series ) > $last )
            {
                $last = self::endDay( $series );
            }
        }
        if ( $start === '' || $last === '' || $last < $start )
        {
            return self::emptySeries();
        }
        $out = array_fill( 0, self::daysBetween( $start, $last ) + 1, 0 );
        foreach ( $list as $series )
        {
            if ( empty( $series['start'] ) || empty( $series['d'] ) )
            {
                continue;
            }
            $offset = self::daysBetween( $start, $series['start'] );
            foreach ( $series['d'] as $i => $count )
            {
                if ( isset( $out[$offset + $i] ) )
                {
                    $out[$offset + $i] += $count;
                }
            }
        }
        return array( 'start' => $start, 'd' => $out );
    }

    /**
     * Sums of the last $weeks whole 7-day blocks that end on $end, oldest first (for sparklines).
     * @return list<int>
     */
    public static function weekly( array $series, string $end, int $weeks ): array
    {
        $out = array();
        for ( $w = $weeks - 1; $w >= 0; $w-- )
        {
            $out[] = self::sumWindow( $series, self::addDays( $end, -7 * $w ), 7 );
        }
        return $out;
    }

    /**
     * The points of an SVG polyline in a $width x $height box (y grows down), values scaled to the largest one;
     * all zeros give a flat line on the baseline.
     * @param list<int> $values
     */
    public static function sparkline( array $values, int $width = 100, int $height = 24 ): string
    {
        $n = count( $values );
        if ( $n === 0 )
        {
            return '';
        }
        $max = max( $values );
        $pad = 2;
        $points = array();
        foreach ( $values as $i => $value )
        {
            $x = $n === 1 ? $width / 2 : $i * $width / ( $n - 1 );
            $y = $max > 0 ? $height - $pad - ( $value / $max ) * ( $height - 2 * $pad ) : $height - $pad;
            $points[] = round( $x, 1 ) . ',' . round( $y, 1 );
        }
        return implode( ' ', $points );
    }

    /**
     * Date ranges of at most $chunk days that cover $from to $to, oldest first (npm answers 18 months at most).
     * @return list<array{0:string,1:string}>
     */
    public static function chunks( string $from, string $to, int $chunk ): array
    {
        $out = array();
        $chunk = max( 1, $chunk );
        while ( $from <= $to )
        {
            $end = self::addDays( $from, $chunk - 1 );
            if ( $end > $to )
            {
                $end = $to;
            }
            $out[] = array( $from, $end );
            $from = self::addDays( $end, 1 );
        }
        return $out;
    }
}
