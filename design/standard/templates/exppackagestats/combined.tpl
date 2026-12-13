{* The sources together: headline tiles over every package of every source, and each source's share.
   Parameters:
     combined   fetch( 'exppackagestats', 'combined', hash( 'sources', array( 'packagist', 'npm' ) ) )
     links      optional hash source => '#anchor' of each source's section
   Styles: stylesheets/exppackagestats.css (pks-tiles, pks-share). *}
{if is_unset( $links )}{def $links=hash()}{/if}
{if $combined.available}
<div class="pks pks-combined">
    {include uri='design:exppackagestats/tiles.tpl' totals=$combined}
    <div class="pks-share">
        <p class="pks-share-title">Share of all time, {$combined.total_f} across {$combined.package_count_f} packages</p>
        <div class="pks-share-bar" aria-hidden="true">
            {foreach $combined.sources as $s}<span class="pks-share-seg pks-src-{$s.source|wash} pks-g-{$s.shares.total}"></span>{/foreach}
        </div>
        <ul class="pks-share-legend">
            {foreach $combined.sources as $s}
            <li><span class="pks-key pks-src-{$s.source|wash}" aria-hidden="true"></span><b>{if is_set( $links[$s.source] )}<a href="{$links[$s.source]|wash}">{$s.label|wash}</a>{else}{$s.label|wash}{/if}</b> {$s.total_f} <span class="pks-share-pct">{$s.share_total_label} of all time, {$s.share_month_label} of the last 30 days</span></li>
            {/foreach}
        </ul>
    </div>
</div>
{/if}
