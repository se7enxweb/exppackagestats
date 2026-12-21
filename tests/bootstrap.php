<?php
/**
 * PHPUnit bootstrap for the exppackagestats tests.
 *
 * The unit tests load only the extension's plain PHP classes: no database, no siteaccess, no network. The fetchers
 * get expPackageStatsFixtureHttp, which answers from the recorded npm and Packagist answers in tests/fixtures.
 * The render test (tests/render) boots the kernel of the installation the extension sits in (extension/<name>
 * two levels below its root, or EXP_ROOT) and is skipped elsewhere.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

date_default_timezone_set( 'UTC' );

$checkout = dirname( __DIR__ );
foreach ( array( 'series', 'http', 'npmfetcher', 'packagistfetcher', 'view', 'store', 'refresher', 'functioncollection', 'wizard', 'releasecatalog', 'githubreleases', 'releaserefresher' ) as $name )
{
    require_once $checkout . "/classes/exppackagestats$name.php";
}
require_once __DIR__ . '/expPackageStatsFixtureHttp.php';
