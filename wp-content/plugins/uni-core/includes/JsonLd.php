<?php
/**
 * Outputs schema.org JSON-LD for single posts of types that declare a
 * `schema` callback, plus anything added through the `uni_jsonld` filter.
 *
 * @package Grepic\UniCore
 */

namespace Grepic\UniCore;

final class JsonLd {

	public static function boot(): void {
		add_action( 'wp_head', array( self::class, 'output' ), 30 );
	}

	public static function output(): void {
		$graph = array();
		if ( is_singular() ) {
			$post = get_post();
			$type = $post ? Registry::instance()->type( $post->post_type ) : null;
			if ( $type && isset( $type['schema'] ) && is_callable( $type['schema'] ) ) {
				$node = call_user_func( $type['schema'], $post );
				if ( $node ) {
					$graph[] = $node;
				}
			}
		}
		$graph = apply_filters( 'uni_jsonld', $graph );
		if ( ! $graph ) {
			return;
		}
		echo "\n<script type=\"application/ld+json\">" . wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => array_values( $graph ),
			),
			JSON_UNESCAPED_SLASHES | JSON_HEX_TAG
		) . "</script>\n";
	}

	/** Converts a stored datetime field (site time) to ISO 8601 with offset. */
	public static function iso( string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		try {
			return ( new \DateTimeImmutable( $value, wp_timezone() ) )->format( DATE_ATOM );
		} catch ( \Exception $e ) {
			return '';
		}
	}
}
