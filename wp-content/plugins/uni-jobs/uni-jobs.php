<?php
/**
 * Plugin Name:       University Jobs
 * Description:       Job postings with closing dates, apply links and JobPosting structured data; closed jobs drop off the listing automatically.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-jobs
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_job',
			array(
				'label'    => __( 'Jobs', 'uni-jobs' ),
				'singular' => __( 'Job', 'uni-jobs' ),
				'slug'     => 'jobs',
				'icon'     => 'dashicons-businessperson',
				'fields'   => array(
					'department'      => array(
						'type'      => 'post',
						'post_type' => 'uni_department',
						'label'     => __( 'Department', 'uni-jobs' ),
					),
					'closing_date'    => array(
						'type'  => 'date',
						'label' => __( 'Closing date', 'uni-jobs' ),
					),
					'salary'          => array( 'label' => __( 'Salary', 'uni-jobs' ) ),
					'employment_type' => array(
						'type'    => 'select',
						'label'   => __( 'Employment type', 'uni-jobs' ),
						'options' => array(
							'FULL_TIME' => __( 'Full time', 'uni-jobs' ),
							'PART_TIME' => __( 'Part time', 'uni-jobs' ),
							'TEMPORARY' => __( 'Temporary', 'uni-jobs' ),
							'SEASONAL'  => __( 'Seasonal', 'uni-jobs' ),
							'INTERN'    => __( 'Internship', 'uni-jobs' ),
						),
					),
					'location'        => array( 'label' => __( 'Location', 'uni-jobs' ) ),
					'apply_url'       => array(
						'type'      => 'url',
						'label'     => __( 'Apply', 'uni-jobs' ),
						'link_text' => __( 'Apply for this job', 'uni-jobs' ),
					),
				),
				'schema'   => static fn( WP_Post $p ) => array_filter(
					array(
						'@type'              => 'JobPosting',
						'title'              => get_the_title( $p ),
						'description'        => wp_strip_all_tags( $p->post_content ),
						'datePosted'         => get_post_time( 'Y-m-d', false, $p ),
						'validThrough'       => \Grepic\UniCore\Registry::get( $p->ID, 'closing_date' ),
						'employmentType'     => \Grepic\UniCore\Registry::get( $p->ID, 'employment_type' ),
						'hiringOrganization' => array(
							'@type'  => 'GovernmentOrganization',
							'name'   => get_bloginfo( 'name' ),
							'sameAs' => home_url(),
						),
						'jobLocation'        => array(
							'@type'   => 'Place',
							'address' => \Grepic\UniCore\Registry::get( $p->ID, 'location' ) ?: get_bloginfo( 'name' ),
						),
					)
				),
			)
		);
		$r->taxonomy(
			'uni_job_category',
			array( 'uni_job' ),
			array(
				'label' => __( 'Job categories', 'uni-jobs' ),
				'slug'  => 'job-category',
			)
		);
	}
);

/** Hide closed jobs from the listing. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( ! is_admin() && $q->is_main_query() && $q->is_post_type_archive( 'uni_job' ) ) {
			$q->set(
				'meta_query',
				array(
					'relation' => 'OR',
					array(
						'key'     => 'uni_closing_date',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'uni_closing_date',
						'value'   => current_time( 'Y-m-d' ),
						'compare' => '>=',
					),
				)
			);
		}
	}
);
