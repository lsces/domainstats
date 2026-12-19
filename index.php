<?php
/**
 * Domain Statistics front page: what is loaded, the month-by-domain table for a chosen measure, and the most recent days with 5xx errors.
 *
 * @package domainstats
 */
namespace Bitweaver\Domainstats;

use Bitweaver\KernelTools;

require_once '../kernel/includes/setup_inc.php';
require_once __DIR__.'/includes/DomainStatsReport.php';

global $gBitSystem, $gBitSmarty;

$gBitSystem->verifyPackage( 'domainstats' );
$gBitSystem->verifyPermission( 'p_domainstats_view' );

$measure = isset( DomainStatsReport::MEASURES[$_REQUEST['measure'] ?? ''] ) ? $_REQUEST['measure'] : 'requests';
// per day is the default; the form's own hidden field tells "unticked" from "first visit"
$perDay = isset( $_REQUEST['submitted'] ) ? !empty( $_REQUEST['per_day'] ) : true;

$measureChoices = [];
foreach( DomainStatsReport::MEASURES as $key => $def ) {
	$measureChoices[$key] = KernelTools::tra( $def[0] );
}

// Go to day: an ISO date jumps to that day's page, an unloaded one says so on this page
$dateNotFound = '';
if( !empty( $_REQUEST['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $_REQUEST['date'] ) ) {
	$dayId = DomainStatsReport::dayByDate( $_REQUEST['date'] );
	if( $dayId ) {
		KernelTools::bit_redirect( DOMAINSTATS_PKG_URL.'view.php?content_id='.$dayId );
	}
	$dateNotFound = $_REQUEST['date'];
}

$gBitSmarty->assign( 'dateNotFound', $dateNotFound );
$gBitSmarty->assign( 'recentEvents', DomainStatsReport::recentEvents( 100 ) );
$gBitSmarty->assign( 'summary', DomainStatsReport::summary() );
$gBitSmarty->assign( 'measure', $measure );
$gBitSmarty->assign( 'measureChoices', $measureChoices );
$gBitSmarty->assign( 'perDay', $perDay );
$gBitSmarty->assign( 'perDayApplies', DomainStatsReport::MEASURES[$measure][1] !== 'percent' );
$gBitSmarty->assign( 'matrix', DomainStatsReport::monthMatrix( $measure, $perDay ) );
$gBitSmarty->assign( 'recent5xx', DomainStatsReport::recent5xx( 40 ) );

$gBitSystem->display( 'bitpackage:domainstats/index.tpl', KernelTools::tra( 'Domain Statistics' ) );
