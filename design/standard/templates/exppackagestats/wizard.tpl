{* Installations and setup runs: installations (new and re-installations) over every install path, every run, the
   browser wizard's runs and requirements checks only, the install paths (channels: wizard, kickstart, cli, api), the
   chart of runs per day and the table per version. The figures come from the anonymous reports
   (expPackageStatsWizardStore); nothing about a sender is kept.
   Parameters:
     wizard     fetch( 'exppackagestats', 'wizard' )
     json_url   the public JSON, e.g. '/download/statistics/setup-wizard.json' (the chart reads it)
     tz_label   shown after times, e.g. 'PT'; default ''
   Styles: stylesheets/exppackagestats.css (pks-wz-*); behaviour: javascript/exppackagestats.js (the chart). *}
{if is_unset( $tz_label )}{def $tz_label=''}{/if}
<div class="pks pks-wz" data-pks="setup-wizard" data-pks-wizard data-pks-json="{$json_url|wash}" data-pks-unit="runs">
{if $wizard.available|not}
    <ul class="pks-tiles">
        <li class="pks-tile pks-tile-total"><p class="pks-tile-label">Installations</p><p class="pks-tile-value">0</p><p class="pks-chg">no data yet</p></li>
        <li class="pks-tile"><p class="pks-tile-label">Setup wizard runs</p><p class="pks-tile-value">0</p><p class="pks-chg">no data yet</p></li>
        <li class="pks-tile"><p class="pks-tile-label">Requirements checks only</p><p class="pks-tile-value">0</p><p class="pks-chg">no data yet</p></li>
        <li class="pks-tile"><p class="pks-tile-label">Runs, every install path</p><p class="pks-tile-value">0</p><p class="pks-chg">no data yet</p></li>
    </ul>
    <p class="pks-updated" role="status">No data yet: installations report from Exponential 6.0.15 on, and their runs appear here once the first reports arrive.</p>
    {if and( is_set( $wizard.internal.runs ), $wizard.internal.runs|gt( 0 ) )}
    <p class="pks-updated pks-wz-internal">Our own automation (demo rebuilds, tests, continuous integration) is counted on its own line: {$wizard.internal.installs_f} installations in {$wizard.internal.runs_f} runs.</p>
    {/if}
{else}
    <ul class="pks-tiles">
        <li class="pks-tile pks-tile-total">
            <p class="pks-tile-label">Installations</p>
            <p class="pks-tile-value">{$wizard.totals.installs_f}</p>
            <p class="pks-chg">{$wizard.totals.new_f} new, {$wizard.totals.reinstall_f} re-installations, every install path</p>
        </li>
        <li class="pks-tile">
            <p class="pks-tile-label">Setup wizard runs</p>
            <p class="pks-tile-value">{$wizard.wizard.runs_f}</p>
            <p class="pks-chg">in the browser, {$wizard.wizard.installs_f} of them installed</p>
        </li>
        <li class="pks-tile">
            <p class="pks-tile-label">Requirements checks only</p>
            <p class="pks-tile-value">{$wizard.totals.check_f}</p>
            <p class="pks-chg">only the first pages or checks, no installation</p>
        </li>
        <li class="pks-tile">
            <p class="pks-tile-label">Left or failed</p>
            <p class="pks-tile-value">{$wizard.totals.left_f}</p>
            <p class="pks-chg">{$wizard.totals.incomplete_f} left after the checks, {$wizard.totals.failed_f} failed</p>
        </li>
    </ul>

    <div class="pks-share">
        <p class="pks-share-title">How the {$wizard.totals.runs_f} runs ended</p>
        <div class="pks-share-bar" aria-hidden="true">
            <span class="pks-share-seg pks-wz-installs pks-g-{$wizard.totals.pct_installs}"></span><span class="pks-share-seg pks-wz-check pks-g-{$wizard.totals.pct_check}"></span><span class="pks-share-seg pks-wz-incomplete pks-g-{$wizard.totals.pct_incomplete}"></span><span class="pks-share-seg pks-wz-failed pks-g-{$wizard.totals.pct_failed}"></span>
        </div>
        <ul class="pks-share-legend">
            <li><span class="pks-key pks-wz-installs" aria-hidden="true"></span><b>Installed</b> {$wizard.totals.installs_f} <span class="pks-share-pct">{$wizard.totals.pct_installs}%</span></li>
            <li><span class="pks-key pks-wz-check" aria-hidden="true"></span><b>Requirements check only</b> {$wizard.totals.check_f} <span class="pks-share-pct">{$wizard.totals.pct_check}%</span></li>
            <li><span class="pks-key pks-wz-incomplete" aria-hidden="true"></span><b>Left after the checks</b> {$wizard.totals.incomplete_f} <span class="pks-share-pct">{$wizard.totals.pct_incomplete}%</span></li>
            <li><span class="pks-key pks-wz-failed" aria-hidden="true"></span><b>Failed</b> {$wizard.totals.failed_f} <span class="pks-share-pct">{$wizard.totals.pct_failed}%</span></li>
        </ul>
    </div>

    <div class="pks-wrap">
        <table class="pks-table pks-wz-table pks-wz-channels">
            <caption class="pks-sr">Installations and runs per install path</caption>
            <thead>
                <tr>
                    <th scope="col">Install path</th>
                    <th scope="col" class="pks-num">Installations</th>
                    <th scope="col" class="pks-num">New</th>
                    <th scope="col" class="pks-num">Re-installations</th>
                    <th scope="col" class="pks-num">Runs</th>
                    <th scope="col" class="pks-num">Installs, 30 days</th>
                    <th scope="col" class="pks-num">Share of installs</th>
                </tr>
            </thead>
            <tbody>
            {foreach $wizard.channels as $row}
                <tr class="pks-row">
                    <th scope="row" class="pks-pkg"><span class="pks-name">{$row.label|wash}</span></th>
                    <td class="pks-num pks-total" data-label="Installations">{$row.installs_f}</td>
                    <td class="pks-num" data-label="New">{$row.new_f}</td>
                    <td class="pks-num" data-label="Re-installations">{$row.reinstall_f}</td>
                    <td class="pks-num" data-label="Runs">{$row.runs_f}</td>
                    <td class="pks-num" data-label="Installs, 30 days">{$row.month_installs_f}</td>
                    <td class="pks-num" data-label="Share of installs">{$row.share_installs}%</td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    </div>

    <p class="pks-updated pks-wz-internal">Our own automation (demo rebuilds, tests, continuous integration) is counted on its own line and is not in the figures above: {$wizard.internal.installs_f} installations in {$wizard.internal.runs_f} runs.</p>

    <figure class="pks-chart">
        <div class="pks-chart-bar">
            <figcaption class="pks-chart-title">Runs per day, every install path and version</figcaption>
            <div class="pks-controls" data-pks-controls hidden>
                <div class="pks-seg" role="group" aria-label="Series">
                    <button type="button" data-pks-series="daily" aria-pressed="true">Runs</button><button type="button" data-pks-series="daily_installs">Installations</button>
                </div>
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

    <div class="pks-wrap">
        <table class="pks-table pks-wz-table">
            <caption class="pks-sr">Setup wizard runs per Exponential version</caption>
            <thead>
                <tr>
                    <th scope="col">Version</th>
                    <th scope="col" class="pks-num">Installations</th>
                    <th scope="col" class="pks-num">New</th>
                    <th scope="col" class="pks-num">Re-installations</th>
                    <th scope="col" class="pks-num">Checks only</th>
                    <th scope="col" class="pks-num">Runs</th>
                    <th scope="col" class="pks-trend-h">Last 12 weeks</th>
                </tr>
            </thead>
            <tbody>
            {foreach $wizard.versions as $row}
                <tr class="pks-row">
                    <th scope="row" class="pks-pkg"><span class="pks-name">Exponential {$row.version|wash}</span><span class="pks-meta"><span>first seen {$row.first_day|wash}</span><span>last seen {$row.last_day|wash}</span></span></th>
                    <td class="pks-num pks-total" data-label="Installations">{$row.installs_f}</td>
                    <td class="pks-num" data-label="New">{$row.new_f}</td>
                    <td class="pks-num" data-label="Re-installations">{$row.reinstall_f}</td>
                    <td class="pks-num" data-label="Checks only">{$row.check_f}</td>
                    <td class="pks-num" data-label="Runs">{$row.runs_f}</td>
                    <td class="pks-trend" data-label="Last 12 weeks"><svg class="pks-spark" viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true" focusable="false"><polyline points="{$row.spark|wash}"/></svg></td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    </div>

    <h3 class="pks-wz-h">Upgrades, from and to version</h3>
    {if $wizard.upgrades.available}
    <div class="pks-wrap">
        <table class="pks-table pks-wz-table pks-wz-upgrades">
            <caption class="pks-sr">Upgrades per month, from and to version</caption>
            <thead>
                <tr>
                    <th scope="col">Month</th>
                    <th scope="col">From</th>
                    <th scope="col">To</th>
                    <th scope="col">By</th>
                    <th scope="col" class="pks-num">Upgraded</th>
                    <th scope="col" class="pks-num">Failed</th>
                </tr>
            </thead>
            <tbody>
            {foreach $wizard.upgrades.rows as $row max 36}
                <tr class="pks-row">
                    <th scope="row" class="pks-pkg"><span class="pks-name">{$row.month|wash}</span></th>
                    <td data-label="From">{$row.from|wash}</td>
                    <td data-label="To">{$row.to|wash}</td>
                    <td data-label="By">{$row.label|wash}</td>
                    <td class="pks-num pks-total" data-label="Upgraded">{$row.ok_f}</td>
                    <td class="pks-num" data-label="Failed">{$row.failed_f}</td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    </div>
    <p class="pks-updated">{$wizard.upgrades.total_ok_f} upgrades, {$wizard.upgrades.total_failed_f} failed; never counted as installations. Our own automation: {$wizard.upgrades.internal_ok_f} more, not in this table.</p>
    {else}
    <p class="pks-updated">No upgrades reported yet. Upgrades are counted on their own, never as installations.</p>
    {/if}

    <p class="pks-updated">Updated <time datetime="{$wizard.built_at|datetime( 'custom', '%Y-%m-%dT%H:%i' )}">{$wizard.built_at|datetime( 'custom', '%Y-%m-%d %H:%i' )}{if $tz_label|ne( '' )} {$tz_label|wash}{/if}</time>{if $wizard.last_report|gt( 0 )}, last report <time datetime="{$wizard.last_report|datetime( 'custom', '%Y-%m-%dT%H:%i' )}">{$wizard.last_report|datetime( 'custom', '%Y-%m-%d %H:%i' )}{if $tz_label|ne( '' )} {$tz_label|wash}{/if}</time>{/if}; {$wizard.totals.confirmed_both_f} of the browser wizard's runs were confirmed by both its server and its browser; a command-line run confirms its start and its result.</p>
{/if}
</div>
