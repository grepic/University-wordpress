<?php
/**
 * Plugin Name:       University Search
 * Description:       Site search across all content types with synonyms, recommended results ("best bets"), a JSON search API for chatbots and an llms.txt map for AI assistants.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-search
 * University Group:         Engagement
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/Synonyms.php';

use Grepic\Uni\Search\Synonyms;

/** Search covers pages and every public university content type. */
add_action(
	'pre_get_posts',
	static function ( WP_Query $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! $q->is_search() ) {
			return;
		}
		$types = array_merge( array( 'page', 'post' ), array_keys( \Grepic\UniCore\Registry::instance()->types() ) );
		$types = array_values( array_filter( $types, 'is_post_type_viewable' ) );
		$q->set( 'post_type', apply_filters( 'uni_search_post_types', $types ) );
		$map = Synonyms::parse( (string) get_option( 'uni_search_synonyms', '' ) );
		$s   = (string) $q->get( 's' );
		$new = Synonyms::rewrite( $s, $map );
		if ( $new !== $s ) {
			$q->set( 's', $new );
			$q->set( 'uni_original_search', $s );
		}
	}
);

/** "Best bets": promoted results shown above the normal results. */
function uni_search_best_bets( string $query ): array {
	$map = Synonyms::parse_best_bets( (string) get_option( 'uni_search_best_bets', '' ) );
	$ids = $map[ Synonyms::normalize( $query ) ] ?? array();
	return array_values( array_filter( array_map( 'get_post', $ids ), static fn( $p ) => $p && 'publish' === $p->post_status && apply_filters( 'uni_core_can_read', true, $p->ID ) ) );
}

add_action(
	'loop_start',
	static function ( WP_Query $q ) {
		if ( ! $q->is_main_query() || ! $q->is_search() || $q->get( 'paged' ) > 1 ) {
			return;
		}
		$bets = uni_search_best_bets( (string) ( $q->get( 'uni_original_search' ) ?: $q->get( 's' ) ) );
		if ( ! $bets ) {
			return;
		}
		echo '<section class="uni-best-bets" aria-labelledby="uni-best-bets-title"><h2 id="uni-best-bets-title">' . esc_html__( 'Recommended', 'uni-search' ) . '</h2><ul>';
		foreach ( $bets as $p ) {
			printf( '<li><a href="%s">%s</a></li>', esc_url( get_permalink( $p ) ), esc_html( get_the_title( $p ) ) );
		}
		echo '</ul></section>';
	}
);

/**
 * JSON search API for chatbots, AI assistants and other systems:
 * GET /wp-json/uni/v1/search?q=trash+pickup&per_page=10
 */
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'uni/v1',
			'/search',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'        => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'per_page' => array(
						'default'           => 10,
						'sanitize_callback' => 'absint',
					),
				),
				'callback'            => static function ( WP_REST_Request $req ) {
					$q     = (string) $req['q'];
					$types = array_values( array_filter( array_merge( array( 'page', 'post' ), array_keys( \Grepic\UniCore\Registry::instance()->types() ) ), 'is_post_type_viewable' ) );
					$query = new WP_Query(
						array(
							's'              => Synonyms::rewrite( $q, Synonyms::parse( (string) get_option( 'uni_search_synonyms', '' ) ) ),
							'post_type'      => $types,
							'posts_per_page' => min( 50, max( 1, (int) $req['per_page'] ) ),
							'post_status'    => 'publish',
						)
					);
					$out   = array();
					uni_search_log( $q, (int) $query->found_posts );
					foreach ( array_merge( uni_search_best_bets( $q ), $query->posts ) as $p ) {
						$out[ $p->ID ] = array(
							'id'       => $p->ID,
							'title'    => get_the_title( $p ),
							'url'      => get_permalink( $p ),
							'type'     => $p->post_type,
							'excerpt'  => wp_strip_all_tags( get_the_excerpt( $p ) ),
							'modified' => get_post_modified_time( DATE_ATOM, true, $p ),
						);
					}
					return rest_ensure_response(
						array(
							'query'   => $q,
							'results' => array_values( $out ),
						)
					);
				},
			)
		);
	}
);

/** /llms.txt – a plain-text map of the site for AI assistants (AI discoverability). */
add_action(
	'init',
	static function () {
		add_rewrite_rule( '^llms\.txt$', 'index.php?uni_llms=1', 'top' );
	}
);
add_filter( 'query_vars', static fn( $v ) => array_merge( $v, array( 'uni_llms' ) ) );
add_action(
	'template_redirect',
	static function () {
		if ( ! get_query_var( 'uni_llms' ) ) {
			return;
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		$sections = array();
		$items    = array();
		foreach ( \Grepic\UniCore\Registry::instance()->types() as $name => $t ) {
			$link = get_post_type_archive_link( $name );
			if ( ! $link || ! is_post_type_viewable( $name ) ) {
				continue;
			}
			$sections[] = array(
				'label' => (string) ( $t['label'] ?? $name ),
				'url'   => $link,
			);
			// The things people ask a chatbot about most: services, departments, FAQs and current news.
			if ( in_array( $name, array( 'uni_service', 'uni_department', 'uni_faq', 'uni_news', 'uni_degree', 'uni_facility' ), true ) ) {
				foreach ( get_posts(
					array(
						'post_type'   => $name,
						'numberposts' => 'uni_news' === $name ? 10 : 40,
					)
				) as $p ) {
					$items[] = array(
						'title'   => get_the_title( $p ),
						'url'     => get_permalink( $p ),
						'summary' => get_the_excerpt( $p ),
						'section' => (string) ( $t['label'] ?? $name ),
					);
				}
			}
		}
		foreach ( get_pages(
			array(
				'parent'      => 0,
				'sort_column' => 'menu_order',
				'number'      => 30,
			)
		) as $page ) {
			$items[] = array(
				'title'   => get_the_title( $page ),
				'url'     => get_permalink( $page ),
				'summary' => get_the_excerpt( $page ),
				'section' => __( 'Key pages', 'uni-search' ),
			);
		}
		$text = \Grepic\UniCore\Llms::build(
			array(
				'name'        => get_bloginfo( 'name' ),
				'description' => get_bloginfo( 'description' ),
				'url'         => home_url( '/' ),
			),
			$sections,
			$items
		);
		echo $text . "\nSearch API (JSON): " . esc_url_raw( rest_url( 'uni/v1/search' ) ) . "?q=\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain built from stripped text.
		exit;
	}
);

/** Settings under University Site → Search. */
add_action(
	'admin_init',
	static function () {
		register_setting( 'uni_search', 'uni_search_synonyms', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
		register_setting( 'uni_search', 'uni_search_best_bets', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
	}
);
add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'uni-site',
			__( 'Search', 'uni-search' ),
			__( 'Search', 'uni-search' ),
			'manage_options',
			'uni-search',
			static function () {
				echo '<div class="wrap"><h1>' . esc_html__( 'Search tuning', 'uni-search' ) . '</h1><form method="post" action="options.php">';
				settings_fields( 'uni_search' );
				printf( '<h2><label for="uni-syn">%s</label></h2><p id="uni-syn-help">%s</p><textarea id="uni-syn" aria-describedby="uni-syn-help" name="uni_search_synonyms" rows="8" class="large-text code">%s</textarea>', esc_html__( 'Synonyms', 'uni-search' ), esc_html__( 'One per line: what people type = what the site calls it. Example: trash pickup, garbage = solid waste collection', 'uni-search' ), esc_textarea( (string) get_option( 'uni_search_synonyms', '' ) ) );
				printf( '<h2><label for="uni-bets">%s</label></h2><p id="uni-bets-help">%s</p><textarea id="uni-bets" aria-describedby="uni-bets-help" name="uni_search_best_bets" rows="8" class="large-text code">%s</textarea>', esc_html__( 'Recommended results', 'uni-search' ), esc_html__( 'One per line: search words = post IDs. Example: pay water bill = 42, 108', 'uni-search' ), esc_textarea( (string) get_option( 'uni_search_best_bets', '' ) ) );
				submit_button();
				echo '</form></div>';
			}
		);
	}
);

/**
 * Search log: what people search for and what finds nothing, so editors can add
 * pages, synonyms or best bets. Only the words are kept, never who searched.
 */
function uni_search_log( string $query, int $results ): void {
	$q = \Grepic\Uni\Search\Synonyms::normalize( $query );
	if ( '' === $q || mb_strlen( $q ) > 80 ) {
		return;
	}
	$log = (array) get_option( 'uni_search_log', array() );
	$row = $log[ $q ] ?? array(
		'n'    => 0,
		'zero' => 0,
	);
	++$row['n'];
	$row['zero'] += $results ? 0 : 1;
	$log[ $q ]    = $row;
	if ( count( $log ) > 500 ) {
		uasort( $log, static fn( $a, $b ) => $b['n'] <=> $a['n'] );
		$log = array_slice( $log, 0, 400, true );
	}
	update_option( 'uni_search_log', $log, false );
}

add_filter(
	'the_posts',
	static function ( $posts, WP_Query $q ) {
		if ( ! is_admin() && $q->is_main_query() && $q->is_search() && 1 === (int) ( $q->get( 'paged' ) ?: 1 ) ) {
			uni_search_log( (string) ( $q->get( 'uni_original_search' ) ?: $q->get( 's' ) ), (int) $q->found_posts );
		}
		return $posts;
	},
	10,
	2
);

add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'uni-site',
			__( 'Search report', 'uni-search' ),
			__( 'Search report', 'uni-search' ),
			'edit_others_posts',
			'uni-search-report',
			static function () {
				$log = (array) get_option( 'uni_search_log', array() );
				uasort( $log, static fn( $a, $b ) => $b['n'] <=> $a['n'] );
				echo '<div class="wrap"><h1>' . esc_html__( 'Search report', 'uni-search' ) . '</h1><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Search', 'uni-search' ) . '</th><th>' . esc_html__( 'Times', 'uni-search' ) . '</th><th>' . esc_html__( 'Found nothing', 'uni-search' ) . '</th></tr></thead><tbody>';
				foreach ( array_slice( $log, 0, 100, true ) as $q => $r ) {
					echo '<tr><td>' . esc_html( (string) $q ) . '</td><td>' . (int) $r['n'] . '</td><td>' . (int) $r['zero'] . '</td></tr>';
				}
				echo '</tbody></table></div>';
			}
		);
	}
);
