# Changelog

## 1.0.1 (unreleased)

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
