<?php
/**
 * One calendar day of web traffic: the anchor content_id the day's SITEDAY rows (one per domain) and EVENT rows attach to.
 * Titled with the ISO date; findOrCreate( '2026-12-16' ) is the importer's entry point.
 *
 * @package domainstats
 */
namespace Bitweaver\Domainstats;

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

	protected static function eventTime( string $pTitle ): int {
		[ $y, $m, $d ] = array_map( 'intval', explode( '-', $pTitle ) );
		return gmmktime( 12, 0, 0, $m, $d, $y );
	}
}
