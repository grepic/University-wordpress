<?php
/**
 * Plugin Name:       University News
 * Description:       News, press releases, stories and public notices with categories and NewsArticle structured data.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-news
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_news',
			array(
				'label'    => __( 'News', 'uni-news' ),
				'singular' => __( 'News item', 'uni-news' ),
				'slug'     => 'news',
				'icon'     => 'dashicons-megaphone',
				'fields'   => array(
					'subtitle'      => array( 'label' => __( 'Subtitle', 'uni-news' ) ),
					'source_url'    => array(
						'type'  => 'url',
						'label' => __( 'Original source', 'uni-news' ),
					),
					'media_contact' => array( 'label' => __( 'Media contact', 'uni-news' ) ),
				),
				'schema'   => static function ( WP_Post $p ) {
					return array(
						'@type'         => 'NewsArticle',
						'headline'      => get_the_title( $p ),
						'datePublished' => get_post_time( DATE_ATOM, false, $p ),
						'dateModified'  => get_post_modified_time( DATE_ATOM, false, $p ),
						'url'           => get_permalink( $p ),
						'image'         => get_the_post_thumbnail_url( $p, 'large' ) ?: null,
						'publisher'     => array(
							'@type' => 'GovernmentOrganization',
							'name'  => get_bloginfo( 'name' ),
						),
					);
				},
			)
		);
		$r->taxonomy(
			'uni_news_category',
			array( 'uni_news' ),
			array(
				'label' => __( 'News categories', 'uni-news' ),
				'slug'  => 'news-category',
				'terms' => array( 'Announcements', 'Press releases', 'Stories', 'Public notices' ),
			)
		);
	}
);
