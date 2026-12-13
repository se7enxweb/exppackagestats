{* One source's statistics: headline tiles, the chart of all its packages together, and the package table (or cards).
   Parameters:
     view       fetch( 'exppackagestats', 'view', hash( 'source', ... ) )
     json_url   the public JSON of the source (the chart and the full list are read from it), e.g. '/exppackagestats/json/npm'
     limit      rows rendered on the server (the rest come from the JSON when asked for); default 25
     tz_label   shown after times, e.g. 'PT'; default ''
     schedule   how often the figures are renewed, e.g. 'every 6 hours'; default ''
   The figures were fetched by bin/php/refresh.php and stored; nothing here asks npm or Packagist.
   Styles: stylesheets/exppackagestats.css; behaviour: javascript/exppackagestats.js (chart, search, sort, cards, copy). *}
{if is_unset( $limit )}{def $limit=25}{/if}
{if is_unset( $tz_label )}{def $tz_label=''}{/if}
{if is_unset( $schedule )}{def $schedule=''}{/if}
{def $src=$view.source
     $label=cond( is_set( $view.label ), $view.label, $view.source )
     $unit=cond( $view.source|eq( 'packagist' ), 'installs', 'downloads' )}
<div class="pks" id="pks-{$src|wash}" data-pks="{$src|wash}" data-pks-json="{$json_url|wash}" data-pks-unit="{$unit}" data-pks-limit="{$limit}">
{if $view.available|not}
    <p class="pks-updated is-stale" role="status">The {$label|wash} statistics have not been fetched yet.</p>
{else}
    {include uri='design:exppackagestats/tiles.tpl' totals=$view.totals}

    <figure class="pks-chart">
        <div class="pks-chart-bar">
            <figcaption class="pks-chart-title">{$unit|upfirst} per day, all {$view.package_count_f} {$label|wash} packages together</figcaption>
            <div class="pks-controls" data-pks-controls hidden>
                <div class="pks-seg" role="group" aria-label="Range">
                    <button type="button" data-pks-range="30">30d</button><button type="button" data-pks-range="90" aria-pressed="true">90d</button><button type="button" data-pks-range="365">1y</button><button type="button" data-pks-range="0">All</button>
                </div>
                <div class="pks-seg" role="group" aria-label="Group by">
                    <button type="button" data-pks-group="day" aria-pressed="true">Daily</button><button type="button" data-pks-group="week">Weekly</button><button type="button" data-pks-group="month">Monthly</button>
                </div>
            </div>
        </div>
        <div class="pks-plot" data-pks-plot>
            <p class="pks-plot-note">The chart needs JavaScript; every figure is in the table below and in <a href="{$json_url|wash}">the JSON</a>.</p>
        </div>
    </figure>

    <div class="pks-tools" data-pks-tools hidden>
        <label class="pks-search"><span class="pks-sr">Search the {$label|wash} packages</span><input type="search" data-pks-search placeholder="Search {$view.package_count} packages" autocomplete="off"></label>
        <div class="pks-seg" role="group" aria-label="Show as" data-pks-view-group>
            <button type="button" data-pks-view="table" aria-pressed="true">Table</button><button type="button" data-pks-view="cards">Cards</button>
        </div>
        <p class="pks-count" data-pks-count aria-live="polite"></p>
    </div>

    <div class="pks-wrap">
        <table class="pks-table" data-pks-table>
            <thead>
                <tr>
                    <th scope="col" class="pks-n" data-pks-sort="rank">#</th>
                    <th scope="col" data-pks-sort="name">Package</th>
                    <th scope="col" class="pks-num" data-pks-sort="day">Last day</th>
                    <th scope="col" class="pks-num" data-pks-sort="week">Last 7 days</th>
                    <th scope="col" class="pks-num" data-pks-sort="month">Last 30 days</th>
                    <th scope="col" class="pks-num" data-pks-sort="total">All time</th>
                    <th scope="col" class="pks-trend-h" data-pks-sort="delta_week">Last 12 weeks</th>
                </tr>
            </thead>
            <tbody data-pks-rows>
            {foreach $view.rows as $row max $limit}
                <tr class="pks-row{if $row.mover|gt( 0 )} is-mover{/if}">
                    <td class="pks-n">{$row.rank}</td>
                    <th scope="row" class="pks-pkg">
                        <a class="pks-name" href="{$row.url|wash}">{$row.name|wash}</a>
                        {if $row.mover|gt( 0 )}<span class="pks-badge">Top mover {$row.mover}: {$row.delta_week_f} this week</span>{/if}
                        {if $row.description|ne( '' )}<span class="pks-desc">{$row.description|wash}</span>{/if}
                        <span class="pks-meta">
                            {if $row.version|ne( '' )}<span>{$row.version|wash}{if $row.published|ne( '' )}, <time datetime="{$row.published|wash}">{$row.published|wash}</time>{/if}</span>{/if}
                            {if $row.license|ne( '' )}<span>{$row.license|wash}</span>{/if}
                            {if $row.size_label|ne( '' )}<span>{$row.size_label|wash} unpacked</span>{/if}
                        </span>
                        <span class="pks-links"><a href="{$row.url|wash}">{$label|wash}</a>{if $row.repository|ne( '' )}<a href="{$row.repository|wash}">Repository</a>{/if}</span>
                        <span class="pks-install"><code id="pks-{$src|wash}-i-{$row.rank}">{$row.install|wash}</code><button type="button" class="pks-copy" data-pks-copy="#pks-{$src|wash}-i-{$row.rank}" aria-label="Copy: {$row.install|wash}">Copy</button></span>
                    </th>
                    <td class="pks-num" data-label="Last day">{$row.day_f}</td>
                    <td class="pks-num" data-label="Last 7 days">{$row.week_f}</td>
                    <td class="pks-num" data-label="Last 30 days">{$row.month_f}</td>
                    <td class="pks-num pks-total" data-label="All time">{$row.total_f}</td>
                    <td class="pks-trend" data-label="Last 12 weeks"><svg class="pks-spark" viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true" focusable="false"><polyline points="{$row.spark|wash}"/></svg></td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    </div>
    {if $view.package_count|gt( $limit )}
    <p class="pks-more"><button type="button" class="pks-btn" data-pks-more hidden>Show all {$view.package_count_f} packages</button><span class="pks-more-note" data-pks-nojs>The top {$limit} of {$view.package_count_f}; <a href="{$json_url|wash}">every package in the JSON</a>.</span></p>
    {/if}

    {if $view.failing_since|gt( 0 )}
    <p class="pks-updated is-stale" role="status">{$label|wash} has not answered every request since <time datetime="{$view.failing_since|datetime( 'custom', '%Y-%m-%dT%H:%i' )}">{$view.failing_since|datetime( 'custom', '%Y-%m-%d %H:%i' )}{if $tz_label|ne( '' )} {$tz_label|wash}{/if}</time>; {if $view.fetched_at|gt( 0 )}these are the figures of the last complete update, <time datetime="{$view.fetched_at|datetime( 'custom', '%Y-%m-%dT%H:%i' )}">{$view.fetched_at|datetime( 'custom', '%Y-%m-%d %H:%i' )}{if $tz_label|ne( '' )} {$tz_label|wash}{/if}</time>, with what has come in since.{else}these figures are incomplete.{/if}</p>
    {else}
    <p class="pks-updated">Updated <time datetime="{$view.fetched_at|datetime( 'custom', '%Y-%m-%dT%H:%i' )}">{$view.fetched_at|datetime( 'custom', '%Y-%m-%d %H:%i' )}{if $tz_label|ne( '' )} {$tz_label|wash}{/if}</time> from {$label|wash}'s public API{if $schedule|ne( '' )}, {$schedule|wash}{/if}; the last counted day is {$view.end|wash} (UTC).</p>
    {/if}
{/if}
</div>
{undef $src $label $unit}
