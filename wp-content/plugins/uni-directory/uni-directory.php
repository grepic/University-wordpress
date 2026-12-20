<?php
/**
 * Plugin Name:       University Directory
 * Description:       Staff, officials, board members, tenants or partners directory with contact details, groups and Person structured data.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-directory
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_person',
			array(
				'label'    => __( 'Directory', 'uni-directory' ),
				'singular' => __( 'Directory entry', 'uni-directory' ),
				'slug'     => 'directory',
				'icon'     => 'dashicons-id',
				'supports' => array( 'title', 'editor', 'thumbnail', 'revisions', 'page-attributes' ),
				'fields'   => array(
					'job_title'  => array( 'label' => __( 'Title / role', 'uni-directory' ) ),
					'department' => array(
						'type'      => 'post',
						'post_type' => 'uni_department',
						'label'     => __( 'Department', 'uni-directory' ),
					),
					'phone'      => array(
						'type'  => 'tel',
						'label' => __( 'Phone', 'uni-directory' ),
					),
					'email'      => array(
						'type'  => 'email',
						'label' => __( 'Email', 'uni-directory' ),
					),
					'office'     => array( 'label' => __( 'Office / location', 'uni-directory' ) ),
					'website'    => array(
						'type'  => 'url',
						'label' => __( 'Website', 'uni-directory' ),
					),
					'term_ends'  => array(
						'type'  => 'date',
						'label' => __( 'Term ends', 'uni-directory' ),
						'help'  => __( 'For elected and appointed officials.', 'uni-directory' ),
					),
				),
				'schema'   => static fn( WP_Post $p ) => array_filter(
					array(
						'@type'     => 'Person',
						'name'      => get_the_title( $p ),
						'jobTitle'  => \Grepic\UniCore\Registry::get( $p->ID, 'job_title' ),
						'telephone' => \Grepic\UniCore\Registry::get( $p->ID, 'phone' ),
						'email'     => \Grepic\UniCore\Registry::get( $p->ID, 'email' ),
						'url'       => get_permalink( $p ),
					)
				),
			)
		);
		$r->taxonomy(
			'uni_directory_group',
			array( 'uni_person' ),
			array(
				'label' => __( 'Directory groups', 'uni-directory' ),
				'slug'  => 'directory-group',
				'terms' => array( 'Staff', 'Elected officials', 'Boards & commissions', 'Tenants', 'Partners' ),
			)
		);
	}
);

/** Directory is listed alphabetically. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( ! is_admin() && $q->is_main_query() && ( $q->is_post_type_archive( 'uni_person' ) || $q->is_tax( 'uni_directory_group' ) ) ) {
			$q->set(
				'orderby',
				array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				)
			);
			$q->set( 'posts_per_page', 50 );
		}
	}
);
