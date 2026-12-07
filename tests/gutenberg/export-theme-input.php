<?php
/**
 * Export the active theme's templates, parts and rendered theme patterns,
 * with WordPress' block-library dependency graph, for Gutenberg validation.
 */

defined( 'ABSPATH' ) || exit;

$scripts = wp_scripts();
$scripts->all_deps( array( 'wp-block-library' ) );
$dependencies = array();

foreach ( $scripts->to_do as $handle ) {
    if ( $scripts->registered[ $handle ]->src ) {
        $dependencies[] = array(
            'handle' => $handle,
            'src'    => $scripts->registered[ $handle ]->src,
        );
    }
}

$collect = static function ( string $folder ): array {
    $files = array();

    foreach ( glob( get_stylesheet_directory() . '/' . $folder . '/*.html' ) as $path ) {
        $files[] = array(
            'route'   => $folder . '/' . basename( $path ),
            'content' => (string) file_get_contents( $path ),
        );
    }

    return $files;
};

$patterns = array();

foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
    if ( str_starts_with( (string) $pattern['name'], get_stylesheet() . '/' ) ) {
        $patterns[] = array(
            'route'   => 'pattern:' . $pattern['name'],
            'content' => (string) $pattern['content'],
        );
    }
}

wp_mkdir_p( get_theme_root() . '/pin-universal-fse/build' );

file_put_contents(
    get_theme_root() . '/pin-universal-fse/build/gutenberg-theme-input.json',
    wp_json_encode(
        array(
            'dependencies' => $dependencies,
            'pages'        => $patterns,
            'parts'        => $collect( 'parts' ),
            'templates'    => $collect( 'templates' ),
        )
    )
);

echo 'Exported ' . count( $patterns ) . " theme patterns.\n";
