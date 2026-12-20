<?php
/**
 * Accessible form markup: labels, fieldsets for groups, an error summary
 * linked to each field, aria-invalid/aria-describedby, no CAPTCHA.
 *
 * @package Grepic\Uni\Forms
 */

namespace Grepic\Uni\Forms;

final class Renderer {

	public static function render( int $form_id, array $fields, array $values, array $errors, string $nonce, int $context = 0 ): string {
		$id   = 'uni-form-' . $form_id;
		$html = '';
		if ( $errors ) {
			$html .= '<div class="uni-error-summary" role="alert" tabindex="-1" aria-labelledby="' . $id . '-errors"><h2 id="' . $id . '-errors">' . esc_html__( 'There is a problem', 'uni-forms' ) . '</h2><ul>';
			foreach ( $errors as $name => $msg ) {
				$html .= '<li><a href="#' . esc_attr( $id . '-' . $name ) . '">' . esc_html( $msg ) . '</a></li>';
			}
			$html .= '</ul></div>';
		}
		$files = in_array( 'file', array_column( $fields, 'type' ), true );
		$html .= '<form class="uni-form" id="' . esc_attr( $id ) . '" method="post" action="#' . esc_attr( $id ) . '"' . ( $files ? ' enctype="multipart/form-data"' : '' ) . ' novalidate>';
		$html .= '<input type="hidden" name="uni_context" value="' . (int) $context . '">';
		$html .= '<input type="hidden" name="uni_form_id" value="' . (int) $form_id . '"><input type="hidden" name="_uni_nonce" value="' . esc_attr( $nonce ) . '"><input type="hidden" name="uni_t" value="' . time() . '">';
		$html .= '<div aria-hidden="true" style="position:absolute;left:-9999px"><label>Website <input type="text" name="uni_website" tabindex="-1" autocomplete="off"></label></div>';
		foreach ( $fields as $f ) {
			$html .= self::field( $id, $f, (string) ( $values[ $f['name'] ] ?? '' ), $errors[ $f['name'] ] ?? '' );
		}
		$html .= '<p><button type="submit" class="wp-element-button">' . esc_html__( 'Submit', 'uni-forms' ) . '</button></p></form>';
		return $html;
	}

	private static function field( string $form, array $f, string $value, string $error ): string {
		$fid      = $form . '-' . $f['name'];
		$name     = 'uni[' . $f['name'] . ']';
		$req      = $f['required'] ? ' required aria-required="true"' : '';
		$invalid  = $error ? ' aria-invalid="true" aria-describedby="' . esc_attr( $fid ) . '-error"' : '';
		$err_html = $error ? '<span class="uni-field-error" id="' . esc_attr( $fid ) . '-error"><span class="screen-reader-text">' . esc_html__( 'Error:', 'uni-forms' ) . '</span> ' . esc_html( $error ) . '</span>' : '';
		$label    = esc_html( $f['label'] ) . ( $f['required'] ? '' : ' <span class="uni-optional">(' . esc_html__( 'optional', 'uni-forms' ) . ')</span>' );
		$auto     = array(
			'email' => 'email',
			'tel'   => 'tel',
		);

		if ( 'radio' === $f['type'] ) {
			$out = '<fieldset class="uni-field" id="' . esc_attr( $fid ) . '"' . ( $error ? ' aria-describedby="' . esc_attr( $fid ) . '-error"' : '' ) . '><legend>' . $label . '</legend>' . $err_html;
			foreach ( $f['options'] as $i => $opt ) {
				$oid  = $fid . '-' . $i;
				$out .= '<div><input type="radio" id="' . esc_attr( $oid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $opt ) . '"' . checked( $value, $opt, false ) . $req . '> <label for="' . esc_attr( $oid ) . '">' . esc_html( $opt ) . '</label></div>';
			}
			return $out . '</fieldset>';
		}
		if ( 'checkbox' === $f['type'] ) {
			return '<div class="uni-field">' . $err_html . '<input type="checkbox" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( '' !== $value, true, false ) . $req . $invalid . '> <label for="' . esc_attr( $fid ) . '">' . $label . '</label></div>';
		}
		$out = '<div class="uni-field"><label for="' . esc_attr( $fid ) . '">' . $label . '</label>' . $err_html;
		if ( 'textarea' === $f['type'] ) {
			$out .= '<textarea id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" rows="6"' . $req . $invalid . '>' . esc_textarea( $value ) . '</textarea>';
		} elseif ( 'file' === $f['type'] ) {
			$hint = '<span class="uni-hint" id="' . esc_attr( $fid ) . '-hint">' . esc_html__( 'PDF, photo, Word, Excel or text file, up to 10 MB.', 'uni-forms' ) . '</span>';
			$out .= $hint . '<input type="file" id="' . esc_attr( $fid ) . '" name="uni_file_' . esc_attr( $f['name'] ) . '" accept=".' . esc_attr( implode( ',.', Spec::FILE_TYPES ) ) . '" aria-describedby="' . esc_attr( $fid ) . '-hint' . ( $error ? ' ' . esc_attr( $fid ) . '-error' : '' ) . '"' . $req . ( $error ? ' aria-invalid="true"' : '' ) . '>';
		} elseif ( 'select' === $f['type'] ) {
			$out .= '<select id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '"' . $req . $invalid . '><option value="">' . esc_html__( 'Choose…', 'uni-forms' ) . '</option>';
			foreach ( $f['options'] as $opt ) {
				$out .= '<option' . selected( $value, $opt, false ) . '>' . esc_html( $opt ) . '</option>';
			}
			$out .= '</select>';
		} else {
			$out .= '<input type="' . esc_attr( $f['type'] ) . '" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( isset( $auto[ $f['type'] ] ) ? ' autocomplete="' . $auto[ $f['type'] ] . '"' : '' ) . $req . $invalid . '>';
		}
		return $out . '</div>';
	}
}
