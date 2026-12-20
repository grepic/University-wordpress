<?php
/**
 * Plugin Name:       University SEO
 * Description:       Meta descriptions, Open Graph, organization structured data (GovernmentOrganization) and noindex on search results; steps aside when Yoast or Rank Math is active.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-seo
 * University Group:         Platform
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

/** Settings: organization data used for structured data. */
add_action(
	'admin_init',
	static function () {
		register_setting(
			'uni_seo',
			'uni_seo_org',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'uni_seo_sanitize',
			)
		);
	}
);
function uni_seo_sanitize( $v ): array {
	$v = is_array( $v ) ? $v : array();
	return array(
		'type'      => in_array( $v['type'] ?? '', array( 'GovernmentOrganization', 'City', 'NGO', 'CollegeOrUniversity', 'Organization' ), true ) ? $v['type'] : 'GovernmentOrganization',
		'name'      => sanitize_text_field( $v['name'] ?? '' ),
		'telephone' => sanitize_text_field( $v['telephone'] ?? '' ),
		'email'     => sanitize_email( $v['email'] ?? '' ),
		'address'   => sanitize_textarea_field( $v['address'] ?? '' ),
		'same_as'   => sanitize_textarea_field( $v['same_as'] ?? '' ),
	);
}
add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'uni-site',
			__( 'SEO & organization', 'uni-seo' ),
			__( 'SEO', 'uni-seo' ),
			'manage_options',
			'uni-seo',
			static function () {
				$o = wp_parse_args(
					get_option( 'uni_seo_org', array() ),
					array(
						'type'      => 'GovernmentOrganization',
						'name'      => get_bloginfo( 'name' ),
						'telephone' => '',
						'email'     => '',
						'address'   => '',
						'same_as'   => '',
					)
				);
				echo '<div class="wrap"><h1>' . esc_html__( 'SEO & organization', 'uni-seo' ) . '</h1><form method="post" action="options.php">';
				settings_fields( 'uni_seo' );
				echo '<table class="form-table" role="presentation">';
				foreach ( array(
					'name'      => __( 'Organization name', 'uni-seo' ),
					'telephone' => __( 'Main phone', 'uni-seo' ),
					'email'     => __( 'Main email', 'uni-seo' ),
				) as $k => $label ) {
					printf( '<tr><th scope="row"><label for="uni-seo-%1$s">%2$s</label></th><td><input class="regular-text" id="uni-seo-%1$s" name="uni_seo_org[%1$s]" value="%3$s"></td></tr>', esc_attr( $k ), esc_html( $label ), esc_attr( $o[ $k ] ) );
				}
				printf( '<tr><th scope="row"><label for="uni-seo-address">%s</label></th><td><textarea class="large-text" rows="3" id="uni-seo-address" name="uni_seo_org[address]">%s</textarea></td></tr>', esc_html__( 'Address', 'uni-seo' ), esc_textarea( $o['address'] ) );
				printf( '<tr><th scope="row"><label for="uni-seo-same">%s</label></th><td><textarea class="large-text" rows="3" id="uni-seo-same" name="uni_seo_org[same_as]">%s</textarea><p class="description">%s</p></td></tr>', esc_html__( 'Official social profiles', 'uni-seo' ), esc_textarea( $o['same_as'] ), esc_html__( 'One URL per line.', 'uni-seo' ) );
				echo '</table>';
				submit_button();
				echo '</form></div>';
			}
		);
	}
);

/** Organization node on the front page. */
add_filter(
	'uni_jsonld',
	static function ( array $graph ) {
		if ( ! is_front_page() ) {
			return $graph;
		}
		$o       = get_option( 'uni_seo_org', array() );
		$graph[] = array_filter(
			array(
				'@type'     => $o['type'] ?? 'GovernmentOrganization',
				'name'      => ( $o['name'] ?? '' ) ?: get_bloginfo( 'name' ),
				'url'       => home_url( '/' ),
				'logo'      => get_site_icon_url( 512 ) ?: null,
				'telephone' => $o['telephone'] ?? '',
				'email'     => $o['email'] ?? '',
				'address'   => $o['address'] ?? '',
				'sameAs'    => array_values( array_filter( array_map( 'trim', explode( "\n", $o['same_as'] ?? '' ) ) ) ),
			)
		);
		return $graph;
	}
);

/** Meta description and Open Graph, unless a full SEO plugin is active. */
add_action(
	'wp_head',
	static function () {
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || class_exists( 'The_SEO_Framework\Load' ) ) {
			return;
		}
		$title = wp_get_document_title();
		$desc  = is_singular() ? wp_strip_all_tags( get_the_excerpt() ) : get_bloginfo( 'description' );
		$desc  = mb_substr( trim( preg_replace( '/\s+/', ' ', $desc ) ), 0, 160 );
		$url   = is_singular() ? get_permalink() : home_url( add_query_arg( array() ) );
		$img   = is_singular() && has_post_thumbnail() ? get_the_post_thumbnail_url( null, 'large' ) : get_site_icon_url( 512 );
		if ( $desc ) {
			printf( "<meta name=\"description\" content=\"%s\">\n", esc_attr( $desc ) );
		}
		printf( "<meta property=\"og:type\" content=\"%s\">\n", is_singular() ? 'article' : 'website' );
		printf( "<meta property=\"og:title\" content=\"%s\">\n", esc_attr( $title ) );
		printf( "<meta property=\"og:site_name\" content=\"%s\">\n", esc_attr( get_bloginfo( 'name' ) ) );
		printf( "<meta property=\"og:url\" content=\"%s\">\n", esc_url( $url ) );
		if ( $desc ) {
			printf( "<meta property=\"og:description\" content=\"%s\">\n", esc_attr( $desc ) );
		}
		if ( $img ) {
			printf( "<meta property=\"og:image\" content=\"%s\">\n", esc_url( $img ) );
		}
		echo "<meta name=\"twitter:card\" content=\"summary_large_image\">\n";
		if ( is_search() ) {
			echo "<meta name=\"robots\" content=\"noindex, follow\">\n";
		}
	},
	5
);
