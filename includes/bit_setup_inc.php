<?php
global $gBitSystem;

$pRegisterHash = [
	'package_name' => 'domainstats',
	'package_path' => dirname( dirname( __FILE__ ) ).'/',
	'homeable'     => false,
];
// fix to quieten down VS Code which can't see the dynamic creation of these ...
define( 'DOMAINSTATS_PKG_NAME', $pRegisterHash['package_name'] );
define( 'DOMAINSTATS_PKG_URL', BIT_ROOT_URL . basename( $pRegisterHash['package_path'] ) . '/' );
define( 'DOMAINSTATS_PKG_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/' );
define( 'DOMAINSTATS_PKG_INCLUDE_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/includes/');
define( 'DOMAINSTATS_PKG_CLASS_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/includes/classes/');
define( 'DOMAINSTATS_PKG_ADMIN_PATH', BIT_ROOT_PATH . basename( $pRegisterHash['package_path'] ) . '/admin/');

$gBitSystem->registerPackage( $pRegisterHash );

if( $gBitSystem->isPackageActive( 'domainstats' ) ) {
	$menuHash = [
		'package_name'  => DOMAINSTATS_PKG_NAME,
		'index_url'     => DOMAINSTATS_PKG_URL.'index.php',
		'menu_template' => 'bitpackage:domainstats/menu_domainstats.tpl',
	];
	$gBitSystem->registerAppMenu( $menuHash );
}
