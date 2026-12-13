<?php

use PHPUnit\Framework\TestCase;

/**
 * The npm fetcher against recorded answers of the npm registry and the downloads API (2026-12-12, three packages).
 */
class NpmFetcherTest extends TestCase
{
    const NOW = 1797163200; // 2026-12-13 12:00 UTC

    private function fetcher( expPackageStatsFixtureHttp $http ): expPackageStatsNpmFetcher
    {
        return new expPackageStatsNpmFetcher( $http, array( 'Maintainer' => 'se7enxweb', 'ChunkDays' => 540, 'RefetchDays' => 3 ) );
    }

    public function testFirstRunReadsEveryPackageSinceItsFirstPublish(): void
    {
        $http = new expPackageStatsFixtureHttp( 'npm' );
        $doc = $this->fetcher( $http )->refresh( expPackageStatsNpmFetcher::emptyDocument(), self::NOW );

        $this->assertSame( array(), $doc['errors'] );
        $this->assertSame( self::NOW, $doc['fetched_at'] );
        $this->assertSame( 0, $doc['failing_since'] );
        $this->assertSame( '2026-12-11', $doc['end'] );
        $this->assertSame( array( '@exponentialcms/client', '@exponentialcms/richtext', 'create-exponentialcms' ), array_keys( $doc['packages'] ) );

        $client = $doc['packages']['@exponentialcms/client'];
        $this->assertSame( '1.0.3', $client['version'] );
        $this->assertSame( '2026-12-11', $client['published'] );
        $this->assertSame( '2026-12-09', $client['created'] );
        $this->assertSame( 863354, $client['size'] );
        $this->assertSame( 'MIT OR LGPL-2.1-or-later OR GPL-2.0-or-later', $client['license'] );
        $this->assertSame( 'https://github.com/se7enxweb/exponentialcms-client', $client['repository'] );
        $this->assertSame( 'https://www.npmjs.com/package/@exponentialcms/client', $client['url'] );
        $this->assertSame( array( 'start' => '2026-12-09', 'd' => array( 566, 67, 786 ) ), $client['series'] );
        $this->assertSame( array( 'start' => '2026-12-11', 'd' => array( 360 ) ), $doc['packages']['create-exponentialcms']['series'] );

        // the figures npm's own point API gives for the last day
        $view = expPackageStatsView::build( $doc );
        $this->assertSame( 786, $view['rows'][0]['day'] );
        $this->assertSame( 1419, $view['rows'][0]['total'] );
        $this->assertSame( 'npm i @exponentialcms/client', $view['rows'][0]['install'] );
        $this->assertSame( array_sum( array_column( $view['rows'], 'total' ) ), $view['totals']['total'] );
        // no address of a person is kept
        $this->assertStringNotContainsString( '@se7enx', json_encode( $doc ) );
    }

    public function testLaterRunsReadOnlyRecentDaysAndKeepFacts(): void
    {
        $http = new expPackageStatsFixtureHttp( 'npm' );
        $doc = $this->fetcher( $http )->refresh( expPackageStatsNpmFetcher::emptyDocument(), self::NOW );
        $http->asked = array();
        $doc = $this->fetcher( $http )->refresh( $doc, self::NOW + 3600 );
        // unchanged versions: no packument is read again
        $this->assertSame( array(), preg_grep( '#registry\.npmjs\.org/@|registry\.npmjs\.org/create#', $http->asked ) );
        $this->assertSame( array( 566, 67, 786 ), $doc['packages']['@exponentialcms/client']['series']['d'] );
    }

    public function testAFailedSearchKeepsTheStoredFigures(): void
    {
        $http = new expPackageStatsFixtureHttp( 'npm' );
        $good = $this->fetcher( $http )->refresh( expPackageStatsNpmFetcher::emptyDocument(), self::NOW );
        $http->fail = array( '/-/v1/search' );
        $doc = $this->fetcher( $http )->refresh( $good, self::NOW + 6 * 3600 );
        $this->assertSame( self::NOW, $doc['fetched_at'] );
        $this->assertSame( self::NOW + 6 * 3600, $doc['failing_since'] );
        $this->assertStringContainsString( 'HTTP 503', $doc['errors'][0] );
        $this->assertSame( $good['packages'], $doc['packages'] );
        // still failing later: failing_since stays at the first failure
        $doc = $this->fetcher( $http )->refresh( $doc, self::NOW + 12 * 3600 );
        $this->assertSame( self::NOW + 6 * 3600, $doc['failing_since'] );
        // answering again clears it
        $http->fail = array();
        $doc = $this->fetcher( $http )->refresh( $doc, self::NOW + 18 * 3600 );
        $this->assertSame( 0, $doc['failing_since'] );
        $this->assertSame( self::NOW + 18 * 3600, $doc['fetched_at'] );
    }

    public function testAFailedRangeIsRecordedAndOtherPackagesStillUpdate(): void
    {
        $http = new expPackageStatsFixtureHttp( 'npm' );
        $http->fail = array( '/range/2026-12-09:2026-12-11/@exponentialcms/richtext' );
        $doc = $this->fetcher( $http )->refresh( expPackageStatsNpmFetcher::emptyDocument(), self::NOW );
        $this->assertCount( 1, $doc['errors'] );
        $this->assertSame( self::NOW, $doc['failing_since'] );
        $this->assertSame( 0, $doc['fetched_at'] );
        $this->assertSame( array( 566, 67, 786 ), $doc['packages']['@exponentialcms/client']['series']['d'] );
        $this->assertSame( array(), $doc['packages']['@exponentialcms/richtext']['series']['d'] );
    }

    public function testLongHistoryIsReadInChunksOfAtMost18Months(): void
    {
        $http = new expPackageStatsFixtureHttp( 'npm' );
        $f = new expPackageStatsNpmFetcher( $http, array( 'Maintainer' => 'se7enxweb', 'ChunkDays' => 1 ) );
        $doc = $f->refresh( expPackageStatsNpmFetcher::emptyDocument(), self::NOW );
        // one day per request: the first chunk is 2026-12-09 alone (not recorded, so the package stops there and
        // the run reports it); chunks() itself is covered by SeriesTest
        $ranges = array_values( preg_grep( '#/range/.*/@exponentialcms/client$#', $http->asked ) );
        $this->assertSame( array( 'https://api.npmjs.org/downloads/range/2026-12-09:2026-12-09/@exponentialcms/client' ), $ranges );
        $this->assertStringContainsString( 'range/2026-12-09:2026-12-09/@exponentialcms/client', implode( ' ', $doc['errors'] ) );
    }

    public function testRepositoryUrls(): void
    {
        $this->assertSame( 'https://github.com/a/b', expPackageStatsNpmFetcher::normalizeRepository( 'git+https://github.com/a/b.git' ) );
        $this->assertSame( 'https://github.com/a/b', expPackageStatsNpmFetcher::normalizeRepository( 'git@github.com:a/b.git' ) );
        $this->assertSame( 'https://github.com/a/b', expPackageStatsNpmFetcher::normalizeRepository( 'github:a/b' ) );
        $this->assertSame( '', expPackageStatsNpmFetcher::normalizeRepository( 'file:../x' ) );
    }
}
