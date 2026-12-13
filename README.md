# Exponential Package Statistics (exppackagestats)

Download statistics of your packages on **npm** and **Packagist**, shown on an Exponential page: headline tiles with
the change against the period before, an interactive chart (30 days, 90 days, a year or all; daily, weekly or monthly),
a sortable and searchable table that switches to cards, a sparkline and the install command of every package, and a
public read-only JSON. It powers the download statistics of [exponential.earth](https://exponential.earth/download/statistics).

Pages never call npm or Packagist. A scheduled command fetches the figures, keeps the daily history and stores it;
templates and the JSON read the stored copy.

## What it counts

| Source | Packages | Last day, 7 days, 30 days | All time |
|---|---|---|---|
| npm | every package the configured npm user maintains (registry search) | npm's daily counts, ending on the last day npm has counted | npm's daily counts summed since each package's first publish (read in chunks of 18 months at most) |
| Packagist | every package of the configured vendor (minus `ExcludePackages`) | Packagist's daily installs, ending on the last whole day (UTC) | Packagist's own total |

Each row also shows the latest version and its date, the description, the license, the unpacked size (npm), links to
the package page and its repository, and the install command (`npm i <name>`, `composer require <name>`) with a copy
button. The three largest gains of the last 7 days over the 7 before are marked as top movers.

## Install

1. Require the package (`composer require se7enxweb/exppackagestats`) and activate the extension
   (`ActiveExtensions[]=exppackagestats`), then regenerate the autoloads.
2. Configure the sources in `settings/override/exppackagestats.ini.append.php`:

   ```ini
   [npmSettings]
   Maintainer=<npm user>

   [packagistSettings]
   Vendor=<vendor>
   ```

3. Fetch, then schedule the same command (every 6 hours is plenty):

   ```bash
   php extension/exppackagestats/bin/php/refresh.php            # all sources; exit 1 when one had errors
   php extension/exppackagestats/bin/php/refresh.php --dry-run  # fetch and print, store nothing
   php extension/exppackagestats/bin/php/refresh.php --check    # exit 1 when a source has failed for 24 hours
   ```

   A failed request keeps the stored figures; the page says when the last complete update was.

4. Show it in a template:

   ```
   {include uri='design:exppackagestats/combined.tpl' combined=fetch( 'exppackagestats', 'combined' )}
   {include uri='design:exppackagestats/section.tpl' view=fetch( 'exppackagestats', 'view', hash( 'source', 'npm' ) )
            json_url='/exppackagestats/json/npm.json' limit=25 schedule='every 6 hours'}
   ```

   and load `stylesheets/exppackagestats.css` and `javascript/exppackagestats.js` (for example with
   `ezcssfiles()` and `ezscriptfiles()` on that page). The styles use the host design's tokens where it has them and
   switch to dark under `[data-theme="dark"]`.

## JSON

`/exppackagestats/json/npm.json` and `/exppackagestats/json/packagist.json` (public through
`PolicyOmitList[]=exppackagestats/json`, cached for `[JsonSettings] MaxAge` seconds with an ETag): the update times,
the totals, every package with its figures, and the combined daily series. A URL wildcard can give it a nicer address.

## Setup wizard reports

The Exponential setup wizard (kernel/setup, from Exponential 6.0.15) reports its use when
`site.ini [SetupSettings] Telemetry=enabled` (the default; `disabled` turns it off). This extension receives and counts
those reports:

- **Receiver**: the view `exppackagestats/wizard` (public through `PolicyOmitList[]=exppackagestats/wizard`), POST only,
  `application/x-www-form-urlencoded`, at most `[WizardSettings] MaxBodyBytes`. Fields: `r` a random run id
  (32 hex), `v` the version, `php` major.minor, `db` the database type, `k` new or reinstall, `via` server or browser,
  `e` up to 8 events (`view.<Step>`, `done.<Step>`, `result.success`, `result.failure`). Every field is matched
  against a pattern or a list; anything else is ignored. Answers 204, or 400/403/405/413/429/503.
- **Privacy**: no address, host name, user agent or referrer is read or stored: one row per run with the fields
  above. The wizard reports each page from its PHP and from the browser; both land on the same run row, so a run
  counts once (and the page shows how many were confirmed by both).
- **Limits**: new runs per minute, reports per minute and reports per run, counted from the stored rows (no address
  needed, shared by every node).
- **Channels** (`ch`): `wizard`, `kickstart`, `cli`, `installer`, `basic`, `xne`, `cjw`; `int=1` marks our own
  automation (its own line, never public totals); `t=upgrade` with `from` reports an upgrade (counted per month,
  from and to version, never as an installation). Events also `start` and `auto.<Step>`.
- **Retention**: per-run rows for `KeepRunDays` (1095, 3 years; up to 12 years), then daily and monthly totals.
- **Classes**: an installation (new or re-installation: the wizard reached its last page), failed, requirements check
  only (only Welcome, SystemCheck, SystemFinetune) or left after the checks.
- **Storage**: tables `exppackagestats_wizard_run`, `exppackagestats_wizard_day`, `exppackagestats_upgrade_run` and
  `exppackagestats_upgrade_month` (`sql/<engine>/wizard.sql`, MySQL/MariaDB, PostgreSQL, SQLite).

```bash
php extension/exppackagestats/bin/php/wizard.php --create-tables   # once (refresh.php also creates them when missing)
php extension/exppackagestats/bin/php/wizard.php --add-url-wildcard=download/statistics/setup-wizard   # a nicer address
php extension/exppackagestats/bin/php/wizard.php [--rebuild] [--json]
```

Show it with `{include uri='design:exppackagestats/wizard.tpl' wizard=fetch( 'exppackagestats', 'wizard' )
json_url='/exppackagestats/json/setup-wizard.json'}`; it says "No data yet" until the first report.
The JSON `exppackagestats/json/setup-wizard` has the totals, the last 30 days, every version and the daily series.

## Storage

`[StorageSettings] Backend=sitedata` (default) keeps the documents in the kernel's `ezsite_data` table, so every node
of a cluster reads the same copy; `Backend=file` keeps them as JSON files.

## Tests

```bash
phpunit -c phpunit.xml.dist                      # fetchers against recorded npm and Packagist answers, the view
EXP_ROOT=<installation> phpunit -c phpunit.xml.dist   # also renders the templates through the kernel
```

## License

GNU General Public License v2.0 (or any later version), see [LICENSE](LICENSE).
