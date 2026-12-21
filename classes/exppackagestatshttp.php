<?php
/**
 * The HTTP client of the fetchers: GET a public JSON document. No keys, no cookies; plain PHP with curl.
 * Tests replace it with a client that answers from recorded files (tests/unit/expPackageStatsFixtureHttp).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsHttp
{
    /** @var string */
    public $lastError = '';

    /** @var int number of requests sent */
    public $requests = 0;

    private $userAgent;
    private $timeout;
    private $delayMs;

    public function __construct( string $userAgent = 'exppackagestats (+https://github.com/se7enxweb/exppackagestats)', int $timeout = 20, int $delayMs = 250 )
    {
        $this->userAgent = $userAgent;
        $this->timeout = $timeout;
        $this->delayMs = $delayMs;
    }

    /** Waits between attempts (a test can make it instant). */
    protected function sleeper( int $seconds ): void
    {
        sleep( $seconds );
    }

    /**
     * @param list<string> $headers extra request headers (the GitHub token of the release catalog); never logged
     * @return array|null the decoded document, null on any failure ($lastError says why)
     */
    public function getJson( string $url, array $headers = array() ): ?array
    {
        $this->lastError = '';
        if ( $this->delayMs > 0 && $this->requests > 0 )
        {
            usleep( $this->delayMs * 1000 );
        }
        $this->requests++;
        $attempts = 4;
        for ( $try = 1; $try <= $attempts; $try++ )
        {
            $retryAfter = 0;
            $ch = curl_init( $url );
            curl_setopt_array( $ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_ENCODING => '',
                CURLOPT_HTTPHEADER => array_merge( array( 'Accept: application/json', 'User-Agent: ' . $this->userAgent ), $headers ),
                CURLOPT_HEADERFUNCTION => function ( $ch, $line ) use ( &$retryAfter ) {
                    if ( preg_match( '/^Retry-After:\s*(\d+)/i', $line, $m ) )
                    {
                        $retryAfter = (int) $m[1];
                    }
                    return strlen( $line );
                },
            ) );
            $body = curl_exec( $ch );
            $code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
            $error = curl_error( $ch );
            unset( $ch ); // curl_close() is a no-op since PHP 8.0 and deprecated in 8.5
            if ( $code === 200 && is_string( $body ) && $body !== '' )
            {
                $data = json_decode( $body, true );
                if ( is_array( $data ) )
                {
                    return $data;
                }
                $this->lastError = "invalid JSON from $url";
                return null;
            }
            $this->lastError = "HTTP $code from $url" . ( $error !== '' ? " ($error)" : '' );
            // 404 and other client errors will not change; 429, 5xx and network errors: try again after a pause
            // (Retry-After when the server names one, else 5, 15, 45 seconds for 429)
            if ( ( $code >= 400 && $code < 500 && $code !== 429 ) || $try === $attempts )
            {
                break;
            }
            $this->sleeper( $code === 429 ? min( 120, $retryAfter > 0 ? $retryAfter : 5 * 3 ** ( $try - 1 ) ) : $try );
        }
        return null;
    }
}
