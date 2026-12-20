<?php
/**
 * Field value sanitizing. Pure PHP where possible so it can be unit tested
 * without loading WordPress.
 *
 * @package Grepic\UniCore
 */

namespace Grepic\UniCore;

final class Sanitizer {

	/** Field types the content model understands. */
	public const TYPES = array( 'text', 'textarea', 'url', 'email', 'tel', 'date', 'datetime', 'time', 'number', 'select', 'checkbox', 'attachment', 'post' );

	/**
	 * Sanitize a raw (submitted) value for a field definition.
	 *
	 * @param mixed $value Raw value.
	 * @param array $field Field definition (type, options, ...).
	 * @return mixed Clean value, or '' when invalid.
	 */
	public static function clean( $value, array $field ) {
		$type = $field['type'] ?? 'text';
		if ( is_array( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );

		switch ( $type ) {
			case 'date':
				return self::date( $value );
			case 'datetime':
				return self::datetime( $value );
			case 'time':
				return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '';
			case 'number':
				return is_numeric( $value ) ? (string) ( 0 + $value ) : '';
			case 'checkbox':
				return in_array( strtolower( $value ), array( '1', 'true', 'on', 'yes' ), true ) ? '1' : '';
			case 'select':
				$options = array_map( 'strval', array_keys( $field['options'] ?? array() ) );
				return in_array( $value, $options, true ) ? $value : '';
			case 'attachment':
			case 'post':
				return ctype_digit( $value ) ? $value : '';
			case 'email':
				$value = function_exists( 'sanitize_email' ) ? sanitize_email( $value ) : $value;
				return filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : '';
			case 'url':
				if ( '' === $value ) {
					return '';
				}
				$value = function_exists( 'esc_url_raw' ) ? esc_url_raw( $value ) : $value;
				return preg_match( '#^(https?://|mailto:|tel:|/)#i', $value ) ? $value : '';
			case 'tel':
				return preg_replace( '/[^0-9+()\-.\s xX]/', '', $value );
			case 'textarea':
				return function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( $value ) : strip_tags( $value );
			case 'text':
			default:
				return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $value ) : trim( strip_tags( $value ) );
		}
	}

	/** Accepts YYYY-MM-DD. */
	public static function date( string $value ): string {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		return ( $d && $d->format( 'Y-m-d' ) === $value ) ? $value : '';
	}

	/**
	 * Accepts the HTML datetime-local format (YYYY-MM-DDTHH:MM) or a space
	 * separator, and stores it as YYYY-MM-DDTHH:MM in site time.
	 */
	public static function datetime( string $value ): string {
		$value = str_replace( ' ', 'T', $value );
		if ( strlen( $value ) === 19 ) {
			$value = substr( $value, 0, 16 );
		}
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value );
		return ( $d && $d->format( 'Y-m-d\TH:i' ) === $value ) ? $value : '';
	}
}
