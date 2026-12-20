<?php /* #?ini charset="utf-8"?

# exppackagestats: npm and Packagist download statistics, fetched by bin/php/refresh.php (run it from a timer),
# kept in ezsite_data, shown by the templates of design/standard/templates/exppackagestats and served as JSON by
# the view exppackagestats/json/<source>. Pages never ask npm or Packagist themselves.

[GeneralSettings]
# The sources refresh.php updates when no --source is given
Sources[]
Sources[]=npm
Sources[]=packagist
# Sent with every request to npm and Packagist
UserAgent=exppackagestats (+https://github.com/se7enxweb/exppackagestats)
# Seconds before a request gives up
Timeout=20
# Pause between two requests, in milliseconds
RequestDelayMs=250

[npmSettings]
# The npm user whose packages are counted (every package that user maintains); empty: npm is skipped
Maintainer=
SearchURL=https://registry.npmjs.org/-/v1/search
RegistryURL=https://registry.npmjs.org
DownloadsURL=https://api.npmjs.org/downloads
# npm answers at most 18 months per range request: older history is read in chunks of this many days
ChunkDays=540
# Days before the stored end that every run reads again (npm completes a day late now and then)
RefetchDays=3

[packagistSettings]
# The Packagist vendor whose packages are counted; empty: Packagist is skipped
Vendor=
ApiURL=https://packagist.org
# Packages of the vendor that are not counted or shown
ExcludePackages[]
RefetchDays=3

[StorageSettings]
# sitedata: rows of the ezsite_data table (every node of a cluster reads the same copy); file: JSON files
Backend=sitedata
# Backend=file only: the directory of the files (default <var dir>/exppackagestats)
FileDirectory=

[ViewSettings]
# How many packages are marked as top movers (largest gain of the last 7 days over the 7 before)
MoverCount=3
# A top mover has at least this many downloads in the last 7 days
MoverMinWeek=10
# Weeks in the sparkline of a package
SparkWeeks=12
# Characters of a description shown in a row
DescriptionLength=180

[JsonSettings]
# The public address of a source's JSON, %s the source; a site can map a nicer one to the view (a URL wildcard)
PublicURL=/exppackagestats/json/%s.json
# Cache-Control max-age of exppackagestats/json/<source>, in seconds
MaxAge=900

[WizardSettings]
# The reports of the Exponential setup wizard (kernel/setup, site.ini [SetupSettings] Telemetry), received by the
# view exppackagestats/wizard and counted per run (expPackageStatsWizard). disabled: every report gets 403.
Enabled=enabled
# A report is a few fields; larger posts get 413
MaxBodyBytes=1024
# Limits of the receiver, counted from the stored runs (no address is kept): new runs per minute, reports per
# minute over all runs, reports of one run
NewRunsPerMinute=60
ReportsPerMinute=600
MaxEventsPerRun=400
# Per-run records are kept this many days, then folded into daily (installs) and monthly (upgrades) totals and
# deleted: 1095 = 3 years (owner, 2026-12-13); extend to 1825 to 4383 for 5 to 12 years
KeepRunDays=1095
# The view is rebuilt after reports at most every this many seconds (and by refresh.php)
RebuildSeconds=30
# Weeks in the sparkline of a version
SparkWeeks=12
# The ezsite_data row of an external store's view to show instead of this extension's own store, e.g.
# expinstaller_runs_view (install.exponential.earth/api/v1/telemetry, extension expinstaller: the one call-in
# address of every install path). Set: the receiver exppackagestats/wizard answers 410 and refresh.php leaves
# the own store alone. Empty: this extension's own receiver and store (1.0.1).
ViewSiteData=

[ReleaseSettings]
# The release catalog (bin/php/releases.php, from a timer): the newest release of every line of every package of
# [packagistSettings] Vendor, grouped by product family, for the download cards (template
# exppackagestats/releases.tpl) and the custom tag exp_latest. Packages, lines and the "latest" of each line are
# found by themselves; the settings below only hold overrides. A site sets them in its own exppackagestats.ini.
# Empty Vendor in [packagistSettings]: no catalog.
Enabled=disabled
# Lines whose newest release is older than this many days are left out (old upstream tags carried over by a fork);
# 0 shows every line
MaxLineAgeDays=540
# Abandoned packages (Packagist's flag): replace = shown with a pointer to the replacement, hide = left out
Abandoned=replace
# Date-style upstream tags (v2017.12.0.1, from before a fork took over the package) next to semver lines: ignore
# (default; Packagist calls them the highest version, but they are not the package's releases) or keep
DateLines=ignore
# The operator of the install command per package: package;^ (default ~, which keeps a project on its line)
Constraints[]
# The directory name in create-project commands
ProjectDirectory=my-project
# Families in page order: id;display name. A package names its family in composer.json extra.exponential.family,
# else the first matching FamilyRules entry decides, else its Composer type (extensions, projects, libraries).
FamilyOrder[]
# Rules: fnmatch pattern on the package name;family id. First match wins.
FamilyRules[]
# Order of packages inside a family: fnmatch patterns, earlier first (the rest by display name)
PackageOrder[]
# Display names: package;name and "package line";name (a line is the first two parts of a version: 2.5, 0.0)
PackageNames[]
LineNames[]
# A short note shown with a line: "package line";text (e.g. a known install limit until the next release).
# "package line@version";text shows it only while that version (or an older one) is the line's newest release.
LineNotes[]
# Hidden: package patterns, and "package line" entries; "package line@version" hides the line only while that
# version (or an older one) is its newest release, so the next release shows by itself
HiddenPackages[]
HiddenLines[]
# GitHub release titles and notes: asked once per repository and tag (tags never change). Requests per run, and the
# kernel secret store entry (expSecrets) holding a read-only GitHub token, e.g. appstore_github_token; empty:
# anonymous (60 an hour)
GitHubBudget=50
GitHubTokenSecret=
# refresh.php --check: alert when the catalog has not been built cleanly for this many hours
FailingHours=6

[AlertSettings]
# refresh.php --check exits 1 when a source has not finished a run cleanly for this many hours
FailingHours=24

*/ ?>
