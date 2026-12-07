<?php
/**
 * Title: Footer credit
 * Slug: pin-universal-fse/footer-credit
 * Categories: footer
 * Block Types: core/template-part/footer
 * Description: Small credit line used in the site footer.
 */
?>
<!-- wp:paragraph {"fontSize":"small","textColor":"muted"} -->
<p class="has-muted-color has-text-color has-small-font-size"><?php
/* translators: 1: WordPress, 2: theme name. */
echo esc_html( sprintf( __( 'Powered by %1$s · %2$s', 'pin-universal-fse' ), 'WordPress', 'PIN Universal FSE' ) );
?></p><!-- /wp:paragraph -->
