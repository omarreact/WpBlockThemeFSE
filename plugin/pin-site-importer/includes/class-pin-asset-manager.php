<?php
/**
 * Mirrors safe static repository assets into WordPress uploads.
 */

defined( 'ABSPATH' ) || exit;

final class PIN_Site_Importer_Asset_Manager {
    private const MAX_TOTAL_BYTES = 26214400; // 25 MiB per import run.

    private PIN_Site_Importer_GitHub_Client $github;
    /** @var array<string,mixed> */
    private array $repository;
    private string $base_dir;
    private string $base_url;
    private int $bytes_written = 0;
    private int $files_mirrored = 0;
    private string $manifest_option;

    /**
     * Git blob SHA of each repository path in the current tree, when known.
     *
     * @var array<string,string>
     */
    private array $tree_shas = array();

    /**
     * Blob SHA each local mirrored file was written from (persisted).
     *
     * @var array<string,string>
     */
    private array $manifest = array();

    /**
     * Paths already synchronized with the repository during this import run.
     *
     * @var array<string,bool>
     */
    private array $synced = array();

    /** @var string[] */
    private array $allowed_extensions = array(
        'css',
        'js',
        'mjs',
        'json',
        'map',
        'svg',
        'png',
        'jpg',
        'jpeg',
        'gif',
        'webp',
        'avif',
        'ico',
        'woff',
        'woff2',
        'ttf',
        'otf',
        'eot',
        'mp4',
        'webm',
        'mp3',
        'wav',
    );

    /**
     * @param array<string,mixed> $repository
     */
    public function __construct(
        PIN_Site_Importer_GitHub_Client $github,
        array $repository
    ) {
        $this->github     = $github;
        $this->repository = $repository;

        $uploads = wp_upload_dir();
        $key     = sanitize_key(
            substr(
                md5(
                    (string) $repository['full_name']
                    . '@'
                    . (string) $repository['branch']
                ),
                0,
                16
            )
        );

        $this->base_dir = trailingslashit( $uploads['basedir'] ) . 'pin-site-importer/' . $key;
        $this->base_url = trailingslashit( $uploads['baseurl'] ) . 'pin-site-importer/' . $key;

        foreach ( (array) ( $repository['tree'] ?? array() ) as $item ) {
            if (
                is_array( $item )
                && 'blob' === ( $item['type'] ?? '' )
                && ! empty( $item['path'] )
                && ! empty( $item['sha'] )
            ) {
                $this->tree_shas[ ltrim( (string) $item['path'], '/' ) ] = (string) $item['sha'];
            }
        }

        $this->manifest_option = 'pin_site_importer_asset_manifest_' . $key;
        $manifest              = get_option( $this->manifest_option, array() );
        $this->manifest        = is_array( $manifest ) ? $manifest : array();
    }

    /**
     * Mirror safe static assets from the selected repository/build subtree.
     *
     * @param array<int,array<string,mixed>> $tree
     * @return array{count:int,warnings:string[]}
     */
    public function mirror_tree_assets( array $tree, string $source_dir = '' ): array {
        $count    = 0;
        $warnings = array();
        $prefix   = '' !== trim( $source_dir, '/' )
            ? trailingslashit( trim( $source_dir, '/' ) )
            : '';

        foreach ( $tree as $item ) {
            if ( 'blob' !== ( $item['type'] ?? '' ) || empty( $item['path'] ) ) {
                continue;
            }

            $path = (string) $item['path'];

            if ( '' !== $prefix && ! str_starts_with( $path, $prefix ) ) {
                continue;
            }

            $extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

            if ( ! in_array( $extension, $this->allowed_extensions, true ) ) {
                continue;
            }

            $declared_size = isset( $item['size'] ) ? (int) $item['size'] : 0;

            if ( $declared_size > 8388608 ) {
                $warnings[] = sprintf(
                    /* translators: %s: repository asset path. */
                    __( 'Skipped large static asset above 8 MiB: %s', 'pin-site-importer' ),
                    $path
                );
                continue;
            }

            $mirrored = $this->mirror( $path, 8388608 );

            if ( is_wp_error( $mirrored ) ) {
                $warnings[] = sprintf(
                    /* translators: 1: path, 2: error. */
                    __( 'Static asset mirror failed for %1$s: %2$s', 'pin-site-importer' ),
                    $path,
                    $mirrored->get_error_message()
                );

                if ( 'pin_asset_total_limit' === $mirrored->get_error_code() ) {
                    break;
                }

                continue;
            }

            ++$count;
        }

        return array(
            'count'    => $count,
            'warnings' => $warnings,
        );
    }

    /**
     * Mirror a repository file and return its local public URL.
     *
     * @return string|WP_Error
     */
    public function mirror( string $path, int $max_bytes = 2097152 ) {
        $path = $this->normalize_path( $path );

        if ( is_wp_error( $path ) ) {
            return $path;
        }

        $extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

        if ( ! in_array( $extension, $this->allowed_extensions, true ) ) {
            return new WP_Error(
                'pin_asset_extension_blocked',
                sprintf(
                    /* translators: %s: file extension. */
                    __( 'Asset type .%s is not allowed for mirroring.', 'pin-site-importer' ),
                    $extension
                )
            );
        }

        $target = trailingslashit( $this->base_dir ) . $path;
        $url    = trailingslashit( $this->base_url ) . $this->url_path( $path );

        $exists = is_file( $target );
        $sha    = $this->tree_shas[ $path ] ?? '';

        // Re-imports reuse the same mirror directory. Only reuse a local copy
        // when it is known to match the repository: already synchronized in
        // this run, or written from the same git blob SHA as the current tree.
        if (
            $exists
            && (
                isset( $this->synced[ $path ] )
                || ( '' !== $sha && ( $this->manifest[ $path ] ?? '' ) === $sha )
            )
        ) {
            $this->synced[ $path ] = true;
            return esc_url_raw( $url );
        }

        $content = $this->github->get_file(
            (string) $this->repository['owner'],
            (string) $this->repository['repo'],
            (string) $this->repository['branch'],
            $path,
            $max_bytes
        );

        if ( is_wp_error( $content ) ) {
            return $content;
        }

        $size = strlen( $content );

        if ( $exists && md5_file( $target ) === md5( $content ) ) {
            $this->remember( $path, $sha );
            return esc_url_raw( $url );
        }

        if ( $this->bytes_written + $size > self::MAX_TOTAL_BYTES ) {
            return new WP_Error(
                'pin_asset_total_limit',
                __( 'The static asset safety limit for this import run has been reached.', 'pin-site-importer' )
            );
        }

        $directory = dirname( $target );

        if ( ! file_exists( $directory ) && ! wp_mkdir_p( $directory ) ) {
            return new WP_Error(
                'pin_asset_directory_failed',
                sprintf(
                    /* translators: %s: directory path. */
                    __( 'Could not create asset directory: %s', 'pin-site-importer' ),
                    $directory
                )
            );
        }

        // Write beside the target and rename so visitors never receive a
        // partially written file and a failed write keeps the previous copy.
        $temporary = $target . '.pin-tmp-' . wp_generate_password( 8, false, false );
        $written   = file_put_contents( $temporary, $content, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

        if ( false === $written || $written !== $size || ! rename( $temporary, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
            if ( file_exists( $temporary ) ) {
                unlink( $temporary ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
            }

            return new WP_Error(
                'pin_asset_write_failed',
                sprintf(
                    /* translators: %s: repository path. */
                    __( 'Could not mirror repository asset: %s', 'pin-site-importer' ),
                    $path
                )
            );
        }

        $this->remember( $path, $sha );
        $this->bytes_written += $size;
        ++$this->files_mirrored;

        return esc_url_raw( $url );
    }

    /**
     * Record that a local file matches the repository for this run and,
     * when its blob SHA is known, for future re-imports.
     */
    private function remember( string $path, string $sha ): void {
        $this->synced[ $path ] = true;
        $previous              = $this->manifest[ $path ] ?? '';

        if ( '' === $sha ) {
            unset( $this->manifest[ $path ] );
        } else {
            $this->manifest[ $path ] = $sha;
        }

        if ( $previous !== $sha ) {
            update_option( $this->manifest_option, $this->manifest, false );
        }
    }

    public function get_mirrored_count(): int {
        return $this->files_mirrored;
    }

    /**
     * @return string|WP_Error
     */
    private function normalize_path( string $path ) {
        $path = preg_replace( '/[?#].*$/', '', trim( str_replace( '\\', '/', $path ) ) );
        $path = ltrim( (string) $path, '/' );

        if ( '' === $path || str_contains( $path, '../' ) || str_starts_with( $path, '..' ) ) {
            return new WP_Error(
                'pin_asset_path_invalid',
                __( 'The repository asset path is invalid.', 'pin-site-importer' )
            );
        }

        $parts = array();

        foreach ( explode( '/', $path ) as $part ) {
            if ( '' === $part || '.' === $part ) {
                continue;
            }

            if ( '..' === $part ) {
                return new WP_Error(
                    'pin_asset_path_traversal',
                    __( 'Parent-directory traversal is not allowed for repository assets.', 'pin-site-importer' )
                );
            }

            // Preserve repository filenames exactly so relative CSS/JS imports
            // continue to resolve. Reject unusual filesystem/control characters
            // instead of silently renaming the file and breaking dependencies.
            if (
                preg_match( '/[\x00-\x1F\x7F]/', $part )
                || ! preg_match( '/^[A-Za-z0-9._@+~=-]+$/', $part )
            ) {
                return new WP_Error(
                    'pin_asset_path_unsafe',
                    sprintf(
                        /* translators: %s: unsafe path segment. */
                        __( 'Asset path segment is not safe to mirror without renaming: %s', 'pin-site-importer' ),
                        $part
                    )
                );
            }

            $parts[] = $part;
        }

        if ( ! $parts ) {
            return new WP_Error(
                'pin_asset_path_empty',
                __( 'The repository asset path could not be normalized.', 'pin-site-importer' )
            );
        }

        return implode( '/', $parts );
    }

    private function url_path( string $path ): string {
        return implode(
            '/',
            array_map(
                'rawurlencode',
                explode( '/', $path )
            )
        );
    }
}
