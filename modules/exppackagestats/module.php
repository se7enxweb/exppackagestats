<?php
/**
 * The exppackagestats module: the public, read-only JSON of the download statistics, and the receiver of the
 * setup wizard's reports.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

$Module = array( 'name' => 'Package download statistics', 'variable_params' => true );

$ViewList = array();
// exppackagestats/json/npm, exppackagestats/json/packagist, exppackagestats/json/setup-wizard (also <name>.json); public through
// site.ini [RoleSettings] PolicyOmitList[]=exppackagestats/json
$ViewList['json'] = array(
    'script' => 'json.php',
    'params' => array( 'Source' ),
    'functions' => array( 'read' ),
);

// exppackagestats/wizard: the setup wizard's reports (POST), public through PolicyOmitList[]=exppackagestats/wizard
$ViewList['wizard'] = array(
    'script' => 'wizard.php',
    'params' => array(),
    'functions' => array( 'read' ),
);

$FunctionList = array();
$FunctionList['read'] = array();
