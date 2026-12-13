{* Headline tiles: all time, last 30 days, last 7 days, last day, each with its change against the period before.
   Parameters:
     totals     the totals of fetch( 'exppackagestats', 'view' ) (.totals) or fetch( 'exppackagestats', 'combined' )
   Styles: stylesheets/exppackagestats.css (pks-tile*). *}
<ul class="pks-tiles">
    <li class="pks-tile pks-tile-total">
        <p class="pks-tile-label">All time</p>
        <p class="pks-tile-value">{$totals.total_f}</p>
        <p class="pks-chg pks-chg-{$totals.change_total.dir}"><span class="pks-chg-mark" aria-hidden="true"></span>{$totals.change_total.diff_f} in the last 30 days{if $totals.change_total.pct_f|ne( '' )} ({$totals.change_total.pct_f}){/if}</p>
    </li>
    {foreach array( hash( 'key', 'month', 'label', 'Last 30 days', 'prev', 'the 30 days before' ),
                    hash( 'key', 'week', 'label', 'Last 7 days', 'prev', 'the 7 days before' ),
                    hash( 'key', 'day', 'label', 'Last day', 'prev', 'the day before' ) ) as $p}
    {def $chg=$totals[concat( 'change_', $p.key )]}
    <li class="pks-tile">
        <p class="pks-tile-label">{$p.label}</p>
        <p class="pks-tile-value">{$totals[concat( $p.key, '_f' )]}</p>
        <p class="pks-chg pks-chg-{$chg.dir}"><span class="pks-chg-mark" aria-hidden="true"></span>{if $chg.dir|eq( 'new' )}new: none in {$p.prev}{elseif $chg.dir|eq( 'flat' )}no change from {$p.prev}{else}{$chg.pct_f} ({$chg.diff_f}) against {$p.prev}{/if}</p>
    </li>
    {undef $chg}
    {/foreach}
</ul>
