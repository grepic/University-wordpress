<?php
/**
 * Title: Header: utility bar, brand, menu, search and the main task
 * Slug: uni-base/header
 * Inserter: no
 *
 * @package Grepic\UniBase
 */

$uni_name  = get_bloginfo( 'name' );
$uni_kind  = '';
$uni_place = $uni_name;
if ( preg_match( '/^(.+?)\s+(University|College|Institute)$/i', $uni_name, $uni_m ) ) {
	$uni_kind  = $uni_m[2];
	$uni_place = $uni_m[1];
}
$uni_links = function_exists( 'uni_departments_quick_links' ) ? uni_departments_quick_links( 1 ) : array();
?>
<!-- wp:group {"className":"k-util","layout":{"type":"default"}} -->
<div class="wp-block-group k-util"><!-- wp:group {"className":"k-wrap","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap"><!-- wp:paragraph -->
<p><?php echo esc_html( sprintf( /* translators: %s: site name. */ __( 'Official website of %s', 'uni-base' ), $uni_name ) ); ?></p>
<!-- /wp:paragraph -->
<!-- wp:pattern {"slug":"uni-base/languages"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- wp:group {"tagName":"header","className":"k-header","layout":{"type":"default"}} -->
<header class="wp-block-group k-header"><!-- wp:group {"className":"k-wrap","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap"><!-- wp:html -->
<a class="k-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="k-emblem" aria-hidden="true"><?php echo esc_html( mb_substr( (string) preg_replace( '/^the\s+/i', '', $uni_place ), 0, 1 ) ); ?></span><span>
<?php
if ( $uni_kind ) :
	?>
	<small><?php echo esc_html( $uni_kind ); ?></small><?php endif; ?><strong><?php echo esc_html( $uni_place ); ?></strong></span></a>
<!-- /wp:html -->
<!-- wp:navigation {"ariaLabel":"Main","overlayMenu":"mobile","className":"k-nav"} /-->
<!-- wp:search {"label":"<?php esc_attr_e( 'Search this site', 'uni-base' ); ?>","showLabel":false,"buttonText":"<?php esc_attr_e( 'Search', 'uni-base' ); ?>","buttonPosition":"button-only","buttonUseIcon":true,"className":"k-search-mini"} /-->
<!-- wp:html -->
<?php
if ( $uni_links ) :
	?>
	<a class="k-btn" href="<?php echo esc_url( $uni_links[0]['url'] ); ?>"><?php echo esc_html( $uni_links[0]['label'] ); ?></a><?php endif; ?>
<!-- /wp:html --></div>
<!-- /wp:group --></header>
<!-- /wp:group -->
