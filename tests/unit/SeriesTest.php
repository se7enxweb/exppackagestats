<?php

use PHPUnit\Framework\TestCase;

class SeriesTest extends TestCase
{
    public function testPutFillsGapsAndReplacesDays(): void
    {
        $s = expPackageStatsSeries::put( expPackageStatsSeries::emptySeries(), array( '2026-01-03' => 5, '2026-01-01' => 2 ) );
        $this->assertSame( array( 'start' => '2026-01-01', 'd' => array( 2, 0, 5 ) ), $s );
        $s = expPackageStatsSeries::put( $s, array( '2026-01-03' => 7, '2026-01-05' => 1 ) );
        $this->assertSame( array( 2, 0, 7, 0, 1 ), $s['d'] );
        $s = expPackageStatsSeries::put( $s, array( '2025-12-30' => 4 ) );
        $this->assertSame( '2025-12-30', $s['start'] );
        $this->assertSame( array( 4, 0, 2, 0, 7, 0, 1 ), $s['d'] );
        $this->assertSame( '2026-01-05', expPackageStatsSeries::endDay( $s ) );
    }

    public function testWindowsAndTotal(): void
    {
        $s = array( 'start' => '2026-01-01', 'd' => range( 1, 40 ) );
        $end = '2026-02-09';
        $this->assertSame( 40, expPackageStatsSeries::sumWindow( $s, $end, 1 ) );
        $this->assertSame( 40 + 39 + 38 + 37 + 36 + 35 + 34, expPackageStatsSeries::sumWindow( $s, $end, 7 ) );
        $this->assertSame( array_sum( range( 11, 40 ) ), expPackageStatsSeries::sumWindow( $s, $end, 30 ) );
        // a window that starts before the series counts the missing days as 0
        $this->assertSame( array_sum( range( 1, 10 ) ), expPackageStatsSeries::sumWindow( $s, '2026-01-10', 30 ) );
        $this->assertSame( 0, expPackageStatsSeries::sumWindow( $s, '2025-12-01', 7 ) );
        $this->assertSame( 820, expPackageStatsSeries::total( $s ) );
    }

    public function testCombineAlignsStarts(): void
    {
        $a = array( 'start' => '2026-01-01', 'd' => array( 1, 1, 1 ) );
        $b = array( 'start' => '2026-01-02', 'd' => array( 10, 10, 10 ) );
        $this->assertSame( array( 'start' => '2026-01-01', 'd' => array( 1, 11, 11, 10 ) ), expPackageStatsSeries::combine( array( $a, $b ) ) );
        $this->assertSame( array( 1, 11 ), expPackageStatsSeries::combine( array( $a, $b ), '2026-01-02' )['d'] );
        $this->assertSame( expPackageStatsSeries::emptySeries(), expPackageStatsSeries::combine( array() ) );
    }

    public function testChunksStayWithinTheLimit(): void
    {
        $chunks = expPackageStatsSeries::chunks( '2024-01-01', '2026-12-11', 540 );
        $this->assertSame( array( '2024-01-01', '2025-06-23' ), $chunks[0] );
        $this->assertSame( '2026-12-11', $chunks[count( $chunks ) - 1][1] );
        foreach ( $chunks as $i => $c )
        {
            $this->assertLessThanOrEqual( 539, expPackageStatsSeries::daysBetween( $c[0], $c[1] ) );
            if ( $i > 0 )
            {
                $this->assertSame( expPackageStatsSeries::addDays( $chunks[$i - 1][1], 1 ), $c[0] );
            }
        }
        $this->assertSame( array(), expPackageStatsSeries::chunks( '2026-12-12', '2026-12-11', 540 ) );
    }

    public function testWeeklyAndSparkline(): void
    {
        $s = array( 'start' => '2026-01-01', 'd' => array_fill( 0, 21, 1 ) );
        $this->assertSame( array( 0, 7, 7, 7 ), expPackageStatsSeries::weekly( $s, '2026-01-21', 4 ) );
        $this->assertSame( '0,22 50,2 100,22', expPackageStatsSeries::sparkline( array( 0, 4, 0 ) ) );
        $this->assertSame( '0,22 100,22', expPackageStatsSeries::sparkline( array( 0, 0 ) ) );
        $this->assertSame( '', expPackageStatsSeries::sparkline( array() ) );
    }
}
