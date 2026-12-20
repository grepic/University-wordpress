<?php
/**
 * Plugin Name:       University Facilities
 * Description:       Parks, shelters, community rooms and halls you can book: capacity, amenities, rates, hours, accessibility, virtual tour, rental packet, a map pin, an availability calendar of confirmed bookings and a booking request form that refuses times already taken, or an outside booking link.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-facilities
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
			'uni_facility',
			array(
				'label'    => __( 'Facilities', 'uni-facilities' ),
				'singular' => __( 'Facility', 'uni-facilities' ),
				'slug'     => 'facilities',
				'icon'     => 'dashicons-building',
				'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
				'schema'   => 'uni_facilities_schema',
				'fields'   => array(
					'address'       => array(
						'type'  => 'textarea',
						'label' => __( 'Address', 'uni-facilities' ),
					),
					'capacity'      => array(
						'type'  => 'number',
						'label' => __( 'Capacity (people)', 'uni-facilities' ),
					),
					'amenities'     => array(
						'type'  => 'textarea',
						'label' => __( 'Amenities', 'uni-facilities' ),
						'help'  => __( 'One per line, e.g. Kitchen, Restrooms, Parking, Wi-Fi.', 'uni-facilities' ),
					),
					'rates'         => array(
						'type'  => 'textarea',
						'label' => __( 'Rates', 'uni-facilities' ),
						'help'  => __( 'E.g. Residents $25/hour, Non-residents $40/hour, deposit $100.', 'uni-facilities' ),
					),
					'hours'         => array(
						'type'  => 'textarea',
						'label' => __( 'Hours available', 'uni-facilities' ),
					),
					'accessibility' => array(
						'type'  => 'textarea',
						'label' => __( 'Accessibility', 'uni-facilities' ),
						'help'  => __( 'Step-free entrance, accessible restroom, hearing loop…', 'uni-facilities' ),
					),
					'tour_url'      => array(
						'type'      => 'url',
						'label'     => __( 'Virtual tour (360° or video)', 'uni-facilities' ),
						'link_text' => __( 'Take the virtual tour', 'uni-facilities' ),
					),
					'packet'        => array(
						'type'  => 'attachment',
						'label' => __( 'Rental packet (PDF)', 'uni-facilities' ),
					),
					'booking_url'   => array(
						'type'  => 'url',
						'label' => __( 'Book online (outside system)', 'uni-facilities' ),
						'help'  => __( 'E.g. CivicRec, RecDesk, ActiveNet. Leave empty to use the form below.', 'uni-facilities' ),
					),
					'form'          => array(
						'type'      => 'post',
						'label'     => __( 'Reservation or registration form', 'uni-facilities' ),
						'post_type' => 'uni_form',
						'help'      => __( 'A form from Online forms, shown under the text. Set a limit on the form to close it when places run out.', 'uni-facilities' ),
					),
					'contact_email' => array(
						'type'  => 'email',
						'label' => __( 'Contact email', 'uni-facilities' ),
					),
					'phone'         => array(
						'type'  => 'tel',
						'label' => __( 'Phone', 'uni-facilities' ),
					),
					'lat'           => array(
						'type'   => 'number',
						'label'  => __( 'Latitude', 'uni-facilities' ),
						'hidden' => true,
					),
					'lng'           => array(
						'type'   => 'number',
						'label'  => __( 'Longitude', 'uni-facilities' ),
						'hidden' => true,
					),
				),
			)
		);
		$r->content_type(
			'uni_booking',
			array(
				'label'          => __( 'Facility bookings', 'uni-facilities' ),
				'singular'       => __( 'Booking', 'uni-facilities' ),
				'public'         => false,
				'archive'        => false,
				'icon'           => 'dashicons-calendar',
				'supports'       => array( 'title', 'editor', 'revisions' ),
				'display_fields' => false,
				'fields'         => array(
					'facility'  => array(
						'type'      => 'post',
						'post_type' => 'uni_facility',
						'label'     => __( 'Facility', 'uni-facilities' ),
						'required'  => true,
					),
					'start'     => array(
						'type'     => 'datetime',
						'label'    => __( 'Starts', 'uni-facilities' ),
						'required' => true,
						'help'     => __( 'Publish the booking to confirm it. Confirmed bookings show as taken on the facility page and new requests for that time are refused.', 'uni-facilities' ),
					),
					'end'       => array(
						'type'  => 'datetime',
						'label' => __( 'Ends', 'uni-facilities' ),
					),
					'organizer' => array( 'label' => __( 'Group or organizer', 'uni-facilities' ) ),
					'attendees' => array(
						'type'  => 'number',
						'label' => __( 'Expected attendance', 'uni-facilities' ),
					),
				),
			)
		);
		$r->taxonomy(
			'uni_facility_type',
			array( 'uni_facility' ),
			array(
				'label' => __( 'Facility types', 'uni-facilities' ),
				'slug'  => 'facility-type',
				'terms' => array( 'Park shelter', 'Community room', 'Sports field', 'Gym', 'Pool', 'Event hall' ),
			)
		);
	}
);

function uni_facilities_schema( WP_Post $p ): array {
	return array_filter(
		array(
			'@type'                   => 'CivicStructure',
			'name'                    => get_the_title( $p ),
			'url'                     => get_permalink( $p ),
			'address'                 => Registry::get( $p->ID, 'address' ),
			'maximumAttendeeCapacity' => (int) Registry::get( $p->ID, 'capacity' ) ?: null,
			'telephone'               => Registry::get( $p->ID, 'phone' ),
			'amenityFeature'          => array_values(
				array_map(
					static fn( $a ) => array(
						'@type' => 'LocationFeatureSpecification',
						'name'  => $a,
						'value' => true,
					),
					array_filter( array_map( 'trim', explode( "\n", Registry::get( $p->ID, 'amenities' ) ) ) )
				)
			) ?: null,
		)
	);
}

/** Bookings are staff records: not in the REST API, only their busy times through /availability. */
add_filter(
	'register_post_type_args',
	static function ( $args, $type ) {
		if ( 'uni_booking' === $type ) {
			$args['show_in_rest'] = false;
		}
		return $args;
	},
	10,
	2
);

/**
 * Confirmed busy times of a facility from today on, for the page and the API.
 *
 * @return array<int,array{start:string,end:string}>
 */
function uni_facilities_busy( int $facility, int $days = 90 ): array {
	$from = current_time( 'Y-m-d' );
	$to   = gmdate( 'Y-m-d', strtotime( $from . ' +' . $days . ' days' ) );
	$ids  = get_posts(
		array(
			'post_type'   => 'uni_booking',
			'post_status' => 'publish',
			'numberposts' => 300,
			'fields'      => 'ids',
			'meta_key'    => 'uni_start', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'     => 'meta_value',
			'order'       => 'ASC',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'   => 'uni_facility',
					'value' => (string) $facility,
				),
				array(
					'key'     => 'uni_start',
					'value'   => array( $from, $to . 'T23:59' ),
					'compare' => 'BETWEEN',
				),
			),
		)
	);
	return array_map(
		static fn( $id ) => array(
			'start' => Registry::get( $id, 'start' ),
			'end'   => Registry::get( $id, 'end' ),
		),
		$ids
	);
}

/** Facility pages list the times already booked, so people can pick a free one. */
add_filter(
	'the_content',
	static function ( $content ) {
		if ( ! is_singular( 'uni_facility' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$busy = uni_facilities_busy( (int) get_the_ID() );
		$out  = '<section class="uni-availability" aria-labelledby="uni-availability-h"><h2 id="uni-availability-h">' . esc_html__( 'Already booked', 'uni-facilities' ) . '</h2>';
		if ( ! $busy ) {
			$out .= '<p>' . esc_html__( 'No bookings in the next 90 days.', 'uni-facilities' ) . '</p>';
		} else {
			$out .= '<ul>';
			foreach ( $busy as $b ) {
				$start = strtotime( str_replace( 'T', ' ', $b['start'] ) );
				$end   = $b['end'] ? strtotime( str_replace( 'T', ' ', $b['end'] ) ) : 0;
				$out  .= '<li><time datetime="' . esc_attr( $b['start'] ) . '">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $start, new DateTimeZone( 'UTC' ) ) ) . '</time>' . ( $end ? ' – ' . esc_html( wp_date( gmdate( 'Y-m-d', $start ) === gmdate( 'Y-m-d', $end ) ? get_option( 'time_format' ) : get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $end, new DateTimeZone( 'UTC' ) ) ) : '' ) . '</li>';
			}
			$out .= '</ul>';
		}
		return $content . $out . '</section>';
	},
	15
);

/** GET /wp-json/uni/v1/facilities/{id}/availability: busy times only, no names. */
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'uni/v1',
			'/facilities/(?P<id>\d+)/availability',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $req ) {
					$p = get_post( (int) $req['id'] );
					if ( ! $p || 'uni_facility' !== $p->post_type || 'publish' !== $p->post_status ) {
						return new WP_REST_Response( array( 'message' => 'not_found' ), 404 );
					}
					return array(
						'facility' => $p->ID,
						'busy'     => uni_facilities_busy( $p->ID ),
					);
				},
			)
		);
	}
);
