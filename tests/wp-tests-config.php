<?php
/**
 * WordPress test configuration. Database settings come from the environment
 * (defaults match the CI service and the docker-compose "db" service).
 */

$uni_wp = dirname( __DIR__ ) . '/vendor/wordpress/wordpress/';
if ( ! is_dir( $uni_wp ) ) {
	$uni_wp = dirname( __DIR__ ) . '/vendor/roots/wordpress-no-content/';
}
define( 'ABSPATH', $uni_wp );
define( 'WP_PLUGIN_DIR', dirname( __DIR__ ) . '/wp-content/plugins' );
define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

define( 'DB_NAME', getenv( 'WP_DB_NAME' ) ?: 'wordpress_test' );
define( 'DB_USER', getenv( 'WP_DB_USER' ) ?: 'root' );
define( 'DB_PASSWORD', getenv( 'WP_DB_PASSWORD' ) ?: 'root' );
define( 'DB_HOST', getenv( 'WP_DB_HOST' ) ?: '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'University Site Tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
