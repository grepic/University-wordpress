<?php
/**
 * Plugin Name:       University Bids & RFPs
 * Description:       Procurement notices ("Doing business with us"): solicitation number, deadlines, documents, portal link; open bids close automatically after the deadline.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-bids
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_bid',
			array(
				'label'    => __( 'Bids & RFPs', 'uni-bids' ),
				'singular' => __( 'Bid', 'uni-bids' ),
				'slug'     => 'bids',
				'icon'     => 'dashicons-portfolio',
				'fields'   => array(
					'number'        => array(
						'label'    => __( 'Solicitation number', 'uni-bids' ),
						'required' => true,
					),
					'status'        => array(
						'type'    => 'select',
						'label'   => __( 'Status', 'uni-bids' ),
						'options' => array(
							'open'      => __( 'Open', 'uni-bids' ),
							'closed'    => __( 'Closed', 'uni-bids' ),
							'awarded'   => __( 'Awarded', 'uni-bids' ),
							'cancelled' => __( 'Cancelled', 'uni-bids' ),
						),
					),
					'due'           => array(
						'type'     => 'datetime',
						'label'    => __( 'Responses due', 'uni-bids' ),
						'required' => true,
					),
					'questions_due' => array(
						'type'  => 'datetime',
						'label' => __( 'Questions due', 'uni-bids' ),
					),
					'prebid'        => array(
						'type'  => 'datetime',
						'label' => __( 'Pre-bid meeting', 'uni-bids' ),
					),
					'documents'     => array(
						'type'  => 'attachment',
						'label' => __( 'Solicitation document', 'uni-bids' ),
					),
					'portal_url'    => array(
						'type'  => 'url',
						'label' => __( 'Submit / e-procurement portal', 'uni-bids' ),
					),
					'contact_email' => array(
						'type'  => 'email',
						'label' => __( 'Contact', 'uni-bids' ),
					),
				),
			)
		);
		$r->taxonomy(
			'uni_bid_category',
			array( 'uni_bid' ),
			array(
				'label' => __( 'Bid categories', 'uni-bids' ),
				'slug'  => 'bid-category',
				'terms' => array( 'Construction', 'Professional services', 'Goods', 'Technology' ),
			)
		);
	}
);

/** Open bids whose deadline has passed are closed by a daily job. */
add_action( 'uni_bids_close_expired', 'uni_bids_close_expired' );
function uni_bids_close_expired(): int {
	$closed = 0;
	foreach (
		get_posts(
			array(
				'post_type'   => 'uni_bid',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
			'key'   => 'uni_status',
			'value' => 'open',
				),
					array(
				'key'     => 'uni_due',
				'value'   => current_time( 'Y-m-d\TH:i' ),
				'compare' => '<',
				),
				),
			)
		) as $id
	) {
		update_post_meta( $id, 'uni_status', 'closed' );
		++$closed;
	}
	return $closed;
}
register_activation_hook(
	__FILE__,
	static function () {
		if ( ! wp_next_scheduled( 'uni_bids_close_expired' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'uni_bids_close_expired' );
		}
	}
);
register_deactivation_hook( __FILE__, static fn() => wp_clear_scheduled_hook( 'uni_bids_close_expired' ) );

/** Listing: open bids first by deadline. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( ! is_admin() && $q->is_main_query() && $q->is_post_type_archive( 'uni_bid' ) ) {
			$q->set( 'meta_key', 'uni_due' );
			$q->set( 'orderby', 'meta_value' );
			$q->set( 'order', empty( $_GET['closed'] ) ? 'ASC' : 'DESC' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$q->set( 'meta_query', array( array( 'key' => 'uni_status', 'value' => 'open', 'compare' => empty( $_GET['closed'] ) ? '=' : '!=' ) ) ); // phpcs:ignore
		}
	}
);
