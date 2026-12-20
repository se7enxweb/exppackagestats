<?php
/**
 * An HTTP client for the tests: answers from recorded npm and Packagist answers (tests/fixtures/<source>/index.json
 * maps each URL to its file). A URL that was not recorded fails like a 404; urls in $fail fail like a 503.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsFixtureHttp
{
    public $lastError = '';
    public $requests = 0;
    /** @var list<string> every URL asked for */
    public $asked = array();
    /** @var list<string> URL substrings that answer 503 */
    public $fail = array();
    private $map = array();
    private $dir;

    public function __construct( string $source )
    {
        $this->dir = __DIR__ . '/fixtures/' . $source;
        $this->map = json_decode( file_get_contents( $this->dir . '/index.json' ), true );
    }

    public function getJson( string $url, array $headers = array() ): ?array
    {
        $this->requests++;
        $this->asked[] = $url;
        $this->lastError = '';
        foreach ( $this->fail as $part )
        {
            if ( strpos( $url, $part ) !== false )
            {
                $this->lastError = "HTTP 503 from $url";
                return null;
            }
        }
        if ( !isset( $this->map[$url] ) )
        {
            $this->lastError = "HTTP 404 from $url";
            return null;
        }
        return json_decode( file_get_contents( $this->dir . '/' . $this->map[$url] ), true );
    }
}
