<?php
/**
 * Keeps the files of members-only items out of the public uploads folder.
 *
 * The files of a members-only item (uploaded to it, chosen in its file fields,
 * its picture, or used in its text) are moved to a closed folder. Their
 * address stays the same: the web server no longer finds the file, WordPress
 * gets the request, checks who is asking and sends the file. This needs no
 * server settings; where a server does not pass missing files to WordPress,
 * the file stays closed to everyone.
 *
 * @package Grepic\Uni
 */

namespace Grepic\Uni\Portal;

use Grepic\UniCore\Registry;
use WP_Post;

final class Files {

	public const META = 'uni_members_only';

	/** Items (ids) a closed file belongs to; it opens again when none of them is members-only. */
	private const ITEMS = '_uni_portal_items';

	private const VERSION = '2';

	/** Uploads in progress: WordPress still makes their image sizes, so they move only after that. */
	private static array $uploading = array();

	public static function boot(): void {
		add_action( 'init', array( self::class, 'upgrade' ), 99 );
		add_action( 'added_post_meta', array( self::class, 'on_meta' ), 10, 4 );
		add_action( 'updated_post_meta', array( self::class, 'on_meta' ), 10, 4 );
		add_action( 'deleted_post_meta', array( self::class, 'on_meta_deleted' ), 10, 3 );
		add_action( 'save_post', array( self::class, 'on_save' ), 99, 2 );
		add_action(
			'add_attachment',
			static function ( $id ) {
				self::$uploading[ (int) $id ] = true;
			},
			0
		);
		add_action( 'shutdown', array( self::class, 'finish_uploads' ) );
		add_action( 'edit_attachment', array( self::class, 'on_attach' ) );
		add_action( 'wp_media_attach_action', array( self::class, 'on_media_attach' ), 10, 2 );
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'on_upload' ), 999, 2 );
		add_filter( 'get_attached_file', array( self::class, 'attached_file' ), 10, 2 );
		add_filter( 'update_attached_file', array( self::class, 'public_path' ) );
		add_filter( 'wp_unique_filename', array( self::class, 'unique_name' ), 10, 3 );
		add_action( 'parse_request', array( self::class, 'serve' ), 0 );
	}

	/** Closes the files of items marked before this version, once. */
	public static function upgrade(): void {
		if ( self::VERSION === get_option( 'uni_portal_files' ) ) {
			return;
		}
		update_option( 'uni_portal_files', self::VERSION );
		foreach ( self::marked_items() as $id ) {
			self::protect_item( $id );
		}
	}

	/** Ids of all members-only items, whatever their status. */
	private static function marked_items(): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = '1' AND p.post_type NOT IN ( 'attachment', 'revision' )", self::META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( 'intval', $ids );
	}

	public static function is_members_only( int $id ): bool {
		return $id > 0 && '1' === get_post_meta( $id, self::META, true );
	}

	/** Flag or a file field changed. */
	public static function on_meta( $meta_id, $post_id, $key, $value ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- arguments of the WordPress hook.
		$post = get_post( (int) $post_id );
		if ( ! $post || ! in_array( $post->post_type, UNI_PORTAL_TYPES, true ) ) {
			return;
		}
		if ( self::META === $key ) {
			'1' === (string) $value ? self::protect_item( $post->ID ) : self::release_item( $post->ID );
		} elseif ( ( '_thumbnail_id' === $key || in_array( $key, self::file_fields( $post->post_type ), true ) ) && self::is_members_only( $post->ID ) ) {
			self::protect_item( $post->ID );
		}
	}

	public static function on_meta_deleted( $meta_ids, $post_id, $key ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- arguments of the WordPress hook.
		if ( self::META === $key && in_array( get_post_type( (int) $post_id ), UNI_PORTAL_TYPES, true ) ) {
			self::release_item( (int) $post_id );
		}
	}

	/** The text may point to other files now. */
	public static function on_save( $post_id, $post ): void {
		if ( $post instanceof WP_Post && in_array( $post->post_type, UNI_PORTAL_TYPES, true ) && self::is_members_only( $post->ID ) ) {
			self::protect_item( $post->ID );
		}
	}

	/** An existing file was attached to an item. */
	public static function on_attach( $attachment_id ): void {
		$parent = (int) wp_get_post_parent_id( (int) $attachment_id );
		if ( self::is_members_only( $parent ) ) {
			self::protect( (int) $attachment_id, $parent );
		}
	}

	public static function on_media_attach( $action, $attachment_id ): void {
		if ( 'attach' === $action ) {
			clean_post_cache( (int) $attachment_id );
			self::on_attach( $attachment_id );
		}
	}

	/** Files added without the usual upload steps (imports). */
	public static function finish_uploads(): void {
		foreach ( array_keys( self::$uploading ) as $id ) {
			unset( self::$uploading[ $id ] );
			self::on_attach( $id );
		}
	}

	/** A new upload: the last step after all image sizes are made. */
	public static function on_upload( $metadata, $attachment_id ) {
		unset( self::$uploading[ (int) $attachment_id ] );
		$parent = (int) wp_get_post_parent_id( (int) $attachment_id );
		if ( self::is_members_only( $parent ) || self::is_members_only( (int) $attachment_id ) ) {
			self::protect( (int) $attachment_id, $parent, is_array( $metadata ) ? $metadata : null );
		}
		return $metadata;
	}

	/** Meta keys of the file fields of a content type. */
	private static function file_fields( string $type ): array {
		$keys = array();
		foreach ( Registry::instance()->fields( $type ) as $f ) {
			if ( 'attachment' === $f['type'] ) {
				$keys[] = $f['meta'];
			}
		}
		return $keys;
	}

	private static function protect_item( int $id ): void {
		$post = get_post( $id );
		if ( ! $post ) {
			return;
		}
		$own = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'post_parent' => $id,
				'numberposts' => -1,
				'fields'      => 'ids',
				'uni_portal'  => 'all',
			)
		);
		foreach ( $own as $file ) {
			self::protect( (int) $file, $id );
		}
		// Files that only this item points to. One that a public item uses as well stays public.
		foreach ( array_diff( self::linked_files( $post ), array_map( 'intval', $own ) ) as $file ) {
			if ( ! self::used_in_public( $file ) ) {
				self::protect( $file, $id );
			}
		}
	}

	/** Attachments an item uses in its file fields, as its picture or in its text. */
	private static function linked_files( WP_Post $post ): array {
		$ids = array( (int) get_post_thumbnail_id( $post ) );
		foreach ( self::file_fields( $post->post_type ) as $key ) {
			$ids[] = (int) get_post_meta( $post->ID, $key, true );
		}
		$base = preg_quote( (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH ), '#' );
		preg_match_all( '#' . $base . '/([^"\'\s<>?\#\\\\]+)#', $post->post_content, $m );
		foreach ( array_unique( $m[1] ) as $path ) {
			$ids[] = self::id_by_path( rawurldecode( $path ) );
		}
		$ids = array_unique( array_filter( $ids ) );
		return array_values( array_filter( $ids, static fn( $id ) => 'attachment' === get_post_type( $id ) ) );
	}

	/** Attachment id of a file or one of its image sizes, or 0. */
	private static function id_by_path( string $path ): int {
		$url = wp_get_upload_dir()['baseurl'] . '/';
		$id  = attachment_url_to_postid( $url . $path );
		if ( ! $id ) {
			$id = attachment_url_to_postid( $url . preg_replace( '/-(\d+x\d+|scaled)(\.[^.]+)$/', '$2', $path ) );
		}
		if ( ! $id ) {
			// A size may have another file type than the original (WebP made from JPEG).
			global $wpdb;
			$stem = preg_replace( '/(-\d+x\d+)?\.[^.]+$/', '', $path );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s", $wpdb->esc_like( $stem ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $rows as $row ) {
				if ( preg_replace( '/(-scaled)?\.[^.]+$/', '', $row->meta_value ) === $stem ) {
					return (int) $row->post_id;
				}
			}
		}
		return (int) $id;
	}

	/** Whether a published item that everyone can read uses the file. */
	private static function used_in_public( int $file ): bool {
		global $wpdb;
		$stem = preg_replace( '/(-scaled)?\.[^.]+$/', '', (string) get_post_meta( $file, '_wp_attached_file', true ) );
		$keys = array( '_thumbnail_id' );
		foreach ( array_keys( Registry::instance()->types() ) as $type ) {
			$keys = array_merge( $keys, self::file_fields( $type ) );
		}
		$keys   = array_values( array_unique( $keys ) );
		$public = $wpdb->prepare( "p.post_status = 'publish' AND p.post_type <> 'attachment' AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} f WHERE f.post_id = p.ID AND f.meta_key = %s AND f.meta_value = '1' )", self::META );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- $public is prepared above, the placeholders are counted from $keys.
		$in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE $public AND m.meta_value = %s AND m.meta_key IN ( $in ) LIMIT 1", array_merge( array( (string) $file ), $keys ) ) ) ) {
			return true;
		}
		$texts = $stem ? $wpdb->get_col( $wpdb->prepare( "SELECT p.post_content FROM {$wpdb->posts} p WHERE $public AND p.post_content LIKE %s", '%' . $wpdb->esc_like( '/' . $stem ) . '%' ) ) : array();
		// phpcs:enable
		foreach ( $texts as $text ) {
			if ( preg_match( '#/' . preg_quote( $stem, '#' ) . '(-\d+x\d+|-scaled)?\.\w+#', $text ) ) {
				return true;
			}
		}
		$parent = get_post_parent( $file );
		return $parent && 'publish' === $parent->post_status && ! self::is_members_only( $parent->ID );
	}

	private static function protect( int $file, int $item, ?array $metadata = null ): void {
		if ( isset( self::$uploading[ $file ] ) ) {
			return;
		}
		if ( $item && ! in_array( (string) $item, get_post_meta( $file, self::ITEMS, false ), true ) ) {
			add_post_meta( $file, self::ITEMS, (string) $item );
		}
		update_post_meta( $file, self::META, '1' );
		self::move( $file, true, $metadata );
	}

	private static function release_item( int $item ): void {
		$files = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => self::ITEMS, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => (string) $item, // phpcs:ignore WordPress.DB.SlowDBQuery
				'uni_portal'  => 'all',
			)
		);
		foreach ( $files as $file ) {
			delete_post_meta( $file, self::ITEMS, (string) $item );
			// Another item that is still members-only keeps the file closed.
			if ( ! get_post_meta( $file, self::ITEMS, false ) ) {
				delete_post_meta( $file, self::META );
				self::move( $file, false );
			}
		}
	}

	/** Names of all files of an attachment, relative to the uploads folder. */
	private static function names( int $file, ?array $metadata ): array {
		$main = (string) get_post_meta( $file, '_wp_attached_file', true );
		if ( '' === $main || str_contains( $main, '..' ) || path_is_absolute( $main ) ) {
			return array();
		}
		$meta   = $metadata ?? (array) wp_get_attachment_metadata( $file, true );
		$dir    = '.' === dirname( $main ) ? '' : dirname( $main ) . '/';
		$names  = array( basename( $main ), basename( (string) ( $meta['original_image'] ?? '' ) ) );
		$backup = get_post_meta( $file, '_wp_attachment_backup_sizes', true );
		foreach ( array_merge( array_values( (array) ( $meta['sizes'] ?? array() ) ), is_array( $backup ) ? array_values( $backup ) : array(), array( $meta ) ) as $size ) {
			$names[] = is_array( $size ) ? basename( (string) ( $size['file'] ?? '' ) ) : '';
			foreach ( is_array( $size ) ? (array) ( $size['sources'] ?? array() ) : array() as $source ) {
				$names[] = basename( (string) ( $source['file'] ?? '' ) );
			}
		}
		return array_map( static fn( $n ) => $dir . $n, array_values( array_unique( array_filter( $names ) ) ) );
	}

	private static function move( int $file, bool $close, ?array $metadata = null ): void {
		$open   = trailingslashit( wp_get_upload_dir()['basedir'] );
		$closed = self::dir() . '/';
		foreach ( self::names( $file, $metadata ) as $name ) {
			$from = ( $close ? $open : $closed ) . $name;
			$to   = ( $close ? $closed : $open ) . $name;
			// Never write over a public file when a closed one opens again.
			if ( is_file( $from ) && ( $close || ! file_exists( $to ) ) && wp_mkdir_p( dirname( $to ) ) ) {
				rename( $from, $to ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			}
		}
	}

	/** A new upload never gets the name (and so the address) of a closed file. */
	public static function unique_name( $name, $ext, $dir ) {
		$open = untrailingslashit( wp_get_upload_dir()['basedir'] );
		if ( '' === (string) get_option( 'uni_portal_dir' ) || ! str_starts_with( (string) $dir, $open ) ) {
			return $name;
		}
		$closed = self::dir() . substr( untrailingslashit( (string) $dir ), strlen( $open ) );
		$used   = array();
		foreach ( is_dir( $closed ) ? (array) scandir( $closed ) : array() as $file ) {
			$used[ strtolower( (string) preg_replace( '/(-\d+x\d+|-scaled)?\.[^.]+$/', '', $file ) ) ] = true;
		}
		$stem = '' !== (string) $ext ? substr( $name, 0, -strlen( $ext ) ) : $name;
		$try  = $stem;
		$i    = 1;
		while ( isset( $used[ strtolower( $try ) ] ) || ( $i > 1 && file_exists( $dir . '/' . $try . $ext ) ) ) {
			++$i;
			$try = $stem . '-' . $i;
		}
		return $try . $ext;
	}

	/** The closed folder: not served by Apache or IIS, and with a name nobody can guess for other servers. */
	public static function dir(): string {
		static $ready = array();

		$name = (string) get_option( 'uni_portal_dir' );
		if ( '' === $name ) {
			$name = 'uni-portal-' . strtolower( wp_generate_password( 24, false ) );
			update_option( 'uni_portal_dir', $name );
		}
		$dir = trailingslashit( wp_get_upload_dir()['basedir'] ) . $name;
		if ( isset( $ready[ $dir ] ) ) {
			return $dir;
		}
		$ready[ $dir ] = true;
		wp_mkdir_p( $dir );
		foreach ( array(
			'.htaccess'  => "Require all denied\n",
			'index.php'  => "<?php // Silence.\n",
			'web.config' => '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>',
		) as $file => $body ) {
			if ( ! file_exists( $dir . '/' . $file ) ) {
				file_put_contents( $dir . '/' . $file, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return $dir;
	}

	/** WordPress itself (sizes, editing, deleting) finds the file where it is now. */
	public static function attached_file( $path, $id ) {
		if ( ! is_string( $path ) || ! self::is_members_only( (int) $id ) ) {
			return $path;
		}
		$open = trailingslashit( wp_get_upload_dir()['basedir'] );
		if ( ! str_starts_with( $path, $open ) ) {
			return $path;
		}
		$closed = self::dir() . '/' . substr( $path, strlen( $open ) );
		return is_file( $closed ) ? $closed : $path;
	}

	/** An edited picture is saved next to the closed one; its stored name stays the public one. */
	public static function public_path( $path ) {
		$name = (string) get_option( 'uni_portal_dir' );
		return is_string( $path ) && '' !== $name ? str_replace( '/' . $name . '/', '/', $path ) : $path;
	}

	/** The closed file behind an uploads address, or '' when there is none. */
	public static function closed_path( string $request_uri ): string {
		$base = trailingslashit( (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH ) );
		$path = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( '' === (string) get_option( 'uni_portal_dir' ) || ! str_starts_with( $path, $base ) ) {
			return '';
		}
		$dir  = realpath( self::dir() );
		$file = realpath( $dir . '/' . rawurldecode( substr( $path, strlen( $base ) ) ) );
		return $file && is_file( $file ) && str_starts_with( $file, $dir . DIRECTORY_SEPARATOR ) && ! in_array( basename( $file ), array( '.htaccess', 'index.php', 'web.config' ), true ) ? $file : '';
	}

	/** Whether the visitor may open a closed file: members, and people who can edit the item or the file. */
	public static function can_open( string $closed ): bool {
		if ( uni_portal_can_read() ) {
			return true;
		}
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$id = self::id_by_path( str_replace( DIRECTORY_SEPARATOR, '/', substr( $closed, strlen( (string) realpath( self::dir() ) ) + 1 ) ) );
		return $id && uni_portal_can_read( $id );
	}

	public static function serve(): void {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$file = str_contains( $uri, '/' ) ? self::closed_path( $uri ) : '';
		if ( '' === $file ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		if ( ! self::can_open( $file ) ) {
			is_user_logged_in() ? wp_die( esc_html__( 'This file is for portal members only.', 'uni-portal' ), '', array( 'response' => 403 ) ) : auth_redirect();
		}
		$type = wp_check_filetype( $file )['type'] ?: 'application/octet-stream';
		status_header( 200 );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Type: ' . $type );
		header( 'Content-Length: ' . filesize( $file ) );
		header( 'Content-Disposition: ' . ( preg_match( '#^(image/(?!svg)|audio/|video/|application/pdf)#', $type ) ? 'inline' : 'attachment' ) . '; filename="' . rawurlencode( basename( $file ) ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		}
		exit;
	}
}
