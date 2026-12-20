<?php
/**
 * Title: Footer: brand, links, newsletter and legal links
 * Slug: uni-base/footer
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
?>
<!-- wp:group {"tagName":"footer","className":"k-footer","layout":{"type":"default"}} -->
<footer class="wp-block-group k-footer"><!-- wp:html -->
<div class="k-wrap k-footer-grid"><div><a class="k-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="k-emblem" aria-hidden="true"><?php echo esc_html( mb_substr( (string) preg_replace( '/^the\s+/i', '', $uni_place ), 0, 1 ) ); ?></span><span>
<?php
if ( $uni_kind ) :
	?>
	<small><?php echo esc_html( $uni_kind ); ?></small><?php endif; ?><strong><?php echo esc_html( $uni_place ); ?></strong></span></a><address><?php esc_html_e( '1 University Avenue', 'uni-base' ); ?></address></div>
<nav aria-labelledby="f-explore"><h2 id="f-explore"><?php esc_html_e( 'Explore', 'uni-base' ); ?></h2><ul>
<li><a href="<?php echo esc_url( get_post_type_archive_link( 'uni_news' ) ?: home_url( '/' ) ); ?>"><?php esc_html_e( 'News', 'uni-base' ); ?></a></li>
<li><a href="<?php echo esc_url( get_post_type_archive_link( 'uni_event' ) ?: home_url( '/' ) ); ?>"><?php esc_html_e( 'Events', 'uni-base' ); ?></a></li>
<li><a href="<?php echo esc_url( get_post_type_archive_link( 'uni_center' ) ?: home_url( '/' ) ); ?>"><?php esc_html_e( 'Centers and institutes', 'uni-base' ); ?></a></li>
</ul></nav>
<nav aria-labelledby="f-site"><h2 id="f-site"><?php esc_html_e( 'This site', 'uni-base' ); ?></h2><ul>
<li><a href="<?php echo esc_url( home_url( '/accessibility/' ) ); ?>"><?php esc_html_e( 'Accessibility', 'uni-base' ); ?></a></li>
<li><a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>"><?php esc_html_e( 'Privacy', 'uni-base' ); ?></a></li>
<li><a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>"><?php esc_html_e( 'Contact', 'uni-base' ); ?></a></li>
</ul></nav></div>
<!-- /wp:html -->
<!-- wp:group {"className":"k-wrap k-footer-extras","layout":{"type":"default"}} -->
<div class="wp-block-group k-wrap k-footer-extras"><!-- wp:pattern {"slug":"uni-base/footer-extras"} /--></div>
<!-- /wp:group -->
<!-- wp:html -->
<div class="k-footer-bottom"><div class="k-wrap"><p>&copy; <?php echo esc_html( wp_date( 'Y' ) . ' ' . $uni_name ); ?></p></div></div>
<!-- /wp:html --></footer>
<!-- /wp:group -->
