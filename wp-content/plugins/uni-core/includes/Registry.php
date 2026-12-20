<?php
/**
 * Declarative content model: feature plugins describe content types,
 * taxonomies and fields; the registry turns them into WordPress objects
 * with consistent, accessible, REST-enabled defaults.
 *
 * @package Grepic\UniCore
 */

namespace Grepic\UniCore;

final class Registry {

	private static ?Registry $instance = null;

	/** @var array<string,array> */
	private array $types = array();

	/** @var array<string,array> */
	private array $taxonomies = array();

	/** @var array<string,array> Fields other features add to a type, kept until the type is declared. */
	private array $extensions = array();

	public static function instance(): Registry {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Test helper. */
	public static function reset(): void {
		self::$instance = null;
	}

	/**
	 * Declare a content type.
	 *
	 * Keys: label, singular, slug, icon, supports, hierarchical, fields,
	 * taxonomies, archive (bool), display_fields (bool), menu_position,
	 * public (bool), schema (callable returning JSON-LD array for a post).
	 */
	public function content_type( string $name, array $args ): self {
		$args['fields']         = $this->normalize_fields( array_merge( $args['fields'] ?? array(), $this->extensions[ $name ] ?? array() ) );
		$args['taxonomies']     = $args['taxonomies'] ?? array();
		$args['display_fields'] = $args['display_fields'] ?? true;
		$this->types[ $name ]   = $args;
		return $this;
	}

	/**
	 * Add fields to a content type that another feature declares (e.g. faculty fields on Directory).
	 * Works before or after the type is declared; does nothing if the type never is.
	 */
	public function extend( string $type, array $fields ): self {
		$this->extensions[ $type ] = array_merge( $this->extensions[ $type ] ?? array(), $fields );
		if ( isset( $this->types[ $type ] ) ) {
			$this->types[ $type ]['fields'] = array_merge( $this->types[ $type ]['fields'], $this->normalize_fields( $fields ) );
		}
		return $this;
	}

	/**
	 * Declare a taxonomy. Keys: label, singular, slug, hierarchical, terms (default term names).
	 *
	 * @param string   $name        Taxonomy key.
	 * @param string[] $object_types Content types it attaches to.
	 */
	public function taxonomy( string $name, array $object_types, array $args ): self {
		if ( isset( $this->taxonomies[ $name ] ) ) {
			$this->taxonomies[ $name ]['object_types'] = array_values( array_unique( array_merge( $this->taxonomies[ $name ]['object_types'], $object_types ) ) );
			return $this;
		}
		$args['object_types']      = $object_types;
		$this->taxonomies[ $name ] = $args;
		return $this;
	}

	/** Attach an existing taxonomy to another content type (e.g. Department to News). */
	public function attach( string $taxonomy, string $type ): self {
		if ( isset( $this->taxonomies[ $taxonomy ] ) ) {
			$this->taxonomies[ $taxonomy ]['object_types'][] = $type;
		} else {
			$this->taxonomies[ $taxonomy ] = array(
				'object_types' => array( $type ),
				'pending'      => true,
			);
		}
		return $this;
	}

	public function types(): array {
		return $this->types;
	}

	public function type( string $name ): ?array {
		return $this->types[ $name ] ?? null;
	}

	public function taxonomies(): array {
		return array_filter( $this->taxonomies, static fn( $t ) => empty( $t['pending'] ) );
	}

	public function fields( string $type ): array {
		return $this->types[ $type ]['fields'] ?? array();
	}

	/** @internal */
	public function normalize_fields( array $fields ): array {
		$out = array();
		foreach ( $fields as $key => $field ) {
			$field             = is_string( $field ) ? array( 'label' => $field ) : $field;
			$field['type']     = in_array( $field['type'] ?? 'text', Sanitizer::TYPES, true ) ? ( $field['type'] ?? 'text' ) : 'text';
			$field['key']      = $key;
			$field['meta']     = 'uni_' . $key;
			$field['label']    = $field['label'] ?? ucfirst( str_replace( '_', ' ', $key ) );
			$field['required'] = ! empty( $field['required'] );
			$out[ $key ]       = $field;
		}
		return $out;
	}

	/** Registers everything declared so far. Runs on init. */
	public function register(): void {
		foreach ( $this->types as $name => $t ) {
			$this->register_type( $name, $t );
		}
		foreach ( $this->taxonomies() as $name => $tax ) {
			$this->register_taxonomy( $name, $tax );
		}
	}

	private function register_type( string $name, array $t ): void {
		$label    = $t['label'] ?? $name;
		$singular = $t['singular'] ?? $label;
		register_post_type(
			$name,
			array(
				'labels'        => array(
					'name'          => $label,
					'singular_name' => $singular,
					/* translators: %s: content type singular name. */
					'add_new_item'  => sprintf( __( 'Add %s', 'uni-core' ), $singular ),
					/* translators: %s: content type singular name. */
					'edit_item'     => sprintf( __( 'Edit %s', 'uni-core' ), $singular ),
					'all_items'     => $label,
				),
				'public'        => $t['public'] ?? true,
				// Internal types (forms, requests, notices…) are not public pages but staff still edit them.
				'show_ui'       => $t['show_ui'] ?? true,
				'show_in_menu'  => $t['show_in_menu'] ?? true,
				'show_in_rest'  => true,
				'has_archive'   => $t['archive'] ?? ( $t['slug'] ?? true ),
				'hierarchical'  => $t['hierarchical'] ?? false,
				'menu_icon'     => $t['icon'] ?? 'dashicons-admin-post',
				'menu_position' => $t['menu_position'] ?? 25,
				'rewrite'       => array(
					'slug'       => $t['slug'] ?? $name,
					'with_front' => false,
				),
				'supports'      => $t['supports'] ?? array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'author' ),
				'template'      => $t['template'] ?? array(),
			)
		);

		foreach ( $t['fields'] as $field ) {
			register_post_meta(
				$name,
				$field['meta'],
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'description'       => $field['label'],
					'sanitize_callback' => static fn( $v ) => Sanitizer::clean( $v, $field ),
					'auth_callback'     => static fn() => current_user_can( 'edit_posts' ),
				)
			);
		}
	}

	private function register_taxonomy( string $name, array $tax ): void {
		$label = $tax['label'] ?? $name;
		register_taxonomy(
			$name,
			array_values( array_unique( $tax['object_types'] ) ),
			array(
				'labels'            => array(
					'name'          => $label,
					'singular_name' => $tax['singular'] ?? $label,
				),
				'public'            => $tax['public'] ?? true,
				'show_ui'           => $tax['show_ui'] ?? true,
				'hierarchical'      => $tax['hierarchical'] ?? true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array(
					'slug'       => $tax['slug'] ?? $name,
					'with_front' => false,
				),
			)
		);
	}

	/** Inserts the default terms of each taxonomy once. */
	public function seed_default_terms(): void {
		$seeded = get_option( 'uni_core_seeded_terms', array() );
		$dirty  = false;
		foreach ( $this->taxonomies() as $name => $tax ) {
			if ( empty( $tax['terms'] ) || in_array( $name, $seeded, true ) || ! taxonomy_exists( $name ) ) {
				continue;
			}
			foreach ( $tax['terms'] as $term ) {
				if ( ! term_exists( $term, $name ) ) {
					wp_insert_term( $term, $name );
				}
			}
			$seeded[] = $name;
			$dirty    = true;
		}
		if ( $dirty ) {
			update_option( 'uni_core_seeded_terms', $seeded, false );
		}
	}

	/** Flush rewrite rules when the set of content types changes (feature switched on/off). */
	public function maybe_flush_rewrites(): void {
		$signature = md5( wp_json_encode( array( array_keys( $this->types ), array_keys( $this->taxonomies() ) ) ) );
		if ( get_option( 'uni_core_model_signature' ) !== $signature ) {
			flush_rewrite_rules( false );
			update_option( 'uni_core_model_signature', $signature, false );
		}
	}

	/** Read a field value for a post. */
	public static function get( int $post_id, string $key ): string {
		return (string) get_post_meta( $post_id, 'uni_' . $key, true );
	}
}
