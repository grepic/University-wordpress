<?php
/**
 * Title: Home page: hero, tasks, news, events and figures
 * Slug: uni-base/home
 * Inserter: no
 *
 * @package Grepic\UniBase
 */

?>
<!-- wp:group {"tagName":"section","className":"k-hero","layout":{"type":"default"}} -->
<section class="wp-block-group k-hero"><!-- wp:html -->
<div class="k-hero-art" aria-hidden="true"></div>
<!-- /wp:html -->
<!-- wp:group {"className":"k-wrap k-hero-inner","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap k-hero-inner"><!-- wp:group {"className":"k-hero-text","layout":{"type":"default"}} -->
<div class="wp-block-group k-hero-text"><!-- wp:paragraph {"className":"k-eyebrow"} -->
<p class="k-eyebrow"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
<!-- /wp:paragraph -->
<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading"><?php esc_html_e( 'Learn here. Lead anywhere.', 'uni-base' ); ?></h1>
<!-- /wp:heading -->
<!-- wp:paragraph {"className":"k-lead"} -->
<p class="k-lead"><?php echo esc_html( get_bloginfo( 'description' ) ); ?></p>
<!-- /wp:paragraph -->
<!-- wp:search {"label":"<?php esc_attr_e( 'Search this site', 'uni-base' ); ?>","showLabel":false,"placeholder":"<?php esc_attr_e( 'Search services, news and events', 'uni-base' ); ?>","buttonText":"<?php esc_attr_e( 'Search', 'uni-base' ); ?>","className":"k-search-block"} /-->
<!-- wp:html -->
<?php
$uni_pop = function_exists( 'uni_departments_quick_links' ) ? uni_departments_quick_links( 4 ) : array(); if ( $uni_pop ) :
	?>
	<ul class="k-chips"><li><?php esc_html_e( 'Popular:', 'uni-base' ); ?></li>
	<?php
	foreach ( $uni_pop as $uni_l ) :
		?>
	<li><a href="<?php echo esc_url( $uni_l['url'] ); ?>"><?php echo esc_html( $uni_l['label'] ); ?></a></li><?php endforeach; ?></ul><?php endif; ?>
<!-- /wp:html --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
<!-- wp:group {"tagName":"section","className":"k-tasks","layout":{"type":"default"}} -->
<section class="wp-block-group k-tasks"><!-- wp:group {"className":"k-wrap","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap"><!-- wp:group {"className":"k-tasks-panel","layout":{"type":"default"}} -->
<div class="wp-block-group k-tasks-panel"><!-- wp:heading {"level":2} -->
<h2 class="wp-block-heading"><?php esc_html_e( 'I want to…', 'uni-base' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:html --><?php echo do_shortcode( '[uni_quick_links]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shortcode escapes its output. ?><!-- /wp:html --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
<!-- wp:group {"tagName":"section","className":"k-section k-section-alt","layout":{"type":"default"}} -->
<section class="wp-block-group k-section k-section-alt"><!-- wp:group {"className":"k-wrap","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap"><!-- wp:html -->
<div class="k-head"><div><h2><?php esc_html_e( 'Find a program', 'uni-base' ); ?></h2><p><?php esc_html_e( 'Search majors, minors, certificates and graduate programs by level, format and area.', 'uni-base' ); ?></p></div><a class="k-more" href="<?php echo esc_url( get_post_type_archive_link( 'uni_degree' ) ?: home_url( '/' ) ); ?>"><?php esc_html_e( 'All programs', 'uni-base' ); ?></a></div>
<!-- /wp:html -->
<!-- wp:html --><?php echo do_shortcode( '[uni_program_finder]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shortcode escapes its output. ?><!-- /wp:html --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
<!-- wp:group {"tagName":"section","className":"k-stats","layout":{"type":"default"}} -->
<section class="wp-block-group k-stats"><!-- wp:group {"className":"k-wrap","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap"><!-- wp:html --><?php echo do_shortcode( '[uni_stats]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shortcode escapes its output. ?><!-- /wp:html --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
<!-- wp:group {"tagName":"section","className":"k-section","layout":{"type":"default"}} -->
<section class="wp-block-group k-section"><!-- wp:group {"className":"k-wrap","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap"><!-- wp:html -->
<div class="k-head"><div><h2><?php esc_html_e( 'News and stories', 'uni-base' ); ?></h2></div><a class="k-more" href="<?php echo esc_url( get_post_type_archive_link( 'uni_news' ) ?: home_url( '/' ) ); ?>"><?php esc_html_e( 'All news', 'uni-base' ); ?></a></div>
<!-- /wp:html -->
<!-- wp:html --><?php echo do_shortcode( '[uni_cards type="uni_news" limit="4" variant="feature"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shortcode escapes its output. ?><!-- /wp:html --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
<!-- wp:group {"tagName":"section","className":"k-section k-section-alt","layout":{"type":"default"}} -->
<section class="wp-block-group k-section k-section-alt"><!-- wp:group {"className":"k-wrap","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap"><!-- wp:html -->
<div class="k-head"><div><h2><?php esc_html_e( 'Upcoming events', 'uni-base' ); ?></h2></div><a class="k-more" href="<?php echo esc_url( get_post_type_archive_link( 'uni_event' ) ?: home_url( '/' ) ); ?>"><?php esc_html_e( 'All events', 'uni-base' ); ?></a></div>
<!-- /wp:html -->
<!-- wp:html --><?php echo do_shortcode( '[uni_cards type="uni_event" limit="3" upcoming="1"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shortcode escapes its output. ?><!-- /wp:html --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
<!-- wp:group {"tagName":"section","className":"k-section","layout":{"type":"default"}} -->
<section class="wp-block-group k-section"><!-- wp:group {"className":"k-wrap","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap"><!-- wp:html -->
<div class="k-head"><div><h2><?php esc_html_e( 'Where do you want to start?', 'uni-base' ); ?></h2></div></div>
<!-- /wp:html -->
<!-- wp:html --><?php echo do_shortcode( '[uni_audience_nav]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shortcode escapes its output. ?><!-- /wp:html --></div>
<!-- /wp:group --></section>
<!-- /wp:group -->
