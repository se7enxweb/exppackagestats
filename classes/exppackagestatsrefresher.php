<?php
/**
 * One refresh run: for each source, fetch, build the view and store both. Used by bin/php/refresh.php.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsRefresher
{
    const SOURCES = array( 'npm', 'packagist' );

    private $store;
    private $http;
    private $settings;

    /**
     * @param array $settings array( 'npm' => [...], 'packagist' => [...], 'view' => [...] ), see settings()
     */
    public function __construct( expPackageStatsStore $store, $http, array $settings )
    {
        $this->store = $store;
        $this->http = $http;
        $this->settings = $settings;
    }

    /**
     * The settings of exppackagestats.ini as the fetchers and the view take them (needs the kernel).
     */
    public static function settings(): array
    {
        $ini = eZINI::instance( 'exppackagestats.ini' );
        $group = function ( $name ) use ( $ini ) {
            return $ini->hasGroup( $name ) ? $ini->group( $name ) : array();
        };
        $npm = $group( 'npmSettings' );
        $packagist = $group( 'packagistSettings' );
        $packagist['ExcludePackages'] = array_values( array_filter( (array) ( $packagist['ExcludePackages'] ?? array() ), 'strlen' ) );
        $general = $group( 'GeneralSettings' );
        return array(
            'general' => $general,
            'sources' => array_values( array_intersect( array_filter( (array) ( $general['Sources'] ?? self::SOURCES ), 'strlen' ), self::SOURCES ) ),
            'npm' => $npm,
            'packagist' => $packagist,
            'view' => $group( 'ViewSettings' ),
            'json' => $group( 'JsonSettings' ),
            'alert' => $group( 'AlertSettings' ),
        );
    }

    /**
     * @return array source => array( ok, packages, errors, requests, seconds, fetched_at, failing_since )
     */
    public function run( array $sources, int $now ): array
    {
        $out = array();
        foreach ( $sources as $source )
        {
            $started = microtime( true );
            $before = $this->http->requests ?? 0;
            $doc = $this->store->load( $source );
            if ( $source === 'npm' )
            {
                $fetcher = new expPackageStatsNpmFetcher( $this->http, (array) ( $this->settings['npm'] ?? array() ) );
                $doc = $fetcher->refresh( $doc ?? expPackageStatsNpmFetcher::emptyDocument(), $now );
            }
            elseif ( $source === 'packagist' )
            {
                $fetcher = new expPackageStatsPackagistFetcher( $this->http, (array) ( $this->settings['packagist'] ?? array() ) );
                $doc = $fetcher->refresh( $doc ?? expPackageStatsPackagistFetcher::emptyDocument(), $now );
            }
            else
            {
                continue;
            }
            $view = expPackageStatsView::build( $doc, (array) ( $this->settings['view'] ?? array() ) );
            $this->store->save( $source, $doc, $view );
            $out[$source] = array(
                'ok' => empty( $doc['errors'] ),
                'packages' => $view['package_count'],
                'total' => $view['totals']['total'],
                'end' => $view['end'],
                'errors' => $doc['errors'],
                'requests' => ( $this->http->requests ?? 0 ) - $before,
                'seconds' => round( microtime( true ) - $started, 1 ),
                'fetched_at' => $doc['fetched_at'],
                'failing_since' => $doc['failing_since'],
            );
        }
        return $out;
    }
}
