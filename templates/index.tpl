{strip}
<div class="listing domainstats">
	<header>
		<h1>{tr}Domain Statistics{/tr}</h1>
	</header>

	<section class="body">
		<p>
			{if $summary.days}
				{$summary.days} {tr}days recorded,{/tr} {$summary.first|escape} &ndash; {$summary.last|escape};
				{$summary.months} {tr}months, for{/tr} {$summary.domains} {tr}domains.{/tr}
			{else}
				{tr}No traffic has been loaded yet.{/tr}
			{/if}
		</p>

		{if $summary.days}
		<h3>{tr}By month{/tr}</h3>
		<form method="get" action="{$smarty.const.DOMAINSTATS_PKG_URL}index.php" class="form-inline">
			<input type="hidden" name="submitted" value="1" />
			<label for="measure">{tr}Show{/tr}</label>
			<select name="measure" id="measure" class="form-control">
				{foreach from=$measureChoices key=key item=label}
					<option value="{$key}"{if $key == $measure} selected="selected"{/if}>{$label|escape}</option>
				{/foreach}
			</select>
			{if $perDayApplies}
				<label><input type="checkbox" name="per_day" value="1"{if $perDay} checked="checked"{/if} /> {tr}per day{/tr}</label>
			{/if}
			<input type="submit" class="btn btn-default" value="{tr}Show{/tr}" />
		</form>

		<table class="table table-striped table-condensed">
			<thead>
				<tr>
					<th>{tr}Domain{/tr}</th>
					{foreach from=$matrix.months item=month}
						<th class="text-right"><a href="{$smarty.const.DOMAINSTATS_PKG_URL}view.php?content_id={$month.content_id}">{$month.title|escape}</a><br /><small>{$month.days} {tr}days{/tr}</small></th>
					{/foreach}
				</tr>
			</thead>
			<tbody>
				{foreach from=$matrix.rows key=domain item=cells}
					<tr>
						<td>{$domain|escape}</td>
						{foreach from=$matrix.months item=month}
							<td class="text-right">{if isset($cells[$month.title])}{$cells[$month.title]|escape}{/if}</td>
						{/foreach}
					</tr>
				{/foreach}
			</tbody>
		</table>
		<p class="help-block">{tr}Only the days loaded are counted, so the first month and the month still running are partial. Per day makes the months comparable.{/tr}</p>

		<h3>{tr}Recent 5xx errors{/tr}</h3>
		{if $recent5xx}
		<table class="table table-striped table-condensed">
			<thead>
				<tr><th>{tr}Day{/tr}</th><th>{tr}Domain{/tr}</th><th class="text-right">{tr}Errors{/tr}</th><th>{tr}Most common path{/tr}</th><th>{tr}Most common client{/tr}</th></tr>
			</thead>
			<tbody>
				{foreach from=$recent5xx item=row}
					<tr>
						<td><a href="{$smarty.const.DOMAINSTATS_PKG_URL}view.php?content_id={$row.content_id}">{$row.date|escape}</a></td>
						<td>{$row.domain|escape}</td>
						<td class="text-right">{$row.errors}</td>
						<td>{$row.path|escape}</td>
						<td>{$row.client|escape}</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
		{else}
			<p>{tr}No 5xx errors in the days loaded.{/tr}</p>
		{/if}
		{/if}
	</section>
</div>
{/strip}
