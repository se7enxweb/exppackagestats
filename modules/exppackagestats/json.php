<?php
/**
 * exppackagestats/json/<source>: the stored statistics of one source as JSON (expPackageStatsView::forJson()).
 * Read-only and public; nothing is fetched from npm or Packagist here. Cached by browsers and proxies for
 * [JsonSettings] MaxAge seconds, with an ETag of the last run (a matching If-None-Match gets 304).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

$source = preg_replace( '/\.json$/', '', (string) ( $Params['Source'] ?? '' ) );
$wizard = $source === 'setup-wizard';
if ( $wizard )
{
    // the install runs: the one store's view when [WizardSettings] ViewSiteData names it, else this extension's own
    $view = expPackageStatsFunctionCollection::externalView();
    if ( $view === null )
    {
        $view = ( new expPackageStatsWizardStore() )->loadView();
    }
    if ( !$view )
    {
        $view = expPackageStatsWizard::build( array(), gmdate( 'Y-m-d' ), 0 );
    }
    $view['attempt_at'] = (int) $view['built_at'];
}
else
{
    $view = in_array( $source, expPackageStatsRefresher::SOURCES, true ) ? expPackageStatsStore::instance()->loadView( $source ) : null;
}

// no ob_end_clean() here: under Velocity the engine's own output buffer must stay; cleanExit() sends what was echoed
header( 'Content-Type: application/json; charset=utf-8' );
header( 'X-Content-Type-Options: nosniff' );
header( 'Access-Control-Allow-Origin: *' );

if ( !$view )
{
    http_response_code( 404 );
    header( 'Cache-Control: no-store' );
    echo json_encode( array( 'error' => 'not found', 'sources' => array_merge( expPackageStatsRefresher::SOURCES, array( 'setup-wizard' ) ) ) ), "\n";
    eZExecution::cleanExit();
}

$maxAge = $wizard ? min( 300, (int) eZINI::instance( 'exppackagestats.ini' )->variable( 'JsonSettings', 'MaxAge' ) )
                  : (int) eZINI::instance( 'exppackagestats.ini' )->variable( 'JsonSettings', 'MaxAge' );
$etag = '"pks-' . $source . '-' . (int) $view['attempt_at'] . '"';
header( 'Cache-Control: public, max-age=' . max( 0, $maxAge ) );
header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + max( 0, $maxAge ) ) . ' GMT' );
header_remove( 'Pragma' );
header( 'ETag: ' . $etag );
if ( !empty( $view['attempt_at'] ) )
{
    header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', (int) $view['attempt_at'] ) . ' GMT' );
}
if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && trim( $_SERVER['HTTP_IF_NONE_MATCH'] ) === $etag )
{
    http_response_code( 304 );
    eZExecution::cleanExit();
}
echo json_encode( $wizard ? expPackageStatsWizard::forJson( $view ) : expPackageStatsView::forJson( $view ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), "\n";
eZExecution::cleanExit();
