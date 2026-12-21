#!/usr/bin/env php
<?php
/**
 * Builds the release catalog (the newest release of every line of every package of the vendor) and stores it for
 * the download cards and the exp_latest custom tag. Run it from a timer, as the site's user, from the installation
 * root:
 *
 *   php extension/exppackagestats/bin/php/releases.php [--dry-run] [--json]
 *   php extension/exppackagestats/bin/php/releases.php --check
 *
 * --dry-run  fetch and build, print the result, store nothing
 * --check    fetch nothing: exit 1 when the catalog has not been built cleanly for [ReleaseSettings] FailingHours
 * A run exits 0 when it finished cleanly, 1 when a request failed (the packages that failed keep their stored entry).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

require_once 'autoload.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => 'exppackagestats: build and store the release catalog',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[dry-run][check][json]', '', array(
    'dry-run' => 'Fetch and build, store nothing',
    'check' => 'Fetch nothing; exit 1 when the catalog has been failing for FailingHours',
    'json' => 'Print the catalog as JSON',
) );
$script->initialize();

$settings = expPackageStatsReleaseRefresher::settings();
$store = expPackageStatsStore::instance();
$now = time();

if ( $options['check'] )
{
    $t = $store->stamp()[expPackageStatsReleaseRefresher::SOURCE] ?? array();
    $last = (int) ( $t['fetched_at'] ?? 0 );
    $failing = $last === 0 || ( $now - $last ) > max( 1, $settings['failing_hours'] ) * 3600;
    $cli->output( ( $failing ? 'FAIL' : 'PASS' ) . ': release catalog last built ' . ( $last ? date( 'c', $last ) : 'never' ) );
    $script->shutdown( $failing ? 1 : 0 );
}
if ( !$settings['enabled'] || $settings['vendor'] === '' )
{
    $cli->output( 'SKIP: [ReleaseSettings] Enabled is not enabled, or [packagistSettings] Vendor is empty' );
    $script->shutdown( 0 );
}

$ini = eZINI::instance( 'exppackagestats.ini' );
$http = new expPackageStatsHttp( (string) $ini->variable( 'GeneralSettings', 'UserAgent' ),
                                 (int) $ini->variable( 'GeneralSettings', 'Timeout' ),
                                 (int) $ini->variable( 'GeneralSettings', 'RequestDelayMs' ) );
$doc = expPackageStatsReleaseRefresher::run( $store, $http, $settings, $now, (bool) $options['dry-run'],
                                              expPackageStatsReleaseRefresher::token( $settings ) );

if ( $options['json'] )
{
    $cli->output( json_encode( $doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
}
$lines = 0;
foreach ( $doc['packages'] as $p )
{
    $lines += count( $p['lines'] );
}
$cli->output( sprintf( '%s: %d packages, %d lines, %d GitHub requests, %d errors%s', $doc['errors'] ? 'FAIL' : 'PASS',
    count( $doc['packages'] ), $lines, $doc['github_asked'], count( $doc['errors'] ), $options['dry-run'] ? ' (dry run, nothing stored)' : '' ) );
foreach ( array_slice( $doc['errors'], 0, 20 ) as $e )
{
    $cli->output( '  ' . $e );
}
$script->shutdown( $doc['errors'] ? 1 : 0 );
