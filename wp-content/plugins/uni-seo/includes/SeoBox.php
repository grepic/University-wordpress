<?php
/**
 * "Search and sharing" box on every public content type: shows what was
 * filled in automatically and lets editors override title, description,
 * share image and indexing.
 *
 * @package Grepic\Uni
 */

namespace Grepic\Uni\Seo;

final class SeoBox {

	public static function boot(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ) );
		add_action( 'save_post', array( self::class, 'save' ) );
	}

	public static function add(): void {
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			add_meta_box( 'uni-seo', __( 'Search and sharing', 'uni-seo' ), array( self::class, 'render' ), $type, 'normal', 'low' );
		}
	}

	public static function render( \WP_Post $post ): void {
		wp_nonce_field( 'uni_seo_box', '_uni_seo_nonce' );
		$title = (string) get_post_meta( $post->ID, '_uni_seo_title', true );
		$desc  = (string) get_post_meta( $post->ID, '_uni_seo_description', true );
		$image = (int) get_post_meta( $post->ID, '_uni_seo_image', true );
		$auto  = 'auto-draft' === $post->post_status ? '' : Meta::description_for( $post );
		echo '<p class="description">' . esc_html__( 'Filled in automatically from the content. Type here only to change it.', 'uni-seo' ) . '</p>';
		printf( '<p><label for="uni-seo-title"><strong>%s</strong></label><br><input type="text" class="widefat" id="uni-seo-title" name="_uni_seo_title" value="%s" maxlength="70" placeholder="%s"></p>', esc_html__( 'Title in search results', 'uni-seo' ), esc_attr( $title ), esc_attr( get_the_title( $post ) ) );
		printf( '<p><label for="uni-seo-desc"><strong>%s</strong></label><br><textarea class="widefat" rows="2" id="uni-seo-desc" name="_uni_seo_description" maxlength="160" placeholder="%s">%s</textarea></p>', esc_html__( 'Description', 'uni-seo' ), esc_attr( $auto ), esc_textarea( $desc ) );
		printf( '<p><label for="uni-seo-image"><strong>%s</strong></label><br><input type="number" min="0" id="uni-seo-image" name="_uni_seo_image" value="%s"> <span class="description">%s</span></p>', esc_html__( 'Share image (media ID)', 'uni-seo' ), $image ? esc_attr( (string) $image ) : '', esc_html__( 'Empty: the featured image, the first image in the content, or a card made from the title.', 'uni-seo' ) );
		printf( '<p><label><input type="checkbox" name="_uni_seo_noindex" value="1" %s> %s</label></p>', checked( (bool) get_post_meta( $post->ID, '_uni_seo_noindex', true ), true, false ), esc_html__( 'Hide from search engines and the sitemap', 'uni-seo' ) );
	}

	public static function save( int $post_id ): void {
		if ( ! isset( $_POST['_uni_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_uni_seo_nonce'] ) ), 'uni_seo_box' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$values = array(
			'title'       => sanitize_text_field( wp_unslash( $_POST['_uni_seo_title'] ?? '' ) ),
			'description' => sanitize_textarea_field( wp_unslash( $_POST['_uni_seo_description'] ?? '' ) ),
			'image'       => absint( $_POST['_uni_seo_image'] ?? 0 ),
			'noindex'     => empty( $_POST['_uni_seo_noindex'] ) ? '' : '1',
		);
		foreach ( $values as $key => $value ) {
			if ( '' === $value || 0 === $value ) {
				delete_post_meta( $post_id, '_uni_seo_' . $key );
			} else {
				update_post_meta( $post_id, '_uni_seo_' . $key, $value );
			}
		}
	}
}
