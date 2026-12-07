<?php
/**
 * Re-import must refresh mirrored static assets whose repository content changed.
 *
 * Executed by wp-cli inside the isolated WordPress environment. GitHub raw
 * responses are served from memory through the pre_http_request filter.
 */

defined( 'ABSPATH' ) || exit;

function pin_refresh_assert( bool $condition, string $message ): void {
    if ( $condition ) {
        return;
    }

    fwrite( STDERR, "ASSET REFRESH TEST FAILED: {$message}\n" );
    exit( 1 );
}

pin_refresh_assert(
    class_exists( 'PIN_Site_Importer_Asset_Manager' ),
    'PIN Site Importer must be active.'
);

$pin_refresh_remote   = array();
$pin_refresh_requests = array();

add_filter(
    'pre_http_request',
    static function ( $preempt, $args, $url ) use ( &$pin_refresh_remote, &$pin_refresh_requests ) {
        if ( ! str_starts_with( (string) $url, 'https://raw.githubusercontent.com/pin-refresh-test/' ) ) {
            return $preempt;
        }

        $pin_refresh_requests[] = (string) $url;
        $path = (string) preg_replace( '#^https://raw\.githubusercontent\.com/pin-refresh-test/site/main/#', '', (string) $url );

        if ( ! array_key_exists( $path, $pin_refresh_remote ) ) {
            return array(
                'headers'  => array(),
                'body'     => '',
                'response' => array( 'code' => 404, 'message' => 'Not Found' ),
                'cookies'  => array(),
                'filename' => null,
            );
        }

        return array(
            'headers'  => array(),
            'body'     => $pin_refresh_remote[ $path ],
            'response' => array( 'code' => 200, 'message' => 'OK' ),
            'cookies'  => array(),
            'filename' => null,
        );
    },
    10,
    3
);

/**
 * @param array<string,string> $shas Repository path => git blob SHA.
 */
function pin_refresh_tree( array $shas ): array {
    $tree = array();

    foreach ( $shas as $path => $sha ) {
        $tree[] = array(
            'path' => $path,
            'type' => 'blob',
            'sha'  => $sha,
            'size' => 10,
        );
    }

    return $tree;
}

/**
 * @param array<string,string> $shas Repository path => git blob SHA.
 */
function pin_refresh_manager( array $shas ): PIN_Site_Importer_Asset_Manager {
    $tree = pin_refresh_tree( $shas );

    return new PIN_Site_Importer_Asset_Manager(
        new PIN_Site_Importer_GitHub_Client(),
        array(
            'owner'     => 'pin-refresh-test',
            'repo'      => 'site',
            'branch'    => 'main',
            'full_name' => 'pin-refresh-test/site',
            'tree'      => $tree,
        )
    );
}

function pin_refresh_reset(): void {
    $uploads = wp_upload_dir();
    $key     = substr( md5( 'pin-refresh-test/site@main' ), 0, 16 );
    $root    = trailingslashit( $uploads['basedir'] ) . 'pin-site-importer/' . $key;

    delete_option( 'pin_site_importer_asset_manifest_' . $key );

    if ( ! is_dir( $root ) ) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ( $iterator as $entry ) {
        $entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
    }

    rmdir( $root );
}

function pin_refresh_local_path( string $url ): string {
    $uploads = wp_upload_dir();

    return str_replace( $uploads['baseurl'], $uploads['basedir'], rawurldecode( $url ) );
}

pin_refresh_reset();

$asset = 'assets/app.js';

// Run 1: first import mirrors the original file.
$pin_refresh_remote[ $asset ] = 'console.log("v1");';
$manager = pin_refresh_manager( array( $asset => 'sha-v1' ) );
$url     = $manager->mirror( $asset );
pin_refresh_assert( is_string( $url ), 'Initial mirror failed.' );
$local = pin_refresh_local_path( $url );
pin_refresh_assert( 'console.log("v1");' === file_get_contents( $local ), 'Initial mirror wrote unexpected content.' );
pin_refresh_assert( 1 === $manager->get_mirrored_count(), 'Initial mirror was not counted.' );

// Run 2: the repository file changed (new blob SHA); re-import must refresh it.
$pin_refresh_remote[ $asset ] = 'console.log("v2");';
$pin_refresh_requests = array();
$manager = pin_refresh_manager( array( $asset => 'sha-v2' ) );
pin_refresh_assert( $url === $manager->mirror( $asset ), 'Re-import changed the mirrored asset URL.' );
pin_refresh_assert(
    'console.log("v2");' === file_get_contents( $local ),
    'Re-import kept a stale mirrored asset after the repository file changed.'
);
pin_refresh_assert( 1 === $manager->get_mirrored_count(), 'Refreshed asset was not counted as mirrored.' );

// Run 3: unchanged blob SHA must reuse the local copy without downloading.
$pin_refresh_remote[ $asset ] = 'console.log("should-not-download");';
$pin_refresh_requests = array();
$manager = pin_refresh_manager( array( $asset => 'sha-v2' ) );
$manager->mirror( $asset );
pin_refresh_assert( array() === $pin_refresh_requests, 'Unchanged asset was downloaded again.' );
pin_refresh_assert( 'console.log("v2");' === file_get_contents( $local ), 'Unchanged asset was overwritten.' );
pin_refresh_assert( 0 === $manager->get_mirrored_count(), 'Reused asset was counted as newly mirrored.' );

// Run 4: imports without a repository tree (API-free structured imports) have
// no SHA to compare, so the asset is refreshed once per import run.
$pin_refresh_remote[ $asset ] = 'console.log("v4");';
$pin_refresh_requests = array();
$manager = pin_refresh_manager( array() );
$manager->mirror( $asset );
$manager->mirror( $asset );
pin_refresh_assert(
    'console.log("v4");' === file_get_contents( $local ),
    'Tree-less re-import kept a stale mirrored asset.'
);
pin_refresh_assert( 1 === count( $pin_refresh_requests ), 'Tree-less import downloaded the same asset more than once per run.' );

// Run 5: a failed download must leave the previous good copy in place.
unset( $pin_refresh_remote[ $asset ] );
$manager = pin_refresh_manager( array( $asset => 'sha-v5' ) );
pin_refresh_assert( is_wp_error( $manager->mirror( $asset ) ), 'Missing remote asset did not report an error.' );
pin_refresh_assert( 'console.log("v4");' === file_get_contents( $local ), 'Failed refresh destroyed the previous mirrored copy.' );

// Run 6: the importer's bulk tree mirror refreshes changed files and skips
// unchanged ones without downloading them.
$style = 'assets/site.css';
$pin_refresh_remote[ $asset ] = 'console.log("v6");';
$pin_refresh_remote[ $style ] = 'body{color:red}';
$tree_v6 = array( $asset => 'sha-v6', $style => 'sha-css-1' );
$manager = pin_refresh_manager( $tree_v6 );
$bulk    = $manager->mirror_tree_assets( pin_refresh_tree( $tree_v6 ) );
pin_refresh_assert( 2 === $bulk['count'] && array() === $bulk['warnings'], 'Bulk tree mirror did not process both assets.' );
pin_refresh_assert( 'console.log("v6");' === file_get_contents( $local ), 'Bulk tree mirror kept a stale asset.' );

$pin_refresh_remote[ $style ] = 'body{color:blue}';
$pin_refresh_requests = array();
$tree_v7 = array( $asset => 'sha-v6', $style => 'sha-css-2' );
$manager = pin_refresh_manager( $tree_v7 );
$manager->mirror_tree_assets( pin_refresh_tree( $tree_v7 ) );
pin_refresh_assert( 1 === count( $pin_refresh_requests ), 'Bulk re-import downloaded unchanged assets.' );
pin_refresh_assert( 1 === $manager->get_mirrored_count(), 'Bulk re-import miscounted refreshed assets.' );
pin_refresh_assert(
    'body{color:blue}' === file_get_contents( dirname( $local ) . '/site.css' ),
    'Bulk re-import kept a stale stylesheet.'
);

pin_refresh_reset();

echo "Asset refresh test passed.\n";
