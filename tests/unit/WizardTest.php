<?php
/**
 * The setup wizard reports: validation of every field, what a report adds to its run, the classes, the counts
 * (one run counts once, whichever of server and browser reported it) and the view.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

use PHPUnit\Framework\TestCase;

class WizardTest extends TestCase
{
    private function post( array $over = array() ): array
    {
        return $over + array( 'r' => str_repeat( 'ab', 16 ), 'v' => '6.0.15', 'php' => '8.5', 'db' => 'mysqli', 'k' => 'new',
                              'via' => 'server', 'e' => 'done.Welcome,view.SystemCheck' );
    }

    public function testValidReport(): void
    {
        $r = expPackageStatsWizard::validate( $this->post() );
        $this->assertSame( str_repeat( 'ab', 16 ), $r['run'] );
        $this->assertSame( 1, $r['via'] );
        $this->assertSame( array( array( 'done', 'Welcome' ), array( 'view', 'SystemCheck' ) ), $r['events'] );
        $this->assertNotNull( expPackageStatsWizard::validate( $this->post( array( 'v' => '6.0.15alpha9', 'db' => '', 'php' => '', 'k' => '', 'via' => 'browser' ) ) ) );
    }

    public function testInvalidReports(): void
    {
        foreach ( self::invalidReports() as $name => $case )
        {
            $error = null;
            $this->assertNull( expPackageStatsWizard::validate( $this->post( $case[0] ), $error ), $name );
            $this->assertNotSame( '', (string) $error, $name );
        }
    }

    private static function invalidReports(): array
    {
        return array(
            'short run id' => array( array( 'r' => 'abc' ) ),
            'run id not hex' => array( array( 'r' => str_repeat( 'zz', 16 ) ) ),
            'version injection' => array( array( 'v' => "6.0.15<script>" ) ),
            'php full version' => array( array( 'php' => '8.5.1' ) ),
            'unknown database' => array( array( 'db' => 'excel' ) ),
            'unknown kind' => array( array( 'k' => 'upgrade' ) ),
            'unknown via' => array( array( 'via' => 'proxy' ) ),
            'unknown step' => array( array( 'e' => 'view.Hack' ) ),
            'unknown result' => array( array( 'e' => 'result.maybe' ) ),
            'no events' => array( array( 'e' => '' ) ),
            'too many events' => array( array( 'e' => implode( ',', array_fill( 0, 25, 'view.Welcome' ) ) ) ),
            'array instead of string' => array( array( 'r' => array( 'x' ) ) ),
            'too long' => array( array( 'v' => str_repeat( '6', 40 ) ) ),
        );
    }

    public function testChannelsAndEvents(): void
    {
        $r = expPackageStatsWizard::validate( $this->post() );
        $this->assertSame( 'wizard', $r['channel'], 'no ch: a setup wizard report' );
        $cli = expPackageStatsWizard::validate( $this->post( array( 'ch' => 'cli', 'e' => 'start' ) ) );
        $this->assertSame( 'cli', $cli['channel'] );
        $this->assertSame( array( array( 'start', '' ) ), $cli['events'] );
        $all = implode( ',', array_map( function ( $s ) { return 'auto.' . $s; }, array_keys( expPackageStatsWizard::STEPS ) ) ) . ',result.success';
        $end = expPackageStatsWizard::validate( $this->post( array( 'ch' => 'kickstart', 'e' => $all ) ) );
        $this->assertNotNull( $end, 'every step passed without a page, in one report' );
        $d = expPackageStatsWizard::delta( $end );
        $this->assertSame( 0, $d['viewed'], 'auto steps are never counted as shown' );
        $this->assertSame( ( 1 << 18 ) - 1, $d['auto'] );
        $this->assertSame( 'success', $d['outcome'] );
        $this->assertNull( expPackageStatsWizard::validate( $this->post( array( 'ch' => 'ftp' ) ) ) );
    }

    public function testInstallsCountOnceAndSplitByChannel(): void
    {
        $runs = array(
            array( 'day' => '2026-12-12', 'version' => '6.0.15', 'kind' => 'new', 'max_step' => 18, 'outcome' => 'success', 'via' => 3, 'channel' => 'wizard' ),
            array( 'day' => '2026-12-12', 'version' => '6.0.15', 'kind' => 'new', 'max_step' => 18, 'outcome' => 'success', 'via' => 1, 'channel' => 'cli' ),
            array( 'day' => '2026-12-12', 'version' => '6.0.15', 'kind' => 'reinstall', 'max_step' => 18, 'outcome' => 'success', 'via' => 3, 'channel' => 'kickstart' ),
            array( 'day' => '2026-12-12', 'version' => '6.0.15', 'kind' => '', 'max_step' => 2, 'outcome' => '', 'via' => 3, 'channel' => 'wizard' ),
        );
        $view = expPackageStatsWizard::build( expPackageStatsWizard::counts( $runs ), '2026-12-12', 1000 );
        $this->assertSame( 3, $view['totals']['installs'] );
        $this->assertSame( 4, $view['totals']['runs'] );
        $by = array_column( $view['channels'], null, 'channel' );
        $this->assertSame( array( 'wizard', 'kickstart', 'cli', 'installer', 'basic', 'xne', 'cjw' ), array_keys( $by ) );
        $this->assertSame( 1, $by['wizard']['installs'] );
        $this->assertSame( 2, $by['wizard']['runs'] );
        $this->assertSame( 1, $by['cli']['installs'] );
        $this->assertSame( 1, $by['kickstart']['reinstall'] );
        $this->assertSame( 0, $by['xne']['runs'] );
        $this->assertSame( 2, $view['wizard']['runs'] );
        $this->assertSame( 3, array_sum( array_column( $view['channels'], 'installs' ) ), 'the channels add up to the total' );
    }

    public function testInternalRunsHaveTheirOwnLine(): void
    {
        $this->assertSame( 1, expPackageStatsWizard::validate( $this->post( array( 'int' => '1' ) ) )['internal'] );
        $this->assertSame( 0, expPackageStatsWizard::validate( $this->post() )['internal'] );
        $this->assertNull( expPackageStatsWizard::validate( $this->post( array( 'int' => 'yes' ) ) ) );
        $runs = array(
            array( 'day' => '2026-12-12', 'version' => '6.0.15', 'kind' => 'new', 'max_step' => 18, 'outcome' => 'success', 'via' => 1, 'channel' => 'cli', 'internal' => 1 ),
            array( 'day' => '2026-12-12', 'version' => '6.0.15', 'kind' => 'new', 'max_step' => 18, 'outcome' => 'success', 'via' => 3, 'channel' => 'wizard', 'internal' => 0 ),
        );
        $view = expPackageStatsWizard::build( expPackageStatsWizard::counts( $runs ), '2026-12-12', 1000 );
        $this->assertSame( 1, $view['totals']['installs'], 'internal installs are not public installs' );
        $this->assertSame( 1, $view['internal']['installs'] );
        $this->assertSame( 0, array_column( $view['channels'], null, 'channel' )['cli']['installs'] );
        $this->assertSame( 1, array_sum( $view['series_installs']['d'] ) );
    }

    public function testUpgradesAreNeverInstalls(): void
    {
        $up = expPackageStatsWizard::validate( $this->post( array( 't' => 'upgrade', 'from' => '6.0.14', 'v' => '6.0.15', 'ch' => 'xne', 'e' => 'start,result.success' ) ) );
        $this->assertSame( 'upgrade', $up['type'] );
        $this->assertSame( '6.0.14', $up['from'] );
        $this->assertNull( expPackageStatsWizard::validate( $this->post( array( 't' => 'upgrade', 'from' => 'x', 'e' => 'start' ) ) ), 'from is required' );
        $this->assertNull( expPackageStatsWizard::validate( $this->post( array( 't' => 'upgrade', 'from' => '6.0.14', 'e' => 'view.Welcome' ) ) ), 'no wizard steps in an upgrade' );
        $u = expPackageStatsWizard::upgrades( array(
            array( 'day' => '2026-12-12', 'from_version' => '6.0.14', 'to_version' => '6.0.15', 'channel' => 'xne', 'internal' => 0, 'outcome' => 'success' ),
            array( 'day' => '2026-12-13', 'from_version' => '6.0.14', 'to_version' => '6.0.15', 'channel' => 'xne', 'internal' => 0, 'outcome' => 'failure' ),
            array( 'day' => '2026-12-13', 'from_version' => '6.0.14', 'to_version' => '6.0.15', 'channel' => 'xne', 'internal' => 0, 'outcome' => '' ),
            array( 'day' => '2026-12-13', 'from_version' => '6.0.14', 'to_version' => '6.0.15', 'channel' => 'cli', 'internal' => 1, 'outcome' => 'success' ),
        ), array( array( 'month' => '2023-01', 'from_version' => '6.0.1', 'to_version' => '6.0.2', 'channel' => 'cli', 'internal' => 0, 'ok' => 4, 'failed' => 1 ) ) );
        $this->assertSame( 5, $u['total_ok'] );
        $this->assertSame( 2, $u['total_failed'] );
        $this->assertSame( 1, $u['internal_ok'] );
        $this->assertSame( '2026-12', $u['rows'][0]['month'] );
        $this->assertSame( 1, $u['rows'][0]['ok'] );
    }

    public function testDeltaAndClassify(): void
    {
        $d = expPackageStatsWizard::delta( expPackageStatsWizard::validate( $this->post( array( 'e' => 'done.SystemCheck,view.Final' ) ) ) );
        $this->assertSame( 18, $d['max_step'] );
        $this->assertSame( 'success', $d['outcome'], 'the last page means installed' );
        $this->assertSame( 2, $d['done'] );
        $this->assertSame( 'new', expPackageStatsWizard::classify( array( 'outcome' => 'success', 'kind' => 'new', 'max_step' => 18 ) ) );
        $this->assertSame( 'reinstall', expPackageStatsWizard::classify( array( 'outcome' => 'success', 'kind' => 'reinstall', 'max_step' => 18 ) ) );
        $this->assertSame( 'failed', expPackageStatsWizard::classify( array( 'outcome' => 'failure', 'max_step' => 17 ) ) );
        $this->assertSame( 'check', expPackageStatsWizard::classify( array( 'outcome' => '', 'max_step' => 2 ) ) );
        $this->assertSame( 'incomplete', expPackageStatsWizard::classify( array( 'outcome' => '', 'max_step' => 6 ) ) );
    }

    public function testCountsAndView(): void
    {
        $runs = array(
            array( 'day' => '2026-12-10', 'version' => '6.0.15', 'kind' => 'new', 'max_step' => 18, 'outcome' => 'success', 'via' => 3 ),
            array( 'day' => '2026-12-10', 'version' => '6.0.15', 'kind' => 'reinstall', 'max_step' => 18, 'outcome' => 'success', 'via' => 1 ),
            array( 'day' => '2026-12-11', 'version' => '6.0.15', 'kind' => '', 'max_step' => 2, 'outcome' => '', 'via' => 3 ),
            array( 'day' => '2026-12-12', 'version' => '6.0.16', 'kind' => '', 'max_step' => 7, 'outcome' => '', 'via' => 2 ),
        );
        $daily = array( array( 'day' => '2026-08-01', 'version' => '6.0.14', 'class' => 'new', 'runs' => 5, 'both_' => 4 ) );
        $view = expPackageStatsWizard::build( expPackageStatsWizard::counts( $runs, $daily ), '2026-12-12', 1000, 999 );
        $this->assertTrue( $view['available'] );
        $this->assertSame( 9, $view['totals']['runs'] );
        $this->assertSame( 7, $view['totals']['installs'] );
        $this->assertSame( 1, $view['totals']['reinstall'] );
        $this->assertSame( 1, $view['totals']['check'] );
        $this->assertSame( 6, $view['totals']['confirmed_both'] );
        $this->assertSame( 4, $view['month']['runs'] );
        $this->assertSame( array( '6.0.16', '6.0.15', '6.0.14' ), array_column( $view['versions'], 'version' ) );
        $this->assertSame( '2026-08-01', $view['series']['start'] );
        $this->assertSame( 9, array_sum( $view['series']['d'] ) );
        $this->assertSame( 7, array_sum( $view['series_installs']['d'] ) );
        $this->assertSame( '2026-12-12', expPackageStatsSeries::endDay( $view['series'] ) );
        $json = expPackageStatsWizard::forJson( $view );
        $this->assertSame( 'setup-wizard', $json['source'] );
    }

    public function testEmptyView(): void
    {
        $view = expPackageStatsWizard::build( array(), '2026-12-12', 0 );
        $this->assertFalse( $view['available'] );
        $this->assertSame( 0, $view['totals']['runs'] );
        $this->assertSame( array(), $view['versions'] );
    }
}
