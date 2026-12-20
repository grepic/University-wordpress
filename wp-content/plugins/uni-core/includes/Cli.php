<?php
/**
 * WP-CLI: wp uni features list|enable|disable, wp uni profile list|show|apply,
 * wp uni demo <file>, wp uni import-site <url>.
 *
 * @package Grepic\UniCore
 */

namespace Grepic\UniCore;

use WP_CLI;

/**
 * Manage uni-site features and tender profiles.
 */
final class Cli {

	/**
	 * Feature switchboard.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, enable or disable.
	 *
	 * [<feature>...]
	 * : Feature slugs, e.g. uni-events.
	 *
	 * [--force]
	 * : Allow switching off required features.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp uni features list
	 *     wp uni features enable uni-events uni-meetings
	 *     wp uni features disable uni-jobs
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Flags.
	 */
	public function features( array $args, array $assoc ): void {
		$action = array_shift( $args );
		switch ( $action ) {
			case 'list':
				$rows = array_map(
					static fn( $f ) => array(
						'feature'  => $f['slug'],
						'group'    => $f['group'],
						'status'   => $f['active'] ? 'on' : 'off',
						'required' => $f['required'] ? 'yes' : '',
					),
					array_values( Features::all() )
				);
				WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'feature', 'group', 'status', 'required' ) );
				return;
			case 'enable':
				$this->report( Features::enable( $args ), 'Switched on.' );
				return;
			case 'disable':
				$this->report( Features::disable( $args, isset( $assoc['force'] ) ), 'Switched off.' );
				return;
			default:
				WP_CLI::error( 'Use: list, enable or disable.' );
		}
	}

	/**
	 * Tender profiles.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, show or apply.
	 *
	 * [<id>]
	 * : Profile id, e.g. municipal-standard.
	 *
	 * [--keep]
	 * : Keep features the profile does not list.
	 *
	 * [--dry-run]
	 * : Only print the plan.
	 *
	 * ## EXAMPLES
	 *
	 *     wp uni profile list
	 *     wp uni profile apply municipal-standard --dry-run
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Flags.
	 */
	public function profile( array $args, array $assoc ): void {
		$action   = $args[0] ?? 'list';
		$id       = $args[1] ?? '';
		$profiles = Profiles::all();
		if ( 'list' === $action ) {
			$rows = array_map(
				static fn( $p ) => array(
					'id'       => $p['id'],
					'name'     => $p['name'],
					'features' => count( $p['features'] ),
				),
				array_values( $profiles )
			);
			WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'name', 'features' ) );
			return;
		}
		if ( ! isset( $profiles[ $id ] ) ) {
			WP_CLI::error( "Unknown profile '$id'." );
		}
		$plan = Profiles::plan( $profiles[ $id ], Features::all(), ! isset( $assoc['keep'] ) );
		if ( 'show' === $action || isset( $assoc['dry-run'] ) ) {
			WP_CLI::log( 'Profile: ' . $profiles[ $id ]['name'] );
			WP_CLI::log( 'Features: ' . implode( ', ', $profiles[ $id ]['features'] ) );
			WP_CLI::log( 'Would switch on: ' . ( implode( ', ', $plan['enable'] ) ?: '-' ) );
			WP_CLI::log( 'Would switch off: ' . ( implode( ', ', $plan['disable'] ) ?: '-' ) );
			WP_CLI::log( 'Not installed: ' . ( implode( ', ', $plan['missing'] ) ?: '-' ) );
			return;
		}
		if ( 'apply' !== $action ) {
			WP_CLI::error( 'Use: list, show or apply.' );
		}
		$result = Profiles::apply( $id, ! isset( $assoc['keep'] ) );
		if ( $result['missing'] ) {
			WP_CLI::warning( 'Not installed: ' . implode( ', ', $result['missing'] ) );
		}
		$this->report( $result['errors'], sprintf( 'Profile %s applied: %d on, %d off.', $id, count( $result['enable'] ), count( $result['disable'] ) ) );
	}

	/**
	 * Fill the site with demo content from a JSON file (pages, news, events, forms…), or remove it.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Demo file (see uni-core/includes/Demo.php for the format).
	 *
	 * [--remove]
	 * : Delete what an earlier run created.
	 *
	 * [--skip-features]
	 * : Do not switch features on (used internally after they are switched on).
	 *
	 * ## EXAMPLES
	 *
	 *     wp uni demo demo/riverton.json
	 *     wp uni demo demo/riverton.json --remove
	 *
	 * @param array $args  Positional.
	 * @param array $assoc Flags.
	 */
	public function demo( array $args, array $assoc ): void {
		$file = (string) ( $args[0] ?? '' );
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( "Cannot read $file." );
		}
		if ( isset( $assoc['remove'] ) ) {
			WP_CLI::success( sprintf( 'Removed %d demo items.', DemoImport::remove() ) );
			return;
		}
		list( $data, $errors ) = Demo::parse( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		foreach ( $errors as $e ) {
			WP_CLI::warning( $e );
		}
		if ( $errors ) {
			WP_CLI::error( 'Fix the demo file first.' );
		}
		if ( $data['features'] && ! isset( $assoc['skip-features'] ) ) {
			$failed = Features::enable( $data['features'] );
			foreach ( $failed as $slug => $msg ) {
				WP_CLI::warning( "$slug: $msg" );
			}
			// Content types of features switched on just now exist only in a new request.
			WP_CLI::runcommand(
				'uni demo ' . escapeshellarg( $file ) . ' --skip-features',
				array(
					'launch'     => true,
					'exit_error' => true,
				)
			);
			return;
		}
		$result = DemoImport::run( $data );
		foreach ( $result['skipped'] as $msg ) {
			WP_CLI::warning( $msg );
		}
		$created = $result['created'];
		WP_CLI::success( sprintf( 'Demo content ready: %d items.', $created ) );
	}

	/**
	 * Copy pages from an old website through its sitemap: main text only, as drafts, with redirects from the old addresses.
	 *
	 * ## OPTIONS
	 *
	 * <url>
	 * : Old site address or its sitemap.xml.
	 *
	 * [--limit=<n>]
	 * : Most pages to copy. Default 50.
	 *
	 * [--type=<post_type>]
	 * : Content type for the copies. Default page.
	 *
	 * [--publish]
	 * : Publish instead of saving drafts.
	 *
	 * [--dry-run]
	 * : Only list what would be copied.
	 *
	 * ## EXAMPLES
	 *
	 *     wp uni import-site https://www.oldcity.edu --limit=200 --dry-run
	 *
	 * @subcommand import-site
	 * @param array $args  Positional.
	 * @param array $assoc Flags.
	 */
	public function import_site( array $args, array $assoc ): void {
		$url   = esc_url_raw( (string) ( $args[0] ?? '' ) );
		$limit = max( 1, (int) ( $assoc['limit'] ?? 50 ) );
		$type  = sanitize_key( $assoc['type'] ?? 'page' );
		if ( ! $url || ! post_type_exists( $type ) ) {
			WP_CLI::error( 'Give the old site address and an existing content type.' );
		}
		$queue = array( str_ends_with( wp_parse_url( $url, PHP_URL_PATH ) ?? '', '.xml' ) ? $url : trailingslashit( $url ) . 'sitemap.xml' );
		$pages = array();
		$seen  = 0;
		$found = 0;
		while ( $queue && $found < $limit && $seen < 25 ) {
			++$seen;
			$res   = wp_safe_remote_get( array_shift( $queue ), array( 'timeout' => 20 ) );
			$map   = Importer::sitemap( (string) wp_remote_retrieve_body( $res ) );
			$queue = array_merge( $queue, $map['sitemaps'] );
			$pages = array_merge( $pages, $map['pages'] );
			$found = count( $pages );
		}
		$pages = array_slice( array_values( array_unique( $pages ) ), 0, $limit );
		if ( ! $pages ) {
			WP_CLI::error( 'No pages found in the sitemap.' );
		}
		$done = 0;
		foreach ( $pages as $page ) {
			$res  = wp_safe_remote_get( $page, array( 'timeout' => 20 ) );
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( 200 !== $code ) {
				WP_CLI::warning( "$page: HTTP $code" );
				continue;
			}
			$p = Importer::extract( (string) wp_remote_retrieve_body( $res ), $page );
			if ( '' === $p['title'] || '' === trim( wp_strip_all_tags( $p['html'] ) ) ) {
				WP_CLI::warning( "$page: no main text found." );
				continue;
			}
			if ( isset( $assoc['dry-run'] ) ) {
				WP_CLI::log( $p['path'] . ' → ' . Importer::slug( $p['path'] ) . ' (' . $p['title'] . ')' );
				continue;
			}
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => $type,
						'post_status'  => isset( $assoc['publish'] ) ? 'publish' : 'draft',
						'post_title'   => $p['title'],
						'post_name'    => Importer::slug( $p['path'] ),
						'post_excerpt' => $p['description'],
						'post_content' => wp_kses_post( $p['html'] ),
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( $page . ': ' . $id->get_error_message() );
				continue;
			}
			update_post_meta( $id, '_uni_imported_from', esc_url_raw( $page ) );
			if ( class_exists( '\Grepic\Uni\Redirects\Redirects' ) && '/' !== $p['path'] ) {
				require_once ABSPATH . 'wp-admin/includes/post.php';
				list( $tpl, $name ) = get_sample_permalink( $id );
				$target             = str_replace( array( '%pagename%', '%postname%' ), $name, $tpl );
				\Grepic\Uni\Redirects\Redirects::add( $p['path'], wp_make_link_relative( $target ) ?: '/', 301 );
			}
			++$done;
		}
		WP_CLI::success( isset( $assoc['dry-run'] ) ? sprintf( '%d pages would be copied.', count( $pages ) ) : sprintf( 'Copied %d pages. Check the drafts, then publish.', $done ) );
	}

	private function report( array $errors, string $ok ): void {
		foreach ( $errors as $slug => $msg ) {
			WP_CLI::warning( "$slug: $msg" );
		}
		$errors ? WP_CLI::error( 'Finished with errors.' ) : WP_CLI::success( $ok );
	}
}
