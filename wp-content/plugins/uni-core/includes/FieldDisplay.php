<?php
/**
 * Shows the declared fields of a post on its single page as an accessible
 * description list, so any theme displays them without custom templates.
 * Disable per type with 'display_fields' => false, or globally with the
 * `uni_core_display_fields` filter.
 *
 * @package Grepic\UniCore
 */

namespace Grepic\UniCore;

final class FieldDisplay {

	public static function boot(): void {
		add_filter( 'the_content', array( self::class, 'append' ), 20 );
	}

	public static function append( string $content ): string {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		$type = $post ? Registry::instance()->type( $post->post_type ) : null;
		if ( ! $type || ! apply_filters( 'uni_core_display_fields', (bool) $type['display_fields'], $post ) ) {
			return $content;
		}
		return self::render( $post ) . $content;
	}

	public static function render( \WP_Post $post ): string {
		$rows = '';
		foreach ( Registry::instance()->fields( $post->post_type ) as $f ) {
			if ( ! empty( $f['hidden'] ) ) {
				continue;
			}
			$raw = (string) get_post_meta( $post->ID, $f['meta'], true );
			if ( '' === $raw ) {
				continue;
			}
			$html = self::format( $raw, $f );
			if ( '' === $html ) {
				continue;
			}
			$rows .= sprintf( '<div class="uni-field uni-field--%s"><dt>%s</dt><dd>%s</dd></div>', esc_attr( $f['key'] ), esc_html( $f['label'] ), $html );
		}
		return $rows ? '<dl class="uni-fields">' . $rows . '</dl>' : '';
	}

	public static function format( string $raw, array $f ): string {
		switch ( $f['type'] ) {
			case 'datetime':
				$ts = strtotime( $raw );
				return $ts ? sprintf( '<time datetime="%s">%s</time>', esc_attr( $raw ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts, wp_timezone() ) ) ) : '';
			case 'date':
				$ts = strtotime( $raw );
				return $ts ? sprintf( '<time datetime="%s">%s</time>', esc_attr( $raw ), esc_html( wp_date( get_option( 'date_format' ), $ts, wp_timezone() ) ) ) : '';
			case 'url':
				return sprintf( '<a href="%s">%s</a>', esc_url( $raw ), esc_html( $f['link_text'] ?? preg_replace( '#^https?://#', '', $raw ) ) );
			case 'email':
				return sprintf( '<a href="mailto:%1$s">%1$s</a>', esc_html( antispambot( $raw ) ) );
			case 'tel':
				return sprintf( '<a href="tel:%s">%s</a>', esc_attr( preg_replace( '/[^0-9+]/', '', $raw ) ), esc_html( $raw ) );
			case 'checkbox':
				return '1' === $raw ? esc_html__( 'Yes', 'uni-core' ) : '';
			case 'select':
				return esc_html( $f['options'][ $raw ] ?? $raw );
			case 'attachment':
				$url = wp_get_attachment_url( (int) $raw );
				if ( ! $url || ! apply_filters( 'uni_core_can_read', true, (int) $raw ) ) {
					return '';
				}
				$file = get_attached_file( (int) $raw );
				$ext  = strtoupper( pathinfo( (string) $url, PATHINFO_EXTENSION ) );
				$size = $file && file_exists( $file ) ? size_format( filesize( $file ) ) : '';
				// Accessible file link: say the format and size so screen reader users know a download follows.
				return sprintf( '<a href="%s">%s</a> <span class="uni-file-meta">(%s%s)</span>', esc_url( $url ), esc_html( get_the_title( (int) $raw ) ), esc_html( $ext ), $size ? ', ' . esc_html( $size ) : '' );
			case 'post':
				$p = get_post( (int) $raw );
				return $p && 'publish' === $p->post_status && apply_filters( 'uni_core_can_read', true, $p->ID ) ? sprintf( '<a href="%s">%s</a>', esc_url( get_permalink( $p ) ), esc_html( get_the_title( $p ) ) ) : '';
			case 'textarea':
				return nl2br( esc_html( $raw ) );
			default:
				return esc_html( $raw );
		}
	}
}
