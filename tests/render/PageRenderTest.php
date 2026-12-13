<?php

use PHPUnit\Framework\TestCase;

/**
 * Renders the templates through the kernel's template engine with a view built from the recorded answers: tiles,
 * chart frame, rows, install commands, the JSON address and the combined block; no inline CSS, no ?v= query.
 * Needs the installation the extension sits in (extension/exppackagestats, or EXP_ROOT=<installation root>) with
 * the extension active; skipped elsewhere. No database query and no network.
 */
class PageRenderTest extends TestCase
{
    private static $tpl = null;

    public static function setUpBeforeClass(): void
    {
        $root = getenv( 'EXP_ROOT' ) ?: dirname( __DIR__, 4 );
        if ( !is_file( $root . '/autoload.php' ) || !is_dir( $root . '/kernel' ) )
        {
            return;
        }
        chdir( $root );
        require_once $root . '/autoload.php';
        $script = eZScript::instance( array( 'use-session' => false, 'use-modules' => true, 'use-extensions' => true,
                                             'site-access' => getenv( 'EXP_SITEACCESS' ) ?: false ) );
        $script->startup();
        $script->initialize();
        if ( !in_array( 'exppackagestats', eZExtension::activeExtensions(), true ) )
        {
            return;
        }
        self::$tpl = eZTemplate::factory();
    }

    public static function tearDownAfterClass(): void
    {
        if ( class_exists( 'eZExecution', false ) )
        {
            eZExecution::cleanup();
            eZExecution::setCleanExit();
        }
    }

    private function views(): array
    {
        if ( self::$tpl === null )
        {
            $this->markTestSkipped( 'needs an installation with exppackagestats active (EXP_ROOT)' );
        }
        $npm = ( new expPackageStatsNpmFetcher( new expPackageStatsFixtureHttp( 'npm' ), array( 'Maintainer' => 'se7enxweb' ) ) )
            ->refresh( expPackageStatsNpmFetcher::emptyDocument(), 1797163200 );
        $pk = ( new expPackageStatsPackagistFetcher( new expPackageStatsFixtureHttp( 'packagist' ), array( 'Vendor' => 'se7enxweb', 'ExcludePackages' => array( 'se7enxweb/ezpublish' ) ) ) )
            ->refresh( expPackageStatsPackagistFetcher::emptyDocument(), 1797163200 );
        return array( 'npm' => expPackageStatsView::build( $npm ), 'packagist' => expPackageStatsView::build( $pk ) );
    }

    private function render( string $template, array $vars ): string
    {
        foreach ( $vars as $name => $value )
        {
            self::$tpl->setVariable( $name, $value );
        }
        $html = self::$tpl->fetch( 'design:exppackagestats/' . $template );
        foreach ( array_keys( $vars ) as $name )
        {
            self::$tpl->unsetVariable( $name );
        }
        return (string) $html;
    }

    public function testSectionRendersTilesChartAndRows(): void
    {
        $views = $this->views();
        $view = expPackageStatsFunctionCollection::decorate( expPackageStatsView::forTemplate( $views['npm'] ), ',' );
        $html = $this->render( 'section.tpl', array( 'view' => $view, 'json_url' => '/download/statistics/npm.json', 'limit' => 2, 'tz_label' => 'PT', 'schedule' => 'every 6 hours' ) );

        $this->assertStringContainsString( 'data-pks="npm"', $html );
        $this->assertStringContainsString( 'data-pks-json="/download/statistics/npm.json"', $html );
        $this->assertSame( 4, preg_match_all( '/<li class="pks-tile( pks-tile-total)?">/', $html ) );
        $this->assertStringContainsString( '>2,719</p>', $html ); // all time: 1,419 + 940 + 360
        $this->assertSame( 2, substr_count( $html, '<tr class="pks-row' ) );
        $this->assertStringContainsString( '<code id="pks-npm-i-1">npm i @exponentialcms/client</code>', $html );
        $this->assertStringContainsString( 'data-pks-copy="#pks-npm-i-1"', $html );
        $this->assertStringContainsString( 'Top mover 1', $html );
        $this->assertStringContainsString( '863.4 kB unpacked', $html );
        $this->assertStringContainsString( 'Show all 3 packages', $html );
        $this->assertStringContainsString( 'every 6 hours', $html );
        $this->assertStringContainsString( '<polyline points="', $html );
        $this->assertDoesNotMatchRegularExpression( '/\sstyle\s*=|<style/i', $html );
        $this->assertStringNotContainsString( '?v=', $html );
    }

    public function testCombinedShowsBothSourcesWithShares(): void
    {
        $views = $this->views();
        $combined = expPackageStatsFunctionCollection::decorate( expPackageStatsView::combined( array( $views['packagist'], $views['npm'] ) ), ',' );
        $combined['available'] = true;
        $html = $this->render( 'combined.tpl', array( 'combined' => $combined, 'links' => array( 'packagist' => '#packagist', 'npm' => '#npm' ) ) );
        $total = $views['packagist']['totals']['total'] + $views['npm']['totals']['total'];
        $this->assertStringContainsString( number_format( $total ), $html );
        $this->assertStringContainsString( '<a href="#npm">npm</a>', $html );
        $this->assertStringContainsString( 'pks-src-packagist pks-g-', $html );
        $this->assertDoesNotMatchRegularExpression( '/\sstyle\s*=|<style/i', $html );
    }

    public function testNotFetchedYet(): void
    {
        $this->views();
        $html = $this->render( 'section.tpl', array( 'view' => array( 'source' => 'npm', 'available' => false ), 'json_url' => '/x.json' ) );
        $this->assertStringContainsString( 'have not been fetched yet', $html );
    }
}
