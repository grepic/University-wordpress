<?php
/**
 * Plugin Name:       University Security
 * Description:       Hardening baseline: no XML-RPC or file editor, security headers, HSTS, hidden version, no user enumeration, generic login errors and login attempt limiting.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-security
 * University Group:         Platform
 * University Required:      yes
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/LoginLimiter.php';

/** No XML-RPC (common brute force and DDoS amplification target). */
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter(
	'wp_headers',
	static function ( $h ) {
		unset( $h['X-Pingback'] );
		return $h;
	}
);

/** No theme/plugin file editor in wp-admin. */
if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

/** Do not advertise the WordPress version. */
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );

/** Security headers. Content-Security-Policy is left to the host or the `uni_security_headers` filter. */
add_action(
	'send_headers',
	static function () {
		$headers = apply_filters(
			'uni_security_headers',
			array(
				'X-Content-Type-Options' => 'nosniff',
				'X-Frame-Options'        => 'SAMEORIGIN',
				'Referrer-Policy'        => 'strict-origin-when-cross-origin',
				'Permissions-Policy'     => 'camera=(), microphone=(), payment=(), usb=()',
			)
		);
		foreach ( $headers as $name => $value ) {
			header( $name . ': ' . $value );
		}
		if ( is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains' );
		}
	}
);

/** Block user enumeration (?author=N and the public users REST endpoint). */
add_action(
	'template_redirect',
	static function () {
		if ( ! is_user_logged_in() && isset( $_GET['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}
);
add_filter(
	'rest_endpoints',
	static function ( $endpoints ) {
		if ( ! is_user_logged_in() ) {
			unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
		return $endpoints;
	}
);

/** Generic login error so attackers cannot tell valid user names. */
add_filter( 'login_errors', static fn() => __( 'The user name or password is incorrect.', 'uni-security' ) );

\Grepic\Uni\Security\LoginLimiter::boot();
