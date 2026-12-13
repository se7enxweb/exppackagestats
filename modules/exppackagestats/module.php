<?php
/**
 * The exppackagestats module: the public, read-only JSON of the download statistics.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

$Module = array( 'name' => 'Package download statistics', 'variable_params' => true );

$ViewList = array();
// exppackagestats/json/npm, exppackagestats/json/packagist (also npm.json, packagist.json); public through
// site.ini [RoleSettings] PolicyOmitList[]=exppackagestats/json
$ViewList['json'] = array(
    'script' => 'json.php',
    'params' => array( 'Source' ),
    'functions' => array( 'read' ),
);

$FunctionList = array();
$FunctionList['read'] = array();
