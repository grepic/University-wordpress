<?php
/**
 * Plugin Name:       University Academics
 * Description:       For universities, colleges and law schools: degrees and programs with Apply, Request information and Visit links, a course catalog, centers and clinics, colleges and subject areas, and faculty profile fields (expertise, education, publications, office hours, CV) on the Directory.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-academics
 * University Group:         Sector
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

use Grepic\UniCore\Registry;

add_action(
	'uni_core_init',
	static function ( Registry $r ) {
		$r->content_type(
			'uni_degree',
			array(
				'label'    => __( 'Degrees & programs', 'uni-academics' ),
				'singular' => __( 'Degree program', 'uni-academics' ),
				'slug'     => 'degrees',
				'icon'     => 'dashicons-welcome-learn-more',
				'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
				'fields'   => array(
					'level'        => array(
						'type'    => 'select',
						'label'   => __( 'Level', 'uni-academics' ),
						'options' => array(
							'certificate'  => __( 'Certificate', 'uni-academics' ),
							'associate'    => __( 'Associate', 'uni-academics' ),
							'bachelor'     => __( 'Bachelor\'s', 'uni-academics' ),
							'master'       => __( 'Master\'s', 'uni-academics' ),
							'doctoral'     => __( 'Doctoral', 'uni-academics' ),
							'professional' => __( 'Professional (JD, MD)', 'uni-academics' ),
							'joint'        => __( 'Joint degree', 'uni-academics' ),
						),
					),
					'award'        => array(
						'label' => __( 'Degree awarded', 'uni-academics' ),
						'help'  => __( 'E.g. JD, LL.M., M.S.', 'uni-academics' ),
					),
					'format'       => array(
						'type'    => 'select',
						'label'   => __( 'Format', 'uni-academics' ),
						'options' => array(
							'on_campus' => __( 'On campus', 'uni-academics' ),
							'online'    => __( 'Online', 'uni-academics' ),
							'hybrid'    => __( 'Hybrid', 'uni-academics' ),
						),
					),
					'duration'     => array( 'label' => __( 'Length', 'uni-academics' ) ),
					'credits'      => array(
						'type'  => 'number',
						'label' => __( 'Credit hours', 'uni-academics' ),
					),
					'starts'       => array( 'label' => __( 'Start terms', 'uni-academics' ) ),
					'tuition'      => array( 'label' => __( 'Tuition', 'uni-academics' ) ),
					'requirements' => array(
						'type'  => 'textarea',
						'label' => __( 'Admission requirements', 'uni-academics' ),
					),
					'outcomes'     => array(
						'type'  => 'textarea',
						'label' => __( 'Career outcomes', 'uni-academics' ),
					),
					'apply_url'    => array(
						'type'      => 'url',
						'label'     => __( 'Apply', 'uni-academics' ),
						'link_text' => __( 'Apply now', 'uni-academics' ),
					),
					'info_url'     => array(
						'type'      => 'url',
						'label'     => __( 'Request information', 'uni-academics' ),
						'link_text' => __( 'Request information', 'uni-academics' ),
					),
					'visit_url'    => array(
						'type'      => 'url',
						'label'     => __( 'Visit', 'uni-academics' ),
						'link_text' => __( 'Plan a visit', 'uni-academics' ),
					),
					'contact'      => array(
						'type'  => 'email',
						'label' => __( 'Admissions contact', 'uni-academics' ),
					),
				),
				'schema'   => static fn( WP_Post $p ) => array_filter(
					array(
						'@type'                        => 'EducationalOccupationalProgram',
						'name'                         => get_the_title( $p ),
						'url'                          => get_permalink( $p ),
						'description'                  => wp_strip_all_tags( get_the_excerpt( $p ) ),
						'educationalCredentialAwarded' => Registry::get( $p->ID, 'award' ),
						'educationalProgramMode'       => Registry::get( $p->ID, 'format' ),
						'timeToComplete'               => Registry::get( $p->ID, 'duration' ),
						'numberOfCredits'              => Registry::get( $p->ID, 'credits' ),
						'provider'                     => array(
							'@type' => 'CollegeOrUniversity',
							'name'  => get_bloginfo( 'name' ),
						),
					)
				),
			)
		);
		$r->content_type(
			'uni_course',
			array(
				'label'    => __( 'Course catalog', 'uni-academics' ),
				'singular' => __( 'Course', 'uni-academics' ),
				'slug'     => 'courses',
				'icon'     => 'dashicons-book',
				'supports' => array( 'title', 'editor', 'revisions' ),
				'fields'   => array(
					'code'          => array(
						'label'    => __( 'Course number', 'uni-academics' ),
						'required' => true,
					),
					'credits'       => array(
						'type'  => 'number',
						'label' => __( 'Credits', 'uni-academics' ),
					),
					'prerequisites' => array( 'label' => __( 'Prerequisites', 'uni-academics' ) ),
					'terms'         => array( 'label' => __( 'Offered', 'uni-academics' ) ),
					'instructor'    => array(
						'type'      => 'post',
						'post_type' => 'uni_person',
						'label'     => __( 'Instructor', 'uni-academics' ),
					),
					'format'        => array(
						'type'    => 'select',
						'label'   => __( 'Format', 'uni-academics' ),
						'options' => array(
							'lecture'    => __( 'Lecture', 'uni-academics' ),
							'seminar'    => __( 'Seminar', 'uni-academics' ),
							'clinic'     => __( 'Clinic', 'uni-academics' ),
							'online'     => __( 'Online', 'uni-academics' ),
							'externship' => __( 'Externship', 'uni-academics' ),
						),
					),
				),
				'schema'   => static fn( WP_Post $p ) => array_filter(
					array(
						'@type'               => 'Course',
						'name'                => get_the_title( $p ),
						'courseCode'          => Registry::get( $p->ID, 'code' ),
						'url'                 => get_permalink( $p ),
						'description'         => wp_strip_all_tags( $p->post_content ),
						'coursePrerequisites' => Registry::get( $p->ID, 'prerequisites' ),
						'provider'            => array(
							'@type' => 'CollegeOrUniversity',
							'name'  => get_bloginfo( 'name' ),
						),
					)
				),
			)
		);
		$r->content_type(
			'uni_center',
			array(
				'label'    => __( 'Centers & clinics', 'uni-academics' ),
				'singular' => __( 'Center or clinic', 'uni-academics' ),
				'slug'     => 'centers',
				'icon'     => 'dashicons-groups',
				'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
				'fields'   => array(
					'director'  => array(
						'type'      => 'post',
						'post_type' => 'uni_person',
						'label'     => __( 'Director', 'uni-academics' ),
					),
					'location'  => array( 'label' => __( 'Location', 'uni-academics' ) ),
					'email'     => array(
						'type'  => 'email',
						'label' => __( 'Email', 'uni-academics' ),
					),
					'phone'     => array(
						'type'  => 'tel',
						'label' => __( 'Phone', 'uni-academics' ),
					),
					'website'   => array(
						'type'  => 'url',
						'label' => __( 'Website', 'uni-academics' ),
					),
					'apply_url' => array(
						'type'      => 'url',
						'label'     => __( 'Apply or get help', 'uni-academics' ),
						'link_text' => __( 'Apply or get help', 'uni-academics' ),
						'help'      => __( 'For clinics that take clients or students.', 'uni-academics' ),
					),
				),
			)
		);
		$r->taxonomy(
			'uni_school',
			array( 'uni_degree', 'uni_course', 'uni_center', 'uni_person' ),
			array(
				'label' => __( 'Colleges & schools', 'uni-academics' ),
				'slug'  => 'school',
				'terms' => array( 'College of Arts & Sciences', 'College of Business', 'College of Law', 'Graduate School' ),
			)
		);
		$r->taxonomy(
			'uni_subject',
			array( 'uni_degree', 'uni_course', 'uni_person' ),
			array(
				'label'        => __( 'Subject areas', 'uni-academics' ),
				'slug'         => 'subject',
				'hierarchical' => false,
			)
		);
		$r->taxonomy(
			'uni_interest',
			array( 'uni_degree' ),
			array(
				'label'        => __( 'Areas of interest', 'uni-academics' ),
				'slug'         => 'interest',
				'hierarchical' => false,
				'terms'        => array( 'Business', 'Education', 'Health', 'Law & policy', 'Arts & humanities', 'Science & technology', 'Social sciences' ),
			)
		);
		$r->taxonomy(
			'uni_campus',
			array( 'uni_degree', 'uni_course', 'uni_center' ),
			array(
				'label' => __( 'Campuses & locations', 'uni-academics' ),
				'slug'  => 'campus',
				'terms' => array( 'Main campus', 'Online' ),
			)
		);
		$r->taxonomy(
			'uni_expertise',
			array( 'uni_person' ),
			array(
				'label'        => __( 'Expertise (for Find an expert)', 'uni-academics' ),
				'slug'         => 'expertise',
				'hierarchical' => false,
			)
		);
		$r->extend(
			'uni_degree',
			array(
				'catalog_url' => array(
					'type'      => 'url',
					'label'     => __( 'Catalog page', 'uni-academics' ),
					'link_text' => __( 'Courses and requirements in the catalog', 'uni-academics' ),
					'help'      => __( 'Link to the program in the academic catalog (Acalog, Coursedog, CourseLeaf).', 'uni-academics' ),
				),
				'deadline'    => array(
					'type'  => 'date',
					'label' => __( 'Next application deadline', 'uni-academics' ),
				),
			)
		);
		$r->extend(
			'uni_person',
			array(
				'profile_type' => array(
					'type'    => 'select',
					'label'   => __( 'Profile type', 'uni-academics' ),
					'options' => array(
						'faculty'  => __( 'Faculty', 'uni-academics' ),
						'adjunct'  => __( 'Adjunct faculty', 'uni-academics' ),
						'emeritus' => __( 'Emeritus', 'uni-academics' ),
						'staff'    => __( 'Staff', 'uni-academics' ),
					),
				),
				'expertise'    => array(
					'type'  => 'textarea',
					'label' => __( 'Areas of expertise', 'uni-academics' ),
				),
				'education'    => array(
					'type'  => 'textarea',
					'label' => __( 'Education', 'uni-academics' ),
				),
				'publications' => array(
					'type'  => 'textarea',
					'label' => __( 'Selected publications', 'uni-academics' ),
				),
				'office_hours' => array( 'label' => __( 'Office hours', 'uni-academics' ) ),
				'media_expert' => array(
					'type'  => 'checkbox',
					'label' => __( 'Available to talk to the media', 'uni-academics' ),
				),
				'cv'           => array(
					'type'  => 'attachment',
					'label' => __( 'CV (PDF)', 'uni-academics' ),
				),
			)
		);
	},
	20
);

/** Degrees by level and name; courses by number. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( is_admin() || ! $q->is_main_query() ) {
			return;
		}
		if ( $q->is_post_type_archive( 'uni_course' ) ) {
			$q->set( 'meta_key', 'uni_code' );
			$q->set( 'orderby', 'meta_value' );
			$q->set( 'order', 'ASC' );
			$q->set( 'posts_per_page', 100 );
		} elseif ( $q->is_post_type_archive( array( 'uni_degree', 'uni_center' ) ) ) {
			$q->set( 'orderby', 'title' );
			$q->set( 'order', 'ASC' );
			$q->set( 'posts_per_page', 50 );
		}
	}
);

/**
 * Degrees matching the program finder filters.
 *
 * @param array<string,string> $f Filters: level, format, school, interest, campus, q.
 * @return WP_Post[]
 */
function uni_academics_find_programs( array $f ): array {
	$tax  = array();
	$meta = array();
	foreach ( array(
		'school'   => 'uni_school',
		'interest' => 'uni_interest',
		'campus'   => 'uni_campus',
	) as $key => $taxonomy ) {
		if ( ! empty( $f[ $key ] ) && taxonomy_exists( $taxonomy ) ) {
			$tax[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => sanitize_title( $f[ $key ] ),
			);
		}
	}
	foreach ( array( 'level', 'format' ) as $key ) {
		if ( ! empty( $f[ $key ] ) ) {
			$meta[] = array(
				'key'   => 'uni_' . $key,
				'value' => sanitize_key( $f[ $key ] ),
			);
		}
	}
	$args = array(
		'post_type'   => 'uni_degree',
		'post_status' => 'publish',
		'numberposts' => 200,
		'orderby'     => 'title',
		'order'       => 'ASC',
		's'           => isset( $f['q'] ) ? sanitize_text_field( $f['q'] ) : '',
	);
	if ( $tax ) {
		$args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	if ( $meta ) {
		$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	return get_posts( $args );
}

/** [uni_program_finder]: search and filter degrees by level, format, college, interest and campus. Works without JavaScript. */
add_shortcode(
	'uni_program_finder',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search form.
		$f = array();
		foreach ( array( 'level', 'format', 'school', 'interest', 'campus', 'q' ) as $key ) {
			$f[ $key ] = isset( $_GET[ 'pf_' . $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'pf_' . $key ] ) ) : '';
		}
		// phpcs:enable
		$fields = Registry::instance()->fields( 'uni_degree' );
		$select = static function ( string $key, string $label, array $options ) use ( $f ): string {
			$out = '<p><label for="pf-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><select id="pf-' . esc_attr( $key ) . '" name="pf_' . esc_attr( $key ) . '"><option value="">' . esc_html__( 'Any', 'uni-academics' ) . '</option>';
			foreach ( $options as $value => $text ) {
				$out .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( $f[ $key ], (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
			}
			return $out . '</select></p>';
		};
		$terms  = static function ( string $taxonomy ): array {
			$out = array();
			foreach ( taxonomy_exists( $taxonomy ) ? get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			) : array() as $t ) {
				$out[ $t->slug ] = $t->name;
			}
			return $out;
		};
		$html   = '<form class="uni-program-finder" role="search" method="get" aria-label="' . esc_attr__( 'Find a program', 'uni-academics' ) . '">';
		$html  .= '<p><label for="pf-q">' . esc_html__( 'Keyword', 'uni-academics' ) . '</label><input type="search" id="pf-q" name="pf_q" value="' . esc_attr( $f['q'] ) . '"></p>';
		$html  .= $select( 'level', __( 'Level', 'uni-academics' ), $fields['level']['options'] ?? array() );
		$html  .= $select( 'format', __( 'Format', 'uni-academics' ), $fields['format']['options'] ?? array() );
		$html  .= $select( 'school', __( 'College or school', 'uni-academics' ), $terms( 'uni_school' ) );
		$html  .= $select( 'interest', __( 'Area of interest', 'uni-academics' ), $terms( 'uni_interest' ) );
		$html  .= $select( 'campus', __( 'Campus', 'uni-academics' ), $terms( 'uni_campus' ) );
		$html  .= '<p><button type="submit">' . esc_html__( 'Find programs', 'uni-academics' ) . '</button></p></form>';
		$found  = uni_academics_find_programs( $f );
		/* translators: %d: number of programs. */
		$html .= '<p class="uni-program-count" role="status">' . esc_html( sprintf( _n( '%d program', '%d programs', count( $found ), 'uni-academics' ), count( $found ) ) ) . '</p><ul class="uni-program-results">';
		foreach ( $found as $p ) {
			$meta  = array_filter( array( $fields['level']['options'][ Registry::get( $p->ID, 'level' ) ] ?? '', $fields['format']['options'][ Registry::get( $p->ID, 'format' ) ] ?? '' ) );
			$html .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>' . ( $meta ? ' <span class="uni-meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>' : '' ) . '</li>';
		}
		return $html . '</ul>';
	}
);

/** [uni_experts]: faculty available to the media, filtered by expertise. */
add_shortcode(
	'uni_experts',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$topic = isset( $_GET['expertise'] ) ? sanitize_title( wp_unslash( $_GET['expertise'] ) ) : '';
		$args  = array(
			'post_type'   => 'uni_person',
			'numberposts' => 200,
			'orderby'     => 'title',
			'order'       => 'ASC',
			'meta_key'    => 'uni_media_expert', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'  => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		if ( $topic && taxonomy_exists( 'uni_expertise' ) ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'uni_expertise',
					'field'    => 'slug',
					'terms'    => $topic,
				),
			); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$html = '<nav class="uni-expert-topics" aria-label="' . esc_attr__( 'Topics', 'uni-academics' ) . '"><ul>';
		foreach ( taxonomy_exists( 'uni_expertise' ) ? get_terms( array( 'taxonomy' => 'uni_expertise' ) ) : array() as $t ) {
			$html .= '<li><a href="' . esc_url( add_query_arg( 'expertise', $t->slug ) ) . '"' . ( $t->slug === $topic ? ' aria-current="true"' : '' ) . '>' . esc_html( $t->name ) . '</a></li>';
		}
		$html .= '</ul></nav><ul class="uni-experts">';
		foreach ( get_posts( $args ) as $p ) {
			$html .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a> ' . esc_html( (string) Registry::get( $p->ID, 'job_title' ) ) . '</li>';
		}
		return $html . '</ul>';
	}
);
