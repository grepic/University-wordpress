<?php
/**
 * Alt text, titles and captions filled in on upload, and the list of what
 * editors still need to check. Text made by a machine is a first draft: every
 * automatic alt text is marked for review, because only a person can tell
 * what an image means on its page (WCAG 2.1, 1.1.1).
 *
 * @package Grepic\Uni
 */

namespace Grepic\Uni\Media;

final class AltText {

	public const FLAG = '_uni_media_review';

	public static function boot(): void {
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'on_upload' ), 20, 2 );
		add_action( 'add_attachment', array( self::class, 'on_add' ) );
		add_action( 'updated_post_meta', array( self::class, 'alt_changed' ), 10, 4 );
		add_action( 'added_post_meta', array( self::class, 'alt_changed' ), 10, 4 );
		add_filter( 'wp_content_img_tag', array( self::class, 'content_img' ), 10, 3 );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'settings' ) );
	}

	/**
	 * Words from a file name, or '' for camera and screenshot names that say
	 * nothing about the picture (IMG_1234, DSC01234, PXL_2026…, Screenshot…).
	 */
	public static function from_filename( string $name ): string {
		$base = preg_replace( '/\.[a-z0-9]{2,5}$/i', '', wp_basename( $name ) );
		$base = preg_replace( '/-(scaled|rotated|e\d+|\d+x\d+)$/i', '', (string) $base );
		if ( preg_match( '/^(img|dsc|dscn|dcim|pxl|mvimg|gopr|dji|vid|mov|photo|image|screenshot|screen shot|scan|untitled|whatsapp)[\s_-]?[\d\s_.-]*/i', (string) $base, $m ) && 3 > strlen( trim( preg_replace( '/[\d\s_.-]+/', '', substr( (string) $base, strlen( $m[0] ) ) ) ) ) ) {
			return '';
		}
		$words = trim( preg_replace( '/\s+/', ' ', preg_replace( '/[_\-.]+|(?<=[a-z])(?=[A-Z])/', ' ', (string) $base ) ) );
		$words = trim( preg_replace( '/\b\d{6,}\b|\b(final|edit|copy|web|hi ?res|lo ?res|v\d+)\b/i', '', $words ) );
		$words = trim( preg_replace( '/\s+/', ' ', $words ) );
		if ( strlen( preg_replace( '/[^a-z]/i', '', $words ) ) < 3 ) {
			return '';
		}
		return ucfirst( mb_strtolower( $words ) );
	}

	/** Words from an attachment title, which may still be a file name. */
	public static function from_title( string $title ): string {
		return self::from_filename( preg_match( '/\.[a-z0-9]{2,5}$/i', $title ) ? $title : $title . '.tmp' );
	}

	/**
	 * Title from the uploaded file's name. WordPress names an upload after the
	 * file as it was sent (before it adds -2 for a duplicate), so that name is
	 * the one to read.
	 */
	public static function on_add( int $id ): void {
		$post = get_post( $id );
		if ( ! $post ) {
			return;
		}
		$clean = self::from_title( (string) $post->post_title );
		if ( '' !== $clean && $clean !== $post->post_title && preg_match( '/^[\w\s().-]+$/u', (string) $post->post_title ) ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => $clean,
				)
			);
		}
		if ( str_starts_with( (string) $post->post_mime_type, 'video/' ) ) {
			update_post_meta( $id, self::FLAG, 'captions' );
		}
	}

	/** Alt text and caption for a new image, from the best source there is. */
	public static function on_upload( $metadata, $id ) {
		$id = (int) $id;
		if ( ! wp_attachment_is_image( $id ) || '' !== (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) {
			return $metadata;
		}
		$meta   = is_array( $metadata ) ? (array) ( $metadata['image_meta'] ?? array() ) : array();
		$post   = get_post( $id );
		$parent = $post && $post->post_parent ? get_post( $post->post_parent ) : null;
		$alt    = '';
		$source = '';
		$ai     = self::ai_alt( $id, $parent ? get_the_title( $parent ) : '' );
		if ( '' !== $ai ) {
			$alt    = $ai;
			$source = 'ai';
		} elseif ( '' !== trim( (string) ( $meta['caption'] ?? '' ) ) ) {
			$alt    = trim( (string) $meta['caption'] );
			$source = 'photo';
		} elseif ( '' !== trim( (string) ( $meta['title'] ?? '' ) ) && ! preg_match( '/^(img|dsc)/i', (string) $meta['title'] ) ) {
			$alt    = trim( (string) $meta['title'] );
			$source = 'photo';
		} else {
			$alt    = self::from_title( (string) get_post_field( 'post_title', $id ) );
			$source = 'file';
		}
		$alt = (string) apply_filters( 'uni_media_alt', mb_substr( wp_strip_all_tags( $alt ), 0, 150 ), $id, $source );
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
			update_post_meta( $id, self::FLAG, 'auto' );
			update_post_meta( $id, self::FLAG . '_source', $source );
		} else {
			update_post_meta( $id, self::FLAG, 'missing' );
		}
		if ( $post && '' === (string) $post->post_excerpt && '' !== trim( (string) ( $meta['caption'] ?? '' ) ) ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_excerpt' => sanitize_text_field( (string) $meta['caption'] ),
				)
			);
		}
		return $metadata;
	}

	/** An editor who changes the alt text has checked it. */
	public static function alt_changed( $meta_id, $object_id, $key, $value ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed,Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- hook signature.
		if ( '_wp_attachment_image_alt' !== $key || doing_filter( 'wp_generate_attachment_metadata' ) ) {
			return;
		}
		if ( is_admin() || wp_is_json_request() || wp_doing_ajax() ) {
			delete_post_meta( (int) $object_id, self::FLAG );
			delete_post_meta( (int) $object_id, self::FLAG . '_source' );
		}
	}

	/** Images placed in content before their alt text was written pick it up. */
	public static function content_img( string $tag, string $context, int $id ): string {
		if ( ! $id || preg_match( '/\salt="[^"]+"/', $tag ) ) {
			return $tag;
		}
		$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		if ( '' === $alt ) {
			return $tag;
		}
		if ( preg_match( '/\salt=""/', $tag ) ) {
			return preg_replace( '/\salt=""/', ' alt="' . esc_attr( $alt ) . '"', $tag, 1 );
		}
		return preg_replace( '/^<img /', '<img alt="' . esc_attr( $alt ) . '" ', $tag, 1 );
	}

	/** Optional: alt text from an AI service. Off unless an admin adds a key. */
	public static function ai_alt( int $id, string $page_title ): string {
		$o = get_option( 'uni_media', array() );
		if ( 'anthropic' !== ( $o['provider'] ?? '' ) || empty( $o['key'] ) ) {
			return '';
		}
		$src  = wp_get_attachment_image_src( $id, 'medium_large' ) ?: wp_get_attachment_image_src( $id, 'full' );
		$path = $src ? str_replace( wp_get_upload_dir()['baseurl'], wp_get_upload_dir()['basedir'], $src[0] ) : '';
		if ( ! $path || ! is_readable( $path ) || filesize( $path ) > 4 * 1024 * 1024 ) {
			return '';
		}
		$mime = wp_check_filetype( $path )['type'] ?: 'image/jpeg';
		$ask  = 'Write alt text for this image on a public website' . ( '' !== $page_title ? ' (page: ' . $page_title . ')' : '' ) . '. One plain sentence, at most 125 characters, no "image of". Reply with the alt text only.';
		$res  = wp_remote_post(
			'https://api.anthropic.com/v1/messages',
			array(
				'timeout' => 20,
				'headers' => array(
					'x-api-key'         => (string) $o['key'],
					'anthropic-version' => '2023-06-01',
					'content-type'      => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => (string) ( $o['model'] ?? '' ) ?: 'claude-haiku-5-5',
						'max_tokens' => 100,
						'messages'   => array(
							array(
								'role'    => 'user',
								'content' => array(
									array(
										'type'   => 'image',
										'source' => array(
											'type'       => 'base64',
											'media_type' => $mime,
											'data'       => base64_encode( (string) file_get_contents( $path ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- local upload sent as the API asks.
										),
									),
									array(
										'type' => 'text',
										'text' => $ask,
									),
								),
							),
						),
					)
				),
			)
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return '';
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		$text = trim( (string) ( $body['content'][0]['text'] ?? '' ), " \"'\n" );
		return mb_substr( wp_strip_all_tags( $text ), 0, 150 );
	}

	public static function settings(): void {
		register_setting(
			'uni_media',
			'uni_media',
			array(
				'type'              => 'array',
				'sanitize_callback' => static fn( $v ) => array(
					'provider' => in_array( $v['provider'] ?? '', array( '', 'anthropic' ), true ) ? $v['provider'] : '',
					'key'      => sanitize_text_field( $v['key'] ?? '' ),
					'model'    => sanitize_text_field( $v['model'] ?? '' ),
				),
			)
		);
		if ( isset( $_POST['_uni_media_review_nonce'] ) && current_user_can( 'upload_files' ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_uni_media_review_nonce'] ) ), 'uni_media_review' ) ) {
			foreach ( (array) wp_unslash( $_POST['alt'] ?? array() ) as $id => $alt ) {
				$id = absint( $id );
				if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
					continue;
				}
				$decorative = ! empty( $_POST['decorative'][ $id ] );
				update_post_meta( $id, '_wp_attachment_image_alt', $decorative ? '' : sanitize_text_field( (string) $alt ) );
				delete_post_meta( $id, self::FLAG . '_source' );
				if ( $decorative || '' !== trim( (string) $alt ) ) {
					delete_post_meta( $id, self::FLAG );
				}
			}
			foreach ( array_map( 'absint', (array) ( $_POST['captioned'] ?? array() ) ) as $id ) {
				if ( $id && current_user_can( 'edit_post', $id ) ) {
					delete_post_meta( $id, self::FLAG );
				}
			}
			wp_safe_redirect( add_query_arg( 'saved', '1', admin_url( 'upload.php?page=uni-media' ) ) );
			exit;
		}
	}

	/** @return \WP_Post[] */
	public static function to_review( string $state ): array {
		return get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 100,
				'meta_key'       => self::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $state, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	public static function menu(): void {
		$count = count( self::to_review( 'auto' ) ) + count( self::to_review( 'missing' ) ) + count( self::to_review( 'captions' ) );
		add_media_page(
			__( 'Alt text and captions to check', 'uni-media' ),
			__( 'To check', 'uni-media' ) . ( $count ? ' <span class="awaiting-mod">' . (int) $count . '</span>' : '' ),
			'upload_files',
			'uni-media',
			array( self::class, 'page' )
		);
	}

	public static function page(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'Alt text and captions to check', 'uni-media' ) . '</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'uni-media' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Alt text filled in automatically is a first draft. Describe what the image shows and why it is on the page; tick Decorative for images that add nothing.', 'uni-media' ) . '</p>';
		echo '<form method="post">';
		wp_nonce_field( 'uni_media_review', '_uni_media_review_nonce' );
		$sections = array(
			'auto'     => __( 'Filled in automatically', 'uni-media' ),
			'missing'  => __( 'No alt text yet', 'uni-media' ),
			'captions' => __( 'Videos that need captions', 'uni-media' ),
		);
		foreach ( $sections as $state => $heading ) {
			$items = self::to_review( $state );
			echo '<h2>' . esc_html( $heading ) . ' (' . count( $items ) . ')</h2>';
			if ( ! $items ) {
				echo '<p>' . esc_html__( 'Nothing to check.', 'uni-media' ) . '</p>';
				continue;
			}
			echo '<table class="widefat striped"><tbody>';
			foreach ( $items as $item ) {
				echo '<tr><td style="width:96px">' . wp_get_attachment_image( $item->ID, array( 80, 80 ), true ) . '</td><td><strong>' . esc_html( get_the_title( $item ) ) . '</strong>';
				if ( 'captions' === $state ) {
					printf( '<p><label><input type="checkbox" name="captioned[]" value="%d"> %s</label></p>', (int) $item->ID, esc_html__( 'Captions or a transcript are added', 'uni-media' ) );
				} else {
					printf( '<p><label class="screen-reader-text" for="alt-%1$d">%2$s</label><input class="large-text" id="alt-%1$d" name="alt[%1$d]" value="%3$s" maxlength="150"></p><p><label><input type="checkbox" name="decorative[%1$d]" value="1"> %4$s</label></p>', (int) $item->ID, esc_html__( 'Alt text', 'uni-media' ), esc_attr( (string) get_post_meta( $item->ID, '_wp_attachment_image_alt', true ) ), esc_html__( 'Decorative (no alt text)', 'uni-media' ) );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		submit_button( __( 'Save checked items', 'uni-media' ) );
		echo '</form>';
		$o = wp_parse_args(
			get_option( 'uni_media', array() ),
			array(
				'provider' => '',
				'key'      => '',
				'model'    => '',
			)
		);
		echo '<h2>' . esc_html__( 'AI suggestions (optional)', 'uni-media' ) . '</h2><form method="post" action="options.php">';
		settings_fields( 'uni_media' );
		echo '<p>' . esc_html__( 'With a key, new images are sent to the AI service for a first draft of the alt text. Images leave your site, so check your privacy rules first.', 'uni-media' ) . '</p>';
		printf( '<p><label><input type="checkbox" name="uni_media[provider]" value="anthropic" %s> %s</label></p>', checked( 'anthropic', $o['provider'], false ), esc_html__( 'Use Anthropic (Claude) for alt text drafts', 'uni-media' ) );
		printf( '<p><label>%s<br><input type="password" class="regular-text" name="uni_media[key]" value="%s" autocomplete="off"></label></p>', esc_html__( 'API key', 'uni-media' ), esc_attr( $o['key'] ) );
		printf( '<p><label>%s<br><input class="regular-text" name="uni_media[model]" value="%s" placeholder="claude-haiku-5-5"></label></p>', esc_html__( 'Model', 'uni-media' ), esc_attr( $o['model'] ) );
		submit_button( __( 'Save settings', 'uni-media' ) );
		echo '</form></div>';
	}
}
