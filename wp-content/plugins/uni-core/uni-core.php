<?php
/**
 * Plugin Name:       University Core
 * Plugin URI:        https://github.com/grepic/university-wordpress
 * Description:       Shared framework for the Grepic uni-site feature plugins: declarative content model, feature switchboard and tender profiles.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-core
 *
 * @package Grepic\UniCore
 */

namespace Grepic\UniCore;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.1.0';
const DIR     = __DIR__;

require_once __DIR__ . '/includes/Sanitizer.php';
require_once __DIR__ . '/includes/Registry.php';
require_once __DIR__ . '/includes/MetaBox.php';
require_once __DIR__ . '/includes/FieldDisplay.php';
require_once __DIR__ . '/includes/JsonLd.php';
require_once __DIR__ . '/includes/Features.php';
require_once __DIR__ . '/includes/Profiles.php';
require_once __DIR__ . '/includes/Admin.php';
require_once __DIR__ . '/includes/Icons.php';
require_once __DIR__ . '/includes/Llms.php';
require_once __DIR__ . '/includes/Importer.php';
require_once __DIR__ . '/includes/Demo.php';
require_once __DIR__ . '/includes/DemoImport.php';

/**
 * Feature plugins hook into `uni_core_init` to declare their content types,
 * taxonomies and fields. Everything is registered on `init`.
 */
add_action(
	// Late enough for translated labels (WordPress 6.7+), early enough for Polylang and WPML,
	// which read the list of translatable types before `init`.
	'after_setup_theme',
	static function () {
		do_action( 'uni_core_init', Registry::instance() );
	},
	1
);

add_action( 'init', array( Registry::instance(), 'register' ), 5 );
add_action( 'init', array( Registry::instance(), 'seed_default_terms' ), 20 );
add_action( 'admin_init', array( Registry::instance(), 'maybe_flush_rewrites' ) );

MetaBox::boot();
FieldDisplay::boot();
JsonLd::boot();
Admin::boot();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/Cli.php';
	\WP_CLI::add_command( 'uni', Cli::class );
}

/**
 * Convenience accessor for templates and other plugins.
 */
function registry(): Registry {
	return Registry::instance();
}
