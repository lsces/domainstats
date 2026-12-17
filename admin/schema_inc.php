<?php

// A day (DomainStatsDay) and a month (DomainStatsMonth) are pure liberty_content records, content_id only, the same
// shape as health's HealthDay: the title is the ISO date ('2026-12-16') or month ('2026-12') and event_time is set so
// Calendar can list them. Every figure is a liberty_xref row hung off a day or month, keyed by the domain it is for
// (xkey), never a schema column, so domains come and go without a schema change. See MANUAL.md for the item roster.

global $gBitInstaller;

// This file is included on every installer page view, and the installer's cached $gBitSystem brings $mPackages
// (including each package's seed list) back from the object cache each time. Without a reset,
// registerSchemaDefault() appends another copy of every seed statement per page view, and the install run then
// executes them two or three times over and fails on the first unique key. Starting the list afresh makes
// including this file any number of times harmless.
unset( $gBitInstaller->mPackages[DOMAINSTATS_PKG_NAME]['defaults'] );

$gBitInstaller->registerPackageInfo( DOMAINSTATS_PKG_NAME, [
	'description' => 'Domain Statistics keeps a day-by-day and month-by-month history of web server traffic and 5xx errors for every domain served, loaded from the nginx logs.',
	'license'     => '<a href="http://www.gnu.org/licenses/licenses.html#LGPL">LGPL</a>',
] );

$gBitInstaller->registerPreferences( DOMAINSTATS_PKG_NAME, [
	[ DOMAINSTATS_PKG_NAME, 'domainstats_menu_text', 'Domain Statistics' ],
] );

// ### Default User Permissions - the traffic history is for administrators only
$gBitInstaller->registerUserPermissions( DOMAINSTATS_PKG_NAME, [
	[ 'p_domainstats_view',    'Can view domain statistics',      'admin', DOMAINSTATS_PKG_NAME ],
	[ 'p_domainstats_create',  'Can load domain statistics',      'admin', DOMAINSTATS_PKG_NAME ],
	[ 'p_domainstats_update',  'Can update domain statistics',    'admin', DOMAINSTATS_PKG_NAME ],
	[ 'p_domainstats_expunge', 'Can delete domain statistics',    'admin', DOMAINSTATS_PKG_NAME ],
	[ 'p_domainstats_admin',   'Can administer domain statistics', 'admin', DOMAINSTATS_PKG_NAME ],
] );

// ### Register content types
$gBitInstaller->registerContentObjects( DOMAINSTATS_PKG_NAME, [
	'DomainStatsDay'   => DOMAINSTATS_PKG_CLASS_PATH.'DomainStatsDay.php',
	'DomainStatsMonth' => DOMAINSTATS_PKG_CLASS_PATH.'DomainStatsMonth.php',
] );

$gBitInstaller->registerRequirements( DOMAINSTATS_PKG_NAME, [
	'kernel'  => [ 'min' => '5.0.0' ],
	'liberty' => [ 'min' => '5.0.2' ],
	'users'   => [ 'min' => '5.0.0' ],
] );

// ### Xref seed data
// liberty_xref_group: x_group, content_type_guid, title, sort_order, role_id, type_href
// liberty_xref_item:  item, content_type_guid, x_group, cross_ref_title, multiple, sort_order, role_id, cross_ref_href, template, data
// role_id 1 = Administrators: nothing here is shown to anyone else. multiple=-1 marks the rows as loaded data, not hand-edited
// (hides the add/edit icons), except EVENT, which is typed in by hand.
$X = BIT_DB_PREFIX;

$xrefTypes = [];
$xrefItems = [];

$xrefTypes[] = "INSERT INTO `{$X}liberty_xref_group` (`x_group`,`content_type_guid`,`title`,`sort_order`,`role_id`,`type_href`,`template`) VALUES ('sites','domainstatsday','Domains',1,1,'','')";
$xrefTypes[] = "INSERT INTO `{$X}liberty_xref_group` (`x_group`,`content_type_guid`,`title`,`sort_order`,`role_id`,`type_href`,`template`) VALUES ('events','domainstatsday','Events',2,1,'','')";
$xrefTypes[] = "INSERT INTO `{$X}liberty_xref_group` (`x_group`,`content_type_guid`,`title`,`sort_order`,`role_id`,`type_href`,`template`) VALUES ('sites','domainstatsmonth','Domains',1,1,'','')";

// SITEDAY - one row per domain per day: xkey = the domain, xkey_ext = that day's 5xx count, data = json
// {requests, bytes, hits_2xx, hits_3xx, hits_4xx, hits_5xx, paths_5xx:[[path,count]..], clients_5xx:[[ip,count]..]}.
// 'key-json-text': data's first 2 entries title xkey/xkey_ext, the rest the json fields (see health/admin/schema_inc.php).
$xrefItems[] = "INSERT INTO `{$X}liberty_xref_item` (`item`,`content_type_guid`,`x_group`,`cross_ref_title`,`multiple`,`sort_order`,`role_id`,`cross_ref_href`,`template`,`data`) VALUES ('SITEDAY','domainstatsday','sites','Domain',-1,0,1,'','key-json-text','[\"domain\",\"errors_5xx\",\"requests\",\"bytes\",\"hits_2xx\",\"hits_3xx\",\"hits_4xx\",\"hits_5xx\",\"paths_5xx\",\"clients_5xx\"]')";

// EVENT - something done on that day that explains the traffic (a dup, a deploy, a block): xkey = what kind, xkey_ext = the text.
// Typed in by hand, so editable (multiple=0).
$xrefItems[] = "INSERT INTO `{$X}liberty_xref_item` (`item`,`content_type_guid`,`x_group`,`cross_ref_title`,`multiple`,`sort_order`,`role_id`,`cross_ref_href`,`template`,`data`) VALUES ('EVENT','domainstatsday','events','Event',1,1,1,'','value',NULL)";

// SITEMONTH - one row per domain per month: xkey = the domain, xkey_ext = the month's request count, data = the whole snapshot row
// (the columns of the monthly summary CSV, top_crawlers as [[name,bytes]..]).
$xrefItems[] = "INSERT INTO `{$X}liberty_xref_item` (`item`,`content_type_guid`,`x_group`,`cross_ref_title`,`multiple`,`sort_order`,`role_id`,`cross_ref_href`,`template`,`data`) VALUES ('SITEMONTH','domainstatsmonth','sites','Domain',-1,0,1,'','key-json-text','[\"domain\",\"requests\",\"days\",\"unique_visitors\",\"bytes\",\"browser_hits\",\"crawler_hits\",\"ai_crawler_hits\",\"unknown_hits\",\"hits_5xx\",\"download_hits\",\"top_crawlers\"]')";

$gBitInstaller->registerSchemaDefault( DOMAINSTATS_PKG_NAME, array_merge( $xrefTypes, $xrefItems ) );
