<?php
/**
 * Plugin Name:       University Audiences
 * Description:       Navigation by audience: future students (first-year, transfer, graduate, adult, military), current students, parents and families, alumni, faculty and staff, visitors. Tag pages, services, news, events and programs with audiences and show an "I am a…" menu with [uni_audience_nav].
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-audiences
 * University Group:  Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

use Grepic\UniCore\Registry;

/** Default audiences, in menu order. */
const UNI_AUDIENCES = array(
	'Future students',
	'Transfer students',
	'Graduate students',
	'Adult learners',
	'Military & veterans',
	'International students',
	'Current students',
	'Parents & families',
	'Alumni',
	'Faculty & staff',
	'Visitors',
);

add_action(
	'uni_core_init',
	static function ( Registry $r ) {
		$r->taxonomy(
			'uni_audience',
			array_values( array_filter( array( 'page', 'uni_service', 'uni_news', 'uni_event', 'uni_degree', 'uni_faq', 'uni_document' ), static fn( $t ) => 'page' === $t || null !== $r->type( $t ) ) ),
			array(
				'label'        => __( 'Audiences', 'uni-audiences' ),
				'slug'         => 'for',
				'hierarchical' => false,
				'terms'        => UNI_AUDIENCES,
			)
		);
	},
	30
);

/** Audience terms in the default order, then any added by editors. */
function uni_audiences_terms(): array {
	if ( ! taxonomy_exists( 'uni_audience' ) ) {
		return array();
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'uni_audience',
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	$rank = array_flip( UNI_AUDIENCES );
	usort( $terms, static fn( $a, $b ) => ( $rank[ $a->name ] ?? 99 ) <=> ( $rank[ $b->name ] ?? 99 ) ?: strcmp( $a->name, $b->name ) );
	return $terms;
}

/** [uni_audience_nav]: "Information for…" links to each audience page. */
add_shortcode(
	'uni_audience_nav',
	static function () {
		$terms = uni_audiences_terms();
		if ( ! $terms ) {
			return '';
		}
		$out = '<nav class="uni-audience-nav" aria-label="' . esc_attr__( 'Information for', 'uni-audiences' ) . '"><ul>';
		foreach ( $terms as $t ) {
			$out .= '<li><a href="' . esc_url( get_term_link( $t ) ) . '">' . esc_html( $t->name ) . '</a></li>';
		}
		return $out . '</ul></nav>';
	}
);
