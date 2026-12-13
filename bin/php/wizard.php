#!/usr/bin/env php
<?php
/**
 * The setup wizard reports (expPackageStatsWizardStore), from the installation root as the site's user:
 *
 *   php extension/exppackagestats/bin/php/wizard.php --create-tables   create the two tables when missing (idempotent)
 *   php extension/exppackagestats/bin/php/wizard.php --rebuild         compact old runs and rebuild the view now
 *   php extension/exppackagestats/bin/php/wizard.php --add-url-wildcard=download/statistics/setup-wizard
 *                                                                      a URL wildcard (direct) to the receiver, idempotent
 *   php extension/exppackagestats/bin/php/wizard.php [--json]          print the figures
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

require_once 'autoload.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => 'exppackagestats: the setup wizard reports',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[create-tables][rebuild][json][add-url-wildcard:]', '', array(
    'add-url-wildcard' => 'Add a URL wildcard (direct) from this path to exppackagestats/wizard',
    'create-tables' => 'Create the tables when missing',
    'rebuild' => 'Compact old runs and rebuild the view',
    'json' => 'Print the view as JSON',
) );
$script->initialize();

$store = new expPackageStatsWizardStore();
$now = time();
if ( $options['create-tables'] )
{
    $store->createTables( dirname( __DIR__, 2 ) );
    $cli->output( $store->ready() ? 'PASS tables ' . expPackageStatsWizardStore::RUN_TABLE . ' and ' . expPackageStatsWizardStore::DAILY_TABLE . ' (' . $store->engine() . ')'
                                  : 'FAIL tables not found after creating them' );
}
if ( $options['add-url-wildcard'] )
{
    $source = trim( (string) $options['add-url-wildcard'], '/' );
    $existing = eZPersistentObject::fetchObjectList( eZURLWildcard::definition(), null, array( 'source_url' => $source ), null, null, true );
    if ( $existing )
    {
        $cli->output( 'PASS wildcard exists: ' . $source . ' -> ' . $existing[0]->attribute( 'destination_url' ) );
    }
    else
    {
        ( new eZURLWildcard( array( 'source_url' => $source, 'destination_url' => 'exppackagestats/wizard', 'type' => eZURLWildcard::TYPE_DIRECT ) ) )->store();
        eZURLWildcard::expireCache();
        $cli->output( "PASS wildcard $source -> exppackagestats/wizard (direct), wildcard cache expired" );
    }
}
if ( !$store->ready() )
{
    $cli->error( 'FAIL: the tables are missing: run with --create-tables' );
    $script->shutdown( 1 );
}
if ( $options['rebuild'] )
{
    $n = $store->compact( $now );
    $store->rebuild( $now );
    $cli->output( "PASS rebuilt ($n runs compacted)" );
}
$view = $store->loadView() ?: $store->rebuild( $now );
if ( $options['json'] )
{
    $cli->output( json_encode( expPackageStatsWizard::forJson( $view ), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) );
}
else
{
    $t = $view['totals'];
    $cli->output( sprintf( 'runs %d: new %d, reinstall %d, check only %d, failed %d, incomplete %d; confirmed by server and browser %d; versions %d; built %s',
                           $t['runs'], $t['new'], $t['reinstall'], $t['check'], $t['failed'], $t['incomplete'], $t['confirmed_both'],
                           $view['version_count'], gmdate( 'Y-m-d H:i:s', (int) $view['built_at'] ) . ' UTC' ) );
}
$script->shutdown( 0 );
