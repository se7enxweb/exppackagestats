<?php
/**
 * npm: every package one maintainer keeps, its facts and its daily downloads since its first publish.
 *
 * Public endpoints only, no key:
 *   registry search   <SearchURL>?text=maintainer:<name>&size=250&from=<n>   the packages (paged)
 *   packument         <RegistryURL>/<name, the / of a scope as %2f>            first publish, unpacked size, license
 *   downloads point   <DownloadsURL>/point/last-day/<name>                     the last day npm has counted
 *   downloads range   <DownloadsURL>/range/<from>:<to>/<name>                  daily counts, 18 months at most a request
 *
 * The first run reads each package's history from its first publish in chunks of ChunkDays; later runs read only
 * the days after the stored end, plus RefetchDays before it (npm completes a day late now and then). A package's
 * packument is read again only when its version changed. A failed request keeps what was stored and is listed in
 * the document's errors; failing_since says since when runs have not finished cleanly.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsNpmFetcher
{
    private $http;
    private $settings;

    /**
     * @param expPackageStatsHttp $http anything with getJson( url ): ?array and a public lastError
     * @param array $settings Maintainer, SearchURL, RegistryURL, DownloadsURL, ChunkDays, RefetchDays
     */
    public function __construct( $http, array $settings )
    {
        $this->http = $http;
        $this->settings = $settings + array(
            'Maintainer' => '',
            'SearchURL' => 'https://registry.npmjs.org/-/v1/search',
            'RegistryURL' => 'https://registry.npmjs.org',
            'DownloadsURL' => 'https://api.npmjs.org/downloads',
            'ChunkDays' => 540,
            'RefetchDays' => 3,
        );
    }

    public static function emptyDocument( string $owner = '' ): array
    {
        return array( 'source' => 'npm', 'owner' => $owner, 'fetched_at' => 0, 'attempt_at' => 0, 'failing_since' => 0,
                      'errors' => array(), 'end' => '', 'packages' => array() );
    }

    /**
     * Brings a stored document up to date. Never throws for a remote failure: it is recorded in the document.
     * @param int $now the time of the run (tests pass a fixed one)
     */
    public function refresh( array $doc, int $now ): array
    {
        $owner = (string) $this->settings['Maintainer'];
        $doc += self::emptyDocument( $owner );
        $doc['owner'] = $owner;
        $doc['attempt_at'] = $now;
        $errors = array();

        $found = $this->search( $owner, $errors );
        if ( $found === null )
        {
            return $this->finish( $doc, $errors, $now );
        }

        $yesterday = gmdate( 'Y-m-d', $now - 86400 );
        $end = '';
        $names = array_keys( $found );
        if ( $names )
        {
            $point = $this->http->getJson( rtrim( $this->settings['DownloadsURL'], '/' ) . '/point/last-day/' . $names[0] );
            if ( is_array( $point ) && expPackageStatsSeries::isDay( $point['end'] ?? null ) )
            {
                $end = $point['end'];
            }
            else
            {
                $errors[] = $this->http->lastError !== '' ? $this->http->lastError : 'no last day in the npm answer';
            }
        }
        if ( $end === '' )
        {
            $end = $yesterday;
        }

        foreach ( $doc['packages'] as $name => $package )
        {
            $doc['packages'][$name]['listed'] = isset( $found[$name] );
        }

        foreach ( $found as $name => $hit )
        {
            $old = $doc['packages'][$name] ?? array( 'series' => expPackageStatsSeries::emptySeries(), 'created' => '', 'size' => null, 'version' => '' );
            $package = array_merge( $old, $this->factsFromSearch( $hit ) );
            $package['listed'] = true;

            if ( $old['created'] === '' || $old['version'] !== $package['version'] || !array_key_exists( 'size', $old ) )
            {
                $packument = $this->http->getJson( rtrim( $this->settings['RegistryURL'], '/' ) . '/' . str_replace( '/', '%2f', $name ) );
                if ( is_array( $packument ) )
                {
                    $package = array_merge( $package, $this->factsFromPackument( $packument, $package['version'] ) );
                }
                else
                {
                    $errors[] = $this->http->lastError;
                }
            }
            if ( $package['created'] === '' )
            {
                $package['created'] = $package['published'] !== '' ? $package['published'] : $end;
            }

            $from = $package['created'];
            $stored = expPackageStatsSeries::endDay( $package['series'] );
            if ( $stored !== '' )
            {
                $from = max( $from, expPackageStatsSeries::addDays( $stored, -(int) $this->settings['RefetchDays'] ) );
            }
            foreach ( expPackageStatsSeries::chunks( $from, $end, (int) $this->settings['ChunkDays'] ) as $range )
            {
                $answer = $this->http->getJson( rtrim( $this->settings['DownloadsURL'], '/' ) . "/range/{$range[0]}:{$range[1]}/" . $name );
                if ( !is_array( $answer ) || !isset( $answer['downloads'] ) || !is_array( $answer['downloads'] ) )
                {
                    $errors[] = $this->http->lastError !== '' ? $this->http->lastError : "no downloads for $name";
                    break;
                }
                $values = array();
                foreach ( $answer['downloads'] as $row )
                {
                    if ( isset( $row['day'] ) && expPackageStatsSeries::isDay( $row['day'] ) )
                    {
                        $values[$row['day']] = (int) ( $row['downloads'] ?? 0 );
                    }
                }
                // a day npm has not counted yet comes back as 0 at the end of a range: never store past $end
                $package['series'] = expPackageStatsSeries::put( $package['series'], $values );
            }
            $doc['packages'][$name] = $package;
        }
        uksort( $doc['packages'], 'strcmp' );
        $doc['end'] = $end;
        return $this->finish( $doc, $errors, $now );
    }

    /** @return array<string,array>|null name => search object; null when the search failed */
    private function search( string $owner, array &$errors ): ?array
    {
        if ( $owner === '' )
        {
            $errors[] = 'no maintainer configured (exppackagestats.ini [npmSettings] Maintainer)';
            return null;
        }
        $found = array();
        $from = 0;
        do
        {
            $url = $this->settings['SearchURL'] . '?text=' . rawurlencode( 'maintainer:' . $owner ) . '&size=250&from=' . $from;
            $answer = $this->http->getJson( $url );
            if ( !is_array( $answer ) || !isset( $answer['objects'] ) || !is_array( $answer['objects'] ) )
            {
                $errors[] = $this->http->lastError !== '' ? $this->http->lastError : 'no objects in the npm search answer';
                return null;
            }
            foreach ( $answer['objects'] as $object )
            {
                $name = $object['package']['name'] ?? '';
                if ( !is_string( $name ) || $name === '' )
                {
                    continue;
                }
                // the search matches on text: keep only packages this maintainer really maintains
                $maintainers = array();
                foreach ( (array) ( $object['package']['maintainers'] ?? array() ) as $m )
                {
                    $maintainers[] = strtolower( (string) ( $m['username'] ?? '' ) );
                }
                if ( $maintainers && !in_array( strtolower( $owner ), $maintainers, true ) )
                {
                    continue;
                }
                $found[$name] = $object;
            }
            $total = (int) ( $answer['total'] ?? 0 );
            $from += 250;
        }
        while ( $from < $total && $from < 5000 );
        return $found;
    }

    private function factsFromSearch( array $object ): array
    {
        $p = $object['package'];
        $links = (array) ( $p['links'] ?? array() );
        $name = (string) $p['name'];
        return array(
            'name' => $name,
            'version' => (string) ( $p['version'] ?? '' ),
            'published' => expPackageStatsSeries::isDay( substr( (string) ( $p['date'] ?? '' ), 0, 10 ) ) ? substr( (string) $p['date'], 0, 10 ) : '',
            'description' => trim( (string) ( $p['description'] ?? '' ) ),
            'license' => (string) ( $p['license'] ?? '' ),
            'url' => (string) ( $links['npm'] ?? 'https://www.npmjs.com/package/' . $name ),
            'repository' => self::normalizeRepository( (string) ( $links['repository'] ?? '' ) ),
            'homepage' => (string) ( $links['homepage'] ?? '' ),
        );
    }

    private function factsFromPackument( array $packument, string $version ): array
    {
        $facts = array();
        $created = substr( (string) ( $packument['time']['created'] ?? '' ), 0, 10 );
        if ( expPackageStatsSeries::isDay( $created ) )
        {
            $facts['created'] = $created;
        }
        if ( $version === '' )
        {
            $version = (string) ( $packument['dist-tags']['latest'] ?? '' );
            $facts['version'] = $version;
        }
        $published = substr( (string) ( $packument['time'][$version] ?? '' ), 0, 10 );
        if ( expPackageStatsSeries::isDay( $published ) )
        {
            $facts['published'] = $published;
        }
        $manifest = (array) ( $packument['versions'][$version] ?? array() );
        $facts['size'] = isset( $manifest['dist']['unpackedSize'] ) ? (int) $manifest['dist']['unpackedSize'] : null;
        $license = $manifest['license'] ?? ( $packument['license'] ?? '' );
        if ( is_string( $license ) && $license !== '' )
        {
            $facts['license'] = $license;
        }
        if ( isset( $manifest['repository'] ) )
        {
            $repo = is_array( $manifest['repository'] ) ? (string) ( $manifest['repository']['url'] ?? '' ) : (string) $manifest['repository'];
            if ( $repo !== '' )
            {
                $facts['repository'] = self::normalizeRepository( $repo );
            }
        }
        return $facts;
    }

    /** git+https://github.com/a/b.git, git://..., github:a/b -> https://github.com/a/b */
    public static function normalizeRepository( string $url ): string
    {
        $url = trim( $url );
        if ( $url === '' )
        {
            return '';
        }
        if ( preg_match( '#^github:([\w.-]+/[\w.-]+)$#', $url, $m ) )
        {
            $url = 'https://github.com/' . $m[1];
        }
        $url = preg_replace( '#^git\+#', '', $url );
        $url = preg_replace( '#^(git|ssh)://(git@)?#', 'https://', $url );
        $url = preg_replace( '#^git@([^:]+):#', 'https://$1/', $url );
        $url = preg_replace( '#\.git$#', '', $url );
        return preg_match( '#^https?://#', $url ) ? $url : '';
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
