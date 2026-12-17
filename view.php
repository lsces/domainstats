<?php
/**
 * One day's or one month's figures for every domain, with its events and the 5xx detail for a day.
 *
 * @package domainstats
 */
namespace Bitweaver\Domainstats;

use Bitweaver\KernelTools;

require_once '../kernel/includes/setup_inc.php';
require_once __DIR__.'/includes/DomainStatsReport.php';

global $gBitSystem, $gBitSmarty, $gBitDb;

$gBitSystem->verifyPackage( 'domainstats' );
$gBitSystem->verifyPermission( 'p_domainstats_view' );

$contentId = (int)( $_REQUEST['content_id'] ?? 0 );
$record = $contentId ? $gBitDb->getRow(
	"SELECT `content_id`, `title`, `content_type_guid` FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_id` = ? AND `content_type_guid` IN ('domainstatsday','domainstatsmonth')",
	[ $contentId ]
) : null;
if( !$record ) {
	$gBitSystem->fatalError( KernelTools::tra( 'That day or month is not recorded.' ), 'error.tpl', '404 Not Found' );
}

$isDay = $record['content_type_guid'] === 'domainstatsday';
$gBitSmarty->assign( 'isDay', $isDay );
$gBitSmarty->assign( 'title', $record['title'] );
$gBitSmarty->assign( 'rows', DomainStatsReport::periodRows( $contentId, $isDay ? 'SITEDAY' : 'SITEMONTH' ) );
$gBitSmarty->assign( 'events', $isDay ? DomainStatsReport::dayEvents( $contentId ) : [] );
$prev = DomainStatsReport::neighbour( $record['content_type_guid'], $record['title'], false );
$next = DomainStatsReport::neighbour( $record['content_type_guid'], $record['title'], true );
$gBitSmarty->assign( 'prevUrl', $prev ? DOMAINSTATS_PKG_URL.'view.php?content_id='.$prev : null );
$gBitSmarty->assign( 'nextUrl', $next ? DOMAINSTATS_PKG_URL.'view.php?content_id='.$next : null );

$gBitSystem->display( 'bitpackage:domainstats/view.tpl', ( $isDay ? KernelTools::tra( 'Day' ) : KernelTools::tra( 'Month' ) ).' '.$record['title'] );
