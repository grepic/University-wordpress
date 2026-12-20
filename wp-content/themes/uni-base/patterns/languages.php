<?php
/**
 * Title: Language switcher
 * Slug: uni-base/languages
 * Inserter: no
 *
 * @package Grepic\UniBase
 */

if ( function_exists( 'uni_multilingual_switcher' ) ) {
	echo '<!-- wp:html -->' . uni_multilingual_switcher() . '<!-- /wp:html -->'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
}
