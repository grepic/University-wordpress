<?php
/**
 * Plugin Name:       University Portal
 * Description:       Members-only pages, documents and meetings for board portals and partner logins, with a "Portal member" role; hidden from listings, search and the REST API.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-portal
 * University Group:         Engagement
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

/**
 * Members-only content for board portals and partner logins.
 * Mark a page, document or meeting "Members only"; visitors without the
 * "read_uni_portal" capability are sent to the login page and the item is
 * hidden from listings, search, feeds and the REST API.
 */

const UNI_PORTAL_TYPES = array( 'page', 'uni_document', 'uni_meeting', 'uni_news' );

register_activation_hook(
	__FILE__,
	static function () {
		add_role(
			'uni_member',
			__( 'Portal member', 'uni-portal' ),
			array(
				'read'            => true,
				'read_uni_portal' => true,
			)
		);
		foreach ( array( 'administrator', 'editor', 'uni_approver' ) as $role ) {
			$r = get_role( $role );
			if ( $r ) {
				$r->add_cap( 'read_uni_portal' );
			}
		}
	}
);
register_deactivation_hook( __FILE__, static fn() => remove_role( 'uni_member' ) );

add_action(
	'init',
	static function () {
		foreach ( UNI_PORTAL_TYPES as $type ) {
			register_post_meta(
				$type,
				'uni_members_only',
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => static fn() => current_user_can( 'edit_posts' ),
				)
			);
		}
	}
);

add_action(
	'add_meta_boxes',
	static function ( $type ) {
		if ( in_array( $type, UNI_PORTAL_TYPES, true ) ) {
			add_meta_box(
				'uni-portal',
				__( 'Portal', 'uni-portal' ),
				static function ( WP_Post $p ) {
					wp_nonce_field( 'uni_portal', 'uni_portal_nonce' );
					printf( '<label><input type="checkbox" name="uni_members_only" value="1" %s> %s</label>', checked( get_post_meta( $p->ID, 'uni_members_only', true ), '1', false ), esc_html__( 'Members only (portal login required)', 'uni-portal' ) );
				},
				$type,
				'side'
			);
		}
	}
);

add_action(
	'save_post',
	static function ( $id ) {
		if ( ! isset( $_POST['uni_portal_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['uni_portal_nonce'] ) ), 'uni_portal' ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		empty( $_POST['uni_members_only'] ) ? delete_post_meta( $id, 'uni_members_only' ) : update_post_meta( $id, 'uni_members_only', '1' );
	}
);

function uni_portal_can_read(): bool {
	return current_user_can( 'read_uni_portal' );
}

add_action(
	'template_redirect',
	static function () {
		if ( is_singular() && '1' === get_post_meta( get_queried_object_id(), 'uni_members_only', true ) && ! uni_portal_can_read() ) {
			is_user_logged_in() ? wp_die( esc_html__( 'This page is for portal members only.', 'uni-portal' ), '', array( 'response' => 403 ) ) : auth_redirect();
		}
	}
);

/** Hide members-only items from everyone who cannot read them. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( is_admin() || uni_portal_can_read() || $q->is_singular() ) {
			return;
		}
		$meta   = (array) $q->get( 'meta_query' );
		$meta[] = array(
			'key'     => 'uni_members_only',
			'compare' => 'NOT EXISTS',
		);
		$q->set( 'meta_query', $meta );
	}
);

/** Files attached to members-only items are not protected by WordPress itself; see README (use private uploads on the host). */
add_filter(
	'rest_prepare_attachment',
	static function ( $response, $post ) {
		$parent = (int) $post->post_parent;
		if ( $parent && '1' === get_post_meta( $parent, 'uni_members_only', true ) && ! uni_portal_can_read() ) {
			return new WP_Error( 'rest_forbidden', __( 'Not allowed.', 'uni-portal' ), array( 'status' => 403 ) );
		}
		return $response;
	},
	10,
	2
);
