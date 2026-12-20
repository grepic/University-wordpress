<?php
/**
 * Plugin Name:       University Academic Calendar
 * Description:       Term dates and deadlines (classes begin, add/drop, registration, holidays, final exams, commencement) by term, as a list with [uni_academic_calendar] and as a calendar file to subscribe to.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-calendar
 * University Group:  Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

use Grepic\UniCore\Registry;

add_action(
	'uni_core_init',
	static function ( Registry $r ) {
		$r->content_type(
			'uni_term_date',
			array(
				'label'    => __( 'Academic calendar', 'uni-calendar' ),
				'singular' => __( 'Calendar date', 'uni-calendar' ),
				'slug'     => 'academic-calendar',
				'icon'     => 'dashicons-calendar',
				'supports' => array( 'title', 'editor', 'revisions' ),
				'fields'   => array(
					'date'     => array(
						'type'     => 'date',
						'label'    => __( 'Date', 'uni-calendar' ),
						'required' => true,
					),
					'end'      => array(
						'type'  => 'date',
						'label' => __( 'Last day (for a range)', 'uni-calendar' ),
					),
					'category' => array(
						'type'    => 'select',
						'label'   => __( 'Kind', 'uni-calendar' ),
						'options' => array(
							'classes'      => __( 'Classes', 'uni-calendar' ),
							'registration' => __( 'Registration', 'uni-calendar' ),
							'deadline'     => __( 'Deadline', 'uni-calendar' ),
							'holiday'      => __( 'Holiday or break', 'uni-calendar' ),
							'exams'        => __( 'Exams', 'uni-calendar' ),
							'commencement' => __( 'Commencement', 'uni-calendar' ),
						),
					),
				),
			)
		);
		$r->taxonomy(
			'uni_term',
			array( 'uni_term_date' ),
			array(
				'label' => __( 'Terms', 'uni-calendar' ),
				'slug'  => 'term',
				'terms' => array( 'Fall', 'Spring', 'Summer' ),
			)
		);
	}
);

/**
 * Calendar dates from $from on, in date order.
 *
 * @return WP_Post[]
 */
function uni_calendar_dates( string $from = '', string $term = '' ): array {
	$args = array(
		'post_type'   => 'uni_term_date',
		'numberposts' => 300,
		'meta_key'    => 'uni_date', // phpcs:ignore WordPress.DB.SlowDBQuery
		'orderby'     => 'meta_value',
		'order'       => 'ASC',
	);
	if ( $term ) {
		$args['tax_query'] = array(
			array(
				'taxonomy' => 'uni_term',
				'field'    => 'slug',
				'terms'    => sanitize_title( $term ),
			),
		); // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	$dates = get_posts( $args );
	if ( $from ) {
		// Keep dates that end on or after $from (ranges that started earlier included).
		$dates = array_values( array_filter( $dates, static fn( $p ) => max( (string) Registry::get( $p->ID, 'date' ), (string) Registry::get( $p->ID, 'end' ) ) >= $from ) );
	}
	return $dates;
}

/** Date or range as people read it: "Aug 24" or "Nov 25 – Nov 27, 2027". */
function uni_calendar_when( WP_Post $p ): string {
	$start = (string) Registry::get( $p->ID, 'date' );
	$end   = (string) Registry::get( $p->ID, 'end' );
	$fmt   = static fn( string $d ) => wp_date( 'D, M j, Y', strtotime( $d . ' 12:00 UTC' ), new DateTimeZone( 'UTC' ) );
	return $end && $end !== $start ? $fmt( $start ) . ' – ' . $fmt( $end ) : $fmt( $start );
}

/** [uni_academic_calendar term="fall" past="no"] grouped by term. */
add_shortcode(
	'uni_academic_calendar',
	static function ( $atts ) {
		$a     = shortcode_atts(
			array(
				'term' => '',
				'past' => 'no',
			),
			$atts,
			'uni_academic_calendar'
		);
		$dates = uni_calendar_dates( 'yes' === $a['past'] ? '' : current_time( 'Y-m-d' ), (string) $a['term'] );
		if ( ! $dates ) {
			return '<p>' . esc_html__( 'No upcoming dates.', 'uni-calendar' ) . '</p>';
		}
		$groups = array();
		foreach ( $dates as $p ) {
			$terms             = get_the_terms( $p, 'uni_term' );
			$name              = $terms && ! is_wp_error( $terms ) ? $terms[0]->name : __( 'Other dates', 'uni-calendar' );
			$groups[ $name ][] = $p;
		}
		$kinds = Registry::instance()->fields( 'uni_term_date' )['category']['options'] ?? array();
		$out   = '<div class="uni-academic-calendar">';
		foreach ( $groups as $name => $items ) {
			$out .= '<h2>' . esc_html( $name ) . '</h2><table><thead><tr><th scope="col">' . esc_html__( 'Date', 'uni-calendar' ) . '</th><th scope="col">' . esc_html__( 'What', 'uni-calendar' ) . '</th><th scope="col">' . esc_html__( 'Kind', 'uni-calendar' ) . '</th></tr></thead><tbody>';
			foreach ( $items as $p ) {
				$out .= '<tr><td>' . esc_html( uni_calendar_when( $p ) ) . '</td><td>' . esc_html( get_the_title( $p ) ) . '</td><td>' . esc_html( $kinds[ Registry::get( $p->ID, 'category' ) ] ?? '' ) . '</td></tr>';
			}
			$out .= '</tbody></table>';
		}
		$ics  = add_query_arg( 'ical', 1, get_post_type_archive_link( 'uni_term_date' ) );
		$out .= '<p><a href="' . esc_url( $ics ) . '">' . esc_html__( 'Subscribe to the academic calendar (.ics)', 'uni-calendar' ) . '</a></p>';
		return $out . '</div>';
	}
);

/**
 * All-day events in iCalendar format.
 *
 * @param WP_Post[] $dates Calendar dates.
 */
function uni_calendar_ics( array $dates ): string {
	$esc   = static fn( string $s ) => str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\\;', '\\,', '\\n' ), $s );
	$lines = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Grepic//University Academic Calendar//EN', 'CALSCALE:GREGORIAN' );
	foreach ( $dates as $p ) {
		$start = gmdate( 'Ymd', strtotime( (string) Registry::get( $p->ID, 'date' ) . ' 12:00 UTC' ) );
		$end   = (string) Registry::get( $p->ID, 'end' ) ?: (string) Registry::get( $p->ID, 'date' );
		$lines = array_merge(
			$lines,
			array(
				'BEGIN:VEVENT',
				'UID:term-date-' . $p->ID . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
				'DTSTAMP:' . gmdate( 'Ymd\THis\Z', strtotime( $p->post_modified_gmt . ' UTC' ) ),
				'DTSTART;VALUE=DATE:' . $start,
				'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $end . ' 12:00 UTC +1 day' ) ),
				'SUMMARY:' . $esc( get_the_title( $p ) ),
				'END:VEVENT',
			)
		);
	}
	$lines[] = 'END:VCALENDAR';
	return implode( "\r\n", $lines ) . "\r\n";
}

add_action(
	'template_redirect',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only feed.
		if ( ! is_post_type_archive( 'uni_term_date' ) || empty( $_GET['ical'] ) ) {
			return;
		}
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="academic-calendar.ics"' );
		echo uni_calendar_ics( uni_calendar_dates() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped per RFC 5545.
		exit;
	}
);
