<?php
/**
 * Site profiles: JSON files that list which features a kind of site or a
 * tender needs. "all": true switches every installed feature on.
 *
 * {
 *   "id": "municipal-standard",
 *   "name": "Municipal website – standard",
 *   "source": "Where the feature list came from",
 *   "features": ["uni-news", "uni-events", ...],
 *   "notes": "..."
 * }
 *
 * Profiles live in uni-core/profiles/*.json; more folders can be added with
 * the `uni_core_profile_dirs` filter.
 *
 * @package Grepic\UniCore
 */

namespace Grepic\UniCore;

final class Profiles {

	/** @return array<string,array> */
	public static function all(): array {
		$dirs = apply_filters( 'uni_core_profile_dirs', array( DIR . '/profiles' ) );
		$out  = array();
		foreach ( $dirs as $dir ) {
			foreach ( glob( trailingslashit( $dir ) . '*.json' ) ?: array() as $file ) {
				$profile = self::parse( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
				if ( $profile ) {
					$out[ $profile['id'] ] = $profile;
				}
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Parses and validates a profile. Pure function (unit tested).
	 *
	 * @return array|null Normalized profile or null when invalid.
	 */
	public static function parse( string $json ): ?array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || empty( $data['id'] ) || ! preg_match( '/^[a-z0-9-]+$/', (string) $data['id'] ) ) {
			return null;
		}
		$features = array();
		foreach ( (array) ( $data['features'] ?? array() ) as $slug ) {
			if ( is_string( $slug ) && preg_match( '/^uni-[a-z0-9-]+$/', $slug ) && 'uni-core' !== $slug ) {
				$features[] = $slug;
			}
		}
		return array(
			'id'       => (string) $data['id'],
			'name'     => (string) ( $data['name'] ?? $data['id'] ),
			'source'   => (string) ( $data['source'] ?? '' ),
			'notes'    => (string) ( $data['notes'] ?? '' ),
			'features' => array_values( array_unique( $features ) ),
			'all'      => ! empty( $data['all'] ),
		);
	}

	/**
	 * What applying a profile would change. Pure function (unit tested).
	 *
	 * @param array $profile  Parsed profile.
	 * @param array $features Output of Features::all().
	 * @param bool  $exclusive Switch off features the profile doesn't list.
	 * @return array{enable:string[],disable:string[],missing:string[]}
	 */
	public static function plan( array $profile, array $features, bool $exclusive = true ): array {
		$plan = array(
			'enable'  => array(),
			'disable' => array(),
			'missing' => array(),
		);
		if ( ! empty( $profile['all'] ) ) {
			$profile['features'] = array_keys( $features );
		}
		foreach ( $profile['features'] as $slug ) {
			if ( ! isset( $features[ $slug ] ) ) {
				$plan['missing'][] = $slug;
			} elseif ( ! $features[ $slug ]['active'] ) {
				$plan['enable'][] = $slug;
			}
		}
		foreach ( $features as $slug => $f ) {
			if ( ! $f['required'] && ! $f['active'] ) {
				continue;
			}
			if ( $f['required'] && ! $f['active'] && ! in_array( $slug, $plan['enable'], true ) ) {
				$plan['enable'][] = $slug;
				continue;
			}
			if ( $exclusive && $f['active'] && ! $f['required'] && ! in_array( $slug, $profile['features'], true ) ) {
				$plan['disable'][] = $slug;
			}
		}
		return $plan;
	}

	/** Applies a profile; returns the plan plus errors. */
	public static function apply( string $id, bool $exclusive = true ): array {
		$profiles = self::all();
		if ( ! isset( $profiles[ $id ] ) ) {
			return array( 'errors' => array( $id => 'unknown profile' ) );
		}
		$plan           = self::plan( $profiles[ $id ], Features::all(), $exclusive );
		$errors         = Features::enable( $plan['enable'] ) + Features::disable( $plan['disable'] );
		$plan['errors'] = $errors;
		update_option( 'uni_core_profile', $id, false );
		return $plan;
	}
}
