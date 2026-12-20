<?php
/**
 * Title: University home: search, audience menu, quick links (Apply, Request info, Visit), program finder and figures
 * Slug: uni-base/home-tasks
 * Inserter: no
 *
 * @package Grepic\UniBase
 */

echo '<!-- wp:search {"label":"Search programs, people and pages","buttonText":"Search","className":"uni-home-search"} /-->';
foreach ( array( 'uni_audience_nav', 'uni_quick_links', 'uni_stats' ) as $uni_base_code ) {
	if ( shortcode_exists( $uni_base_code ) ) {
		echo '<!-- wp:html -->' . do_shortcode( '[' . $uni_base_code . ']' ) . '<!-- /wp:html -->'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the shortcode.
	}
}
