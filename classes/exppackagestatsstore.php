<?php
/**
 * Where the fetched documents and their views are kept: rows of the kernel's ezsite_data table, so every node of a
 * cluster reads the same copy and pages never ask npm or Packagist themselves.
 *
 *   exppackagestats_<source>        the fetched document (facts and daily series of every package)
 *   exppackagestats_<source>_view   what the page and the JSON show (expPackageStatsView::build())
 *   exppackagestats_stamp           the times of the last runs, a cache key for templates
 *
 * exppackagestats.ini [StorageSettings] Backend=file keeps the same rows as JSON files in FileDirectory instead
 * (one node, or a staging copy that must not write to the site's database). Tests use expPackageStatsMemoryStore.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exppackagestats
 */

class expPackageStatsStore
{
    const PREFIX = 'exppackagestats_';

    /** The store exppackagestats.ini [StorageSettings] names (needs the kernel). */
    public static function instance(): expPackageStatsStore
    {
        $ini = eZINI::instance( 'exppackagestats.ini' );
        if ( $ini->hasVariable( 'StorageSettings', 'Backend' ) && $ini->variable( 'StorageSettings', 'Backend' ) === 'file' )
        {
            $dir = $ini->hasVariable( 'StorageSettings', 'FileDirectory' ) ? (string) $ini->variable( 'StorageSettings', 'FileDirectory' ) : '';
            return new expPackageStatsFileStore( $dir !== '' ? $dir : eZSys::varDirectory() . '/exppackagestats' );
        }
        return new expPackageStatsStore();
    }

    public function load( string $source ): ?array
    {
        return $this->get( self::PREFIX . $source );
    }

    public function loadView( string $source ): ?array
    {
        return $this->get( self::PREFIX . $source . '_view' );
    }

    public function stamp(): array
    {
        return $this->get( self::PREFIX . 'stamp' ) ?? array();
    }

    public function save( string $source, array $doc, array $view ): void
    {
        $this->put( self::PREFIX . $source, $doc );
        $this->put( self::PREFIX . $source . '_view', $view );
        $stamp = $this->stamp();
        $stamp[$source] = array( 'fetched_at' => (int) ( $doc['fetched_at'] ?? 0 ), 'attempt_at' => (int) ( $doc['attempt_at'] ?? 0 ),
                                 'failing_since' => (int) ( $doc['failing_since'] ?? 0 ) );
        $this->put( self::PREFIX . 'stamp', $stamp );
    }

    protected function get( string $name ): ?array
    {
        // read each time: nothing is kept in a static, so a persistent worker (Velocity) never serves an old copy
        $row = eZSiteData::fetchByName( $name );
        $data = $row instanceof eZSiteData ? json_decode( (string) $row->attribute( 'value' ), true ) : null;
        return is_array( $data ) ? $data : null;
    }

    protected function put( string $name, array $data ): void
    {
        $json = json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        if ( $json === false )
        {
            throw new RuntimeException( "cannot encode $name: " . json_last_error_msg() );
        }
        eZSiteData::createNew( $name, $json );
    }
}

/** The same rows as JSON files in one directory. */
class expPackageStatsFileStore extends expPackageStatsStore
{
    private $dir;

    public function __construct( string $dir )
    {
        $this->dir = rtrim( $dir, '/' );
    }

    protected function get( string $name ): ?array
    {
        $file = $this->dir . '/' . $name . '.json';
        $data = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
        return is_array( $data ) ? $data : null;
    }

    protected function put( string $name, array $data ): void
    {
        if ( !is_dir( $this->dir ) && !mkdir( $this->dir, 0775, true ) && !is_dir( $this->dir ) )
        {
            throw new RuntimeException( "cannot create {$this->dir}" );
        }
        $file = $this->dir . '/' . $name . '.json';
        $tmp = $file . '.' . getmypid() . '.tmp';
        if ( file_put_contents( $tmp, json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) === false || !rename( $tmp, $file ) )
        {
            throw new RuntimeException( "cannot write $file" );
        }
    }
}

/** The same rows in memory (tests, dry runs). */
class expPackageStatsMemoryStore extends expPackageStatsStore
{
    /** @var array<string,string> name => JSON */
    public $rows = array();

    protected function get( string $name ): ?array
    {
        $data = isset( $this->rows[$name] ) ? json_decode( $this->rows[$name], true ) : null;
        return is_array( $data ) ? $data : null;
    }

    protected function put( string $name, array $data ): void
    {
        $this->rows[$name] = json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    }
}
