<?php
/**
 * Plugin Name:       University Meetings
 * Description:       Public meetings with agendas, packets, minutes, recordings and status per public body, plus a [uni_meetings] table shortcode.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-meetings
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_meeting',
			array(
				'label'    => __( 'Meetings', 'uni-meetings' ),
				'singular' => __( 'Meeting', 'uni-meetings' ),
				'slug'     => 'meetings',
				'icon'     => 'dashicons-groups',
				'fields'   => array(
					'start'       => array(
						'type'     => 'datetime',
						'label'    => __( 'Date and time', 'uni-meetings' ),
						'required' => true,
					),
					'status'      => array(
						'type'    => 'select',
						'label'   => __( 'Status', 'uni-meetings' ),
						'options' => array(
							'scheduled' => __( 'Scheduled', 'uni-meetings' ),
							'cancelled' => __( 'Cancelled', 'uni-meetings' ),
							'postponed' => __( 'Postponed', 'uni-meetings' ),
							'held'      => __( 'Held', 'uni-meetings' ),
						),
					),
					'location'    => array( 'label' => __( 'Location', 'uni-meetings' ) ),
					'virtual_url' => array(
						'type'  => 'url',
						'label' => __( 'Join online', 'uni-meetings' ),
					),
					'agenda'      => array(
						'type'  => 'attachment',
						'label' => __( 'Agenda', 'uni-meetings' ),
					),
					'packet'      => array(
						'type'  => 'attachment',
						'label' => __( 'Agenda packet', 'uni-meetings' ),
					),
					'minutes'     => array(
						'type'  => 'attachment',
						'label' => __( 'Minutes', 'uni-meetings' ),
					),
					'video_url'   => array(
						'type'      => 'url',
						'label'     => __( 'Recording', 'uni-meetings' ),
						'link_text' => __( 'Watch the recording', 'uni-meetings' ),
					),
				),
				'schema'   => static fn( WP_Post $p ) => array_filter(
					array(
						'@type'       => 'Event',
						'name'        => get_the_title( $p ),
						'startDate'   => \Grepic\UniCore\JsonLd::iso( \Grepic\UniCore\Registry::get( $p->ID, 'start' ) ),
						'eventStatus' => 'cancelled' === \Grepic\UniCore\Registry::get( $p->ID, 'status' ) ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
						'location'    => \Grepic\UniCore\Registry::get( $p->ID, 'location' ),
						'url'         => get_permalink( $p ),
					)
				),
			)
		);
		$r->taxonomy(
			'uni_public_body',
			array( 'uni_meeting' ),
			array(
				'label' => __( 'Public bodies', 'uni-meetings' ),
				'slug'  => 'body',
				'terms' => array( 'City Council', 'Planning Commission', 'Board of Directors', 'Zoning Board of Appeals' ),
			)
		);
	}
);

/** Newest meetings first. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( ! is_admin() && $q->is_main_query() && ( $q->is_post_type_archive( 'uni_meeting' ) || $q->is_tax( 'uni_public_body' ) ) ) {
			$q->set( 'meta_key', 'uni_start' );
			$q->set( 'orderby', 'meta_value' );
			$q->set( 'order', 'DESC' );
		}
	}
);

/**
 * [uni_meetings body="city-council" upcoming="1" limit="5"] – accessible table of meetings.
 */
add_shortcode(
	'uni_meetings',
	static function ( $atts ) {
		$a    = shortcode_atts(
			array(
				'body'     => '',
				'upcoming' => '0',
				'limit'    => '10',
			),
			$atts,
			'uni_meetings'
		);
		$args = array(
			'post_type'   => 'uni_meeting',
			'numberposts' => (int) $a['limit'],
			'meta_key'    => 'uni_start', // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'     => 'meta_value',
			'order'       => '1' === $a['upcoming'] ? 'ASC' : 'DESC',
		);
		if ( '1' === $a['upcoming'] ) {
			$args['meta_query'] = array(
				array(
					'key'     => 'uni_start',
					'value'   => current_time( 'Y-m-d\TH:i' ),
					'compare' => '>=',
				),
			); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		if ( $a['body'] ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'uni_public_body',
					'field'    => 'slug',
					'terms'    => sanitize_title( $a['body'] ),
				),
			); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$rows = '';
		foreach ( get_posts( $args ) as $p ) {
			$docs = array();
			foreach ( array( 'agenda', 'packet', 'minutes' ) as $k ) {
				$id = (int) \Grepic\UniCore\Registry::get( $p->ID, $k );
				if ( $id && wp_get_attachment_url( $id ) ) {
					/* translators: 1: document kind, 2: meeting title. */
					$docs[] = sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( wp_get_attachment_url( $id ) ), esc_attr( sprintf( __( '%1$s for %2$s', 'uni-meetings' ), ucfirst( $k ), get_the_title( $p ) ) ), esc_html( ucfirst( $k ) ) );
				}
			}
			$start = \Grepic\UniCore\Registry::get( $p->ID, 'start' );
			$rows .= sprintf(
				'<tr><td><time datetime="%s">%s</time></td><th scope="row"><a href="%s">%s</a></th><td>%s</td></tr>',
				esc_attr( $start ),
				esc_html( $start ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $start ), wp_timezone() ) : '' ),
				esc_url( get_permalink( $p ) ),
				esc_html( get_the_title( $p ) ),
				implode( ' · ', $docs ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			);
		}
		if ( ! $rows ) {
			return '<p>' . esc_html__( 'No meetings found.', 'uni-meetings' ) . '</p>';
		}
		return '<table class="uni-meetings"><caption class="screen-reader-text">' . esc_html__( 'Meetings', 'uni-meetings' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Date', 'uni-meetings' ) . '</th><th scope="col">' . esc_html__( 'Meeting', 'uni-meetings' ) . '</th><th scope="col">' . esc_html__( 'Documents', 'uni-meetings' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>';
	}
);
