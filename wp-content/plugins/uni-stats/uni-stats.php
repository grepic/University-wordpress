<?php
/**
 * Plugin Name:       University Facts & Figures
 * Description:       "By the numbers" figures (population, students, acres of parks, graduates employed) shown as a band on the home page or anywhere with [uni_stats].
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-stats
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

use Grepic\UniCore\Registry;

add_action(
	'uni_core_init',
	static function ( Registry $r ) {
		$r->content_type(
			'uni_stat',
			array(
				'label'    => __( 'Facts & figures', 'uni-stats' ),
				'singular' => __( 'Figure', 'uni-stats' ),
				'public'   => false,
				'archive'  => false,
				'icon'     => 'dashicons-chart-bar',
				'supports' => array( 'title' ),
				'fields'   => array(
					'value'  => array(
						'label'    => __( 'Number shown', 'uni-stats' ),
						'required' => true,
						'help'     => __( 'As it should read, e.g. "28,000", "94%" or "$1.2M". The title is the line under it.', 'uni-stats' ),
					),
					'source' => array( 'label' => __( 'Source and year', 'uni-stats' ) ),
					'link'   => array(
						'type'  => 'url',
						'label' => __( 'Link', 'uni-stats' ),
					),
					'order'  => array(
						'type'  => 'number',
						'label' => __( 'Order', 'uni-stats' ),
					),
				),
			)
		);
	}
);

/** Figures in their order. */
function uni_stats_items( int $limit = 6 ): array {
	$items = get_posts(
		array(
			'post_type'   => 'uni_stat',
			'numberposts' => 50,
			'orderby'     => 'title',
			'order'       => 'ASC',
		)
	);
	usort( $items, static fn( $a, $b ) => (int) Registry::get( $a->ID, 'order' ) <=> (int) Registry::get( $b->ID, 'order' ) );
	return array_slice( $items, 0, $limit );
}

/** [uni_stats limit="4"] */
add_shortcode(
	'uni_stats',
	static function ( $atts ) {
		$a     = shortcode_atts( array( 'limit' => 6 ), $atts, 'uni_stats' );
		$items = uni_stats_items( min( 12, absint( $a['limit'] ) ) );
		if ( ! $items ) {
			return '';
		}
		$out = '<section class="uni-stats" aria-label="' . esc_attr__( 'By the numbers', 'uni-stats' ) . '"><ul>';
		foreach ( $items as $p ) {
			$link = Registry::get( $p->ID, 'link' );
			$text = '<strong class="uni-stat-value">' . esc_html( Registry::get( $p->ID, 'value' ) ) . '</strong> <span class="uni-stat-label">' . esc_html( get_the_title( $p ) ) . '</span>';
			$out .= '<li>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . $text . '</a>' : $text ) . '</li>';
		}
		return $out . '</ul></section>';
	}
);
