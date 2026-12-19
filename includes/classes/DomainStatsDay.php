<?php
/**
 * One calendar day of web traffic: the anchor content_id the day's SITEDAY rows (one per domain) and EVENT rows attach to.
 * Titled with the ISO date; findOrCreate( '2026-12-16' ) is the importer's entry point.
 *
 * @package domainstats
 */
namespace Bitweaver\Domainstats;

use Bitweaver\KernelTools;

require_once __DIR__.'/DomainStatsPeriod.php';

defined( 'DOMAINSTATSDAY_CONTENT_TYPE_GUID' ) || define( 'DOMAINSTATSDAY_CONTENT_TYPE_GUID', 'domainstatsday' );

#[\AllowDynamicProperties]
class DomainStatsDay extends DomainStatsPeriod {

	public function __construct( $pDummy = null, $pContentId = null ) {
		parent::__construct( $pDummy, $pContentId );
		$this->registerContentType(
			DOMAINSTATSDAY_CONTENT_TYPE_GUID, [
				'content_type_guid' => DOMAINSTATSDAY_CONTENT_TYPE_GUID,
				'content_name' => 'Day',
				'content_name_plural' => 'Days',
				'handler_class' => 'DomainStatsDay',
				'handler_package' => 'domainstats',
				'handler_file' => 'DomainStatsDay.php',
				'maintainer_url' => 'https://www.bitweaver.org',
		], );
	}

	protected static function typeGuid(): string {
		return DOMAINSTATSDAY_CONTENT_TYPE_GUID;
	}

	protected static function titlePattern(): string {
		return '/^\d{4}-\d{2}-\d{2}$/';
	}

	/**
	 * The calendar's tile for one day (the generic hook LibertyContent::getContentList() calls): traffic against the typical
	 * earlier day, the 5xx total and where most of it was, new 5xx paths, and the day's events, coloured green, amber or red
	 * (thresholds are constants on DomainStatsReport). Links to the day's own page.
	 *
	 * @param  array $pHash  the calendar row: content_id, title, display_url
	 */
	public static function getDayCellHtml( array $pHash ): string {
		require_once __DIR__.'/../DomainStatsReport.php';
		$contentId = (int)$pHash['content_id'];
		$today     = DomainStatsReport::dayFigures( $contentId );
		if( !$today ) {
			// no traffic loaded for the day: its events alone, so the calendar shows the text rather than its plain item icon
			$events = DomainStatsReport::dayEvents( $contentId );
			if( !$events ) {
				return '';
			}
			$lines = array_map( fn( $e ) => '<em class="caldomainstatsevent">'.htmlspecialchars( $e['kind'].( $e['text'] !== '' ? ': '.$e['text'] : '' ) ).'</em>', $events );
			return '<div class="caldomainstatsday"><a href="'.htmlspecialchars( $pHash['display_url'] ?? '#' ).'">'.implode( '<br/>', $lines ).'</a></div>';
		}
		// a day that holds only events (no traffic loaded) is no use as a baseline
		$history = array_values( array_filter( array_map( [ DomainStatsReport::class, 'dayFigures' ],
			DomainStatsReport::earlierDays( (string)( $pHash['title'] ?? '' ), DomainStatsReport::TILE_HISTORY_DAYS ) ) ) );
		$tile = DomainStatsReport::dayTile( $today, $history, DomainStatsReport::dayEvents( $contentId ) );

		$label = [ 'ok' => 'label-success', 'warn' => 'label-warning', 'bad' => 'label-danger' ][ $tile['level'] ];
		$lines = [];
		$req = number_format( $tile['requests'] );
		if( $tile['change'] !== null ) {
			$req .= sprintf( ' (%+d%%)', (int)round( ( $tile['change'] - 1 ) * 100 ) );
		}
		$lines[] = htmlspecialchars( $req.' req' );
		$lines[] = $tile['hits_5xx'] > 0
			? htmlspecialchars( '5xx: '.number_format( $tile['hits_5xx'] ).( $tile['top_domain'] !== '' ? ' ('.$tile['top_domain'].')' : '' ) )
			: htmlspecialchars( KernelTools::tra( 'No 5xx' ) );
		if( $tile['new_paths'] > 0 ) {
			$lines[] = htmlspecialchars( sprintf( KernelTools::tra( '%d new 5xx path(s)' ), $tile['new_paths'] ) );
		}
		foreach( $tile['events'] as $event ) {
			$lines[] = '<em class="caldomainstatsevent">'.htmlspecialchars( $event['kind'].( $event['text'] !== '' ? ': '.$event['text'] : '' ) ).'</em>';
		}
		$url = htmlspecialchars( $pHash['display_url'] ?? '#' );
		return '<div class="caldomainstatsday"><a href="'.$url.'"><span class="label '.$label.'">'.htmlspecialchars( $tile['level'] === 'ok' ? 'OK' : ( $tile['level'] === 'warn' ? '!' : '!!' ) ).'</span> '
			.implode( '<br/>', $lines ).'</a></div>';
	}

	protected static function eventTime( string $pTitle ): int {
		[ $y, $m, $d ] = array_map( 'intval', explode( '-', $pTitle ) );
		return gmmktime( 12, 0, 0, $m, $d, $y );
	}
}
