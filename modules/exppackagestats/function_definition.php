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
