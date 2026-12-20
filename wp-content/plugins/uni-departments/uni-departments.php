<?php
/**
 * Plugin Name:       University Departments & Services
 * Description:       Department pages with contact details and office hours, plus a services catalog ("I want to…") with online links, fees and categories.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-departments
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_department',
			array(
				'label'        => __( 'Departments', 'uni-departments' ),
				'singular'     => __( 'Department', 'uni-departments' ),
				'slug'         => 'departments',
				'icon'         => 'dashicons-building',
				'hierarchical' => true,
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'page-attributes' ),
				'fields'       => array(
					'head'    => array( 'label' => __( 'Director / head', 'uni-departments' ) ),
					'phone'   => array(
						'type'  => 'tel',
						'label' => __( 'Phone', 'uni-departments' ),
					),
					'email'   => array(
						'type'  => 'email',
						'label' => __( 'Email', 'uni-departments' ),
					),
					'address' => array(
						'type'  => 'textarea',
						'label' => __( 'Address', 'uni-departments' ),
					),
					'hours'   => array(
						'type'  => 'textarea',
						'label' => __( 'Office hours', 'uni-departments' ),
					),
				),
				'schema'       => static fn( WP_Post $p ) => array_filter(
					array(
						'@type'        => 'GovernmentOffice',
						'name'         => get_the_title( $p ),
						'url'          => get_permalink( $p ),
						'telephone'    => \Grepic\UniCore\Registry::get( $p->ID, 'phone' ),
						'email'        => \Grepic\UniCore\Registry::get( $p->ID, 'email' ),
						'address'      => \Grepic\UniCore\Registry::get( $p->ID, 'address' ),
						'openingHours' => \Grepic\UniCore\Registry::get( $p->ID, 'hours' ),
					)
				),
			)
		);
		$r->content_type(
			'uni_service',
			array(
				'label'    => __( 'Services', 'uni-departments' ),
				'singular' => __( 'Service', 'uni-departments' ),
				'slug'     => 'services',
				'icon'     => 'dashicons-clipboard',
				'fields'   => array(
					'department'      => array(
						'type'      => 'post',
						'post_type' => 'uni_department',
						'label'     => __( 'Department', 'uni-departments' ),
					),
					'online_url'      => array(
						'type'      => 'url',
						'label'     => __( 'Do it online', 'uni-departments' ),
						'link_text' => __( 'Start online', 'uni-departments' ),
					),
					'fee'             => array( 'label' => __( 'Fee', 'uni-departments' ) ),
					'processing_time' => array( 'label' => __( 'Processing time', 'uni-departments' ) ),
					'eligibility'     => array(
						'type'  => 'textarea',
						'label' => __( 'Who can apply', 'uni-departments' ),
					),
					'icon'            => array(
						'type'    => 'select',
						'label'   => __( 'Icon on the home page', 'uni-departments' ),
						'help'    => __( 'Services with an icon show as "I want to…" tiles at the top of the home page.', 'uni-departments' ),
						'options' => array_combine( array_keys( \Grepic\UniCore\Icons::PATHS ), array_map( static fn( $k ) => ucfirst( $k ), array_keys( \Grepic\UniCore\Icons::PATHS ) ) ),
						'hidden'  => true,
					),
				),
				'schema'   => static fn( WP_Post $p ) => array(
					'@type'    => 'GovernmentService',
					'name'     => get_the_title( $p ),
					'url'      => get_permalink( $p ),
					'provider' => array(
						'@type' => 'GovernmentOrganization',
						'name'  => get_bloginfo( 'name' ),
					),
				),
			)
		);
		$r->taxonomy(
			'uni_service_category',
			array( 'uni_service' ),
			array(
				'label' => __( 'Service categories', 'uni-departments' ),
				'slug'  => 'service-category',
				'terms' => array( 'Permits & licenses', 'Pay a bill', 'Report a problem', 'Utilities', 'Trash & recycling', 'Parks & recreation', 'Public safety', 'Housing' ),
			)
		);
	}
);

/**
 * Quick links with icons ("I want to…" tiles): the list set in University Site → Quick links
 * (option uni_quick_links), otherwise services that have an icon.
 *
 * @return array<int,array{label:string,url:string,icon:string}>
 */
function uni_departments_quick_links( int $limit = 8 ): array {
	$links = array_filter( (array) get_option( 'uni_quick_links', array() ), static fn( $l ) => is_array( $l ) && ! empty( $l['label'] ) && ! empty( $l['url'] ) );
	if ( $links ) {
		return array_slice( array_values( $links ), 0, $limit );
	}
	$out = array();
	foreach ( get_posts(
		array(
			'post_type'    => 'uni_service',
			'numberposts'  => $limit,
			'meta_key'     => 'uni_icon', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare' => '!=',
			'meta_value'   => '', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'      => 'menu_order title',
			'order'        => 'ASC',
		)
	) as $p ) {
		$out[] = array(
			'label' => get_the_title( $p ),
			'url'   => get_permalink( $p ),
			'icon'  => \Grepic\UniCore\Registry::get( $p->ID, 'icon' ),
		);
	}
	return $out;
}

/** [uni_quick_links]: icon tiles for the most used tasks. */
add_shortcode(
	'uni_quick_links',
	static function () {
		$links = uni_departments_quick_links();
		if ( ! $links ) {
			return '';
		}
		$out = '<nav class="uni-quick-links" aria-label="' . esc_attr__( 'I want to', 'uni-departments' ) . '"><ul>';
		foreach ( $links as $l ) {
			$out .= '<li><a href="' . esc_url( $l['url'] ) . '">' . \Grepic\UniCore\Icons::svg( (string) ( $l['icon'] ?? 'info' ) ) . '<span>' . esc_html( $l['label'] ) . '</span></a></li>';
		}
		return $out . '</ul></nav>';
	}
);

/** Department pages link to the department's own calendar. */
add_filter(
	'the_content',
	static function ( $content ) {
		if ( ! is_singular( 'uni_department' ) || ! in_the_loop() || ! post_type_exists( 'uni_event' ) ) {
			return $content;
		}
		$url = add_query_arg( 'department', get_the_ID(), get_post_type_archive_link( 'uni_event' ) );
		return $content . '<p class="uni-dept-calendar"><a href="' . esc_url( $url ) . '">' . esc_html__( 'Department calendar', 'uni-departments' ) . '</a> · <a href="' . esc_url( add_query_arg( 'ical', 1, $url ) ) . '">' . esc_html__( 'Add to my calendar (.ics)', 'uni-departments' ) . '</a></p>';
	},
	30
);

/**
 * Quick links for a headless front end: same list as [uni_quick_links],
 * with this site's own addresses made relative.
 *
 * @return array<int,array{label:string,url:string,icon:string}>
 */
function uni_departments_quick_links_rest(): array {
	$home = untrailingslashit( home_url() );
	return array_map(
		static function ( $l ) use ( $home ) {
			$url = (string) $l['url'];
			if ( 0 === strpos( $url, $home . '/' ) ) {
				$url = substr( $url, strlen( $home ) );
			}
			return array(
				'label' => (string) $l['label'],
				'url'   => $url,
				'icon'  => (string) ( $l['icon'] ?? 'info' ),
			);
		},
		uni_departments_quick_links()
	);
}

/** GET /wp-json/uni/v1/quick-links. */
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'uni/v1',
			'/quick-links',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static fn() => array( 'links' => uni_departments_quick_links_rest() ),
			)
		);
	}
);
