<?php

use PHPUnit\Framework\TestCase;

class StoreTest extends TestCase
{
    public function testRefresherStoresDocumentViewAndStamp(): void
    {
        $store = new expPackageStatsMemoryStore();
        $http = new expPackageStatsFixtureHttp( 'npm' );
        $result = ( new expPackageStatsRefresher( $store, $http, array( 'npm' => array( 'Maintainer' => 'se7enxweb' ) ) ) )->run( array( 'npm' ), 1797163200 );
        $this->assertTrue( $result['npm']['ok'] );
        $this->assertSame( 3, $result['npm']['packages'] );
        $this->assertSame( 3, count( $store->load( 'npm' )['packages'] ) );
        $this->assertSame( 3, $store->loadView( 'npm' )['package_count'] );
        $this->assertSame( 1797163200, $store->stamp()['npm']['fetched_at'] );
        $this->assertNull( $store->load( 'packagist' ) );
    }

    public function testFileStoreWritesAndReads(): void
    {
        $dir = sys_get_temp_dir() . '/pks-test-' . getmypid();
        $store = new expPackageStatsFileStore( $dir );
        $store->save( 'npm', array( 'fetched_at' => 5, 'attempt_at' => 6 ), array( 'package_count' => 0 ) );
        $this->assertSame( 5, ( new expPackageStatsFileStore( $dir ) )->load( 'npm' )['fetched_at'] );
        $this->assertSame( 6, ( new expPackageStatsFileStore( $dir ) )->stamp()['npm']['attempt_at'] );
        foreach ( glob( $dir . '/*.json' ) as $file )
        {
            unlink( $file );
        }
        rmdir( $dir );
    }
}
