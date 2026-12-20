<?php
/**
 * Plugin Name:       University Workflow
 * Description:       Editorial workflow: department authors submit for review, approvers publish and get an email; yearly content review dates with a dashboard list of overdue pages.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-workflow
 * University Group:         Platform
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

/** Editorial roles: Department author (submits for review), Approver (publishes). */
register_activation_hook(
	__FILE__,
	static function () {
		$editor = get_role( 'editor' );
		add_role(
			'uni_author',
			__( 'Department author', 'uni-workflow' ),
			array(
				'read'                 => true,
				'edit_posts'           => true,
				'edit_pages'           => true,
				'delete_posts'         => true,
				'upload_files'         => true,
				'edit_published_posts' => false,
				'publish_posts'        => false,
			)
		);
		add_role( 'uni_approver', __( 'Approver', 'uni-workflow' ), $editor ? $editor->capabilities : array( 'read' => true ) );
	}
);
register_deactivation_hook(
	__FILE__,
	static function () {
		remove_role( 'uni_author' );
		remove_role( 'uni_approver' );
	}
);

/** Email approvers when something is submitted for review. */
add_action(
	'transition_post_status',
	static function ( $new_status, $old_status, WP_Post $post ) {
		if ( 'pending' !== $new_status || 'pending' === $old_status ) {
			return;
		}
		$emails = wp_list_pluck(
			get_users(
				array(
					'role__in' => array( 'uni_approver', 'editor', 'administrator' ),
					'fields'   => array( 'user_email' ),
				)
			),
			'user_email'
		);
		$emails = apply_filters( 'uni_workflow_reviewers', $emails, $post );
		if ( ! $emails ) {
			return;
		}
		$author = get_userdata( (int) $post->post_author );
		wp_mail(
			$emails,
			/* translators: %s: post title. */
			sprintf( __( 'Review needed: %s', 'uni-workflow' ), get_the_title( $post ) ),
			/* translators: 1: author, 2: edit link. */
			sprintf( __( "%1\$s submitted content for review.\n\nReview and publish: %2\$s", 'uni-workflow' ), $author ? $author->display_name : '', get_edit_post_link( $post->ID, 'raw' ) )
		);
	},
	10,
	3
);

/** Content review cycle: every page gets a "review by" date; overdue pages are listed on the dashboard. */
add_action(
	'init',
	static function () {
		foreach ( array_merge( array( 'page' ), array_keys( \Grepic\UniCore\Registry::instance()->types() ) ) as $type ) {
			register_post_meta(
				$type,
				'uni_review_by',
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => array( \Grepic\UniCore\Sanitizer::class, 'date' ),
					'auth_callback'     => static fn() => current_user_can( 'edit_posts' ),
				)
			);
		}
	},
	30
);

add_action(
	'save_post_page',
	static function ( $id, $post, $update ) {
		if ( ! $update && ! get_post_meta( $id, 'uni_review_by', true ) ) {
			update_post_meta( $id, 'uni_review_by', gmdate( 'Y-m-d', strtotime( '+' . (int) apply_filters( 'uni_workflow_review_months', 12 ) . ' months' ) ) );
		}
	},
	10,
	3
);

add_action(
	'wp_dashboard_setup',
	static function () {
		wp_add_dashboard_widget(
			'uni_review',
			__( 'Pages due for content review', 'uni-workflow' ),
			static function () {
				$pages = get_posts(
					array(
						'post_type'   => 'any',
						'numberposts' => 20,
						'meta_key'    => 'uni_review_by', // phpcs:ignore WordPress.DB.SlowDBQuery
						'orderby'     => 'meta_value',
						'order'       => 'ASC',
						'meta_query'  => array(
					array(
					'key'     => 'uni_review_by',
					'value'   => current_time( 'Y-m-d' ),
					'compare' => '<=',
						),
					), // phpcs:ignore WordPress.DB.SlowDBQuery
					)
				);
				if ( ! $pages ) {
					echo '<p>' . esc_html__( 'Nothing is overdue.', 'uni-workflow' ) . '</p>';
					return;
				}
				echo '<ul>';
				foreach ( $pages as $p ) {
					printf( '<li><a href="%s">%s</a> – %s</li>', esc_url( (string) get_edit_post_link( $p->ID ) ), esc_html( get_the_title( $p ) ), esc_html( (string) get_post_meta( $p->ID, 'uni_review_by', true ) ) );
				}
				echo '</ul>';
			}
		);
	}
);

/**
 * Expiry: any page or item can be given an "Unpublish on" date (job closing,
 * temporary notice). An hourly check moves expired items back to draft.
 */
add_action(
	'add_meta_boxes',
	static function ( $post_type ) {
		if ( ! is_post_type_viewable( $post_type ) ) {
			return;
		}
		add_meta_box(
			'uni-expires',
			__( 'Unpublish on', 'uni-workflow' ),
			static function ( WP_Post $p ) {
				wp_nonce_field( 'uni_expires', '_uni_expires_nonce' );
				echo '<label class="screen-reader-text" for="uni-expires-on">' . esc_html__( 'Unpublish on', 'uni-workflow' ) . '</label><input type="date" id="uni-expires-on" name="uni_expires_on" value="' . esc_attr( (string) get_post_meta( $p->ID, 'uni_expires_on', true ) ) . '"><p class="description">' . esc_html__( 'The page goes back to draft on this day. Leave empty to keep it.', 'uni-workflow' ) . '</p>';
			},
			$post_type,
			'side'
		);
	}
);

add_action(
	'save_post',
	static function ( $id ) {
		if ( ! isset( $_POST['_uni_expires_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_uni_expires_nonce'] ) ), 'uni_expires' ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$d = sanitize_text_field( wp_unslash( $_POST['uni_expires_on'] ?? '' ) );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
			update_post_meta( $id, 'uni_expires_on', $d );
		} else {
			delete_post_meta( $id, 'uni_expires_on' );
		}
	}
);

add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'uni_workflow_expire' ) ) {
			wp_schedule_event( time(), 'hourly', 'uni_workflow_expire' );
		}
	}
);

/** Moves items whose "Unpublish on" day has come back to draft. */
function uni_workflow_expire( ?string $today = null ): int {
	$today = $today ?? current_time( 'Y-m-d' );
	$ids   = get_posts(
		array(
			'post_type'   => 'any',
			'post_status' => 'publish',
			'numberposts' => 200,
			'fields'      => 'ids',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => 'uni_expires_on',
					'value'   => $today,
					'compare' => '<=',
					'type'    => 'DATE',
				),
			),
		)
	);
	foreach ( $ids as $id ) {
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
	}
	return count( $ids );
}
add_action( 'uni_workflow_expire', 'uni_workflow_expire' );
