<?php
/**
 * exppackagestats/wizard: receives the reports of the Exponential setup wizard (kernel/setup, [SetupSettings]
 * Telemetry), public at https://exponential.earth/download/statistics/setup-wizard (URL wildcard).
 *
 * POST, application/x-www-form-urlencoded (see expPackageStatsWizard for the fields). Answers:
 *   204 stored   400 invalid   403 reports switched off ([WizardSettings] Enabled)   405 not a POST
 *   413 too large   429 over a limit   503 not set up (tables missing) or the database failed
 * Nothing about the sender is read or stored: not the address, not the host name, not the user agent.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

// no ob_end_clean() here: under Velocity the engine's own output buffer must stay; cleanExit() sends what was echoed
$answer = function ( int $status, string $error = '' ) {
    http_response_code( $status );
    header( 'Cache-Control: no-store' );
    header( 'X-Content-Type-Options: nosniff' );
    header( 'Access-Control-Allow-Origin: *' );
    header( 'Access-Control-Allow-Methods: POST, OPTIONS' );
    header( 'Access-Control-Max-Age: 86400' );
    if ( $status !== 204 )
    {
        header( 'Content-Type: application/json; charset=utf-8' );
        echo json_encode( array( 'error' => $error ) ), "\n";
    }
    eZExecution::cleanExit();
};

$method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
// Retired when the reports have one call-in address ([WizardSettings] ViewSiteData set): 410 with the address, so
// nothing is counted in two stores
if ( expPackageStatsFunctionCollection::externalView() !== null )
{
    header( 'Link: <https://install.exponential.earth/api/v1/telemetry>; rel="alternate"' );
    $answer( 410, 'gone: report to https://install.exponential.earth/api/v1/telemetry (schema https://install.exponential.earth/schema/telemetry.schema.json)' );
}
if ( $method === 'OPTIONS' )
{
    $answer( 204 );
}
if ( $method !== 'POST' )
{
    header( 'Allow: POST, OPTIONS' );
    $answer( 405, 'POST a report; the figures are at /download/statistics/setup-wizard.json' );
}

$settings = expPackageStatsWizardStore::settings();
if ( $settings['Enabled'] !== 'enabled' )
{
    $answer( 403, 'reports are switched off' );
}
if ( (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > (int) $settings['MaxBodyBytes'] )
{
    $answer( 413, 'at most ' . (int) $settings['MaxBodyBytes'] . ' bytes' );
}

$error = null;
$report = expPackageStatsWizard::validate( is_array( $_POST ) ? $_POST : array(), $error );
if ( $report === null )
{
    $answer( 400, (string) $error );
}

$status = 204;
$reason = '';
try
{
    $store = new expPackageStatsWizardStore( null, $settings );
    $now = time();
    $limit = $store->ready() ? $store->limited( $report, $now ) : 'setup';
    if ( $limit === 'setup' )
    {
        $status = 503;
        $reason = 'not set up';
    }
    else if ( $limit !== '' )
    {
        $status = 429;
        $reason = 'too many ' . ( $limit === 'run' ? 'reports for this run' : $limit ) . ', try again later';
    }
    else
    {
        $store->record( $report, $now );
        $store->rebuildIfDue( $now );
    }
}
catch ( Throwable $e )
{
    eZDebug::writeError( 'setup wizard report not stored: ' . $e->getMessage(), 'exppackagestats/wizard' );
    $status = 503;
    $reason = 'not stored';
}
if ( $status === 429 )
{
    header( 'Retry-After: 60' );
}
$answer( $status, $reason );
