<?php
/**
 * Adds the GitHub release title and notes excerpt to the newest release of every line in the release catalog.
 *
 * A published tag never changes (project rule: tags and releases are permanent), so a release is asked for once
 * per repository and tag and kept in the catalog: later runs only ask GitHub for tags they have not seen. That keeps
 * a run far below the 60 requests an hour GitHub allows without a token; with the site's read-only token (the kernel
 * secret named in [ReleaseSettings] GitHubTokenSecret) it has 5000. The token is only ever sent to api.github.com,
 * never written to the page, the catalog or a log.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsGitHubReleases
{
    /** @var object getJson( string $url, array $headers = array() ): ?array */
    private $http;
    private $token;
    private $apiUrl;
    /** @var int requests left for this run */
    private $budget;
    public $asked = 0;

    public function __construct( $http, string $token = '', int $budget = 50, string $apiUrl = 'https://api.github.com' )
    {
        $this->http = $http;
        $this->token = $token;
        $this->budget = $budget;
        $this->apiUrl = rtrim( $apiUrl, '/' );
    }

    /**
     * @param array $catalog  the new catalog (expPackageStatsReleaseCatalog::build())
     * @param array|null $previous the stored one: releases already known are copied, not asked again
     */
    public function enrich( array $catalog, ?array $previous ): array
    {
        $known = array();
        foreach ( $previous['packages'] ?? array() as $p )
        {
            foreach ( $p['lines'] as $l )
            {
                if ( isset( $l['github'] ) )
                {
                    $known[( $p['repo'] ?? '' ) . '@' . $l['version']] = $l['github'];
                }
            }
        }
        foreach ( $catalog['packages'] as $name => $p )
        {
            if ( empty( $p['repo'] ) )
            {
                continue;
            }
            foreach ( $p['lines'] as $i => $l )
            {
                $key = $p['repo'] . '@' . $l['version'];
                if ( isset( $known[$key] ) )
                {
                    $catalog['packages'][$name]['lines'][$i]['github'] = $known[$key];
                    if ( strpos( (string) $known[$key]['url'], '/tree/' ) !== false )
                    {
                        $catalog['packages'][$name]['lines'][$i]['release_url'] = $known[$key]['url'];
                    }
                    continue;
                }
                if ( $this->budget <= 0 )
                {
                    continue; // asked on a later run
                }
                $this->budget--;
                $this->asked++;
                $headers = array( 'X-GitHub-Api-Version: 2022-11-28' );
                if ( $this->token !== '' )
                {
                    $headers[] = 'Authorization: Bearer ' . $this->token;
                }
                $r = $this->http->getJson( $this->apiUrl . '/repos/' . $p['repo'] . '/releases/tags/' . rawurlencode( $l['version'] ), $headers );
                if ( is_array( $r ) )
                {
                    $catalog['packages'][$name]['lines'][$i]['github'] = array(
                        'title' => self::title( (string) ( $r['name'] ?? '' ), $l['version'] ),
                        'excerpt' => self::excerpt( (string) ( $r['body'] ?? '' ) ),
                        'url' => (string) ( $r['html_url'] ?? '' ),
                        'published_at' => strtotime( (string) ( $r['published_at'] ?? '' ) ) ?: 0,
                    );
                }
                elseif ( strpos( (string) $this->http->lastError, '404' ) !== false )
                {
                    // a tag without a GitHub release: remembered (not asked again), linked to the tag's tree
                    $catalog['packages'][$name]['lines'][$i]['github'] = array( 'title' => '', 'excerpt' => '', 'published_at' => 0,
                        'url' => 'https://github.com/' . $p['repo'] . '/tree/' . rawurlencode( $l['version'] ) );
                    $catalog['packages'][$name]['lines'][$i]['release_url'] = $catalog['packages'][$name]['lines'][$i]['github']['url'];
                }
                // any other failure (rate limit, network): asked again on a later run
            }
        }
        return $catalog;
    }

    /** "v1.2.0.9 — Nexus 1.2 on ..." -> "Nexus 1.2 on ..." (the version is shown next to it already). */
    public static function title( string $name, string $version ): string
    {
        $t = preg_replace( '/^' . preg_quote( $version, '/' ) . '\s*[—:\-–]\s*/u', '', trim( $name ) );
        return $t === $version ? '' : (string) $t;
    }

    /** The first paragraph of the notes, as plain text, at most 280 characters. */
    public static function excerpt( string $body ): string
    {
        $body = preg_replace( '/^#+ .*$/m', '', str_replace( "\r", '', $body ) );
        foreach ( preg_split( '/\n\s*\n/', trim( (string) $body ) ) as $para )
        {
            $text = trim( preg_replace( '/\s+/', ' ', strip_tags( preg_replace( '/[`*_]|\[([^\]]*)\]\([^)]*\)/', '$1', $para ) ) ) );
            if ( $text !== '' )
            {
                return mb_strlen( $text ) > 280 ? rtrim( mb_substr( $text, 0, 277 ) ) . '...' : $text;
            }
        }
        return '';
    }
}
