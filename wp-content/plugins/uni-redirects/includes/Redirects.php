<?php
/**
 * Redirect storage and matching.
 *
 * @package Grepic\Uni\Redirects
 */

namespace Grepic\Uni\Redirects;

final class Redirects {

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'uni_redirects';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(255) NOT NULL,
			target text NOT NULL,
			code smallint(3) NOT NULL DEFAULT 301,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY source (source)
		) $charset;"
		);
	}

	/**
	 * Old municipal sites are often IIS/ASP.NET with case-insensitive URLs,
	 * so paths are compared lowercased, without trailing slash or fragment.
	 * The query string is kept only when it identifies a page (?id=, ?page=, ?nid=).
	 * Pure function (unit tested).
	 */
	public static function normalize( string $uri ): string {
		$parts = parse_url( $uri );
		$path  = rawurldecode( $parts['path'] ?? '/' );
		$path  = '/' . trim( strtolower( $path ), '/' );
		$path  = preg_replace( '#/+#', '/', $path );
		$path  = preg_replace( '#/(index|default)\.(html?|aspx?|php)$#', '', $path );
		$path  = '' === $path ? '/' : $path;
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $q );
			$keep = array_intersect_key( array_change_key_case( $q ), array_flip( array( 'id', 'page', 'pageid', 'nid', 'p' ) ) );
			if ( $keep ) {
				ksort( $keep );
				$path .= '?' . http_build_query( $keep );
			}
		}
		return $path;
	}

	/**
	 * Parses "source,target,code" lines; header row and bad rows are skipped.
	 * Pure function (unit tested).
	 *
	 * @return array<int,array{source:string,target:string,code:int}>
	 */
	public static function parse_csv( string $csv ): array {
		$rows = array();
		foreach ( preg_split( '/\R/', trim( $csv ) ) as $line ) {
			$cols = str_getcsv( $line, ',', '"', '\\' );
			if ( count( $cols ) < 2 ) {
				continue;
			}
			$source = trim( $cols[0] );
			$target = trim( $cols[1] );
			if ( 'source' === strtolower( $source ) || '' === $source || '' === $target ) {
				continue;
			}
			if ( ! preg_match( '#^(/|https?://)#i', $target ) ) {
				continue;
			}
			$code   = isset( $cols[2] ) && in_array( (int) $cols[2], array( 301, 302, 307, 308, 410 ), true ) ? (int) $cols[2] : 301;
			$rows[] = array(
				'source' => self::normalize( $source ),
				'target' => $target,
				'code'   => $code,
			);
		}
		return $rows;
	}

	public static function add( string $source, string $target, int $code = 301 ): bool {
		global $wpdb;
		$source = self::normalize( $source );
		if ( '/' === $source || '' === trim( $target ) ) {
			return false;
		}
		return false !== $wpdb->replace(
			self::table(),
			array(
				'source' => $source,
				'target' => $target,
				'code'   => $code,
				'hits'   => 0,
			),
			array( '%s', '%s', '%d', '%d' )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function lookup( string $source ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, target, code FROM ' . self::table() . ' WHERE source = %s', $source ), ARRAY_A ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return null;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET hits = hits + 1 WHERE id = %d', $row['id'] ) ); // phpcs:ignore WordPress.DB
		return $row;
	}

	public static function all(): array {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT source, target, code, hits FROM ' . self::table() . ' ORDER BY source', ARRAY_A ); // phpcs:ignore WordPress.DB
	}
}
