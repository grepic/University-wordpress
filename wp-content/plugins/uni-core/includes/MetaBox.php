<?php
/**
 * Accessible meta box that edits the declared fields of a content type.
 * Works in the block editor and the classic editor.
 *
 * @package Grepic\UniCore
 */

namespace Grepic\UniCore;

final class MetaBox {

	public static function boot(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ) );
		add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
	}

	public static function add( string $post_type ): void {
		$fields = Registry::instance()->fields( $post_type );
		if ( ! $fields ) {
			return;
		}
		add_meta_box( 'uni-fields', __( 'Details', 'uni-core' ), array( self::class, 'render' ), $post_type, 'normal', 'high' );
	}

	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'uni_fields_save', 'uni_fields_nonce' );
		echo '<div class="uni-fields" style="display:grid;gap:12px;max-width:720px">';
		foreach ( Registry::instance()->fields( $post->post_type ) as $field ) {
			self::field( $post, $field );
		}
		echo '</div>';
	}

	private static function field( \WP_Post $post, array $f ): void {
		$id    = 'uni-field-' . $f['key'];
		$name  = 'uni_fields[' . $f['key'] . ']';
		$value = (string) get_post_meta( $post->ID, $f['meta'], true );
		$req   = $f['required'] ? ' required aria-required="true"' : '';
		$desc  = ! empty( $f['help'] ) ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';

		echo '<p style="margin:0">';
		if ( 'checkbox' === $f['type'] ) {
			printf(
				'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s%4$s> %5$s</label>',
				esc_attr( $id ),
				esc_attr( $name ),
				checked( $value, '1', false ),
				$desc, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html( $f['label'] )
			);
		} else {
			printf( '<label for="%s" style="display:block;font-weight:600">%s%s</label>', esc_attr( $id ), esc_html( $f['label'] ), $f['required'] ? ' <span aria-hidden="true">*</span>' : '' );
			switch ( $f['type'] ) {
				case 'textarea':
					printf( '<textarea id="%s" name="%s" rows="4" class="widefat"%s%s>%s</textarea>', esc_attr( $id ), esc_attr( $name ), $req, $desc, esc_textarea( $value ) ); // phpcs:ignore
					break;
				case 'select':
					printf( '<select id="%s" name="%s"%s%s><option value="">—</option>', esc_attr( $id ), esc_attr( $name ), $req, $desc ); // phpcs:ignore
					foreach ( $f['options'] ?? array() as $k => $label ) {
						printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $k ), selected( $value, (string) $k, false ), esc_html( $label ) );
					}
					echo '</select>';
					break;
				case 'post':
					$posts = get_posts(
						array(
							'post_type'   => $f['post_type'] ?? 'page',
							'numberposts' => 500,
							'orderby'     => 'title',
							'order'       => 'ASC',
							'post_status' => array( 'publish', 'draft', 'private' ),
						)
					);
					printf( '<select id="%s" name="%s"%s%s><option value="">—</option>', esc_attr( $id ), esc_attr( $name ), $req, $desc ); // phpcs:ignore
					foreach ( $posts as $p ) {
						printf( '<option value="%d" %s>%s</option>', (int) $p->ID, selected( $value, (string) $p->ID, false ), esc_html( get_the_title( $p ) ) );
					}
					echo '</select>';
					break;
				case 'attachment':
					printf( '<input type="number" min="0" id="%s" name="%s" value="%s" class="small-text"%s%s> ', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), $req, $desc ); // phpcs:ignore
					if ( $value ) {
						printf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( (string) wp_get_attachment_url( (int) $value ) ), esc_html( get_the_title( (int) $value ) ) );
					}
					echo '<br><small>' . esc_html__( 'Media library ID of the file.', 'uni-core' ) . '</small>';
					break;
				default:
					$map  = array(
						'datetime' => 'datetime-local',
						'date'     => 'date',
						'time'     => 'time',
						'number'   => 'number',
						'url'      => 'url',
						'email'    => 'email',
						'tel'      => 'tel',
					);
					$type = $map[ $f['type'] ] ?? 'text';
					$step = 'number' === $type ? ' step="any"' : '';
					printf( '<input type="%s" id="%s" name="%s" value="%s" class="widefat"%s%s%s>', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), $step, $req, $desc ); // phpcs:ignore
			}
		}
		if ( ! empty( $f['help'] ) ) {
			printf( '<br><small id="%s-help">%s</small>', esc_attr( $id ), esc_html( $f['help'] ) );
		}
		echo '</p>';
	}

	public static function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['uni_fields_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['uni_fields_nonce'] ) ), 'uni_fields_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$submitted = isset( $_POST['uni_fields'] ) && is_array( $_POST['uni_fields'] ) ? wp_unslash( $_POST['uni_fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		foreach ( Registry::instance()->fields( $post->post_type ) as $f ) {
			$value = Sanitizer::clean( $submitted[ $f['key'] ] ?? '', $f );
			if ( '' === $value ) {
				delete_post_meta( $post_id, $f['meta'] );
			} else {
				update_post_meta( $post_id, $f['meta'], $value );
			}
		}
	}
}
