<?php

use PHPUnit\Framework\TestCase;

/**
 * The Packagist fetcher against recorded answers of packagist.org (2026-12-12, two packages and an excluded one).
 */
class PackagistFetcherTest extends TestCase
{
    const NOW = 1797163200; // 2026-12-13 12:00 UTC

    private function fetcher( expPackageStatsFixtureHttp $http, array $exclude = array( 'se7enxweb/ezpublish' ) ): expPackageStatsPackagistFetcher
    {
        return new expPackageStatsPackagistFetcher( $http, array( 'Vendor' => 'se7enxweb', 'ExcludePackages' => $exclude, 'RefetchDays' => 3 ) );
    }

    public function testEveryPackageWithItsFactsAndDailyInstalls(): void
    {
        $http = new expPackageStatsFixtureHttp( 'packagist' );
        $doc = $this->fetcher( $http )->refresh( expPackageStatsPackagistFetcher::emptyDocument(), self::NOW );
        $this->assertSame( array(), $doc['errors'] );
        $this->assertSame( array( 'se7enxweb/exponential', 'se7enxweb/ezgmaplocation' ), array_keys( $doc['packages'] ) );
        $this->assertSame( '2026-12-11', $doc['end'] );

        $exp = $doc['packages']['se7enxweb/exponential'];
        $this->assertSame( 'v6.0.14', $exp['version'] );
        $this->assertSame( '2026-06-07', $exp['published'] );
        $this->assertSame( '2025-08-12', $exp['created'] );
        $this->assertSame( 'GPL-2.0-or-later', $exp['license'] );
        $this->assertSame( 5475, $exp['total_reported'] );
        $this->assertSame( 'https://github.com/se7enxweb/exponential', $exp['repository'] );
        $this->assertSame( '2025-08-12', $exp['series']['start'] );
        $this->assertSame( 5475, expPackageStatsSeries::total( $exp['series'] ) );

        $view = expPackageStatsView::build( $doc );
        $this->assertSame( 'se7enxweb/ezgmaplocation', $view['rows'][0]['name'] );
        $this->assertSame( 51286, $view['rows'][0]['total'] );
        $this->assertSame( 1103, $view['rows'][0]['day'] );
        $this->assertSame( 252 + 1103 + 3476 + 1553 + 1713 + 4527 + 2210 + 2705 + 1103 - 252 - 1103, $view['rows'][0]['week'] );
        $this->assertSame( 'composer require se7enxweb/ezgmaplocation', $view['rows'][0]['install'] );
        $this->assertSame( 51286 + 5475, $view['totals']['total'] );
    }

    public function testAnExcludedPackageIsNeitherFetchedNorShown(): void
    {
        $http = new expPackageStatsFixtureHttp( 'packagist' );
        $this->fetcher( $http )->refresh( expPackageStatsPackagistFetcher::emptyDocument(), self::NOW );
        $this->assertSame( array(), preg_grep( '#/ezpublish[./]#', $http->asked ) );
        // not excluded: its answer was not recorded, so the run reports it
        $doc = $this->fetcher( $http, array() )->refresh( expPackageStatsPackagistFetcher::emptyDocument(), self::NOW );
        $this->assertNotEmpty( $doc['errors'] );
        $this->assertArrayNotHasKey( 'se7enxweb/ezpublish', $doc['packages'] );
    }

    public function testTodayIsNeverStored(): void
    {
        $http = new expPackageStatsFixtureHttp( 'packagist' );
        // a run on 2026-12-11: that day is still being counted, the stored series ends on 2026-12-10
        $doc = $this->fetcher( $http )->refresh( expPackageStatsPackagistFetcher::emptyDocument(), 1797163200 - 2 * 86400 );
        $this->assertSame( '2026-12-10', expPackageStatsSeries::endDay( $doc['packages']['se7enxweb/exponential']['series'] ) );
        $this->assertSame( '2026-12-10', $doc['end'] );
    }

    public function testAFailedListKeepsTheStoredFigures(): void
    {
        $http = new expPackageStatsFixtureHttp( 'packagist' );
        $good = $this->fetcher( $http )->refresh( expPackageStatsPackagistFetcher::emptyDocument(), self::NOW );
        $http->fail = array( 'list.json' );
        $doc = $this->fetcher( $http )->refresh( $good, self::NOW + 3600 );
        $this->assertSame( $good['packages'], $doc['packages'] );
        $this->assertSame( self::NOW, $doc['fetched_at'] );
        $this->assertSame( self::NOW + 3600, $doc['failing_since'] );
    }

    public function testLatestVersionPrefersReleases(): void
    {
        $v = expPackageStatsPackagistFetcher::latestVersion( array(
            'dev-main' => array( 'version' => 'dev-main', 'time' => '2026-12-12' ),
            'v2.0.0-beta1' => array( 'version' => 'v2.0.0-beta1', 'version_normalized' => '2.0.0.0-beta1', 'time' => '2026-12-01' ),
            'v1.10.0' => array( 'version' => 'v1.10.0', 'version_normalized' => '1.10.0.0', 'time' => '2026-11-01' ),
            'v1.9.0' => array( 'version' => 'v1.9.0', 'version_normalized' => '1.9.0.0', 'time' => '2026-10-01' ),
        ) );
        $this->assertSame( 'v1.10.0', $v['version'] );
        $this->assertSame( 'dev-main', expPackageStatsPackagistFetcher::latestVersion( array( 'dev-main' => array( 'version' => 'dev-main' ) ) )['version'] );
    }
}
