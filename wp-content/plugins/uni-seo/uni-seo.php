<?php
/**
 * Plugin Name:       University SEO
 * Description:       Automatic titles, descriptions, canonical links, Open Graph and X cards, a share image made from the title when a page has no picture, breadcrumbs and schema.org data per content type, a clean XML sitemap, and a "Search and sharing" box to override any of it. Steps aside when Yoast, Rank Math or The SEO Framework is active.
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

require_once __DIR__ . '/includes/Meta.php';
require_once __DIR__ . '/includes/ShareImage.php';
require_once __DIR__ . '/includes/SeoBox.php';

\Grepic\Uni\Seo\Meta::boot();
\Grepic\Uni\Seo\SeoBox::boot();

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
