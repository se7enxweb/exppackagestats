<?php
/**
 * The release catalog: the newest release of every line of every package of a Packagist vendor, grouped by product
 * family, for the download cards and for "latest version of X" anywhere in a page.
 *
 * Near-zero upkeep by design:
 *  - packages are discovered (packages/list.json?vendor=<vendor>), each one read from its p2 metadata
 *    (repo.packagist.org/p2/<name>.json: version, time, require.php, type, source, abandoned, extra);
 *  - the family comes from the package's own composer.json (extra.exponential.family), else the first rule of
 *    [ReleaseSettings] FamilyRules that matches the name, else its Composer type;
 *  - a line is the first two parts of a version (2.5.32.1 -> 2.5, 0.0.0.8 -> 0.0) or extra.exponential.line;
 *    the newest stable version of each line is its latest; lines without a release for MaxLineAgeDays are left
 *    out (old upstream tags carried over by a fork); abandoned packages are hidden or point to their replacement;
 *  - settings only hold overrides: display names, the order of families, hidden packages and lines;
 *  - a run after the first one reads only what changed: Packagist's metadata changes feed
 *    (metadata/changes.json?since=<timestamp of the last run>) names the packages updated since, and only those of
 *    the vendor are read again; a full run (every package) happens when FullEveryHours has passed or the feed fails.
 * A package whose metadata cannot be read keeps its previous entry (last known good).
 *
 * Plain PHP, no kernel: the refresher and the tests give it the HTTP client and the settings.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsReleaseCatalog
{
    /** @var object getJson( string $url ): ?array, $lastError */
    private $http;
    /** @var array */
    private $s;
    /** @var list<string> */
    public $errors = array();

    public function __construct( $http, array $settings )
    {
        $this->http = $http;
        $this->s = $settings + array(
            'vendor' => '',
            'api_url' => 'https://packagist.org',
            'repo_url' => 'https://repo.packagist.org',
            'family_order' => array(),        // family id => display name, in page order
            'family_rules' => array(),        // list of array( pattern (fnmatch on the package name), family id )
            'package_names' => array(),       // package => display name
            'package_order' => array(),       // fnmatch patterns: packages matching an earlier one come first in a family
            'line_names' => array(),          // "package line" => display name (e.g. "se7enxweb/exponential-platform-dxp 0.0" => "DXP 5.x")
            'line_notes' => array(),          // "package line" => a short note shown with the line (e.g. "Installs on PHP 7.4");
                                              // "package line@version": only while that version is the line's latest

            'hidden_packages' => array(),     // patterns
            'hidden_lines' => array(),        // "package line", or "package line@version": hidden only while that version
                                              // (or an older one) is the line's latest, so a fixed release shows by itself
            'max_line_age_days' => 540,
            'abandoned' => 'replace',         // replace: show with the replacement; hide: leave out
            'project_dir' => 'my-project',
            'full_every_hours' => 24,
            'constraints' => array(),         // package => operator of the install command: "~" (default) or "^"
            'date_lines' => 'ignore',         // date-style upstream tags (v2017.12.0.1): ignore when the package has
                                              // semver lines too; "keep" treats them as lines
        );
    }

    /**
     * @param array|null $previous the stored catalog (packages keep their entry when their metadata fails)
     * @return array array( 'fetched_at', 'errors', 'packages' => name => entry )
     */
    public function build( int $now, ?array $previous = null ): array
    {
        $this->errors = array();
        $old = $previous['packages'] ?? array();
        $api = rtrim( $this->s['api_url'], '/' );
        $full = !$previous || $now - (int) ( $previous['full_at'] ?? 0 ) >= $this->s['full_every_hours'] * 3600
                || empty( $previous['changes_since'] );
        $changed = null;
        $since = 0;
        if ( !$full )
        {
            $feed = $this->http->getJson( $api . '/metadata/changes.json?since=' . $previous['changes_since'] );
            if ( is_array( $feed ) && isset( $feed['actions'] ) && !isset( $feed['error'] ) )
            {
                $changed = array();
                foreach ( $feed['actions'] as $a )
                {
                    $n = preg_replace( '/~dev$/', '', (string) ( $a['package'] ?? '' ) );
                    if ( strpos( $n, $this->s['vendor'] . '/' ) === 0 )
                    {
                        $changed[$n] = true;
                    }
                }
                $since = (int) ( $feed['timestamp'] ?? 0 );
            }
            else
            {
                $full = true; // the feed refused the old timestamp or failed: read everything
            }
        }
        if ( $full )
        {
            // the timestamp to ask the feed from next time, taken before the full read so nothing falls between
            // (asked with "since" = now: Packagist answers 400 without it, 200 with no actions and its timestamp with it)
            $probe = $this->http->getJson( $api . '/metadata/changes.json?since=' . ( $now * 10000 ) );
            $since = (int) ( $probe['timestamp'] ?? 0 );
            $list = $this->http->getJson( $api . '/packages/list.json?vendor=' . rawurlencode( $this->s['vendor'] ) );
            $names = is_array( $list ) && isset( $list['packageNames'] ) ? $list['packageNames'] : null;
            if ( $names === null )
            {
                $this->errors[] = 'package list: ' . $this->http->lastError;
                $names = array_keys( $old );
            }
        }
        else
        {
            $names = array_keys( $old + $changed );
        }
        $packages = array();
        foreach ( $names as $name )
        {
            if ( !$full && !isset( $changed[$name] ) && isset( $old[$name] ) )
            {
                $packages[$name] = $old[$name]; // unchanged since the last run
                continue;
            }
            if ( $this->matchesAny( $name, $this->s['hidden_packages'] ) )
            {
                continue;
            }
            $doc = $this->http->getJson( rtrim( $this->s['repo_url'], '/' ) . '/p2/' . $name . '.json' );
            if ( !is_array( $doc ) || !isset( $doc['packages'][$name] ) )
            {
                $this->errors[] = "$name: " . $this->http->lastError;
                if ( isset( $old[$name] ) )
                {
                    $packages[$name] = $old[$name] + array( 'stale_since' => $old[$name]['stale_since'] ?? $now );
                }
                continue;
            }
            $entry = $this->package( $name, self::expand( $doc['packages'][$name] ), $now );
            if ( $entry !== null )
            {
                $packages[$name] = $entry;
            }
        }
        ksort( $packages );
        return array( 'fetched_at' => $now, 'errors' => $this->errors, 'full_at' => $full ? $now : (int) ( $previous['full_at'] ?? 0 ),
                      'changes_since' => $since ?: (int) ( $previous['changes_since'] ?? 0 ), 'full' => $full, 'packages' => $packages );
    }

    /** p2 metadata is minified: each version lists only what changed since the one before; "__unset" removes a key. */
    public static function expand( array $versions ): array
    {
        $out = array();
        $prev = array();
        foreach ( $versions as $v )
        {
            $cur = $prev;
            foreach ( $v as $k => $val )
            {
                if ( $val === '__unset' )
                {
                    unset( $cur[$k] );
                }
                else
                {
                    $cur[$k] = $val;
                }
            }
            $out[] = $cur;
            $prev = $cur;
        }
        return $out;
    }

    /** "v2.5.32.1" -> "2.5"; null for development and pre-release versions. */
    public static function lineOf( string $version ): ?string
    {
        $v = ltrim( $version, 'vV' );
        if ( !preg_match( '/^(\d+)\.(\d+)(?:\.\d+)*$/', $v, $m ) )
        {
            return null;
        }
        return $m[1] . '.' . $m[2];
    }

    private function package( string $name, array $versions, int $now ): ?array
    {
        if ( !$versions )
        {
            return null;
        }
        $newest = $versions[0];
        $abandoned = $newest['abandoned'] ?? false;
        if ( $abandoned !== false && $this->s['abandoned'] === 'hide' )
        {
            return null;
        }
        $extra = is_array( $newest['extra']['exponential'] ?? null ) ? $newest['extra']['exponential'] : array();
        $type = (string) ( $newest['type'] ?? 'library' );
        $lines = array();
        $seen = array();
        foreach ( $versions as $v )
        {
            $line = isset( $v['extra']['exponential']['line'] ) ? (string) $v['extra']['exponential']['line'] : self::lineOf( (string) $v['version'] );
            if ( $line === null || isset( $seen[$line] ) )
            {
                continue;
            }
            $seen[$line] = true; // the first (newest) version of a line decides; older ones never stand in for it
            if ( self::lookup( $this->s['hidden_lines'], "$name $line", (string) $v['version'] ) !== null )
            {
                continue;
            }
            $time = strtotime( (string) ( $v['time'] ?? '' ) ) ?: 0;
            if ( $this->s['max_line_age_days'] > 0 && $time > 0 && $now - $time > $this->s['max_line_age_days'] * 86400 )
            {
                continue;
            }
            $lines[$line] = $this->release( $name, $type, $line, $v, $time );
        }
        if ( !$lines )
        {
            return null;
        }
        // date-style upstream tags (first part a year, v2017.12.0.1) outrank every semver line by version, and
        // Packagist calls them the highest; when the package has semver lines, they are not this package's releases
        if ( $this->s['date_lines'] === 'ignore' )
        {
            $semver = array_filter( array_keys( $lines ), function ( $l ) { return (int) $l < 1000; } );
            if ( $semver )
            {
                $lines = array_intersect_key( $lines, array_flip( $semver ) );
            }
        }
        // the newest line by version comes first; it carries the "latest" badge of the package
        uksort( $lines, function ( $a, $b ) { return version_compare( $b . '.0', $a . '.0' ); } );
        $first = array_key_first( $lines );
        $lines[$first]['newest_line'] = true;
        $repo = self::githubRepo( $newest['source']['url'] ?? '' );
        return array(
            'name' => $name,
            'display' => $this->s['package_names'][$name] ?? ( $extra['name'] ?? $name ),
            'description' => (string) ( $newest['description'] ?? '' ),
            'type' => $type,
            'family' => $this->familyOf( $name, $type, $extra ),
            'abandoned' => $abandoned === false ? false : ( is_string( $abandoned ) && $abandoned !== '' ? $abandoned : true ),
            'repo' => $repo,
            'packagist_url' => 'https://packagist.org/packages/' . $name,
            'lines' => array_values( $lines ),
        );
    }

    private function release( string $name, string $type, string $line, array $v, int $time ): array
    {
        $version = (string) $v['version'];
        $require = is_array( $v['require'] ?? null ) ? $v['require'] : array();
        $op = ( $this->s['constraints'][$name] ?? '~' ) === '^' ? '^' : '~';
        $constraint = $op . ltrim( $version, 'vV' );
        $command = $type === 'project'
            ? "composer create-project $name:$constraint " . $this->s['project_dir']
            : "composer require $name:$constraint";
        $repo = self::githubRepo( $v['source']['url'] ?? '' );
        return array(
            'line' => $line,
            'line_name' => $this->s['line_names']["$name $line"] ?? $line,
            'note' => (string) ( self::lookup( $this->s['line_notes'], "$name $line", $version ) ?? '' ),
            'version' => $version,
            'time' => $time,
            'php' => (string) ( $require['php'] ?? '' ),
            'php_range' => self::phpRange( (string) ( $require['php'] ?? '' ) ),
            'synergy' => (string) ( $require['se7enxweb/synergy'] ?? '' ),
            // what a line is built on, for the matrix: the DXP metapackage and Legacy Bridge (the Exponential 6 kernel)
            'dxp' => (string) ( $require['se7enxweb/exponential-platform-dxp'] ?? '' ),
            'bridge' => (string) ( $require['se7enxweb/legacy-bridge'] ?? '' ),
            'reference' => (string) ( $v['source']['reference'] ?? '' ),
            'command' => $command,
            'release_url' => $repo ? "https://github.com/$repo/releases/tag/" . rawurlencode( $version ) : '',
            'newest_line' => false,
        );
    }

    private function familyOf( string $name, string $type, array $extra ): string
    {
        if ( isset( $extra['family'] ) && is_string( $extra['family'] ) && $extra['family'] !== '' )
        {
            return $extra['family'];
        }
        foreach ( $this->s['family_rules'] as $rule )
        {
            if ( fnmatch( $rule[0], $name ) )
            {
                return $rule[1];
            }
        }
        return $type === 'exponential-extension' || $type === 'ezpublish-legacy-extension' ? 'extensions' : ( $type === 'project' ? 'projects' : 'libraries' );
    }

    private function matchesAny( string $name, array $patterns ): bool
    {
        foreach ( $patterns as $p )
        {
            if ( fnmatch( $p, $name ) )
            {
                return true;
            }
        }
        return false;
    }

    /**
     * The entry of a settings list for "package line" at $version: a list of keys, or key => value. A key
     * "package line@limit" applies only while $version is not newer than limit, so the entry ends by itself with the
     * next release. Returns the value (true for a plain list), or null when no entry applies.
     */
    public static function lookup( array $entries, string $key, string $version )
    {
        foreach ( $entries as $k => $val )
        {
            $entry = is_int( $k ) ? (string) $val : (string) $k;
            $value = is_int( $k ) ? true : $val;
            $limit = '';
            if ( strpos( $entry, '@' ) !== false )
            {
                list( $entry, $limit ) = explode( '@', $entry, 2 );
            }
            if ( trim( $entry ) !== $key )
            {
                continue;
            }
            if ( $limit === '' || version_compare( ltrim( $version, 'vV' ), ltrim( trim( $limit ), 'vV' ), '<=' ) )
            {
                return $value;
            }
        }
        return null;
    }

    /**
     * A PHP constraint for people: "^7.4 || ^8.0 || ... || ^8.7" -> "7.4 to 8.7", ">=8.4" or "^8.4" -> "8.4 or later",
     * "^7.4 || ^8.0" -> "7.4 or later"; anything else is returned as it is.
     */
    public static function phpRange( string $c ): string
    {
        $c = trim( $c );
        if ( preg_match( '/^(?:>=\s*|\^)(\d+\.\d+)(?:\.\d+)?$/', $c, $m ) )
        {
            return $m[1] . ' or later';
        }
        $parts = preg_split( '/\s*\|\|?\s*/', $c );
        $mins = array();
        foreach ( $parts as $part )
        {
            if ( !preg_match( '/^(?:\^|~)(\d+)\.(\d+)(?:\.\d+)?$/', $part, $m ) )
            {
                return $c;
            }
            $mins[] = $m[1] . '.' . $m[2];
        }
        if ( !$mins )
        {
            return $c;
        }
        usort( $mins, 'version_compare' );
        $low = $mins[0];
        $high = end( $mins );
        // a lone "^8.0" at the top means every 8.x: open-ended
        if ( count( $mins ) === 1 || substr( $high, -2 ) === '.0' )
        {
            return $low . ' or later';
        }
        return $low . ' to ' . $high;
    }

    /** "https://github.com/se7enxweb/synergy.git" -> "se7enxweb/synergy"; '' when the source is not on GitHub. */
    public static function githubRepo( string $url ): string
    {
        return preg_match( '#github\.com[/:]([^/]+/[^/]+?)(?:\.git)?/?$#', $url, $m ) ? $m[1] : '';
    }

    /**
     * What the page shows: families in the configured order (unknown families after them, by name), packages by
     * display name, each with its lines newest first.
     */
    public function view( array $catalog ): array
    {
        $families = array();
        foreach ( $this->s['family_order'] as $id => $label )
        {
            $families[$id] = array( 'id' => $id, 'name' => $label, 'packages' => array() );
        }
        foreach ( $catalog['packages'] ?? array() as $p )
        {
            $id = $p['family'];
            if ( !isset( $families[$id] ) )
            {
                $families[$id] = array( 'id' => $id, 'name' => ucfirst( str_replace( '-', ' ', $id ) ), 'packages' => array() );
            }
            $families[$id]['packages'][] = $p;
        }
        foreach ( $families as $id => $f )
        {
            if ( !$f['packages'] )
            {
                unset( $families[$id] );
                continue;
            }
            $order = $this->s['package_order'];
            $rank = function ( $name ) use ( $order ) {
                foreach ( $order as $i => $pattern ) { if ( fnmatch( $pattern, $name ) ) { return $i; } }
                return count( $order );
            };
            usort( $families[$id]['packages'], function ( $a, $b ) use ( $rank ) {
                return ( $rank( $a['name'] ) <=> $rank( $b['name'] ) ) ?: strcasecmp( $a['display'], $b['display'] );
            } );
        }
        return array( 'fetched_at' => (int) ( $catalog['fetched_at'] ?? 0 ), 'errors' => count( $catalog['errors'] ?? array() ),
                      'families' => array_values( $families ) );
    }

    /** The release of one line (or the newest line) of one package, or null. */
    public static function latest( array $catalog, string $name, string $line = '' ): ?array
    {
        $p = $catalog['packages'][$name] ?? null;
        if ( !$p )
        {
            return null;
        }
        foreach ( $p['lines'] as $l )
        {
            if ( $line === '' ? $l['newest_line'] : $l['line'] === $line )
            {
                return $l + array( 'package' => $name, 'display' => $p['display'], 'packagist_url' => $p['packagist_url'] );
            }
        }
        return null;
    }
}
