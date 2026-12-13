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

[AlertSettings]
# refresh.php --check exits 1 when a source has not finished a run cleanly for this many hours
FailingHours=24

*/ ?>
