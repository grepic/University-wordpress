<?php
/**
 * Title: Home page slides
 * Slug: uni-base/slides
 * Inserter: no
 *
 * @package Grepic\UniBase
 */

if ( shortcode_exists( 'uni_slides' ) ) {
	echo '<!-- wp:html -->' . do_shortcode( '[uni_slides]' ) . '<!-- /wp:html -->'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the shortcode.
}
