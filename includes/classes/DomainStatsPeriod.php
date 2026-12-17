<?php
/**
 * The anchor content record a domain's figures hang off: one per day (DomainStatsDay) or per month (DomainStatsMonth).
 * A pure liberty_content record, content_id only, titled with the ISO date or month; the per-domain figures are liberty_xref
 * rows keyed by domain. Same shape as health's HealthDay.
 *
 * @package domainstats
 */
namespace Bitweaver\Domainstats;

use Bitweaver\Liberty\LibertyContent;

#[\AllowDynamicProperties]
abstract class DomainStatsPeriod extends LibertyContent {

	/** content_type_guid of the concrete class */
	abstract protected static function typeGuid(): string;

	/** pattern the title must match, e.g. '/^\d{4}-\d{2}-\d{2}$/' */
	abstract protected static function titlePattern(): string;

	/** midday UTC of the period, stored as event_time so Calendar can list it */
	abstract protected static function eventTime( string $pTitle ): int;

	/**
	 * @param int|null $pDummy      Unused - LibertyBase::getNewObject() calls `new $class(null, $contentId)`.
	 * @param int|null $pContentId  liberty_content.content_id to load.
	 */
	public function __construct( $pDummy = null, $pContentId = null ) {
		parent::__construct();
		$this->mContentTypeGuid = static::typeGuid();
		$this->mContentId = (int)( $pContentId ?? $pDummy );
		$this->mViewContentPerm    = 'p_domainstats_view';
		$this->mCreateContentPerm  = 'p_domainstats_create';
		$this->mUpdateContentPerm  = 'p_domainstats_update';
		$this->mAdminContentPerm   = 'p_domainstats_admin';
		$this->mExpungeContentPerm = 'p_domainstats_expunge';
	}

	public static function lookup( $pLookupHash ) {
		$ret = null;
		$lookupContentId = null;
		if( !empty( $pLookupHash['content_id'] ) && is_numeric( $pLookupHash['content_id'] ) ) {
			$lookupContentId = (int)$pLookupHash['content_id'];
		}
		if( static::verifyId( $lookupContentId ) ) {
			$ret = static::getLibertyObject( $lookupContentId, static::typeGuid() );
		}
		return $ret;
	}

	/**
	 * @param  string $pTitle  the ISO date or month
	 * @return int|null        content_id if one exists for that title
	 */
	public static function lookupByTitle( string $pTitle ): ?int {
		global $gBitDb;
		$contentId = $gBitDb->getOne(
			"SELECT `content_id` FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_type_guid` = ? AND `title` = ?",
			[ static::typeGuid(), $pTitle ]
		);
		return $contentId ? (int)$contentId : null;
	}

	/**
	 * Find the record for a date or month, creating it if it is not there yet - the importer's entry point.
	 *
	 * @param  string $pTitle  the ISO date ('2026-12-16') or month ('2026-12')
	 * @return static|null     loaded object, null if the title is not valid or could not be stored
	 */
	public static function findOrCreate( string $pTitle ): ?self {
		if( !preg_match( static::titlePattern(), $pTitle ) ) {
			return null;
		}
		$contentId = self::lookupByTitle( $pTitle );
		$obj = new static( null, $contentId );
		if( !$contentId ) {
			$store = [ 'title' => $pTitle, 'event_time' => static::eventTime( $pTitle ) ];
			if( !$obj->store( $store ) ) {
				return null;
			}
		}
		$obj->load();
		return $obj;
	}

	public function load() {
		if( $this->verifyId( $this->mContentId ) ) {
			$selectSql = $joinSql = $whereSql = '';
			$bindVars = [];
			$whereSql = " WHERE lc.`content_id` = ? AND lc.`content_type_guid` = '".static::typeGuid()."'";
			$bindVars[] = $this->mContentId;
			$this->getServicesSql( 'content_load_sql_function', $selectSql, $joinSql, $whereSql, $bindVars, $this );
			$sql = "SELECT lc.* $selectSql
					FROM `".BIT_DB_PREFIX."liberty_content` lc $joinSql
					$whereSql";
			if( $this->mInfo = $this->mDb->getRow( $sql, $bindVars ) ) {
				$this->mContentId       = $this->mInfo['content_id'];
				$this->mContentTypeGuid = $this->mInfo['content_type_guid'];
				LibertyContent::load();
			}
		}
		return count( $this->mInfo ?? [] );
	}

	public function verifyData( array &$pParamHash ): bool {
		if( empty( $pParamHash['title'] ) || !preg_match( static::titlePattern(), $pParamHash['title'] ) ) {
			$this->mErrors['title'] = 'A valid title is required.';
		}
		return count( $this->mErrors ) == 0;
	}

	public function store( array &$pParamHash ): bool {
		if( $this->verifyData( $pParamHash ) ) {
			$this->StartTrans();
			if( LibertyContent::store( $pParamHash ) ) {
				$this->mContentId          = $pParamHash['content_id'];
				$this->mInfo['content_id'] = $this->mContentId;
				$this->CompleteTrans();
			} else {
				$this->mDb->RollbackTrans();
			}
		}
		return count( $this->mErrors ) == 0;
	}

	public function isValid() {
		if( !@$this->verifyId( $this->mContentId ) ) {
			return false;
		}
		return (bool)$this->mDb->getOne(
			"SELECT 1 FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_id` = ? AND `content_type_guid` = ?",
			[ $this->mContentId, static::typeGuid() ]
		);
	}

	public static function getDisplayUrlFromHash( &$pParamHash ) {
		$ret = null;
		if( static::verifyId( $pParamHash['content_id'] ?? null ) ) {
			$ret = DOMAINSTATS_PKG_URL.'view.php?content_id='.$pParamHash['content_id'];
		}
		return $ret;
	}

	public function getDisplayUrl(): string {
		return (string)static::getDisplayUrlFromHash( $this->mInfo );
	}

	public function getEditUrl( $pContentId = null, $pMixed = null ) {
		$contentId = static::verifyId( $pContentId ) ? $pContentId : $this->mContentId;
		return DOMAINSTATS_PKG_URL.'view.php?content_id='.(int)$contentId;
	}
}
