<?php
/**
 * Locks out an IP address for 15 minutes after 5 failed logins.
 *
 * @package Grepic\Uni\Security
 */

namespace Grepic\Uni\Security;

final class LoginLimiter {

	public const MAX_ATTEMPTS = 5;
	public const LOCKOUT      = 900;

	public static function boot(): void {
		add_action( 'wp_login_failed', array( self::class, 'failed' ) );
		add_filter( 'authenticate', array( self::class, 'gate' ), 30, 1 );
		add_action( 'wp_login', array( self::class, 'clear' ) );
	}

	private static function key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return 'uni_login_' . md5( $ip );
	}

	public static function failed(): void {
		$count = (int) get_transient( self::key() );
		set_transient( self::key(), $count + 1, self::LOCKOUT );
	}

	/** @param \WP_User|\WP_Error|null $user */
	public static function gate( $user ) {
		if ( (int) get_transient( self::key() ) >= self::MAX_ATTEMPTS ) {
			return new \WP_Error( 'uni_locked', __( 'Too many failed login attempts. Try again in 15 minutes.', 'uni-security' ) );
		}
		return $user;
	}

	public static function clear(): void {
		delete_transient( self::key() );
	}
}
