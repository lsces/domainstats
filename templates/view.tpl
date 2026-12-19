{strip}
<div class="display domainstats">
	<header>
		<h1>{if $isDay}{tr}Day{/tr}{else}{tr}Month{/tr}{/if} {$title|escape}</h1>
	</header>

	<section class="body">
		<div class="bitnav">
			<ul class="pagination">
				<li>{if $prevUrl}<a href="{$prevUrl}">&laquo; {tr}Previous{/tr}</a>{else}<span>&laquo; {tr}Previous{/tr}</span>{/if}</li>
				<li><a href="{$smarty.const.DOMAINSTATS_PKG_URL}index.php">{tr}All{/tr}</a></li>
				{if $isDay && $gBitSystem->isPackageActive( 'calendar' )}<li><a href="{$smarty.const.CALENDAR_PKG_URL}package_page.php?pkg=domainstats&amp;reset=1&amp;todate={$title|escape}">{tr}Calendar{/tr}</a></li>{/if}
				<li>{if $nextUrl}<a href="{$nextUrl}">{tr}Next{/tr} &raquo;</a>{else}<span>{tr}Next{/tr} &raquo;</span>{/if}</li>
			</ul>
		</div>

		{if $events}
			<h3>{tr}Events{/tr}</h3>
			<ul>
				{foreach from=$events item=event}
					<li><strong>{$event.kind|escape}</strong> {$event.text|escape}</li>
				{/foreach}
			</ul>
		{/if}

		{if !$rows}
			<p>{tr}No figures are loaded for this period.{/tr}</p>
		{elseif $isDay}
			<table class="table table-striped table-condensed">
				<thead>
					<tr>
						<th>{tr}Domain{/tr}</th><th class="text-right">{tr}Requests{/tr}</th><th class="text-right">{tr}Bytes{/tr}</th>
						<th class="text-right">2xx</th><th class="text-right">3xx</th><th class="text-right">4xx</th><th class="text-right">5xx</th>
					</tr>
				</thead>
				<tbody>
					{foreach from=$rows item=row}
						<tr>
							<td>{$row.domain|escape}</td>
							<td class="text-right">{$row.requests|default:0|number_format}</td>
							<td class="text-right">{$row.bytes_text|escape}</td>
							<td class="text-right">{$row.hits_2xx|default:0|number_format}</td>
							<td class="text-right">{$row.hits_3xx|default:0|number_format}</td>
							<td class="text-right">{$row.hits_4xx|default:0|number_format}</td>
							<td class="text-right">{if $row.hits_5xx}<strong>{$row.hits_5xx|number_format}</strong>{else}0{/if}</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
			{foreach from=$rows item=row}
				{if $row.hits_5xx}
					<h3>{$row.domain|escape}: {$row.hits_5xx} {tr}5xx errors{/tr}</h3>
					<div class="row">
						<div class="col-md-6">
							<table class="table table-condensed"><thead><tr><th>{tr}Path{/tr}</th><th class="text-right">{tr}Count{/tr}</th></tr></thead><tbody>
								{foreach from=$row.paths_5xx item=p}<tr><td>{$p[0]|escape}</td><td class="text-right">{$p[1]}</td></tr>{/foreach}
							</tbody></table>
						</div>
						<div class="col-md-6">
							<table class="table table-condensed"><thead><tr><th>{tr}Client{/tr}</th><th class="text-right">{tr}Count{/tr}</th></tr></thead><tbody>
								{foreach from=$row.clients_5xx item=c}<tr><td>{$c[0]|escape}</td><td class="text-right">{$c[1]}</td></tr>{/foreach}
							</tbody></table>
						</div>
					</div>
				{/if}
			{/foreach}
		{else}
			<table class="table table-striped table-condensed">
				<thead>
					<tr>
						<th>{tr}Domain{/tr}</th><th class="text-right">{tr}Days{/tr}</th><th class="text-right">{tr}Requests{/tr}</th><th class="text-right">{tr}Unique visitors{/tr}</th>
						<th class="text-right">{tr}Bytes{/tr}</th><th class="text-right">{tr}Browser{/tr}</th><th class="text-right">{tr}Crawler{/tr}</th><th class="text-right">{tr}AI crawler{/tr}</th>
						<th class="text-right">{tr}Unknown{/tr}</th><th class="text-right">5xx</th>
					</tr>
				</thead>
				<tbody>
					{foreach from=$rows item=row}
						<tr>
							<td>{$row.domain|escape}</td>
							<td class="text-right">{$row.days|default:0}</td>
							<td class="text-right">{$row.requests|default:0|number_format}</td>
							<td class="text-right">{$row.unique_visitors|default:0|number_format}</td>
							<td class="text-right">{$row.bytes_text|escape}</td>
							<td class="text-right">{$row.browser_hits|default:0|number_format}</td>
							<td class="text-right">{$row.crawler_hits|default:0|number_format}</td>
							<td class="text-right">{$row.ai_crawler_hits|default:0|number_format}</td>
							<td class="text-right">{$row.unknown_hits|default:0|number_format}</td>
							<td class="text-right">{$row.hits_5xx|default:0|number_format}</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
			{foreach from=$rows item=row}
				{if $row.top_crawlers}
					<h3>{$row.domain|escape}: {tr}top crawlers by bytes{/tr}</h3>
					<p>{foreach from=$row.top_crawlers item=c name=crawlers}{$c[0]|escape} ({$c[1]|number_format}){if !$smarty.foreach.crawlers.last}, {/if}{/foreach}</p>
				{/if}
			{/foreach}
		{/if}
	</section>
</div>
{/strip}
