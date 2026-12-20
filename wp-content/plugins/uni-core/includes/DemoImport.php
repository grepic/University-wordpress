<?php
/**
 * Creates the content of a demo file (see Demo.php) in WordPress. Used by `wp uni demo`.
 *
 * @package Grepic\UniCore
 */

namespace Grepic\UniCore;

final class DemoImport {

	/**
	 * @param array $data Parsed demo file from Demo::parse().
	 * @return array{created:int,ids:array<string,int>,skipped:string[]}
	 */
	public static function run( array $data ): array {
		$site = (array) ( $data['site'] ?? array() );
		if ( ! empty( $site['name'] ) ) {
			update_option( 'blogname', sanitize_text_field( $site['name'] ) );
		}
		if ( isset( $site['tagline'] ) ) {
			update_option( 'blogdescription', sanitize_text_field( $site['tagline'] ) );
		}
		if ( ! empty( $data['quick_links'] ) ) {
			update_option(
				'uni_quick_links',
				array_map(
					static fn( $l ) => array(
						'label' => sanitize_text_field( $l['label'] ),
						'url'   => esc_url_raw( $l['url'] ),
						'icon'  => sanitize_key( $l['icon'] ?? 'info' ),
					),
					$data['quick_links']
				)
			);
		}
		$out = array(
			'created' => 0,
			'ids'     => array(),
			'skipped' => array(),
		);
		foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
			if ( ! post_type_exists( $item['type'] ) ) {
				$out['skipped'][] = "Skipped {$item['type']} \"{$item['title']}\": that feature is off.";
				continue;
			}
			$existing = get_posts(
				array(
					'post_type'   => $item['type'],
					'name'        => $item['slug'],
					'post_status' => 'any',
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			$id       = wp_insert_post(
				wp_slash(
					array(
						'ID'           => $existing ? $existing[0] : 0,
						'post_type'    => $item['type'],
						'post_status'  => (string) ( $item['status'] ?? ( 'uni_form_entry' === $item['type'] ? 'private' : 'publish' ) ),
						'post_name'    => $item['slug'],
						'post_title'   => sanitize_text_field( $item['title'] ),
						'post_excerpt' => sanitize_text_field( (string) ( $item['summary'] ?? '' ) ),
						'post_content' => wp_kses_post( (string) ( $item['body'] ?? '' ) ),
						'menu_order'   => (int) ( $item['order'] ?? 0 ),
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				$out['skipped'][] = $item['title'] . ': ' . $id->get_error_message();
				continue;
			}
			update_post_meta( $id, '_uni_demo', 1 );
			$out['ids'][ $item['slug'] ] = $id;
			$fields                      = Registry::instance()->fields( $item['type'] );
			foreach ( (array) ( $item['fields'] ?? array() ) as $key => $value ) {
				if ( null !== Demo::ref( $value ) ) {
					continue;
				}
				$f     = $fields[ $key ] ?? array( 'type' => 'text' );
				$value = Demo::when( $value, new \DateTimeImmutable( current_time( 'Y-m-d H:i' ) ) );
				if ( 'checkbox' === $f['type'] ) {
					$value = $value ? '1' : '';
				}
				update_post_meta( $id, 'uni_' . sanitize_key( $key ), is_scalar( $value ) ? Sanitizer::clean( (string) $value, $f ) : '' );
			}
			foreach ( (array) ( $item['terms'] ?? array() ) as $tax => $names ) {
				if ( taxonomy_exists( $tax ) ) {
					wp_set_object_terms( $id, array_map( 'sanitize_text_field', (array) $names ), $tax );
				}
			}
			if ( ! empty( $item['front'] ) && 'page' === $item['type'] ) {
				update_option( 'show_on_front', 'page' );
				update_option( 'page_on_front', $id );
			}
			++$out['created'];
		}
		foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
			foreach ( (array) ( $item['fields'] ?? array() ) as $key => $value ) {
				$ref = Demo::ref( $value );
				if ( null !== $ref && isset( $out['ids'][ $item['slug'] ], $out['ids'][ $ref ] ) ) {
					update_post_meta( $out['ids'][ $item['slug'] ], 'uni_' . sanitize_key( $key ), (string) $out['ids'][ $ref ] );
				}
			}
		}
		return $out;
	}

	/** Deletes everything a demo file created; returns how many items. */
	public static function remove(): int {
		$ids = get_posts(
			array(
				'post_type'   => array_values( get_post_types() ),
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => '_uni_demo', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		delete_option( 'uni_quick_links' );
		return count( $ids );
	}
}
