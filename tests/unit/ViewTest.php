<?php

use PHPUnit\Framework\TestCase;

class ViewTest extends TestCase
{
    private function doc( string $source ): array
    {
        $end = '2026-03-31';
        $days = 60;
        $start = expPackageStatsSeries::addDays( $end, -$days + 1 );
        $make = function ( $f ) use ( $days, $start ) {
            $d = array();
            for ( $i = 0; $i < $days; $i++ )
            {
                $d[] = $f( $i );
            }
            return array( 'start' => $start, 'd' => $d );
        };
        return array(
            'source' => $source, 'owner' => 'acme', 'end' => $end, 'fetched_at' => 1000, 'attempt_at' => 1000, 'failing_since' => 0,
            'packages' => array(
                'acme/steady' => array( 'listed' => true, 'version' => '1.0.0', 'description' => 'Steady', 'url' => 'u1', 'series' => $make( function () { return 10; } ), 'total_reported' => 5000 ),
                // grows in the last week: a top mover
                'acme/rising' => array( 'listed' => true, 'version' => '2.0.0', 'size' => 2048, 'url' => 'u2', 'series' => $make( function ( $i ) { return $i >= 53 ? 50 : 1; } ), 'total_reported' => 400 ),
                'acme/gone' => array( 'listed' => false, 'series' => $make( function () { return 1000; } ), 'total_reported' => 99999 ),
            ),
        );
    }

    public function testNpmTotalsAreSummedAndUnlistedPackagesLeftOut(): void
    {
        $v = expPackageStatsView::build( $this->doc( 'npm' ) );
        $this->assertSame( 2, $v['package_count'] );
        $this->assertSame( 600 + ( 53 + 7 * 50 ), $v['totals']['total'] );
        $this->assertSame( 60, $v['totals']['day'] );
        $this->assertSame( 70 + 350, $v['totals']['week'] );
        $this->assertSame( 70 + 7, $v['totals']['prev_week'] );
        $this->assertSame( 300 + 23 + 350, $v['totals']['month'] );
        $this->assertSame( 'acme/steady', $v['rows'][0]['name'] );
        $this->assertSame( 'npm i acme/rising', $v['rows'][1]['install'] );
        $this->assertSame( '2 kB', $v['rows'][1]['size_label'] );
        $this->assertSame( 1, $v['rows'][1]['mover'] );
        $this->assertSame( 0, $v['rows'][0]['mover'] );
        $this->assertSame( 343, $v['rows'][1]['delta_week'] );
        $this->assertSame( 60, count( $v['series']['d'] ) );
        // the totals add up to the rows
        $this->assertSame( array_sum( array_column( $v['rows'], 'total' ) ), $v['totals']['total'] );
        $this->assertSame( array_sum( array_column( $v['rows'], 'week' ) ), $v['totals']['week'] );
    }

    public function testPackagistAllTimeIsTheReportedTotal(): void
    {
        $v = expPackageStatsView::build( $this->doc( 'packagist' ) );
        $this->assertSame( 5400, $v['totals']['total'] );
        $this->assertSame( 'composer require acme/steady', $v['rows'][0]['install'] );
    }

    public function testChangeAndCombinedShares(): void
    {
        $this->assertSame( array( 'dir' => 'up', 'pct' => 50, 'diff' => 5 ), expPackageStatsView::change( 15, 10 ) );
        $this->assertSame( array( 'dir' => 'down', 'pct' => -50, 'diff' => -5 ), expPackageStatsView::change( 5, 10 ) );
        $this->assertSame( 'new', expPackageStatsView::change( 3, 0 )['dir'] );
        $this->assertSame( 'flat', expPackageStatsView::change( 0, 0 )['dir'] );

        $npm = expPackageStatsView::build( $this->doc( 'npm' ) );
        $pk = expPackageStatsView::build( $this->doc( 'packagist' ) );
        $c = expPackageStatsView::combined( array( $pk, $npm ) );
        $this->assertSame( $npm['totals']['total'] + $pk['totals']['total'], $c['total'] );
        $this->assertSame( $npm['totals']['week'] + $pk['totals']['week'], $c['week'] );
        $this->assertSame( 4, $c['package_count'] );
        $this->assertSame( 100, array_sum( array_column( $c['sources'], 'share' ) ) );
        $this->assertSame( 'packagist', $c['sources'][0]['source'] );
        $this->assertSame( (int) round( 5400 * 100 / $c['total'] ), $c['sources'][0]['share'] );
        $this->assertSame( $c['sources'][1]['share'] . '%', $c['sources'][1]['share_total_label'] );
        // a source far below 1% still says it has figures
        $tiny = $npm;
        $tiny['totals']['total'] = 1;
        $tiny['totals']['month'] = 1;
        $c = expPackageStatsView::combined( array( $pk, $tiny ) );
        $this->assertSame( 'under 1%', $c['sources'][1]['share_total_label'] );
        $this->assertSame( 'over 99%', $c['sources'][0]['share_total_label'] );
    }

    public function testDecorateFormatsNumbersAndChanges(): void
    {
        $v = expPackageStatsFunctionCollection::decorate( expPackageStatsView::forTemplate( expPackageStatsView::build( $this->doc( 'npm' ) ) ), ',' );
        $this->assertSame( '1,003', $v['totals']['total_f'] );
        $this->assertSame( 'up', $v['totals']['change_week']['dir'] );
        $this->assertSame( '+445%', $v['totals']['change_week']['pct_f'] );
        $this->assertSame( '+343', $v['rows'][1]['delta_week_f'] );
        $this->assertArrayNotHasKey( 'series', $v );
    }

    public function testShortenAndJson(): void
    {
        $this->assertSame( "A long description\u{2026}", expPackageStatsView::shorten( 'A long description here and more', 22 ) );
        $json = expPackageStatsView::forJson( expPackageStatsView::build( $this->doc( 'npm' ) ) );
        $this->assertSame( '2026-03-31', $json['last_day'] );
        $this->assertSame( gmdate( 'c', 1000 ), $json['updated'] );
        $this->assertNull( $json['failing_since'] );
        $this->assertCount( 2, $json['packages'] );
    }
}
