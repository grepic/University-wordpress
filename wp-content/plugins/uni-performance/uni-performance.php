<?php
/**
 * Plugin Name:       Uni Performance
 * Description:       Speed settings that are safe on any host: new uploads saved as WebP (or AVIF where the server can), image sizes for cards and sharing, sizes hints for responsive images, browser and proxy caching headers for visitors, small CSS inlined, emoji scripts and other head clutter removed, and template scripts deferred.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-performance
 * Uni Group:         Platform
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

/** Settings with their defaults. */
function uni_performance_settings(): array {
	return wp_parse_args(
		(array) get_option( 'uni_performance', array() ),
		array(
			'format'     => 'webp',
			'cache'      => 300,
			'inline_css' => 1,
			'clean_head' => 1,
			'defer'      => 1,
		)
	);
}

/**
 * Output format for a source type: WebP or AVIF for JPEG and PNG when the
 * server's image library can write it, otherwise unchanged. Pure apart from
 * the support check, which is passed in (unit tested).
 */
function uni_performance_formats( string $format, callable $supports ): array {
	if ( ! in_array( $format, array( 'webp', 'avif' ), true ) ) {
		return array();
	}
	$mime = 'image/' . $format;
	if ( 'avif' === $format && ! $supports( $mime ) ) {
		$mime = 'image/webp';
	}
	if ( ! $supports( $mime ) ) {
		return array();
	}
	return array(
		'image/jpeg' => $mime,
		'image/png'  => $mime,
	);
}

add_filter(
	'image_editor_output_format',
	static function ( $formats ) {
		$map = uni_performance_formats(
			(string) uni_performance_settings()['format'],
			static fn( string $mime ) => wp_image_editor_supports( array( 'mime_type' => $mime ) )
		);
		return array_merge( (array) $formats, $map );
	}
);

add_action(
	'after_setup_theme',
	static function () {
		add_image_size( 'uni-card', 640, 360, true );
		add_image_size( 'uni-share', 1200, 630, true );
	}
);

/** Content images: full width on phones, content width elsewhere. */
add_filter(
	'wp_calculate_image_sizes',
	static function ( $sizes, $size ) {
		$width = is_array( $size ) ? (int) $size[0] : 0;
		$max   = (int) ( wp_get_global_settings( array( 'layout', 'contentSize' ) ) ?: 760 );
		if ( $width > $max ) {
			return sprintf( '(max-width: %1$dpx) 100vw, %1$dpx', $max );
		}
		return $sizes;
	},
	10,
	2
);

add_filter(
	'wp_get_attachment_image_attributes',
	static function ( $attr ) {
		$attr['decoding'] = $attr['decoding'] ?? 'async';
		return $attr;
	}
);

/**
 * Caching headers for pages a visitor sees, never for signed-in users,
 * previews, forms or the admin. Hosts and CDNs keep the page for a few
 * minutes and serve the old copy while they fetch a new one.
 */
function uni_performance_cache_header( int $seconds, bool $is_private ): string {
	if ( $is_private || $seconds <= 0 ) {
		return 'private, no-cache';
	}
	return sprintf( 'public, max-age=%1$d, s-maxage=%1$d, stale-while-revalidate=%2$d', $seconds, $seconds * 4 );
}

add_action(
	'template_redirect',
	static function () {
		if ( headers_sent() || is_admin() || ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) ) {
			return;
		}
		$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$cookies = preg_grep( '/^(wordpress_logged_in|comment_author|wp-postpass)/', array_keys( $_COOKIE ) );
		$private = is_user_logged_in() || is_preview() || 'GET' !== $method || is_search() || ! empty( $cookies );
		$seconds = is_404() ? 60 : (int) uni_performance_settings()['cache'];
		header( 'Cache-Control: ' . uni_performance_cache_header( $seconds, (bool) $private ) );
		if ( ! $private ) {
			header( 'Vary: Accept-Encoding' );
		}
	},
	99
);

add_filter( 'styles_inline_size_limit', static fn( $limit ) => uni_performance_settings()['inline_css'] ? max( (int) $limit, 40000 ) : $limit );

add_action(
	'init',
	static function () {
		if ( ! uni_performance_settings()['clean_head'] ) {
			return;
		}
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		remove_action( 'wp_head', 'wp_generator' );
	}
);

/** Template scripts load without blocking the page. */
add_filter(
	'script_loader_tag',
	static function ( $tag, $handle ) {
		if ( is_admin() || ! uni_performance_settings()['defer'] || ! str_starts_with( (string) $handle, 'uni-' ) || preg_match( '/\s(defer|async)[\s>=]/', $tag ) || str_contains( $tag, 'type="module"' ) ) {
			return $tag;
		}
		return preg_replace( '/<script\s([^>]*\bsrc=)/', '<script defer $1', $tag, 1 );
	},
	10,
	2
);

/** Settings screen under the site menu. */
add_action(
	'admin_init',
	static function () {
		register_setting(
			'uni_performance',
			'uni_performance',
			array(
				'type'              => 'array',
				'sanitize_callback' => static fn( $v ) => array(
					'format'     => in_array( $v['format'] ?? '', array( 'webp', 'avif', 'original' ), true ) ? $v['format'] : 'webp',
					'cache'      => max( 0, min( 86400, (int) ( $v['cache'] ?? 300 ) ) ),
					'inline_css' => empty( $v['inline_css'] ) ? 0 : 1,
					'clean_head' => empty( $v['clean_head'] ) ? 0 : 1,
					'defer'      => empty( $v['defer'] ) ? 0 : 1,
				),
			)
		);
	}
);
add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'uni-site',
			__( 'Speed', 'uni-performance' ),
			__( 'Speed', 'uni-performance' ),
			'manage_options',
			'uni-performance',
			static function () {
				$s = uni_performance_settings();
				echo '<div class="wrap"><h1>' . esc_html__( 'Speed', 'uni-performance' ) . '</h1><form method="post" action="options.php">';
				settings_fields( 'uni_performance' );
				echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="uni-perf-format">' . esc_html__( 'Format of new uploads', 'uni-performance' ) . '</label></th><td><select id="uni-perf-format" name="uni_performance[format]">';
				foreach ( array(
					'webp'     => __( 'WebP (smaller, works everywhere)', 'uni-performance' ),
					'avif'     => __( 'AVIF where the server can, else WebP', 'uni-performance' ),
					'original' => __( 'Keep JPEG and PNG', 'uni-performance' ),
				) as $k => $label ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( $s['format'], $k, false ), esc_html( $label ) );
				}
				echo '</select></td></tr>';
				printf( '<tr><th scope="row"><label for="uni-perf-cache">%s</label></th><td><input type="number" min="0" max="86400" id="uni-perf-cache" name="uni_performance[cache]" value="%d"> <span class="description">%s</span></td></tr>', esc_html__( 'Keep pages for (seconds)', 'uni-performance' ), (int) $s['cache'], esc_html__( 'How long browsers and the host may keep a page for visitors. 0 turns it off.', 'uni-performance' ) );
				foreach ( array(
					'inline_css' => __( 'Inline small style sheets', 'uni-performance' ),
					'clean_head' => __( 'Remove emoji scripts and other head clutter', 'uni-performance' ),
					'defer'      => __( 'Load template scripts without blocking the page', 'uni-performance' ),
				) as $k => $label ) {
					printf( '<tr><th scope="row">%s</th><td><label><input type="checkbox" name="uni_performance[%s]" value="1" %s> %s</label></td></tr>', esc_html( $label ), esc_attr( $k ), checked( (int) $s[ $k ], 1, false ), esc_html__( 'On', 'uni-performance' ) );
				}
				echo '</table>';
				submit_button();
				echo '</form></div>';
			}
		);
	}
);
