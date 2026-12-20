<?php
/**
 * Plugin Name:       University Required Disclosures
 * Description:       One hub for the information colleges must publish: consumer information (HEA), Annual Security and Fire Safety Report (Clery), Title IX, net price calculator, cost of attendance, accreditation, state authorization, financial value transparency, ABA Standard 509 for law schools, FERPA, privacy and accessibility. Each item shows when it was last updated, and editors see the ones past their review date.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-disclosures
 * University Group:  Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

use Grepic\UniCore\Registry;

/** Disclosure kinds, in the order the hub lists them. */
function uni_disclosures_kinds(): array {
	return array(
		'consumer_info'       => __( 'Consumer information', 'uni-disclosures' ),
		'cost_attendance'     => __( 'Cost of attendance and net price calculator', 'uni-disclosures' ),
		'financial_value'     => __( 'Financial value transparency', 'uni-disclosures' ),
		'outcomes'            => __( 'Graduation, retention and outcomes', 'uni-disclosures' ),
		'clery'               => __( 'Annual Security and Fire Safety Report (Clery Act)', 'uni-disclosures' ),
		'title_ix'            => __( 'Title IX and nondiscrimination', 'uni-disclosures' ),
		'accreditation'       => __( 'Accreditation', 'uni-disclosures' ),
		'state_authorization' => __( 'State authorization and professional licensure', 'uni-disclosures' ),
		'aba_509'             => __( 'ABA Standard 509 information (law schools)', 'uni-disclosures' ),
		'ferpa'               => __( 'Student records (FERPA)', 'uni-disclosures' ),
		'privacy'             => __( 'Privacy', 'uni-disclosures' ),
		'accessibility'       => __( 'Accessibility', 'uni-disclosures' ),
		'other'               => __( 'Other required information', 'uni-disclosures' ),
	);
}

add_action(
	'uni_core_init',
	static function ( Registry $r ) {
		$r->content_type(
			'uni_disclosure',
			array(
				'label'    => __( 'Required disclosures', 'uni-disclosures' ),
				'singular' => __( 'Disclosure', 'uni-disclosures' ),
				'slug'     => 'disclosures',
				'icon'     => 'dashicons-shield',
				'supports' => array( 'title', 'editor', 'excerpt', 'revisions' ),
				'fields'   => array(
					'kind'      => array(
						'type'     => 'select',
						'label'    => __( 'Requirement', 'uni-disclosures' ),
						'options'  => uni_disclosures_kinds(),
						'required' => true,
					),
					'file'      => array(
						'type'  => 'attachment',
						'label' => __( 'Document', 'uni-disclosures' ),
					),
					'url'       => array(
						'type'      => 'url',
						'label'     => __( 'Link (e.g. net price calculator)', 'uni-disclosures' ),
						'link_text' => __( 'Open', 'uni-disclosures' ),
					),
					'updated'   => array(
						'type'  => 'date',
						'label' => __( 'Last updated', 'uni-disclosures' ),
					),
					'review_by' => array(
						'type'  => 'date',
						'label' => __( 'Review by', 'uni-disclosures' ),
						'help'  => __( 'E.g. October 1 for the Clery report. Editors are reminded after this date.', 'uni-disclosures' ),
					),
					'office'    => array(
						'type'  => 'email',
						'label' => __( 'Responsible office (email)', 'uni-disclosures' ),
					),
				),
			)
		);
	}
);

/**
 * Disclosures past their review date.
 *
 * @return WP_Post[]
 */
function uni_disclosures_overdue( string $today = '' ): array {
	return get_posts(
		array(
			'post_type'   => 'uni_disclosure',
			'post_status' => array( 'publish', 'draft' ),
			'numberposts' => 100,
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => 'uni_review_by',
					'value'   => $today ? $today : current_time( 'Y-m-d' ),
					'compare' => '<',
				),
				array(
					'key'     => 'uni_review_by',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);
}

add_action(
	'admin_notices',
	static function () {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$late = uni_disclosures_overdue();
		if ( ! $late ) {
			return;
		}
		$links = implode( ', ', array_map( static fn( $p ) => '<a href="' . esc_url( (string) get_edit_post_link( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>', $late ) );
		/* translators: %d: number of disclosures. */
		$text = esc_html( sprintf( _n( '%d required disclosure is past its review date:', '%d required disclosures are past their review date:', count( $late ), 'uni-disclosures' ), count( $late ) ) );
		echo '<div class="notice notice-warning"><p>' . $text . ' ' . wp_kses( $links, array( 'a' => array( 'href' => true ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $text is escaped above.
	}
);

/** [uni_disclosures]: the disclosures hub, grouped by requirement. */
add_shortcode(
	'uni_disclosures',
	static function () {
		$items = get_posts(
			array(
				'post_type'   => 'uni_disclosure',
				'numberposts' => 200,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		$by    = array();
		foreach ( $items as $p ) {
			$by[ (string) Registry::get( $p->ID, 'kind' ) ][] = $p;
		}
		$out = '<div class="uni-disclosures">';
		foreach ( uni_disclosures_kinds() as $kind => $label ) {
			if ( empty( $by[ $kind ] ) ) {
				continue;
			}
			$out .= '<h2>' . esc_html( $label ) . '</h2><ul>';
			foreach ( $by[ $kind ] as $p ) {
				$file    = (int) Registry::get( $p->ID, 'file' );
				$link    = $file ? (string) wp_get_attachment_url( $file ) : (string) Registry::get( $p->ID, 'url' );
				$link    = $link ? $link : (string) get_permalink( $p );
				$updated = (string) Registry::get( $p->ID, 'updated' );
				/* translators: %s: date. */
				$out .= '<li><a href="' . esc_url( $link ) . '">' . esc_html( get_the_title( $p ) ) . '</a>' . ( $updated ? ' <span class="uni-meta">' . esc_html( sprintf( __( 'Updated %s', 'uni-disclosures' ), wp_date( 'M j, Y', strtotime( $updated . ' 12:00 UTC' ) ) ) ) . '</span>' : '' ) . '</li>';
			}
			$out .= '</ul>';
		}
		return $out . '</div>';
	}
);
