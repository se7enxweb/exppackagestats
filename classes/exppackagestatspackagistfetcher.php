<?php
/**
 * Packagist: every package of one vendor, its facts, its install counts and its daily installs.
 *
 * Public endpoints only, no key:
 *   vendor list    <ApiURL>/packages/list.json?vendor=<vendor>                       the package names
 *   package        <ApiURL>/packages/<name>.json                                     facts, versions, total installs
 *   daily installs <ApiURL>/packages/<name>/stats/all.json?average=daily&from=<day>  one value per day
 *
 * All time is the total Packagist reports for the package; day, week and month windows come from the daily
 * series. As for npm, later runs read only the days after the stored end plus RefetchDays, and a failed request
 * keeps what was stored.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsPackagistFetcher
{
    private $http;
    private $settings;

    /**
     * @param expPackageStatsHttp $http
     * @param array $settings Vendor, ApiURL, ExcludePackages (list), RefetchDays
     */
    public function __construct( $http, array $settings )
    {
        $this->http = $http;
        $this->settings = $settings + array(
            'Vendor' => '',
            'ApiURL' => 'https://packagist.org',
            'ExcludePackages' => array(),
            'RefetchDays' => 3,
        );
    }

    public static function emptyDocument( string $owner = '' ): array
    {
        return array( 'source' => 'packagist', 'owner' => $owner, 'fetched_at' => 0, 'attempt_at' => 0, 'failing_since' => 0,
                      'errors' => array(), 'end' => '', 'packages' => array() );
    }

    public function refresh( array $doc, int $now ): array
    {
        $vendor = (string) $this->settings['Vendor'];
        $api = rtrim( (string) $this->settings['ApiURL'], '/' );
        $doc += self::emptyDocument( $vendor );
        $doc['owner'] = $vendor;
        $doc['attempt_at'] = $now;
        $errors = array();

        if ( $vendor === '' )
        {
            $errors[] = 'no vendor configured (exppackagestats.ini [packagistSettings] Vendor)';
            return $this->finish( $doc, $errors, $now );
        }
        $list = $this->http->getJson( $api . '/packages/list.json?vendor=' . rawurlencode( $vendor ) );
        if ( !is_array( $list ) || !isset( $list['packageNames'] ) || !is_array( $list['packageNames'] ) )
        {
            $errors[] = $this->http->lastError !== '' ? $this->http->lastError : 'no packageNames in the Packagist answer';
            return $this->finish( $doc, $errors, $now );
        }
        $exclude = array_map( 'strtolower', (array) $this->settings['ExcludePackages'] );
        $names = array();
        foreach ( $list['packageNames'] as $name )
        {
            if ( is_string( $name ) && !in_array( strtolower( $name ), $exclude, true ) )
            {
                $names[] = $name;
            }
        }
        sort( $names );
        foreach ( $doc['packages'] as $name => $package )
        {
            $doc['packages'][$name]['listed'] = in_array( $name, $names, true );
        }

        // Packagist lists today, still being counted: the last whole day is yesterday (UTC)
        $yesterday = gmdate( 'Y-m-d', $now - 86400 );
        $end = '';
        foreach ( $names as $name )
        {
            $package = $doc['packages'][$name] ?? array( 'series' => expPackageStatsSeries::emptySeries(), 'created' => '' );
            $package['name'] = $name;
            $package['listed'] = true;

            $answer = $this->http->getJson( $api . '/packages/' . $name . '.json' );
            if ( is_array( $answer ) && isset( $answer['package'] ) && is_array( $answer['package'] ) )
            {
                $package = array_merge( $package, $this->facts( $answer['package'], $name ) );
            }
            else
            {
                $errors[] = $this->http->lastError !== '' ? $this->http->lastError : "no package in the Packagist answer for $name";
                if ( !isset( $doc['packages'][$name] ) )
                {
                    continue;
                }
            }

            $from = $package['created'] !== '' ? $package['created'] : gmdate( 'Y-m-d', $now - 30 * 86400 );
            $stored = expPackageStatsSeries::endDay( $package['series'] );
            if ( $stored !== '' )
            {
                $from = max( $from, expPackageStatsSeries::addDays( $stored, -(int) $this->settings['RefetchDays'] ) );
            }
            $stats = $this->http->getJson( $api . '/packages/' . $name . '/stats/all.json?average=daily&from=' . $from );
            if ( is_array( $stats ) && isset( $stats['labels'] ) && is_array( $stats['labels'] ) )
            {
                $series = $stats['values'][$name] ?? ( is_array( $stats['values'] ?? null ) ? reset( $stats['values'] ) : array() );
                $values = array();
                foreach ( $stats['labels'] as $i => $day )
                {
                    if ( expPackageStatsSeries::isDay( $day ) && $day >= $from && $day <= $yesterday )
                    {
                        $values[$day] = (int) ( $series[$i] ?? 0 );
                    }
                }
                $package['series'] = expPackageStatsSeries::trimAfter( expPackageStatsSeries::put( $package['series'], $values ), $yesterday );
                $last = expPackageStatsSeries::endDay( $package['series'] );
                if ( $last > $end )
                {
                    $end = $last;
                }
            }
            else
            {
                $errors[] = $this->http->lastError !== '' ? $this->http->lastError : "no daily installs for $name";
            }
            $doc['packages'][$name] = $package;
        }
        uksort( $doc['packages'], 'strcmp' );
        if ( $end === '' )
        {
            $end = (string) ( $doc['end'] ?? '' );
        }
        $doc['end'] = $end;
        return $this->finish( $doc, $errors, $now );
    }

    private function facts( array $p, string $name ): array
    {
        $created = substr( (string) ( $p['time'] ?? '' ), 0, 10 );
        $latest = self::latestVersion( (array) ( $p['versions'] ?? array() ) );
        $license = '';
        if ( $latest !== null && !empty( $latest['license'] ) )
        {
            $license = implode( ' OR ', (array) $latest['license'] );
        }
        return array(
            'created' => expPackageStatsSeries::isDay( $created ) ? $created : '',
            'description' => trim( (string) ( $p['description'] ?? '' ) ),
            'url' => 'https://packagist.org/packages/' . $name,
            'repository' => preg_replace( '#\.git$#', '', (string) ( $p['repository'] ?? '' ) ),
            'version' => $latest !== null ? (string) $latest['version'] : '',
            'published' => $latest !== null && expPackageStatsSeries::isDay( substr( (string) ( $latest['time'] ?? '' ), 0, 10 ) ) ? substr( (string) $latest['time'], 0, 10 ) : '',
            'license' => $license,
            'size' => null,
            'total_reported' => (int) ( $p['downloads']['total'] ?? 0 ),
            'stars' => isset( $p['github_stars'] ) ? (int) $p['github_stars'] : null,
            'abandoned' => !empty( $p['abandoned'] ),
        );
    }

    /**
     * The newest release: the highest stable version, else the highest pre-release; branches (dev-*, *-dev) only
     * when there is nothing else.
     * @return array|null the version's entry
     */
    public static function latestVersion( array $versions ): ?array
    {
        $best = array( 'stable' => null, 'pre' => null, 'dev' => null );
        foreach ( $versions as $key => $entry )
        {
            if ( !is_array( $entry ) )
            {
                continue;
            }
            $entry['version'] = $entry['version'] ?? (string) $key;
            $version = (string) $entry['version'];
            $normal = (string) ( $entry['version_normalized'] ?? $version );
            if ( strpos( $version, 'dev-' ) === 0 || substr( $version, -4 ) === '-dev' )
            {
                $kind = 'dev';
            }
            elseif ( preg_match( '/-(alpha|beta|rc|a|b|p|pl|patch)/i', $normal ) )
            {
                $kind = 'pre';
            }
            else
            {
                $kind = 'stable';
            }
            $current = $best[$kind];
            if ( $current === null
                 || ( $kind === 'dev' ? strcmp( (string) ( $entry['time'] ?? '' ), (string) ( $current['time'] ?? '' ) ) > 0
                                      : version_compare( ltrim( $normal, 'vV' ), ltrim( (string) ( $current['version_normalized'] ?? $current['version'] ), 'vV' ), '>' ) ) )
            {
                $best[$kind] = $entry;
            }
        }
        return $best['stable'] ?? $best['pre'] ?? $best['dev'];
    }

    private function finish( array $doc, array $errors, int $now ): array
    {
        $doc['errors'] = array_slice( array_values( array_unique( array_filter( $errors ) ) ), 0, 10 );
        if ( $doc['errors'] )
        {
            if ( empty( $doc['failing_since'] ) )
            {
                $doc['failing_since'] = $now;
            }
        }
        else
        {
            $doc['failing_since'] = 0;
            $doc['fetched_at'] = $now;
        }
        return $doc;
    }
}
