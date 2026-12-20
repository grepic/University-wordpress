<?php
/**
 * Plugin Name:       University FAQ
 * Description:       Frequently asked questions with topics and FAQPage structured data.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-faq
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_faq',
			array(
				'label'    => __( 'FAQ', 'uni-faq' ),
				'singular' => __( 'Question', 'uni-faq' ),
				'slug'     => 'faq',
				'icon'     => 'dashicons-editor-help',
				'supports' => array( 'title', 'editor', 'revisions', 'page-attributes' ),
			)
		);
		$r->taxonomy(
			'uni_faq_topic',
			array( 'uni_faq' ),
			array(
				'label' => __( 'FAQ topics', 'uni-faq' ),
				'slug'  => 'faq-topic',
			)
		);
	}
);

/** FAQPage structured data on the FAQ archive. */
add_filter(
	'uni_jsonld',
	static function ( array $graph ) {
		if ( ! ( is_post_type_archive( 'uni_faq' ) || is_tax( 'uni_faq_topic' ) ) ) {
			return $graph;
		}
		global $wp_query;
		$items = array();
		foreach ( $wp_query->posts as $p ) {
			$items[] = array(
				'@type'          => 'Question',
				'name'           => get_the_title( $p ),
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => wp_strip_all_tags( apply_filters( 'the_content', $p->post_content ) ),
				),
			);
		}
		if ( $items ) {
			$graph[] = array(
				'@type'      => 'FAQPage',
				'mainEntity' => $items,
			);
		}
		return $graph;
	}
);
