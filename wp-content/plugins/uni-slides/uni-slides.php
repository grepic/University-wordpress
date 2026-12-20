<?php
/**
 * Plugin Name:       University Slides
 * Description:       Home page banners: image, short text and a link, shown as an accessible slideshow that never moves on its own unless the editor turns it on, with pause and previous/next buttons.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-slides
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

use Grepic\UniCore\Registry;

add_action(
	'uni_core_init',
	static function ( Registry $r ) {
		$r->content_type(
			'uni_slide',
			array(
				'label'    => __( 'Home page slides', 'uni-slides' ),
				'singular' => __( 'Slide', 'uni-slides' ),
				'slug'     => 'slides',
				'icon'     => 'dashicons-images-alt2',
				'supports' => array( 'title', 'excerpt', 'thumbnail', 'page-attributes' ),
				'archive'  => false,
				'fields'   => array(
					'link'      => array(
						'type'  => 'url',
						'label' => __( 'Link', 'uni-slides' ),
					),
					'link_text' => array(
						'type'  => 'text',
						'label' => __( 'Button text', 'uni-slides' ),
					),
					'alt'       => array(
						'type'  => 'text',
						'label' => __( 'Image description', 'uni-slides' ),
						'help'  => __( 'What the image shows, for people who cannot see it. Leave empty if it is only decoration.', 'uni-slides' ),
					),
				),
			)
		);
	}
);

/**
 * [uni_slides] — accessible slideshow: every slide is reachable without JavaScript,
 * nothing moves unless "Play slides automatically" is on in Settings → Reading,
 * and then a Pause button comes first (WCAG 2.2.2).
 */
add_shortcode(
	'uni_slides',
	static function () {
		$slides = get_posts(
			array(
				'post_type'   => 'uni_slide',
				'numberposts' => 8,
				'orderby'     => 'menu_order title',
				'order'       => 'ASC',
			)
		);
		if ( ! $slides ) {
			return '';
		}
		$auto = (bool) get_option( 'uni_slides_autoplay', false );
		$out  = '<section class="uni-slides" aria-roledescription="carousel" aria-label="' . esc_attr__( 'Highlights', 'uni-slides' ) . '" data-autoplay="' . ( $auto ? '1' : '0' ) . '">';
		$out .= '<div class="uni-slides-controls"><button type="button" class="uni-slides-prev">' . esc_html__( 'Previous', 'uni-slides' ) . '</button> <button type="button" class="uni-slides-next">' . esc_html__( 'Next', 'uni-slides' ) . '</button>' . ( $auto ? ' <button type="button" class="uni-slides-pause" aria-pressed="false">' . esc_html__( 'Pause', 'uni-slides' ) . '</button>' : '' ) . '</div><ul>';
		foreach ( $slides as $i => $s ) {
			$link = Registry::get( $s->ID, 'link' );
			$img  = get_the_post_thumbnail( $s, 'large', array( 'alt' => Registry::get( $s->ID, 'alt' ) ) );
			$out .= '<li class="uni-slide" role="group" aria-roledescription="slide" aria-label="' . esc_attr( sprintf( /* translators: 1: number, 2: total */ __( '%1$d of %2$d', 'uni-slides' ), $i + 1, count( $slides ) ) ) . '">' . $img . '<h2>' . esc_html( get_the_title( $s ) ) . '</h2>' . ( $s->post_excerpt ? '<p>' . esc_html( $s->post_excerpt ) . '</p>' : '' ) . ( $link ? '<p><a class="wp-element-button" href="' . esc_url( $link ) . '">' . esc_html( Registry::get( $s->ID, 'link_text' ) ?: __( 'Learn more', 'uni-slides' ) ) . '</a></p>' : '' ) . '</li>';
		}
		$out .= '</ul></section>';
		wp_enqueue_script( 'uni-slides', plugins_url( 'slides.js', __FILE__ ), array(), '0.1.0', true );
		return $out;
	}
);

add_action(
	'admin_init',
	static function () {
		register_setting( 'reading', 'uni_slides_autoplay', array( 'type' => 'boolean', 'sanitize_callback' => 'rest_sanitize_boolean' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		add_settings_field(
			'uni_slides_autoplay',
			__( 'Home page slides', 'uni-slides' ),
			static function () {
				echo '<label><input type="checkbox" name="uni_slides_autoplay" value="1" ' . checked( get_option( 'uni_slides_autoplay' ), true, false ) . '> ' . esc_html__( 'Play slides automatically (a Pause button is shown)', 'uni-slides' ) . '</label>';
			},
			'reading'
		);
	}
);
