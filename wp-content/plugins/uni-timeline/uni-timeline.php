<?php
/**
 * Plugin Name:       University Timeline
 * Description:       History and milestones shown as an accessible timeline: year, title and text, in order.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-timeline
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
			'uni_milestone',
			array(
				'label'    => __( 'Timeline', 'uni-timeline' ),
				'singular' => __( 'Milestone', 'uni-timeline' ),
				'slug'     => 'history',
				'icon'     => 'dashicons-backup',
				'supports' => array( 'title', 'editor', 'thumbnail' ),
				'fields'   => array(
					'year'       => array(
						'type'  => 'number',
						'label' => __( 'Year', 'uni-timeline' ),
					),
					'date_label' => array(
						'type'  => 'text',
						'label' => __( 'Date shown', 'uni-timeline' ),
						'help'  => __( 'Optional, e.g. "Spring 1998". Otherwise the year.', 'uni-timeline' ),
					),
				),
			)
		);
	}
);

/** [uni_timeline] lists milestones oldest first. */
add_shortcode(
	'uni_timeline',
	static function () {
		$items = get_posts(
			array(
				'post_type'   => 'uni_milestone',
				'numberposts' => 200,
				'meta_key'    => 'uni_year', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'     => 'meta_value_num',
				'order'       => 'ASC',
			)
		);
		if ( ! $items ) {
			return '';
		}
		$out = '<ol class="uni-timeline">';
		foreach ( $items as $m ) {
			$when = Registry::get( $m->ID, 'date_label' ) ?: Registry::get( $m->ID, 'year' );
			$out .= '<li><p class="uni-timeline-date"><strong>' . esc_html( $when ) . '</strong></p><h3>' . esc_html( get_the_title( $m ) ) . '</h3>' . wp_kses_post( wpautop( $m->post_content ) ) . '</li>';
		}
		return $out . '</ol>';
	}
);

add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( ! is_admin() && $q->is_main_query() && $q->is_post_type_archive( 'uni_milestone' ) ) {
			$q->set( 'meta_key', 'uni_year' );
			$q->set( 'orderby', 'meta_value_num' );
			$q->set( 'order', 'ASC' );
			$q->set( 'posts_per_page', 200 );
		}
	}
);
