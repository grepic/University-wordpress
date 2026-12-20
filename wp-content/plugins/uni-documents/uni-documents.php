<?php
/**
 * Plugin Name:       University Documents
 * Description:       Document library (ordinances, budgets, reports, forms, public records) with document types, accessibility status per file and an accessible-alternative link.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  uni-core
 * Author:            Grepic Corporation
 * License:           GPL-2.0-or-later
 * Text Domain:       uni-documents
 * University Group:         Content
 *
 * @package Grepic\Uni
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'uni_core_init',
	static function ( \Grepic\UniCore\Registry $r ) {
		$r->content_type(
			'uni_document',
			array(
				'label'    => __( 'Documents', 'uni-documents' ),
				'singular' => __( 'Document', 'uni-documents' ),
				'slug'     => 'documents',
				'icon'     => 'dashicons-media-document',
				'fields'   => array(
					'file'               => array(
						'type'     => 'attachment',
						'label'    => __( 'File', 'uni-documents' ),
						'required' => true,
					),
					'document_number'    => array( 'label' => __( 'Document number', 'uni-documents' ) ),
					'issued'             => array(
						'type'  => 'date',
						'label' => __( 'Date issued', 'uni-documents' ),
					),
					'accessible'         => array(
						'type'   => 'checkbox',
						'label'  => __( 'Accessibility checked (WCAG 2.1 AA)', 'uni-documents' ),
						'hidden' => true,
					),
					'alternative_format' => array(
						'type'      => 'url',
						'label'     => __( 'Accessible alternative (HTML)', 'uni-documents' ),
						'link_text' => __( 'Read the accessible version', 'uni-documents' ),
					),
				),
				'schema'   => static fn( WP_Post $p ) => array(
					'@type'         => 'DigitalDocument',
					'name'          => get_the_title( $p ),
					'url'           => get_permalink( $p ),
					'datePublished' => \Grepic\UniCore\Registry::get( $p->ID, 'issued' ) ?: get_post_time( 'Y-m-d', false, $p ),
				),
			)
		);
		$r->taxonomy(
			'uni_document_type',
			array( 'uni_document' ),
			array(
				'label' => __( 'Document types', 'uni-documents' ),
				'slug'  => 'document-type',
				'terms' => array( 'Ordinances', 'Resolutions', 'Budgets & finance', 'Reports', 'Forms', 'Public records', 'Plans & studies' ),
			)
		);
	}
);

/** Notice on every document whose file has not been checked for accessibility. */
add_filter(
	'the_content',
	static function ( $content ) {
		if ( is_singular( 'uni_document' ) && in_the_loop() && '1' !== \Grepic\UniCore\Registry::get( get_the_ID(), 'accessible' ) ) {
			$notice   = apply_filters(
				'uni_documents_access_notice',
				__( 'If you need this document in another format, contact us and we will provide it.', 'uni-documents' )
			);
			$content .= '<p class="uni-document-notice">' . esc_html( $notice ) . '</p>';
		}
		return $content;
	},
	30
);

add_filter( 'manage_uni_document_posts_columns', static fn( $c ) => $c + array( 'uni_accessible' => __( 'Accessible', 'uni-documents' ) ) );
add_action(
	'manage_uni_document_posts_custom_column',
	static function ( $col, $id ) {
		if ( 'uni_accessible' === $col ) {
			echo '1' === \Grepic\UniCore\Registry::get( $id, 'accessible' ) ? esc_html__( 'Checked', 'uni-documents' ) : '<strong>' . esc_html__( 'Not checked', 'uni-documents' ) . '</strong>';
		}
	},
	10,
	2
);
