<?php
/**
 * Template fetch functions of the exppackagestats module, see classes/exppackagestatsfunctioncollection.php.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

$FunctionList = array();
$FunctionList['view'] = array(
    'name' => 'view',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expPackageStatsFunctionCollection', 'method' => 'fetchView' ),
    'parameter_type' => 'standard',
    'parameters' => array( array( 'name' => 'source', 'type' => 'string', 'required' => true ) ),
);
$FunctionList['combined'] = array(
    'name' => 'combined',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expPackageStatsFunctionCollection', 'method' => 'fetchCombined' ),
    'parameter_type' => 'standard',
    'parameters' => array( array( 'name' => 'sources', 'type' => 'array', 'required' => false, 'default' => array( 'packagist', 'npm' ) ) ),
);
$FunctionList['stamp'] = array(
    'name' => 'stamp',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expPackageStatsFunctionCollection', 'method' => 'fetchStamp' ),
    'parameter_type' => 'standard',
    'parameters' => array(),
);
$FunctionList['wizard'] = array(
    'name' => 'wizard',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expPackageStatsFunctionCollection', 'method' => 'fetchWizard' ),
    'parameter_type' => 'standard',
    // scope: '' or 'all' (default) counts our own automation in the figures too, 'public' leaves it out
    'parameters' => array( array( 'name' => 'scope', 'type' => 'string', 'required' => false, 'default' => '' ) ),
);
$FunctionList['wizard_stamp'] = array(
    'name' => 'wizard_stamp',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expPackageStatsFunctionCollection', 'method' => 'fetchWizardStamp' ),
    'parameter_type' => 'standard',
    'parameters' => array(),
);
// The release catalog (bin/php/releases.php): families with their packages and the newest release of each line
$FunctionList['releases'] = array(
    'name' => 'releases',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expPackageStatsFunctionCollection', 'method' => 'fetchReleases' ),
    'parameter_type' => 'standard',
    // families: only these family ids, in this order (empty: every family in [ReleaseSettings] FamilyOrder order)
    'parameters' => array( array( 'name' => 'families', 'type' => 'array', 'required' => false, 'default' => array() ) ),
);
// One release: the newest of a line of a package, or of its newest line; false when unknown
$FunctionList['latest'] = array(
    'name' => 'latest',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expPackageStatsFunctionCollection', 'method' => 'fetchLatest' ),
    'parameter_type' => 'standard',
    'parameters' => array( array( 'name' => 'package', 'type' => 'string', 'required' => true ),
                           array( 'name' => 'line', 'type' => 'string', 'required' => false, 'default' => '' ) ),
);
