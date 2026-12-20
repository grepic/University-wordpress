<?php
/**
 * University Base theme.
 *
 * @package Grepic\UniBase
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_enqueue_style( 'uni-base', get_stylesheet_uri(), array(), wp_get_theme()->get( 'Version' ) );
	}
);

add_action(
	'after_setup_theme',
	static function () {
		add_theme_support( 'wp-block-styles' );
		add_theme_support( 'editor-styles' );
		add_editor_style( 'style.css' );
		register_nav_menus( array( 'primary' => __( 'Primary', 'uni-base' ) ) );
	}
);
