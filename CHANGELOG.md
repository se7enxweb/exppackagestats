# Changelog

## 1.0.5 (2026-12-20)

- Added: the release catalog: the newest release of every line of every package of the vendor, grouped by product
  family, built by `bin/php/releases.php` from a timer and kept in ezsite_data (`exppackagestats_releases`). Packages
  are discovered from Packagist, read from their p2 metadata, and after the first run only those named by Packagist's
  metadata changes feed are read again (a full run every 24 hours). Families come from composer.json
  `extra.exponential.family`, else `[ReleaseSettings] FamilyRules`, else the Composer type; lines from the first two
  parts of a version (or `extra.exponential.line`); old upstream lines and abandoned packages are handled by
  themselves. A package that fails keeps its stored entry.
- Added: GitHub release titles and note excerpts for the newest release of each line, asked once per tag (tags never
  change), with an optional read-only token from the kernel's secret store.
- Added: the fetch functions `releases` and `latest` (for cards and for "latest version of X" in any page).
- Updated: the HTTP client takes extra request headers.
- Added: line notes and hidden lines from the settings (`LineNotes`, `HiddenLines`); an entry written as
  `<package> <line>@<version>` holds only while that release is the line's newest, so a fixed release shows by itself.
- Added: PHP shown as a readable range ("7.4 to 8.7") and a package order inside a family (`PackageOrder`).
- Updated: the catalog keeps the DXP metapackage and Legacy Bridge each line requires.
- Updated: a tag without a GitHub release links to the tag instead of a missing release page.
- Updated: the changes feed is first asked with `since` set to now.
- Updated: date-style upstream tags (a year as the first part, such as v2017.12.0.1) are not a package's latest
  release when it also has semver lines (`DateLines=ignore`); the install operator of the command is a setting
  (`Constraints[]`).

## 1.0.4 (2026-12-13)

- Updated: the installations figures count our own automation too, labeled "Including 7x internal test runs"; the
  fetch `wizard` takes `scope` (`all`, the default, or `public` for the public figures only), and the template a
  `base_url` for the toggle between both (view parameter `/(figures)/public`). Built from the receiver's rows with
  expInstallerRuns when the view comes from `ViewSiteData`; without it the public view is shown.
- Updated: every tile and the runs line show how the runs ended: finished without errors, with errors, requirements
  checks only and not finished.
- Updated: our own automation shows as a labeled line, "Internal test runs (7x)", with its upgrades, and the empty
  state says "No public installations reported yet" when only internal runs came in.

## 1.0.3 (2026-12-13)

- Updated: a run that only reported its start (a command line run that never sent its result) counts as left, not as
  a requirements check.
- Updated: the line of our own automation also shows before the first public run, under "No data yet".

## 1.0.2 (2026-12-13)

- Added: `[WizardSettings] ViewSiteData`: the installations section shows the view an external store keeps in
  ezsite_data (on exponential.earth `expinstaller_runs_view`, the one store of every install path behind
  install.exponential.earth/api/v1/telemetry). With it set, this extension's own receiver answers 410 with that
  address and refresh.php leaves its own store alone, so nothing is counted twice.

- Added: install paths (field `ch`): the setup wizard in the browser, the wizard with kickstart.ini, the kickstarter on
  the command line, the Exponential Installer, the Exponential Basic installer, xne and the CJW multisite installer.
  An installation counts once, in its channel; the page shows the totals and the split per channel.
- Added: our own automation (field `int=1`, set where `EXP_TELEMETRY_CHANNEL_INTERNAL=1`) is counted on its own line
  and never in the public figures. Never decided by address.
- Added: upgrades (field `t=upgrade` with `from`): their own tables, a from/to version table per month on the page
  and in the JSON; never counted as installations.
- Added: events `start` and `auto.<Step>` (a step passed without a page: kickstart.ini, the command line); at most 24
  events per report.
- Updated: per-run records are kept 3 years (`[WizardSettings] KeepRunDays=1095`, extendable), then folded into daily
  (installs) and monthly (upgrades) totals. The public JSON has aggregates only.
- Updated: the 1.0.1 tables are upgraded in place (`wizard.php --create-tables`, or the next `refresh.php`): new
  columns, the then empty daily table replaced by one with a channel.

## 1.0.1 (2026-12-13)

- Added: setup wizard reports: the receiver `exppackagestats/wizard` for the anonymous reports of the Exponential
  setup wizard (random run id, version, steps, outcome, PHP major.minor, database type; no address or host name),
  de-duplicated per run (the wizard's server and browser report the same page), with limits counted from the stored
  rows, tables for MySQL/MariaDB, PostgreSQL and SQLite, and compaction of old runs into daily counts.
- Added: template `exppackagestats/wizard.tpl` (installations new and re-installations, wizard runs, requirements
  checks only, how runs ended, a chart of runs or installations per day, a table per version with sparklines; "No
  data yet" until the first report), fetch functions `wizard` and `wizard_stamp`, and the JSON
  `exppackagestats/json/setup-wizard`.
- Added: `bin/php/wizard.php` (`--create-tables`, `--rebuild`, `--add-url-wildcard`); `refresh.php` also compacts and
  rebuilds the wizard figures and creates their tables when missing.

## 1.0.0 (2026-12-12)

First release.

- Added: npm fetcher: every package one npm user maintains (registry search), its facts (latest version and date,
  description, license, unpacked size, repository) and its daily downloads since the first publish, read in chunks
  of at most 18 months; later runs read only the recent days. 429 answers are retried with Retry-After.
- Added: Packagist fetcher: every package of one vendor (with exclusions), its facts, its total installs and its
  daily installs; the day still being counted is never stored.
- Added: storage in the kernel's ezsite_data table (every node of a cluster reads the same copy) or in JSON files.
  A failed request keeps the stored figures and records since when runs have been failing.
- Added: templates `exppackagestats/combined.tpl`, `section.tpl` and `tiles.tpl`: headline tiles with the change
  against the period before, each source's share, an interactive chart (30 days, 90 days, a year or all; daily,
  weekly or monthly), a sortable and searchable table that switches to cards, sparklines, install commands with a
  copy button, top movers, and an "updated" note. Light and dark, the host design's tokens, no inline CSS.
- Added: the public read-only JSON view `exppackagestats/json/<source>`, cached with an ETag.
- Added: `bin/php/refresh.php` with `--dry-run` and `--check` (exit 1 after `FailingHours` of failures).
- Added: tests: the fetchers against recorded npm and Packagist answers, the view, the stores, and a render of the
  templates through the kernel.
- Updated: the JSON view leaves the output buffers alone, so it answers under Velocity.
