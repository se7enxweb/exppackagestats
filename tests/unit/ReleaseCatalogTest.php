<?php

use PHPUnit\Framework\TestCase;

/**
 * The release catalog against small hand-made Packagist and GitHub answers (tests/fixtures/releases): discovery,
 * families by rule and by extra.exponential.family, lines and the latest of each, old upstream lines left out,
 * abandoned packages, the changes feed, last known good and the GitHub cache by tag.
 */
class ReleaseCatalogTest extends TestCase
{
    const NOW = 1797768000; // 2026-12-20 12:00 UTC

    private function settings(): array
    {
        return array(
            'vendor' => 'se7enxweb',
            'family_order' => array( 'dxp' => 'Exponential Platform DXP', 'nexus' => 'Exponential Platform Nexus' ),
            'family_rules' => array( array( 'se7enxweb/exponential-platform-dxp', 'dxp' ) ),
            'line_names' => array( 'se7enxweb/exponential-platform-dxp 0.0' => '5.x' ),
            'line_notes' => array( 'se7enxweb/exponential-platform-dxp 2.5' => 'Installs on PHP 7.4' ),
            'hidden_packages' => array( 'se7enxweb/ezpublish' ),
            'github_budget' => 10,
        );
    }

    public function testLinesLatestAndFamilies(): void
    {
        $http = new expPackageStatsFixtureHttp( 'releases' );
        $doc = ( new expPackageStatsReleaseCatalog( $http, $this->settings() ) )->build( self::NOW );
        $this->assertSame( array(), $doc['errors'] );
        $this->assertTrue( $doc['full'] );
        $this->assertSame( 17977000000000, $doc['changes_since'] );
        $this->assertSame( array( 'se7enxweb/exp_find', 'se7enxweb/exponential-platform-dxp', 'se7enxweb/exponential-platform-nexus', 'se7enxweb/old-thing' ),
                           array_keys( $doc['packages'] ) );

        $dxp = $doc['packages']['se7enxweb/exponential-platform-dxp'];
        $this->assertSame( 'dxp', $dxp['family'] );
        $this->assertSame( array( '6.0', '4.6', '2.5', '0.0' ), array_column( $dxp['lines'], 'line' ) );
        $this->assertSame( 'v6.0.0.2', $dxp['lines'][0]['version'] ); // the newest of the line, not v6.0.0.1
        $this->assertTrue( $dxp['lines'][0]['newest_line'] );
        $this->assertFalse( $dxp['lines'][1]['newest_line'] );
        $this->assertSame( '^7.4 || ^8.0', $dxp['lines'][2]['php'] );
        $this->assertSame( '~3.4.62', $dxp['lines'][2]['synergy'] );
        $this->assertSame( '5.x', $dxp['lines'][3]['line_name'] );
        $this->assertSame( 'Installs on PHP 7.4', $dxp['lines'][2]['note'] );
        $this->assertSame( '', $dxp['lines'][0]['note'] );
        $this->assertSame( 'composer require se7enxweb/exponential-platform-dxp:~2.5.32.1', $dxp['lines'][2]['command'] );
        $this->assertSame( 'https://github.com/se7enxweb/exponential-platform-dxp/releases/tag/v4.6.33.1', $dxp['lines'][1]['release_url'] );

        $nexus = $doc['packages']['se7enxweb/exponential-platform-nexus'];
        $this->assertSame( 'nexus', $nexus['family'] ); // from extra.exponential.family
        $this->assertSame( array( '1.3' ), array_column( $nexus['lines'], 'line' ) ); // 3.1 is an old upstream line
        $this->assertSame( 'composer create-project se7enxweb/exponential-platform-nexus:~1.3.0.15 my-project', $nexus['lines'][0]['command'] );
        $this->assertSame( '~0.0.0.8', $nexus['lines'][0]['dxp'] );
        $this->assertSame( '^5.0.15', $nexus['lines'][0]['bridge'] );
        $this->assertSame( '', $dxp['lines'][0]['bridge'] );

        $old = $doc['packages']['se7enxweb/old-thing'];
        $this->assertSame( 'se7enxweb/new-thing', $old['abandoned'] );
        $this->assertSame( 'libraries', $old['family'] );
    }

    public function testAbandonedHiddenAndView(): void
    {
        $http = new expPackageStatsFixtureHttp( 'releases' );
        $c = new expPackageStatsReleaseCatalog( $http, array( 'abandoned' => 'hide' ) + $this->settings() );
        $doc = $c->build( self::NOW );
        $this->assertArrayNotHasKey( 'se7enxweb/old-thing', $doc['packages'] );
        $view = $c->view( $doc );
        // configured families first, in their order; others (exp_find by its Composer type) after them
        $this->assertSame( array( 'dxp', 'nexus', 'extensions' ), array_column( $view['families'], 'id' ) );
    }

    public function testChangesFeedRereadsOnlyChangedPackagesAndKeepsLastKnownGood(): void
    {
        $http = new expPackageStatsFixtureHttp( 'releases' );
        $c = new expPackageStatsReleaseCatalog( $http, $this->settings() );
        $first = $c->build( self::NOW );
        $http->asked = array();
        $http->fail = array( 'p2/se7enxweb/exponential-platform-nexus' );
        $second = $c->build( self::NOW + 900, $first );
        $this->assertFalse( $second['full'] );
        $this->assertSame( 17977100000000, $second['changes_since'] );
        // only the feed and the one changed package were asked; the failed one kept its entry
        $this->assertSame( array( 'https://packagist.org/metadata/changes.json?since=17977000000000',
                                  'https://repo.packagist.org/p2/se7enxweb/exponential-platform-nexus.json' ), $http->asked );
        $this->assertCount( 1, $second['errors'] );
        $this->assertSame( '1.3.0.15', $second['packages']['se7enxweb/exponential-platform-nexus']['lines'][0]['version'] );
        $this->assertSame( self::NOW + 900, $second['packages']['se7enxweb/exponential-platform-nexus']['stale_since'] );
        $this->assertSame( $first['packages']['se7enxweb/exponential-platform-dxp'], $second['packages']['se7enxweb/exponential-platform-dxp'] );
    }

    public function testGitHubTitleOncePerTagAndLatestLookup(): void
    {
        $http = new expPackageStatsFixtureHttp( 'releases' );
        $store = new expPackageStatsMemoryStore();
        $doc = expPackageStatsReleaseRefresher::run( $store, $http, $this->settings(), self::NOW );
        $l = expPackageStatsReleaseCatalog::latest( $doc, 'se7enxweb/exponential-platform-nexus' );
        $this->assertSame( 'Nexus 1.3 on Exponential Platform DXP 0.0.0.8', $l['github']['title'] );
        $this->assertSame( 'Nexus 1.3 on Exponential Platform DXP 0.0.0.8, 7x Synergy 7.4.', $l['github']['excerpt'] );
        $this->assertSame( 'v4.6.33.1', expPackageStatsReleaseCatalog::latest( $doc, 'se7enxweb/exponential-platform-dxp', '4.6' )['version'] );
        $this->assertNull( expPackageStatsReleaseCatalog::latest( $doc, 'se7enxweb/unknown' ) );
        // a tag without a GitHub release (404) links to the tag's tree instead of a missing release page
        $this->assertSame( 'https://github.com/se7enxweb/exponential-platform-dxp/tree/v4.6.33.1',
                           expPackageStatsReleaseCatalog::latest( $doc, 'se7enxweb/exponential-platform-dxp', '4.6' )['release_url'] );

        // a second run asks GitHub for nothing it has seen (tags never change)
        $http->asked = array();
        $again = expPackageStatsReleaseRefresher::run( $store, $http, $this->settings(), self::NOW + 900 );
        $this->assertSame( 0, $again['github_asked'] );
        $this->assertSame( 'https://github.com/se7enxweb/exponential-platform-dxp/tree/v4.6.33.1',
                           expPackageStatsReleaseCatalog::latest( $again, 'se7enxweb/exponential-platform-dxp', '4.6' )['release_url'] );
        $this->assertSame( 'Nexus 1.3 on Exponential Platform DXP 0.0.0.8', expPackageStatsReleaseCatalog::latest( $again, 'se7enxweb/exponential-platform-nexus' )['github']['title'] );
        $this->assertNotEmpty( $store->loadView( 'releases' )['families'] );
    }

    public function testHiddenAndNotesUntilANewerRelease(): void
    {
        $http = new expPackageStatsFixtureHttp( 'releases' );
        $settings = array(
            // hidden while v4.6.33.1 is the newest 4.6: it is, so the line is hidden (and no older 4.6 stands in)
            'hidden_lines' => array( 'se7enxweb/exponential-platform-dxp 4.6@v4.6.33.1',
                                     // hidden while 2.5.32.0 or older is the newest: 2.5.32.1 is newer, so it shows
                                     'se7enxweb/exponential-platform-dxp 2.5@2.5.32.0' ),
            'line_notes' => array( 'se7enxweb/exponential-platform-dxp 2.5@v2.5.32.1' => 'Installs on PHP 7.4',
                                   'se7enxweb/exponential-platform-dxp 0.0@0.0.0.7' => 'old note' ),
        ) + $this->settings();
        $doc = ( new expPackageStatsReleaseCatalog( $http, $settings ) )->build( self::NOW );
        $dxp = $doc['packages']['se7enxweb/exponential-platform-dxp'];
        $this->assertSame( array( '6.0', '2.5', '0.0' ), array_column( $dxp['lines'], 'line' ) );
        $this->assertSame( 'Installs on PHP 7.4', $dxp['lines'][1]['note'] );
        $this->assertSame( '', $dxp['lines'][2]['note'] ); // 0.0.0.8 is newer than the note's limit
        $this->assertTrue( expPackageStatsReleaseCatalog::lookup( array( 'a 1.0' ), 'a 1.0', '1.0.0.9' ) );
        $this->assertNull( expPackageStatsReleaseCatalog::lookup( array( 'a 1.0@1.0.0.8' ), 'a 1.0', '1.0.0.9' ) );
    }

    public function testPhpRangeForPeople(): void
    {
        $this->assertSame( '7.4 to 8.7', expPackageStatsReleaseCatalog::phpRange( '^7.4 || ^8.0 || ^8.1 || ^8.2 || ^8.3 || ^8.4 || ^8.5 || ^8.6 || ^8.7' ) );
        $this->assertSame( '8.4 to 8.7', expPackageStatsReleaseCatalog::phpRange( '^8.4.1 || ^8.5 || ^8.6 || ^8.7' ) );
        $this->assertSame( '8.4 or later', expPackageStatsReleaseCatalog::phpRange( '>=8.4' ) );
        $this->assertSame( '7.4 or later', expPackageStatsReleaseCatalog::phpRange( '^7.4 || ^8.0' ) );
        $this->assertSame( '8.0 or later', expPackageStatsReleaseCatalog::phpRange( '^8.0' ) );
        $this->assertSame( '^5.5.9|>=7.0.8', expPackageStatsReleaseCatalog::phpRange( '^5.5.9|>=7.0.8' ) );
    }

    public function testPackageOrderInsideAFamily(): void
    {
        $http = new expPackageStatsFixtureHttp( 'releases' );
        $c = new expPackageStatsReleaseCatalog( $http, array( 'family_rules' => array( array( 'se7enxweb/*', 'all' ) ),
                                                              'package_order' => array( 'se7enxweb/old-thing', 'se7enxweb/exponential-platform-nexus' ),
                                                              'hidden_packages' => array( 'se7enxweb/exp_find' ) ) + $this->settings() );
        $view = $c->view( $c->build( self::NOW ) );
        $all = array_values( array_filter( $view['families'], function ( $f ) { return $f['id'] === 'all'; } ) )[0];
        // by name the DXP metapackage would come first; the order puts old-thing first (Nexus has its own family)
        $this->assertSame( array( 'se7enxweb/old-thing', 'se7enxweb/exponential-platform-dxp' ), array_column( $all['packages'], 'name' ) );
    }

    public function testDateStyleUpstreamTagsAreNotTheLatest(): void
    {
        $http = new expPackageStatsFixtureHttp( 'releases' );
        $settings = array( 'constraints' => array( 'se7enxweb/exp_find' => '^' ) ) + $this->settings();
        $doc = ( new expPackageStatsReleaseCatalog( $http, $settings ) )->build( self::NOW );
        $find = $doc['packages']['se7enxweb/exp_find'];
        // v2017.12.0.1 is Packagist's highest version and recent enough, but the package has a semver line
        $this->assertSame( array( '3.0' ), array_column( $find['lines'], 'line' ) );
        $this->assertSame( 'v3.0.21', $find['lines'][0]['version'] );
        $this->assertTrue( $find['lines'][0]['newest_line'] );
        $this->assertSame( 'composer require se7enxweb/exp_find:^3.0.21', $find['lines'][0]['command'] );
        $kept = ( new expPackageStatsReleaseCatalog( $http, array( 'date_lines' => 'keep' ) + $settings ) )->build( self::NOW );
        $this->assertSame( array( '2017.12', '3.0' ), array_column( $kept['packages']['se7enxweb/exp_find']['lines'], 'line' ) );
    }

    public function testLineOf(): void
    {
        $this->assertSame( '2.5', expPackageStatsReleaseCatalog::lineOf( 'v2.5.32.1' ) );
        $this->assertSame( '0.0', expPackageStatsReleaseCatalog::lineOf( '0.0.0.8' ) );
        $this->assertNull( expPackageStatsReleaseCatalog::lineOf( '6.0.x-dev' ) );
        $this->assertNull( expPackageStatsReleaseCatalog::lineOf( '2.0.0-p2' ) );
    }
}
