<?php
/**
 * Title: 404 content
 * Slug: pin-universal-fse/hidden-404
 * Inserter: no
 * Description: Not-found message used by the 404 template.
 */
?>
<!-- wp:heading {"level":1} --><h1 class="wp-block-heading"><?php esc_html_e( 'Page not found', 'pin-universal-fse' ); ?></h1><!-- /wp:heading -->
<!-- wp:paragraph --><p><?php esc_html_e( 'Sorry, the page you are looking for could not be found.', 'pin-universal-fse' ); ?></p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Return home', 'pin-universal-fse' ); ?></a></div><!-- /wp:button --></div><!-- /wp:buttons -->
