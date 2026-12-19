<?php
/**
 * Read-only queries behind the Domain Statistics pages: the month-by-domain table, the recent 5xx list, and one day's or
 * month's rows. Only live rows (end_date IS NULL) are read; archived ones are the history of a figure that changed.
 *
 * @package domainstats
 */
namespace Bitweaver\Domainstats;

class DomainStatsReport {

	/** loaded days before a day that its calendar tile compares traffic and 5xx paths against */
	public const TILE_HISTORY_DAYS = 14;
	/** fewest earlier days needed before the tile says anything about traffic */
	public const TILE_MIN_HISTORY = 3;
	/** total 5xx errors in a day: at or above AMBER the tile is amber, at or above RED it is red */
	public const TILE_5XX_AMBER = 5;
	public const TILE_5XX_RED   = 50;
	/** day's requests against the typical earlier day: outside LOW..HIGH is amber, at or above RED_HIGH is red */
	public const TILE_TRAFFIC_LOW      = 0.5;
	public const TILE_TRAFFIC_HIGH     = 1.5;
	public const TILE_TRAFFIC_RED_HIGH = 2.0;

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

	/** @return list<array{content_id:int,date:string,kind:string,text:string}> the latest EVENT rows on any day, newest day first */
	public static function recentEvents( int $pLimit ): array {
		global $gBitDb;
		$X = BIT_DB_PREFIX;
		$rows = $gBitDb->getAll(
			"SELECT lc.`content_id`, lc.`title`, x.`xkey`, x.`xkey_ext` FROM `{$X}liberty_xref` x
				INNER JOIN `{$X}liberty_content` lc ON lc.`content_id` = x.`content_id`
			WHERE x.`item` = 'EVENT' AND x.`end_date` IS NULL AND lc.`content_type_guid` = 'domainstatsday'
			ORDER BY lc.`title` DESC, x.`xref_id`"
		) ?: [];
		return array_map( fn( $r ) => [ 'content_id' => (int)$r['content_id'], 'date' => (string)$r['title'], 'kind' => (string)$r['xkey'], 'text' => (string)$r['xkey_ext'] ],
			array_slice( $rows, 0, $pLimit ) );
	}

	/** content_id of the day record titled $pDate (an ISO date), null if that day is not loaded */
	public static function dayByDate( string $pDate ): ?int {
		global $gBitDb;
		$id = $gBitDb->getOne( "SELECT `content_id` FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_type_guid` = 'domainstatsday' AND `title` = ?", [ $pDate ] );
		return $id ? (int)$id : null;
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

	/**
	 * The figures the calendar tile needs for one day: per domain requests, 5xx count and the 5xx paths, from the live SITEDAY rows.
	 * Read once per request for each day (a month of tiles shares its earlier days).
	 *
	 * @return array<string, array{requests:int,hits_5xx:int,paths:list<string>}>  keyed by domain
	 */
	public static function dayFigures( int $pContentId ): array {
		static $cache = [];
		if( !isset( $cache[$pContentId] ) ) {
			$out = [];
			foreach( self::periodRows( $pContentId, 'SITEDAY' ) as $r ) {
				$out[ (string)$r['domain'] ] = [
					'requests' => (int)( $r['requests'] ?? 0 ),
					'hits_5xx' => (int)( $r['hits_5xx'] ?? 0 ),
					'paths'    => array_map( fn( $p ) => (string)$p[0], $r['paths_5xx'] ?? [] ),
				];
			}
			$cache[$pContentId] = $out;
		}
		return $cache[$pContentId];
	}

	/** content_ids of up to $pLimit loaded days before $pTitle, newest first */
	public static function earlierDays( string $pTitle, int $pLimit ): array {
		global $gBitDb;
		$rows = $gBitDb->getAll(
			"SELECT `content_id` FROM `".BIT_DB_PREFIX."liberty_content` WHERE `content_type_guid` = 'domainstatsday' AND `title` < ? ORDER BY `title` DESC",
			[ $pTitle ]
		) ?: [];
		return array_map( fn( $r ) => (int)$r['content_id'], array_slice( $rows, 0, $pLimit ) );
	}

	/**
	 * What the calendar tile says about a day. Pure: the caller supplies today's figures, the earlier days' and the events.
	 *
	 * @param  array<string,array>       $pToday    dayFigures() of the day
	 * @param  list<array<string,array>> $pHistory  dayFigures() of earlier loaded days
	 * @param  list<array{kind:string,text:string}> $pEvents
	 * @return array{level:string,requests:int,change:?float,hits_5xx:int,top_domain:string,new_paths:int,events:list<array>}
	 *         level is 'ok', 'warn' or 'bad'; change is requests against the median earlier day (null with too little history)
	 */
	public static function dayTile( array $pToday, array $pHistory, array $pEvents ): array {
		$requests = array_sum( array_column( $pToday, 'requests' ) );
		$hits5xx  = array_sum( array_column( $pToday, 'hits_5xx' ) );

		$topDomain = '';
		$topCount  = 0;
		foreach( $pToday as $domain => $f ) {
			if( $f['hits_5xx'] > $topCount ) {
				$topCount  = $f['hits_5xx'];
				$topDomain = (string)$domain;
			}
		}

		// a 5xx path counts as new when that domain had it on none of the earlier loaded days (and there are enough of them to say)
		$seen = [];
		foreach( $pHistory as $day ) {
			foreach( $day as $domain => $f ) {
				foreach( $f['paths'] as $path ) {
					$seen[$domain][$path] = true;
				}
			}
		}
		$newPaths = 0;
		foreach( $pToday as $domain => $f ) {
			foreach( $f['paths'] as $path ) {
				// with too little history every path would look new
				if( count( $pHistory ) >= self::TILE_MIN_HISTORY && !isset( $seen[$domain][$path] ) ) {
					$newPaths++;
				}
			}
		}

		$change = null;
		if( count( $pHistory ) >= self::TILE_MIN_HISTORY ) {
			$totals = array_map( fn( $day ) => array_sum( array_column( $day, 'requests' ) ), $pHistory );
			sort( $totals );
			$n = count( $totals );
			$median = $n % 2 ? $totals[intdiv( $n, 2 )] : ( $totals[$n / 2 - 1] + $totals[$n / 2] ) / 2;
			if( $median > 0 ) {
				$change = $requests / $median;
			}
		}

		$level = 'ok';
		if( $hits5xx >= self::TILE_5XX_AMBER || $newPaths > 0
			|| ( $change !== null && ( $change >= self::TILE_TRAFFIC_HIGH || $change <= self::TILE_TRAFFIC_LOW ) ) ) {
			$level = 'warn';
		}
		if( $hits5xx >= self::TILE_5XX_RED || ( $change !== null && $change >= self::TILE_TRAFFIC_RED_HIGH ) ) {
			$level = 'bad';
		}

		return [ 'level' => $level, 'requests' => $requests, 'change' => $change, 'hits_5xx' => $hits5xx,
			'top_domain' => $topDomain, 'new_paths' => $newPaths, 'events' => $pEvents ];
	}
}
