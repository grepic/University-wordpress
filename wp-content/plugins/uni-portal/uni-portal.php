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
 * hidden from listings, search, feeds, the sitemap and the REST API. The files
 * of such an item are closed to visitors as well, see includes/Files.php.
 */

require_once __DIR__ . '/includes/Files.php';

use Grepic\Uni\Portal\Files;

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

/** Members and staff with the portal capability, or (for one item) the people who can edit it. */
function uni_portal_can_read( int $id = 0 ): bool {
	return current_user_can( 'read_uni_portal' ) || ( $id && current_user_can( 'edit_post', $id ) );
}

/** Whether an item is members-only and the current visitor may not read it. */
function uni_portal_is_closed( int $id ): bool {
	return Files::is_members_only( $id ) && ! uni_portal_can_read( $id );
}

add_action(
	'template_redirect',
	static function () {
		if ( is_singular() && uni_portal_is_closed( get_queried_object_id() ) ) {
			is_user_logged_in() ? wp_die( esc_html__( 'This page is for portal members only.', 'uni-portal' ), '', array( 'response' => 403 ) ) : auth_redirect();
		}
	},
	0
);

/** Hide members-only items from everyone who cannot read them. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( is_admin() || uni_portal_can_read() || $q->is_singular() || 'all' === $q->get( 'uni_portal' ) ) {
			return;
		}
		$public = array(
			'key'     => Files::META,
			'compare' => 'NOT EXISTS',
		);
		// The query's own conditions may be joined with OR, so ours goes around them, not among them.
		$own = array_filter( (array) $q->get( 'meta_query' ) );
		$q->set(
			'meta_query',
			$own ? array(
				'relation' => 'AND',
				$own,
				$public,
			) : array( $public )
		);
	},
	PHP_INT_MAX
);

/** The REST API checks the same right before it answers with one item, its file, its revisions or its comments. */
add_filter(
	'rest_request_before_callbacks',
	static function ( $response, $handler, WP_REST_Request $request ) {
		$controller = is_array( $handler['callback'] ?? null ) ? $handler['callback'][0] : null;
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$ids = array();
		if ( $controller instanceof WP_REST_Revisions_Controller ) {
			$ids = array( (int) $request['parent'] );
		} elseif ( $controller instanceof WP_REST_Posts_Controller ) {
			$ids = array( (int) $request['id'] );
		} elseif ( $controller instanceof WP_REST_Comments_Controller ) {
			$comment = $request['id'] ? get_comment( (int) $request['id'] ) : null;
			$ids     = array_map( 'intval', array_merge( (array) $request['post'], array( $comment ? $comment->comment_post_ID : 0 ) ) );
		}
		foreach ( array_filter( $ids ) as $id ) {
			if ( uni_portal_is_closed( $id ) ) {
				return new WP_Error( 'rest_forbidden', __( 'This content is for portal members only.', 'uni-portal' ), array( 'status' => rest_authorization_required_code() ) );
			}
		}
		return $response;
	},
	10,
	3
);

/** No preview card for other sites (oEmbed). */
add_filter( 'oembed_request_post_id', static fn( $id ) => uni_portal_is_closed( (int) $id ) ? 0 : $id );

/** Comments on members-only items stay with the item. */
add_filter(
	'the_comments',
	static fn( $comments ) => is_admin() || ! is_array( $comments ) ? $comments : array_values( array_filter( $comments, static fn( $c ) => ! $c instanceof WP_Comment || ! uni_portal_is_closed( (int) $c->comment_post_ID ) ) )
);
add_filter(
	'comment_feed_where',
	static function ( $where ) {
		global $wpdb;
		return uni_portal_can_read() ? $where : $where . $wpdb->prepare( " AND comment_post_ID NOT IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s )", Files::META );
	}
);

/** "Previous" and "next" links skip members-only items. */
foreach ( array( 'get_previous_post_where', 'get_next_post_where' ) as $uni_portal_hook ) {
	add_filter(
		$uni_portal_hook,
		static function ( $where ) {
			global $wpdb;
			return uni_portal_can_read() ? $where : $where . $wpdb->prepare( " AND p.ID NOT IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s )", Files::META );
		}
	);
}

/** Features that show single items by id (linked items, recommended results, subscriber mail) ask here first. */
add_filter( 'uni_core_is_public', static fn( $is_public, $id ) => $is_public && ! Files::is_members_only( (int) $id ), 10, 2 );
add_filter( 'uni_core_can_read', static fn( $can, $id ) => $can && ! uni_portal_is_closed( (int) $id ), 10, 2 );

Files::boot();
