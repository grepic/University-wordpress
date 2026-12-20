<?php
/**
 * Plugin Name:       University Social
 * Description:       Social media profiles in the footer and plain share links (email, Facebook, X, LinkedIn, Nextdoor) on every page. No tracking scripts or embedded widgets.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-social
 * University Group:         Engagement
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/Share.php';

use Grepic\Uni\Social\Share;

/** Profiles: Settings → General → Social media profiles (one URL per line). */
add_action(
	'admin_init',
	static function () {
		register_setting(
			'general',
			'uni_social_profiles',
			array(
				'type'              => 'string',
				'sanitize_callback' => static fn( $v ) => implode( "\n", array_filter( array_map( static fn( $u ) => esc_url_raw( trim( $u ), array( 'https' ) ), explode( "\n", (string) $v ) ) ) ),
			)
		);
		add_settings_field(
			'uni_social_profiles',
			__( 'Social media profiles', 'uni-social' ),
			static function () {
				echo '<textarea class="large-text" rows="4" name="uni_social_profiles">' . esc_textarea( (string) get_option( 'uni_social_profiles', '' ) ) . '</textarea><p class="description">' . esc_html__( 'One https address per line (Facebook, Instagram, X, YouTube, LinkedIn, Nextdoor, TikTok).', 'uni-social' ) . '</p>';
			},
			'general'
		);
	}
);

/** [uni_social] – links to the site's profiles. */
add_shortcode(
	'uni_social',
	static function () {
		$links = Share::profiles( (string) get_option( 'uni_social_profiles', '' ) );
		if ( ! $links ) {
			return '';
		}
		$out = '<nav class="uni-social" aria-label="' . esc_attr__( 'Social media', 'uni-social' ) . '"><ul>';
		foreach ( $links as $l ) {
			$out .= '<li><a href="' . esc_url( $l['url'] ) . '" rel="me noopener">' . esc_html( $l['name'] ) . '</a></li>';
		}
		return $out . '</ul></nav>';
	}
);

/** Share links under every page and item. */
add_filter(
	'the_content',
	static function ( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || ! apply_filters( 'uni_social_share', true, get_post() ) ) {
			return $content;
		}
		$out = '<nav class="uni-share" aria-label="' . esc_attr__( 'Share this page', 'uni-social' ) . '"><h2 class="uni-share-title">' . esc_html__( 'Share this page', 'uni-social' ) . '</h2><ul>';
		foreach ( Share::links( get_permalink(), get_the_title() ) as $l ) {
			$out .= '<li><a href="' . esc_url( $l['url'] ) . '" rel="noopener">' . esc_html( $l['name'] ) . '</a></li>';
		}
		return $content . $out . '</ul></nav>';
	},
	30
);
