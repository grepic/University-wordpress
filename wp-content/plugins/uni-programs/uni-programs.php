<?php
/**
 * Plugin Name:       University Programs
 * Description:       Classes, camps and recreation programs: dates, schedule, ages, fee, location and registration with a place limit (using University Forms) or an outside registration link.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-programs
 * University Group:         Services
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

use Grepic\UniCore\Registry;

add_action(
	'uni_core_init',
	static function ( Registry $r ) {
		$r->content_type(
			'uni_program',
			array(
				'label'    => __( 'Programs & classes', 'uni-programs' ),
				'singular' => __( 'Program', 'uni-programs' ),
				'slug'     => 'programs',
				'icon'     => 'dashicons-welcome-learn-more',
				'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
				'schema'   => 'uni_programs_schema',
				'fields'   => array(
					'start'            => array(
						'type'  => 'date',
						'label' => __( 'First day', 'uni-programs' ),
					),
					'end'              => array(
						'type'  => 'date',
						'label' => __( 'Last day', 'uni-programs' ),
					),
					'schedule'         => array(
						'type'  => 'text',
						'label' => __( 'Schedule', 'uni-programs' ),
						'help'  => __( 'E.g. Tuesdays and Thursdays, 6–7:30 pm.', 'uni-programs' ),
					),
					'location'         => array(
						'type'  => 'text',
						'label' => __( 'Location', 'uni-programs' ),
					),
					'ages'             => array(
						'type'  => 'text',
						'label' => __( 'Ages', 'uni-programs' ),
						'help'  => __( 'E.g. 6–12, Adults, 55+.', 'uni-programs' ),
					),
					'fee'              => array(
						'type'  => 'text',
						'label' => __( 'Fee', 'uni-programs' ),
						'help'  => __( 'E.g. $45 residents, $60 non-residents.', 'uni-programs' ),
					),
					'capacity'         => array(
						'type'  => 'number',
						'label' => __( 'Places', 'uni-programs' ),
					),
					'registration_url' => array(
						'type'  => 'url',
						'label' => __( 'Register online (outside system)', 'uni-programs' ),
					),
					'form'             => array(
						'type'      => 'post',
						'label'     => __( 'Registration form', 'uni-programs' ),
						'post_type' => 'uni_form',
						'help'      => __( 'A form from Online forms, shown under the text. Set a limit on the form to close it when places run out.', 'uni-programs' ),
					),
					'instructor'       => array(
						'type'  => 'text',
						'label' => __( 'Instructor', 'uni-programs' ),
					),
				),
			)
		);
		$r->taxonomy(
			'uni_program_category',
			array( 'uni_program' ),
			array(
				'label' => __( 'Program categories', 'uni-programs' ),
				'slug'  => 'program-category',
				'terms' => array( 'Arts', 'Sports', 'Fitness', 'Seniors', 'Youth', 'Camps', 'Education' ),
			)
		);
	}
);

function uni_programs_schema( WP_Post $p ): array {
	return array_filter(
		array(
			'@type'           => 'EducationEvent',
			'name'            => get_the_title( $p ),
			'url'             => get_permalink( $p ),
			'startDate'       => Registry::get( $p->ID, 'start' ),
			'endDate'         => Registry::get( $p->ID, 'end' ),
			'location'        => Registry::get( $p->ID, 'location' ) ? array(
				'@type' => 'Place',
				'name'  => Registry::get( $p->ID, 'location' ),
			) : null,
			'typicalAgeRange' => Registry::get( $p->ID, 'ages' ),
			'organizer'       => array(
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name' ),
			),
		)
	);
}

/** Program list shows the next programs first; finished ones drop off. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! $q->is_post_type_archive( 'uni_program' ) ) {
			return;
		}
		$q->set(
			'meta_query',
			array(
				'relation' => 'OR',
				array(
					'key'     => 'uni_end',
					'value'   => current_time( 'Y-m-d' ),
					'compare' => '>=',
				),
				array(
					'key'     => 'uni_end',
					'compare' => 'NOT EXISTS',
				),
			)
		);
		$q->set( 'orderby', 'meta_value' );
		$q->set( 'meta_key', 'uni_start' );
		$q->set( 'order', 'ASC' );
	}
);
