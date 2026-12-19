{strip}
{if !empty($packageMenuTitle)}<a class="dropdown-toggle" data-toggle="dropdown" href="#"> {tr}{$packageMenuTitle}{/tr} <b class="caret"></b></a>{/if}
<ul class="{$packageMenuClass}">
	<li><a class="item" href="{$smarty.const.DOMAINSTATS_PKG_URL}index.php">{tr}Domain Statistics{/tr}</a></li>
	{if $gBitSystem->isPackageActive( 'calendar' )}<li><a class="item" href="{$smarty.const.CALENDAR_PKG_URL}package_page.php?pkg=domainstats&amp;reset=1">{tr}Calendar{/tr}</a></li>{/if}
</ul>
{/strip}
