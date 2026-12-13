#!/usr/bin/env php
<?php
/**
 * Fetches the npm and Packagist statistics and stores them (ezsite_data), for the templates and the JSON.
 * Run it from a timer, as the site's user, from the installation root:
 *
 *   php extension/exppackagestats/bin/php/refresh.php [--source=npm|packagist] [--dry-run] [--json]
 *   php extension/exppackagestats/bin/php/refresh.php --check [--json]
 *
 * A full run (no --source, no --dry-run) also compacts and rebuilds the setup wizard figures (bin/php/wizard.php).
 *
 * --dry-run  fetch and build, print the result, store nothing
 * --check    fetch nothing: exit 1 when a source has not finished a run cleanly for [AlertSettings] FailingHours
 *            (or has never run), else 0
 * A run exits 0 when every source finished cleanly, 1 when one had errors (what it got is stored anyway and the
 * previous figures stay for what failed).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

require_once 'autoload.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => 'exppackagestats: fetch and store the npm and Packagist download statistics',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[source:][dry-run][check][json]', '', array(
    'source' => 'Only this source (npm or packagist)',
    'dry-run' => 'Fetch and build, store nothing',
    'check' => 'Fetch nothing; exit 1 when a source has been failing for FailingHours',
    'json' => 'Print the result as JSON',
) );
$script->initialize();

$settings = expPackageStatsRefresher::settings();
$sources = $options['source'] ? array( (string) $options['source'] ) : $settings['sources'];
foreach ( $sources as $source )
{
    if ( !in_array( $source, expPackageStatsRefresher::SOURCES, true ) )
    {
        $cli->error( "FAIL: unknown source $source (npm, packagist)" );
        $script->shutdown( 2 );
    }
}
$now = time();

if ( $options['check'] )
{
    $hours = max( 1, (int) ( $settings['alert']['FailingHours'] ?? 24 ) );
    $stamp = expPackageStatsStore::instance()->stamp();
    $report = array();
    $bad = 0;
    foreach ( $sources as $source )
    {
        $t = $stamp[$source] ?? array();
        $last = (int) ( $t['fetched_at'] ?? 0 );
        $failing = $last === 0 || ( $now - $last ) > $hours * 3600;
        $bad += $failing ? 1 : 0;
        $report[$source] = array( 'ok' => !$failing, 'updated' => $last ? gmdate( 'c', $last ) : null,
                                  'failing_since' => !empty( $t['failing_since'] ) ? gmdate( 'c', (int) $t['failing_since'] ) : null );
        if ( !$options['json'] )
        {
            $cli->output( sprintf( '%s %s: last clean run %s', $failing ? 'FAIL' : 'PASS', $source, $last ? gmdate( 'Y-m-d H:i', $last ) . ' UTC' : 'never' ) );
        }
    }
    if ( $options['json'] )
    {
        $cli->output( json_encode( array( 'ok' => $bad === 0, 'failing_hours' => $hours, 'sources' => $report ), JSON_UNESCAPED_SLASHES ) );
    }
    $script->shutdown( $bad ? 1 : 0 );
}

$general = $settings['general'];
$http = new expPackageStatsHttp( (string) ( $general['UserAgent'] ?? 'exppackagestats' ), (int) ( $general['Timeout'] ?? 20 ), (int) ( $general['RequestDelayMs'] ?? 50 ) );
$store = $options['dry-run'] ? new expPackageStatsMemoryStore() : expPackageStatsStore::instance();
if ( $options['dry-run'] )
{
    // start from the stored documents, so a dry run reads only what a real run would
    foreach ( $sources as $source )
    {
        $doc = expPackageStatsStore::instance()->load( $source );
        if ( $doc )
        {
            $store->rows[expPackageStatsStore::PREFIX . $source] = json_encode( $doc );
        }
    }
}
$result = ( new expPackageStatsRefresher( $store, $http, $settings ) )->run( $sources, $now );

$ok = true;
foreach ( $result as $source => $r )
{
    $ok = $ok && $r['ok'];
    if ( !$options['json'] )
    {
        $cli->output( sprintf( '%s %s: %d packages, %s all time, last day %s, %d requests, %.1f s%s', $r['ok'] ? 'PASS' : 'FAIL', $source,
                               $r['packages'], number_format( $r['total'] ), $r['end'] ?: 'n/a', $r['requests'], $r['seconds'],
                               $options['dry-run'] ? ' (dry run, nothing stored)' : '' ) );
        foreach ( $r['errors'] as $error )
        {
            $cli->output( "  error: $error" );
        }
    }
}
// the setup wizard's runs: compact the old ones and rebuild the view (nothing is fetched for them)
if ( !$options['dry-run'] && !$options['source'] && expPackageStatsFunctionCollection::externalView() === null )
{
    try
    {
        $wizard = new expPackageStatsWizardStore();
        if ( !$wizard->ready() )
        {
            $wizard->createTables( dirname( __DIR__, 2 ) );
        }
        if ( $wizard->ready() )
        {
            $compacted = $wizard->compact( $now );
            $view = $wizard->rebuild( $now );
            if ( !$options['json'] )
            {
                $cli->output( sprintf( 'PASS setup-wizard: %d runs, %d installations, %d runs compacted', $view['totals']['runs'], $view['totals']['installs'], $compacted ) );
            }
        }
    }
    catch ( Throwable $e )
    {
        if ( !$options['json'] )
        {
            $cli->output( 'FAIL setup-wizard: ' . $e->getMessage() );
        }
    }
}
if ( $options['json'] )
{
    $cli->output( json_encode( array( 'ok' => $ok, 'dry_run' => (bool) $options['dry-run'], 'sources' => $result ), JSON_UNESCAPED_SLASHES ) );
}
$script->shutdown( $ok ? 0 : 1 );
