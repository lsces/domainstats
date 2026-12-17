<?php
/**
 * Command-line importer: loads domain traffic figures into Domain Statistics.
 *
 *   php import_cli.php [--dry-run] <site-root> [file|-]
 *
 * <site-root> is the bitweaver site whose database receives the rows (the folder holding that site's config/ and kernel/).
 * Input is one JSON object per line, from the file or standard input:
 *
 *   {"kind":"day","period":"2026-12-16","domain":"example.org","xkey_ext":"3","data":{...}}
 *   {"kind":"month","period":"2026-12","domain":"example.org","xkey_ext":"107207","data":{...}}
 *
 * A day's rows go to its SITEDAY item, a month's to SITEMONTH. Each period's rows are reconciled through
 * LibertyContent::reconcileXrefItem(): a changed figure archives the old row and adds the new one (history kept), an
 * unchanged one is left alone, and a domain not in this input keeps its existing row. Safe to run again on the same input.
 *
 * --dry-run writes nothing: it bootstraps the site, checks the package is active and an administrator exists, reads the input,
 * and reports how many periods and rows it would add, change or leave alone (a change is judged by comparing the decoded figures).
 *
 * The package folder is web-served, so this refuses anything but the command line.
 *
 * @package domainstats
 */
if( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

$args = array_slice( $argv, 1 );
$dryRun = in_array( '--dry-run', $args, true );
$args = array_values( array_diff( $args, [ '--dry-run' ] ) );
if( empty( $args[0] ) || !is_dir( $args[0].'/kernel' ) ) {
	fwrite( STDERR, "usage: php import_cli.php [--dry-run] <site-root> [file|-]\n" );
	exit( 2 );
}
$siteRoot = rtrim( realpath( $args[0] ), '/' );
$inputPath = $args[1] ?? '-';

// the framework takes its root, and so which site's config and database it uses, from DOCUMENT_ROOT
$_SERVER['DOCUMENT_ROOT'] = $siteRoot;
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = basename( $siteRoot );
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/domainstats/import_cli.php';
chdir( $siteRoot );
require_once $siteRoot.'/kernel/includes/setup_inc.php';

global $gBitSystem, $gBitUser, $gBitDb;
use Bitweaver\Domainstats\DomainStatsDay;
use Bitweaver\Domainstats\DomainStatsMonth;

if( !$gBitSystem->isPackageActive( 'domainstats' ) ) {
	fwrite( STDERR, "Domain Statistics is not installed and active on $siteRoot.\n" );
	exit( 3 );
}
require_once DOMAINSTATS_PKG_CLASS_PATH.'DomainStatsDay.php';
require_once DOMAINSTATS_PKG_CLASS_PATH.'DomainStatsMonth.php';

// the rows are written as the first administrator, so the history records a real user
$adminId = $gBitDb->getOne( "SELECT MIN( `user_id` ) FROM `".BIT_DB_PREFIX."users_roles_map` WHERE `role_id` = 1" );
if( !$adminId ) {
	fwrite( STDERR, "No administrator found to write as.\n" );
	exit( 3 );
}
$gBitUser->mUserId = (int)$adminId;

$in = $inputPath === '-' ? STDIN : fopen( $inputPath, 'r' );
if( !$in ) {
	fwrite( STDERR, "Cannot read $inputPath.\n" );
	exit( 2 );
}
// kind => period => domain => row
$periods = [];
$bad = 0;
while( ( $line = fgets( $in ) ) !== false ) {
	$line = trim( $line );
	if( $line === '' ) {
		continue;
	}
	$row = json_decode( $line, true );
	if( !is_array( $row ) || !in_array( $row['kind'] ?? '', [ 'day', 'month' ], true ) || empty( $row['period'] ) || empty( $row['domain'] ) ) {
		$bad++;
		continue;
	}
	$periods[$row['kind']][$row['period']][$row['domain']] = $row;
}

$kinds = [
	'day'   => [ 'class' => DomainStatsDay::class,   'item' => 'SITEDAY' ],
	'month' => [ 'class' => DomainStatsMonth::class, 'item' => 'SITEMONTH' ],
];
$total = [ 'inserted' => 0, 'archived' => 0, 'unchanged' => 0, 'kept_local' => 0 ];
$failed = 0;
$newPeriods = 0;
foreach( $kinds as $kind => $def ) {
	if( empty( $periods[$kind] ) ) {
		continue;
	}
	ksort( $periods[$kind] );
	foreach( $periods[$kind] as $period => $domains ) {
		if( $dryRun ) {
			// compare with what is stored, writing nothing: a domain new to the period is an insert, a changed figure an
			// archive plus an insert, an equal one is left alone
			$contentId = $def['class']::lookupByTitle( $period );
			if( !$contentId ) {
				$newPeriods++;
			}
			$stored = [];
			foreach( $contentId ? $gBitDb->getAll(
				"SELECT `xkey`, `xkey_ext`, `data` FROM `".BIT_DB_PREFIX."liberty_xref` WHERE `content_id` = ? AND `item` = ? AND `end_date` IS NULL",
				[ $contentId, $def['item'] ] ) : [] as $old ) {
				$stored[$old['xkey']] = $old;
			}
			foreach( $domains as $domain => $row ) {
				if( !isset( $stored[$domain] ) ) {
					$total['inserted']++;
				} elseif( (string)$stored[$domain]['xkey_ext'] === (string)( $row['xkey_ext'] ?? '' )
					&& json_decode( (string)$stored[$domain]['data'], true ) == ( $row['data'] ?? null ) ) {
					$total['unchanged']++;
				} else {
					$total['archived']++;
					$total['inserted']++;
				}
			}
			$total['kept_local'] += count( array_diff_key( $stored, $domains ) );
			continue;
		}
		$obj = $def['class']::findOrCreate( $period );
		if( !$obj ) {
			fwrite( STDERR, "Could not make the $kind record for $period.\n" );
			$failed++;
			continue;
		}
		// reconcile archives any live row the wanted list leaves out, so a domain missing from this input is passed through unchanged
		$existing = $gBitDb->getAll(
			"SELECT `xkey`, `xkey_ext`, `data` FROM `".BIT_DB_PREFIX."liberty_xref` WHERE `content_id` = ? AND `item` = ? AND `end_date` IS NULL",
			[ (int)$obj->mContentId, $def['item'] ]
		);
		$wanted = [];
		foreach( $existing as $old ) {
			if( !isset( $domains[$old['xkey']] ) ) {
				$wanted[] = [ 'key' => $old['xkey'], 'xorder' => 0, 'xkey' => $old['xkey'], 'xkey_ext' => (string)$old['xkey_ext'],
					'data' => !empty( $old['data'] ) ? json_decode( $old['data'], true ) : null ];
			}
		}
		foreach( $domains as $domain => $row ) {
			$wanted[] = [ 'key' => (string)$domain, 'xorder' => 0, 'xkey' => (string)$domain, 'xkey_ext' => (string)( $row['xkey_ext'] ?? '' ), 'data' => $row['data'] ?? null ];
		}
		$counts = $obj->reconcileXrefItem( $def['item'], $wanted, 'xkey' );
		foreach( $total as $k => $v ) {
			$total[$k] += $counts[$k] ?? 0;
		}
		if( !empty( $obj->mErrors ) ) {
			fwrite( STDERR, "$kind $period: ".implode( '; ', $obj->mErrors )."\n" );
			$failed++;
		}
	}
}
if( $dryRun ) {
	printf( "domainstats DRY RUN (nothing written): %d periods, %d of them new; would insert %d, archive %d, leave %d unchanged, keep %d other domains' rows; bad lines %d\n",
		array_sum( array_map( 'count', $periods ) ), $newPeriods, $total['inserted'], $total['archived'], $total['unchanged'], $total['kept_local'], $bad );
	exit( 0 );
}
printf( "domainstats import: %d periods, inserted %d, archived %d, unchanged %d, kept local %d, bad lines %d, failed %d\n",
	array_sum( array_map( 'count', $periods ) ), $total['inserted'], $total['archived'], $total['unchanged'], $total['kept_local'], $bad, $failed );
exit( $failed ? 1 : 0 );
