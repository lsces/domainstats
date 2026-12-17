<?php
/**
 * One calendar month of web traffic: the anchor content_id the month's SITEMONTH rows (one per domain) attach to.
 * Titled 'YYYY-MM'; findOrCreate( '2026-12' ) is the importer's entry point.
 *
 * @package domainstats
 */
namespace Bitweaver\Domainstats;

require_once __DIR__.'/DomainStatsPeriod.php';

defined( 'DOMAINSTATSMONTH_CONTENT_TYPE_GUID' ) || define( 'DOMAINSTATSMONTH_CONTENT_TYPE_GUID', 'domainstatsmonth' );

#[\AllowDynamicProperties]
class DomainStatsMonth extends DomainStatsPeriod {

	public function __construct( $pDummy = null, $pContentId = null ) {
		parent::__construct( $pDummy, $pContentId );
		$this->registerContentType(
			DOMAINSTATSMONTH_CONTENT_TYPE_GUID, [
				'content_type_guid' => DOMAINSTATSMONTH_CONTENT_TYPE_GUID,
				'content_name' => 'Month',
				'content_name_plural' => 'Months',
				'handler_class' => 'DomainStatsMonth',
				'handler_package' => 'domainstats',
				'handler_file' => 'DomainStatsMonth.php',
				'maintainer_url' => 'https://www.bitweaver.org',
		], );
	}

	protected static function typeGuid(): string {
		return DOMAINSTATSMONTH_CONTENT_TYPE_GUID;
	}

	protected static function titlePattern(): string {
		return '/^\d{4}-\d{2}$/';
	}

	/** midday UTC on the 15th, so the month sits in the middle of its own calendar grid */
	protected static function eventTime( string $pTitle ): int {
		[ $y, $m ] = array_map( 'intval', explode( '-', $pTitle ) );
		return gmmktime( 12, 0, 0, $m, 15, $y );
	}
}
