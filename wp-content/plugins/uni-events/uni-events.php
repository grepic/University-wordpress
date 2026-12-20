<?php
/**
 * Plugin Name:       University Events
 * Description:       Events calendar: upcoming/past listing, calendars per department (?department=), iCalendar feeds, Event structured data and accessibility information.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-events
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/Ical.php';

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_event',
			array(
				'label'    => __( 'Events', 'uni-events' ),
				'singular' => __( 'Event', 'uni-events' ),
				'slug'     => 'events',
				'icon'     => 'dashicons-calendar-alt',
				'fields'   => array(
					'start'            => array(
						'type'     => 'datetime',
						'label'    => __( 'Starts', 'uni-events' ),
						'required' => true,
					),
					'end'              => array(
						'type'  => 'datetime',
						'label' => __( 'Ends', 'uni-events' ),
					),
					'location'         => array( 'label' => __( 'Location', 'uni-events' ) ),
					'address'          => array(
						'type'  => 'textarea',
						'label' => __( 'Address', 'uni-events' ),
					),
					'online_url'       => array(
						'type'  => 'url',
						'label' => __( 'Online link', 'uni-events' ),
					),
					'registration_url' => array(
						'type'      => 'url',
						'label'     => __( 'Registration', 'uni-events' ),
						'link_text' => __( 'Register', 'uni-events' ),
					),
					'cost'             => array(
						'label' => __( 'Cost', 'uni-events' ),
						'help'  => __( 'Leave empty for free events.', 'uni-events' ),
					),
					'organizer'        => array( 'label' => __( 'Organizer', 'uni-events' ) ),
					'department'       => array(
						'type'      => 'post',
						'post_type' => 'uni_department',
						'label'     => __( 'Department calendar', 'uni-events' ),
						'help'      => __( 'Shows the event on that department\'s calendar (Parks, Library, Police…). Needs Departments switched on.', 'uni-events' ),
					),
					'accessibility'    => array(
						'type'  => 'textarea',
						'label' => __( 'Accessibility information', 'uni-events' ),
						'help'  => __( 'Step-free access, interpreters, how to request accommodations.', 'uni-events' ),
					),
				),
				'schema'   => 'uni_events_schema',
			)
		);
		$r->taxonomy(
			'uni_event_type',
			array( 'uni_event' ),
			array(
				'label' => __( 'Event types', 'uni-events' ),
				'slug'  => 'event-type',
				'terms' => array( 'Community', 'Arts & culture', 'Parks & recreation', 'Public meeting', 'Workshop' ),
			)
		);
	}
);

function uni_events_schema( WP_Post $p ): array {
	$start  = \Grepic\UniCore\Registry::get( $p->ID, 'start' );
	$online = \Grepic\UniCore\Registry::get( $p->ID, 'online_url' );
	$place  = \Grepic\UniCore\Registry::get( $p->ID, 'location' );
	return array_filter(
		array(
			'@type'               => 'Event',
			'name'                => get_the_title( $p ),
			'startDate'           => \Grepic\UniCore\JsonLd::iso( $start ),
			'endDate'             => \Grepic\UniCore\JsonLd::iso( \Grepic\UniCore\Registry::get( $p->ID, 'end' ) ),
			'url'                 => get_permalink( $p ),
			'eventAttendanceMode' => $online && $place ? 'https://schema.org/MixedEventAttendanceMode' : ( $online ? 'https://schema.org/OnlineEventAttendanceMode' : 'https://schema.org/OfflineEventAttendanceMode' ),
			'location'            => $place ? array(
				'@type'   => 'Place',
				'name'    => $place,
				'address' => \Grepic\UniCore\Registry::get( $p->ID, 'address' ),
			) : ( $online ? array(
				'@type' => 'VirtualLocation',
				'url'   => $online,
			) : null ),
			'organizer'           => array(
				'@type' => 'Organization',
				'name'  => \Grepic\UniCore\Registry::get( $p->ID, 'organizer' ) ?: get_bloginfo( 'name' ),
			),
			'description'         => wp_strip_all_tags( get_the_excerpt( $p ) ),
		)
	);
}

/** Archive lists upcoming events in date order; ?past=1 shows past events, newest first. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! ( $q->is_post_type_archive( 'uni_event' ) || $q->is_tax( 'uni_event_type' ) ) ) {
			return;
		}
		$now  = current_time( 'Y-m-d\TH:i' );
		$past = ! empty( $_GET['past'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$q->set( 'meta_key', 'uni_start' );
		$q->set( 'orderby', 'meta_value' );
		$q->set( 'order', $past ? 'DESC' : 'ASC' );
		$dept = absint( $_GET['department'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$q->set(
			'meta_query',
			uni_events_in_department(
				$dept,
				$past
				? array(
					array(
						'key'     => 'uni_start',
						'value'   => $now,
						'compare' => '<',
					),
				)
				: array(
					'relation' => 'OR',
					array(
						'key'     => 'uni_start',
						'value'   => $now,
						'compare' => '>=',
					),
					array(
						'key'     => 'uni_end',
						'value'   => $now,
						'compare' => '>=',
					),
				)
			)
		);
	}
);

/** Narrows a meta query to one department's calendar (0 = all departments). */
function uni_events_in_department( int $dept, array $clauses ): array {
	if ( ! $dept ) {
		return $clauses;
	}
	return array(
		'relation' => 'AND',
		array(
			'key'   => 'uni_department',
			'value' => (string) $dept,
		),
		$clauses,
	);
}

/** iCalendar feed: /events/?ical=1 (all upcoming) or /events/my-event/?ical=1. */
add_action(
	'template_redirect',
	static function () {
		if ( empty( $_GET['ical'] ) || ! ( is_post_type_archive( 'uni_event' ) || is_singular( 'uni_event' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$posts  = is_singular() ? array( get_post() ) : get_posts(
			array(
				'post_type'   => 'uni_event',
				'numberposts' => 200,
				'meta_key'    => 'uni_start', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'     => 'meta_value',
				'order'       => 'ASC',
				'meta_query'  => uni_events_in_department( // phpcs:ignore WordPress.DB.SlowDBQuery
					absint( $_GET['department'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					array(
						array(
							'key'     => 'uni_start',
							'value'   => current_time( 'Y-m-d\TH:i' ),
							'compare' => '>=',
						),
					)
				),
			)
		);
		$events = array();
		foreach ( $posts as $p ) {
			$events[] = array(
				'uid'         => $p->ID . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
				'title'       => get_the_title( $p ),
				'start'       => \Grepic\UniCore\Registry::get( $p->ID, 'start' ),
				'end'         => \Grepic\UniCore\Registry::get( $p->ID, 'end' ),
				'location'    => trim( \Grepic\UniCore\Registry::get( $p->ID, 'location' ) . ' ' . \Grepic\UniCore\Registry::get( $p->ID, 'address' ) ),
				'url'         => get_permalink( $p ),
				'description' => wp_strip_all_tags( get_the_excerpt( $p ) ),
				'modified'    => get_post_modified_time( 'U', true, $p ),
			);
		}
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="events.ics"' );
		echo \Grepic\Uni\Events\Ical::build( $events, get_bloginfo( 'name' ), wp_timezone_string() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/calendar.
		exit;
	}
);

add_filter(
	'manage_uni_event_posts_columns',
	static fn( $c ) => array_slice( $c, 0, 2, true ) + array( 'uni_start' => __( 'Starts', 'uni-events' ) ) + $c
);
add_action(
	'manage_uni_event_posts_custom_column',
	static function ( $col, $id ) {
		if ( 'uni_start' === $col ) {
			echo esc_html( str_replace( 'T', ' ', \Grepic\UniCore\Registry::get( $id, 'start' ) ) );
		}
	},
	10,
	2
);
