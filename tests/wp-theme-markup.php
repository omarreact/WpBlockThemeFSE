<?php
/**
 * Theme markup standards: valid landmarks, install-relative links,
 * translatable strings, preset-based global styles and theme metadata.
 *
 * Executed by wp-cli inside the isolated WordPress environment with
 * PIN Universal FSE active.
 */

defined( 'ABSPATH' ) || exit;

$GLOBALS['pin_markup_failures'] = array();

function pin_markup_check( bool $condition, string $message ): void {
    if ( ! $condition ) {
        $GLOBALS['pin_markup_failures'][] = $message;
    }
}

function pin_markup_render_template( string $slug ): string {
    $template = get_block_template( get_stylesheet() . '//' . $slug );

    if ( ! $template ) {
        return '';
    }

    return do_blocks( $template->content );
}

function pin_markup_pattern_content( string $slug ): string {
    $pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );

    return is_array( $pattern ) ? (string) $pattern['content'] : '';
}

pin_markup_check( 'pin-universal-fse' === get_stylesheet(), 'PIN Universal FSE must be the active theme.' );

// Mark theme-domain translations before anything renders: WordPress keeps a
// pattern's PHP output in memory after its first render in a request.
add_filter(
    'gettext',
    static function ( $translation, $text, $domain ) {
        return 'pin-universal-fse' === $domain ? '[tr]' . $translation : $translation;
    },
    10,
    3
);

// 1. Header and footer landmarks must not be nested inside themselves.
$index = pin_markup_render_template( 'index' );
pin_markup_check( 1 === substr_count( $index, '<header' ), 'Rendered index must contain exactly one <header> element; found ' . substr_count( $index, '<header' ) . '.' );
pin_markup_check( 1 === substr_count( $index, '<footer' ), 'Rendered index must contain exactly one <footer> element; found ' . substr_count( $index, '<footer' ) . '.' );

// 2. Links must follow the site's home URL (subdirectory installs) and
// 3. visible theme strings must pass through the theme text domain.
$original_home = get_option( 'home' );
update_option( 'home', untrailingslashit( $original_home ) . '/subsite' );
$home = home_url( '/' );

$not_found = pin_markup_render_template( '404' );
pin_markup_check( str_contains( $not_found, 'href="' . esc_url( $home ) . '"' ), '404 "Return home" link must point to home_url( "/" ).' );
pin_markup_check( ! str_contains( $not_found, 'href="/"' ), '404 template must not hardcode href="/".' );
pin_markup_check( str_contains( $not_found, '[tr]Page not found' ), '404 heading must be translatable.' );
pin_markup_check( str_contains( $not_found, '[tr]Return home' ), '404 button text must be translatable.' );

$hero = pin_markup_pattern_content( 'pin-universal-fse/universal-hero' );
pin_markup_check( '' !== $hero, 'Universal hero pattern must be registered.' );
pin_markup_check( str_contains( $hero, 'href="' . esc_url( $home ) . '"' ), 'Hero button link must point to home_url( "/" ).' );
pin_markup_check( ! str_contains( $hero, 'href="/"' ), 'Hero pattern must not hardcode href="/".' );
pin_markup_check( str_contains( $hero, '[tr]Your project, your canvas.' ), 'Hero heading must be translatable.' );

pin_markup_check( str_contains( pin_markup_render_template( 'index' ), '[tr]Powered by WordPress' ), 'Footer credit must be translatable.' );

// Empty results: index and archive "no content" messages.
$GLOBALS['wp_query'] = new WP_Query( array( 'p' => PHP_INT_MAX, 'post_type' => 'post' ) );
foreach ( array( 'index', 'archive' ) as $slug ) {
    pin_markup_check( str_contains( pin_markup_render_template( $slug ), '[tr]No content found.' ), "{$slug} empty-results message must be translatable." );
}
wp_reset_query();

update_option( 'home', $original_home );

// 4. Global styles must reference palette/font presets, not raw values.
$global_css = wp_get_global_stylesheet( array( 'styles' ) );
pin_markup_check( str_contains( $global_css, 'background-color: var(--wp--preset--color--light)' ), 'Site background must use the "light" palette preset.' );
pin_markup_check( str_contains( $global_css, 'color: var(--wp--preset--color--dark)' ), 'Site text colour must use the "dark" palette preset.' );

$theme_json = wp_json_file_decode( get_theme_file_path( 'theme.json' ), array( 'associative' => true ) );
$styles     = $theme_json['styles'] ?? array();
pin_markup_check( 'var:preset|color|light' === ( $styles['color']['background'] ?? '' ), 'theme.json styles.color.background must be var:preset|color|light.' );
pin_markup_check( 'var:preset|color|dark' === ( $styles['color']['text'] ?? '' ), 'theme.json styles.color.text must be var:preset|color|dark.' );
pin_markup_check( 'var:preset|font-family|system' === ( $styles['typography']['fontFamily'] ?? '' ), 'theme.json body font family must use var:preset syntax.' );
pin_markup_check( 'var:preset|font-size|medium' === ( $styles['typography']['fontSize'] ?? '' ), 'theme.json body font size must use var:preset syntax.' );
pin_markup_check( 'var:preset|font-family|system' === ( $styles['elements']['heading']['typography']['fontFamily'] ?? '' ), 'theme.json heading font family must use var:preset syntax.' );

// 5. Block-theme defaults stay available without redundant declarations.
foreach ( array( 'post-thumbnails', 'editor-styles', 'custom-logo' ) as $feature ) {
    pin_markup_check( current_theme_supports( $feature ), "Theme must support {$feature}." );
}
$functions = (string) file_get_contents( get_theme_file_path( 'functions.php' ) );
foreach ( array( 'title-tag', 'post-thumbnails', 'editor-styles' ) as $feature ) {
    pin_markup_check( ! str_contains( $functions, "add_theme_support( '{$feature}' )" ), "functions.php must not redeclare block-theme default support for {$feature}." );
}

// 6. Theme directory metadata.
$headers = get_file_data( get_theme_file_path( 'style.css' ), array( 'TestedUpTo' => 'Tested up to' ) );
pin_markup_check( (bool) preg_match( '/^\d+\.\d+$/', (string) $headers['TestedUpTo'] ), 'style.css must declare "Tested up to" in X.Y format.' );

if ( $GLOBALS['pin_markup_failures'] ) {
    fwrite( STDERR, "THEME MARKUP TEST FAILED:\n- " . implode( "\n- ", $GLOBALS['pin_markup_failures'] ) . "\n" );
    exit( 1 );
}

echo "Theme markup test passed.\n";
