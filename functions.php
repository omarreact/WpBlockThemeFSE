<?php
/**
 * PIN Universal FSE — content-neutral WordPress theme setup.
 *
 * Site presentation stays in the theme. Import/conversion functionality lives
 * in the bundled PIN Site Importer companion plugin.
 */

defined( 'ABSPATH' ) || exit;

// Block themes already get title-tag output, post-thumbnails, editor-styles,
// responsive-embeds, html5 and automatic-feed-links from WordPress core.
add_action( 'after_setup_theme', static function (): void {
    add_theme_support( 'custom-logo' );
    add_editor_style( 'style.css' );
} );

add_action( 'wp_enqueue_scripts', static function (): void {
    wp_enqueue_style(
        'pin-universal-fse',
        get_stylesheet_uri(),
        array(),
        wp_get_theme()->get( 'Version' )
    );
} );

$pin_universal_fse_companion_installer = get_template_directory() . '/inc/companion-plugin-installer.php';

if ( file_exists( $pin_universal_fse_companion_installer ) ) {
    require_once $pin_universal_fse_companion_installer;
}
