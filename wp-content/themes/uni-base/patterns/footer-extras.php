<?php
/**
 * Title: Footer extras
 * Slug: uni-base/footer-extras
 * Inserter: no
 *
 * Social profiles, translate button and email sign-up, each only when its plugin is on.
 *
 * @package Grepic\UniBase
 */

$parts = array();
foreach ( array( 'uni_social', 'uni_translate', 'uni_newsletter' ) as $code ) {
	if ( shortcode_exists( $code ) ) {
		$parts[] = do_shortcode( '[' . $code . ']' );
	}
}
if ( array_filter( $parts ) ) {
	echo '<!-- wp:html --><div class="uni-footer-extras">' . implode( '', $parts ) . '</div><!-- /wp:html -->'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by each shortcode.
}
