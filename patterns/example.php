<?php
/**
 * Title: Universal hero
 * Slug: pin-universal-fse/universal-hero
 * Categories: banner
 * Description: Editable starter hero made entirely of core blocks.
 */
?>
<!-- wp:group {"align":"full","backgroundColor":"surface","layout":{"type":"constrained"},"style":{"spacing":{"padding":{"top":"80px","bottom":"80px"}}}} -->
<div class="wp-block-group alignfull has-surface-background-color has-background" style="padding-top:80px;padding-bottom:80px">
<!-- wp:heading {"level":1} --><h1 class="wp-block-heading"><?php esc_html_e( 'Your project, your canvas.', 'pin-universal-fse' ); ?></h1><!-- /wp:heading -->
<!-- wp:paragraph --><p><?php esc_html_e( 'Select any block to change the content, layout, and design.', 'pin-universal-fse' ); ?></p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Explore', 'pin-universal-fse' ); ?></a></div><!-- /wp:button --></div><!-- /wp:buttons -->
</div><!-- /wp:group -->
