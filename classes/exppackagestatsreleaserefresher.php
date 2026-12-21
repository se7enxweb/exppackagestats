<?php
/**
 * Builds and stores the release catalog (bin/php/releases.php): reads [ReleaseSettings], asks Packagist and GitHub
 * through expPackageStatsReleaseCatalog and expPackageStatsGitHubReleases, and keeps the result in the store as the
 * source "releases" (ezsite_data rows exppackagestats_releases and exppackagestats_releases_view). A failed run keeps
 * what was stored before (last known good); pages only ever read the store.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsReleaseRefresher
{
    const SOURCE = 'releases';

    /** [ReleaseSettings] as the catalog's settings array (needs the kernel). */
    public static function settings(): array
    {
        $ini = eZINI::instance( 'exppackagestats.ini' );
        $get = function ( $name, $default = '' ) use ( $ini ) {
            return $ini->hasVariable( 'ReleaseSettings', $name ) ? $ini->variable( 'ReleaseSettings', $name ) : $default;
        };
        $pairs = function ( $name ) use ( $get ) {
            $out = array();
            foreach ( (array) $get( $name, array() ) as $item )
            {
                $p = explode( ';', (string) $item, 2 );
                if ( count( $p ) === 2 && $p[0] !== '' )
                {
                    $out[trim( $p[0] )] = trim( $p[1] );
                }
            }
            return $out;
        };
        $rules = array();
        foreach ( $pairs( 'FamilyRules' ) as $pattern => $family )
        {
            $rules[] = array( $pattern, $family );
        }
        return array(
            'enabled' => $get( 'Enabled', 'disabled' ) === 'enabled',
            'vendor' => $ini->hasVariable( 'packagistSettings', 'Vendor' ) ? (string) $ini->variable( 'packagistSettings', 'Vendor' ) : '',
            'api_url' => $ini->hasVariable( 'packagistSettings', 'ApiURL' ) ? (string) $ini->variable( 'packagistSettings', 'ApiURL' ) : 'https://packagist.org',
            'family_order' => $pairs( 'FamilyOrder' ),
            'family_rules' => $rules,
            'package_names' => $pairs( 'PackageNames' ),
            'constraints' => $pairs( 'Constraints' ),
            'date_lines' => (string) $get( 'DateLines', 'ignore' ),
            'package_order' => array_values( array_filter( (array) $get( 'PackageOrder', array() ) ) ),
            'line_names' => $pairs( 'LineNames' ),
            'line_notes' => $pairs( 'LineNotes' ),
            'hidden_packages' => array_values( array_filter( (array) $get( 'HiddenPackages', array() ) ) ),
            'hidden_lines' => array_values( array_filter( (array) $get( 'HiddenLines', array() ) ) ),
            'max_line_age_days' => (int) $get( 'MaxLineAgeDays', 540 ),
            'abandoned' => (string) $get( 'Abandoned', 'replace' ),
            'project_dir' => (string) $get( 'ProjectDirectory', 'my-project' ),
            'github_budget' => (int) $get( 'GitHubBudget', 50 ),
            'github_secret' => (string) $get( 'GitHubTokenSecret', '' ),
            'failing_hours' => (int) $get( 'FailingHours', 6 ),
        );
    }

    /**
     * One run. Returns the new catalog; stores it unless $dryRun. Packages whose metadata failed keep their stored
     * entry, so the page never loses a card because Packagist or GitHub had a bad minute.
     */
    public static function run( expPackageStatsStore $store, $http, array $settings, int $now, bool $dryRun = false, string $token = '' ): array
    {
        $previous = $store->load( self::SOURCE );
        $catalog = new expPackageStatsReleaseCatalog( $http, $settings );
        $doc = $catalog->build( $now, $previous );
        $github = new expPackageStatsGitHubReleases( $http, $token, (int) ( $settings['github_budget'] ?? 50 ) );
        $doc = $github->enrich( $doc, $previous );
        $doc['attempt_at'] = $now;
        $clean = count( $doc['errors'] ) === 0 && count( $doc['packages'] ) > 0;
        if ( !$clean )
        {
            // keep the time of the last clean run, so --check can tell how long it has been failing
            $doc['fetched_at'] = (int) ( $previous['fetched_at'] ?? 0 );
            $doc['failing_since'] = (int) ( $previous['failing_since'] ?? 0 ) ?: $now;
        }
        if ( count( $doc['packages'] ) === 0 && $previous )
        {
            $doc['packages'] = $previous['packages']; // nothing came back at all: last known good
        }
        $view = $catalog->view( $doc );
        if ( !$dryRun )
        {
            $store->save( self::SOURCE, $doc, $view );
        }
        return $doc + array( 'github_asked' => $github->asked );
    }

    /** The GitHub token from the kernel's secret store, or '' (never printed or logged). */
    public static function token( array $settings ): string
    {
        $name = (string) ( $settings['github_secret'] ?? '' );
        if ( $name === '' || !class_exists( 'expSecrets' ) )
        {
            return '';
        }
        $t = expSecrets::get( $name );
        return is_string( $t ) ? $t : '';
    }
}
