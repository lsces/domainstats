<?php
/**
 * Read-only queries behind the Domain Statistics pages: the month-by-domain table, the recent 5xx list, and one day's or
 * month's rows. Only live rows (end_date IS NULL) are read; archived ones are the history of a figure that changed.
 *
 * @package domainstats
 */
namespace Bitweaver\Domainstats;

class DomainStatsReport {

	/** measures offered on the month table: key => [label, kind]; kind 'count' and 'bytes' can be shown per day, 'percent' cannot */
	public const MEASURES = [
		'requests'        => [ 'Requests', 'count' ],
		'unique_visitors' => [ 'Unique visitors', 'count' ],
		'bytes'           => [ 'Bytes sent', 'bytes' ],
		'crawler_share'   => [ 'Crawler and AI share of requests', 'percent' ],
		'hits_5xx'        => [ '5xx errors', 'count' ],
	];

	public static function formatBytes( float|int $pBytes ): string {
		$units = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
		$i = 0;
		$v = (float)$pBytes;
		while( $v >= 1024 && $i < count( $units ) - 1 ) {
			$v /= 1024;
			$i++;
		}
		return ( $i === 0 ? number_format( $v ) : number_format( $v, $v >= 100 ? 0 : 1 ) ).' '.$units[$i];
	}

	/** @return array{days:int,first:?string,last:?string,months:int,domains:int} */
	public static function summary(): array {
		global $gBitDb;
		$X = BIT_DB_PREFIX;
		$d = $gBitDb->getRow( "SELECT COUNT(*) AS `cnt`, MIN(`title`) AS `first`, MAX(`title`) AS `last` FROM `{$X}liberty_content` WHERE `content_type_guid` = 'domainstatsday'" );
		return [
			'days'    => (int)( $d['cnt'] ?? 0 ),
			'first'   => $d['first'] ?? null,
			'last'    => $d['last'] ?? null,
			'months'  => (int)$gBitDb->getOne( "SELECT COUNT(*) FROM `{$X}liberty_content` WHERE `content_type_guid` = 'domainstatsmonth'" ),
			'domains' => (int)$gBitDb->getOne( "SELECT COUNT(DISTINCT `xkey`) FROM `{$X}liberty_xref` WHERE `item` = 'SITEMONTH' AND `end_date` IS NULL" ),
		];
	}

	/**
	 * One measure for every domain and month.
	 *
	 * @param string $pMeasure a key of MEASURES
	 * @param bool   $pPerDay  divide a count or byte figure by the days the month covers (a partial month is not comparable otherwise)
	 * @return array{months:list<array{title:string,days:int,content_id:int}>,rows:array<string,array<string,string>>}
	 */
	public static function monthMatrix( string $pMeasure, bool $pPerDay ): array {
		global $gBitDb;
		$X = BIT_DB_PREFIX;
		$measure = isset( self::MEASURES[$pMeasure] ) ? $pMeasure : 'requests';
		$kind = self::MEASURES[$measure][1];
		$rows = $gBitDb->getAll(
			"SELECT lc.`content_id`, lc.`title`, x.`xkey`, x.`data` FROM `{$X}liberty_xref` x INNER JOIN `{$X}liberty_content` lc ON lc.`content_id` = x.`content_id`
			 WHERE x.`item` = 'SITEMONTH' AND x.`end_date` IS NULL ORDER BY lc.`title`, x.`xkey`"
		) ?: [];
		$months = $table = [];
		foreach( $rows as $r ) {
			$d = json_decode( (string)$r['data'], true ) ?: [];
			$days = max( 1, (int)( $d['days'] ?? 1 ) );
			$months[$r['title']] = [ 'days' => $days, 'content_id' => (int)$r['content_id'] ];
			if( $measure === 'crawler_share' ) {
				$total = (int)( $d['requests'] ?? 0 );
				$v = $total ? 100 * ( (int)( $d['crawler_hits'] ?? 0 ) + (int)( $d['ai_crawler_hits'] ?? 0 ) ) / $total : 0;
				$text = number_format( $v, 1 ).'%';
			} else {
				$v = (float)( $d[$measure] ?? 0 );
				if( $pPerDay && $kind !== 'percent' ) {
					$v /= $days;
				}
				$text = $kind === 'bytes' ? self::formatBytes( $v ) : number_format( $v );
			}
			$table[$r['xkey']][$r['title']] = $text;
		}
		ksort( $table );
		$monthList = [];
		foreach( $months as $title => $m ) {
			$monthList[] = [ 'title' => $title, 'days' => $m['days'], 'content_id' => $m['content_id'] ];
		}
		return [ 'months' => $monthList, 'rows' => $table ];
	}

	/**
	 * The most recent days with 5xx errors, newest first.
	 *
	 * @return list<array{content_id:int,date:string,domain:string,errors:int,path:string,client:string}>
	 */
	public static function recent5xx( int $pLimit = 40 ): array {
		global $gBitDb;
		$X = BIT_DB_PREFIX;
		$rows = $gBitDb->getAll(
			"SELECT lc.`content_id`, lc.`title`, x.`xkey`, x.`xkey_ext`, x.`data` FROM `{$X}liberty_xref` x INNER JOIN `{$X}liberty_content` lc ON lc.`content_id` = x.`content_id`
			 WHERE x.`item` = 'SITEDAY' AND x.`end_date` IS NULL AND x.`xkey_ext` <> '0' ORDER BY lc.`title` DESC, x.`xkey`"
		) ?: [];
		$out = [];
		foreach( array_slice( $rows, 0, $pLimit ) as $r ) {
			$d = json_decode( (string)$r['data'], true ) ?: [];
			$path = $d['paths_5xx'][0] ?? null;
			$client = $d['clients_5xx'][0] ?? null;
			$out[] = [
				'content_id' => (int)$r['content_id'],
				'date'       => $r['title'],
				'domain'     => $r['xkey'],
				'errors'     => (int)$r['xkey_ext'],
				'path'       => $path ? $path[0].( $path[1] > 1 ? ' x '.$path[1] : '' ) : '',
				'client'     => $client ? $client[0].( $client[1] > 1 ? ' x '.$client[1] : '' ) : '',
			];
		}
		return $out;
	}

	/**
	 * Every domain's figures for one day or month record, decoded, with sizes formatted.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function periodRows( int $pContentId, string $pItem ): array {
		global $gBitDb;
		$X = BIT_DB_PREFIX;
		$rows = $gBitDb->getAll(
			"SELECT `xkey`, `xkey_ext`, `data` FROM `{$X}liberty_xref` WHERE `content_id` = ? AND `item` = ? AND `end_date` IS NULL ORDER BY `xkey`",
			[ $pContentId, $pItem ]
		) ?: [];
		$out = [];
		foreach( $rows as $r ) {
			$d = json_decode( (string)$r['data'], true ) ?: [];
			$d['domain'] = $r['xkey'];
			$d['bytes_text'] = self::formatBytes( (int)( $d['bytes'] ?? 0 ) );
			$d['download_bytes_text'] = self::formatBytes( (int)( $d['download_bytes'] ?? 0 ) );
			$d['crawler_bytes_text'] = self::formatBytes( (int)( $d['crawler_bytes'] ?? 0 ) );
			$out[] = $d;
		}
		return $out;
	}

	/** @return list<array{kind:string,text:string}> the day's EVENT rows, oldest first */
	public static function dayEvents( int $pContentId ): array {
		global $gBitDb;
		$X = BIT_DB_PREFIX;
		$rows = $gBitDb->getAll(
			"SELECT `xkey`, `xkey_ext` FROM `{$X}liberty_xref` WHERE `content_id` = ? AND `item` = 'EVENT' AND `end_date` IS NULL ORDER BY `xref_id`",
			[ $pContentId ]
		) ?: [];
		return array_map( fn( $r ) => [ 'kind' => (string)$r['xkey'], 'text' => (string)$r['xkey_ext'] ], $rows );
	}

	/** content_id of the neighbouring day or month record, null if there is none */
	public static function neighbour( string $pTypeGuid, string $pTitle, bool $pNext ): ?int {
		global $gBitDb;
		$X = BIT_DB_PREFIX;
		$op = $pNext ? '>' : '<';
		$order = $pNext ? 'ASC' : 'DESC';
		$rows = $gBitDb->getAll(
			"SELECT `content_id` FROM `{$X}liberty_content` WHERE `content_type_guid` = ? AND `title` $op ? ORDER BY `title` $order",
			[ $pTypeGuid, $pTitle ]
		);
		return $rows ? (int)$rows[0]['content_id'] : null;
	}
}
