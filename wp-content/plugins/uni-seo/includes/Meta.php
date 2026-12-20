<?php
/**
 * Automatic page metadata: title, description, canonical link, robots,
 * Open Graph, X (Twitter) card, a share image and a fallback schema.org node
 * with breadcrumbs. Everything comes from the content; editors can override
 * the title, description, share image and indexing per item (SeoBox).
 * Steps aside when Yoast, Rank Math or The SEO Framework is active.
 *
 * @package Grepic\Uni
 */

namespace Grepic\Uni\Seo;

use Grepic\UniCore\Registry;

final class Meta {

	/** Post types whose items read as dated articles. */
	private const ARTICLES = array( 'post', 'uni_news', 'uni_story', 'uni_press', 'uni_notice', 'uni_alert' );

	public static function full_seo_plugin(): bool {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || class_exists( 'The_SEO_Framework\Load' );
	}

	public static function boot(): void {
		add_action(
			'init',
			static function () {
				foreach ( array( 'title', 'description', 'image', 'noindex' ) as $key ) {
					register_meta(
						'post',
						'_uni_seo_' . $key,
						array(
							'single'            => true,
							'type'              => 'image' === $key ? 'integer' : ( 'noindex' === $key ? 'boolean' : 'string' ),
							'show_in_rest'      => true,
							'sanitize_callback' => 'image' === $key ? 'absint' : ( 'noindex' === $key ? 'rest_sanitize_boolean' : 'sanitize_text_field' ),
							'auth_callback'     => static fn() => current_user_can( 'edit_posts' ),
						)
					);
				}
			}
		);
		if ( self::full_seo_plugin() ) {
			return;
		}
		add_filter( 'document_title_parts', array( self::class, 'title_parts' ) );
		remove_action( 'wp_head', 'rel_canonical' );
		add_action( 'wp_head', array( self::class, 'head' ), 5 );
		add_filter( 'wp_robots', array( self::class, 'robots' ) );
		add_filter( 'uni_jsonld', array( self::class, 'jsonld' ), 20 );
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'sitemap_args' ) );
		add_filter( 'wp_sitemaps_post_types', array( self::class, 'sitemap_types' ) );
		add_filter( 'wp_sitemaps_add_provider', static fn( $provider, $name ) => 'users' === $name ? false : $provider, 10, 2 );
	}

	/** Label of the item's content type ("News", "Event"), or '' for pages and posts. */
	public static function type_label( \WP_Post $post ): string {
		if ( in_array( $post->post_type, array( 'page', 'post', 'attachment' ), true ) ) {
			return '';
		}
		$obj = get_post_type_object( $post->post_type );
		return $obj ? (string) ( $obj->labels->singular_name ?? '' ) : '';
	}

	/** Title in the browser tab and search results: "Item – Type – Site". */
	public static function title_parts( array $parts ): array {
		if ( is_singular() && ! is_front_page() ) {
			$post     = get_post();
			$override = trim( (string) get_post_meta( $post->ID, '_uni_seo_title', true ) );
			if ( '' !== $override ) {
				$parts['title'] = $override;
				return $parts;
			}
			$label = (string) apply_filters( 'uni_seo_title_type', 'rest_venue' === $post->post_type ? '' : self::type_label( $post ), $post );
			if ( '' !== $label && false === stripos( (string) ( $parts['title'] ?? '' ), $label ) ) {
				$parts['title'] = ( $parts['title'] ?? get_the_title( $post ) ) . ' – ' . $label;
			}
		}
		return $parts;
	}

	/** Plain text cut at a word boundary, at most $max characters. */
	public static function clip( string $text, int $max = 155 ): string {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max - 1 );
		$space = mb_strrpos( $cut, ' ' );
		return rtrim( false !== $space && $space > $max * 0.6 ? mb_substr( $cut, 0, $space ) : $cut, ' ,.;:–-' ) . '…';
	}

	/** Description: editor's text, excerpt, summary field, then the start of the content. */
	public static function description_for( \WP_Post $post ): string {
		$text = trim( (string) get_post_meta( $post->ID, '_uni_seo_description', true ) );
		if ( '' === $text ) {
			$text = (string) $post->post_excerpt;
		}
		if ( '' === $text ) {
			$text = Registry::get( $post->ID, 'summary' );
		}
		$text = (string) apply_filters( 'uni_seo_description', $text, $post );
		if ( '' === trim( $text ) ) {
			$content = preg_replace( '/<!--.*?-->/s', '', (string) $post->post_content );
			$text    = strip_shortcodes( (string) $content );
		}
		return self::clip( $text );
	}

	public static function description(): string {
		if ( is_singular() && ! is_front_page() ) {
			return self::description_for( get_post() );
		}
		if ( is_post_type_archive() ) {
			$obj  = get_queried_object();
			$desc = $obj instanceof \WP_Post_Type ? (string) $obj->description : '';
			/* translators: 1: content type, e.g. News, 2: site name. */
			return self::clip( '' !== $desc ? $desc : sprintf( __( '%1$s from %2$s.', 'uni-seo' ), post_type_archive_title( '', false ), get_bloginfo( 'name' ) ) );
		}
		if ( is_tax() || is_category() || is_tag() ) {
			$desc = term_description();
			/* translators: 1: term name, 2: site name. */
			return self::clip( '' !== trim( wp_strip_all_tags( $desc ) ) ? $desc : sprintf( __( '%1$s at %2$s.', 'uni-seo' ), single_term_title( '', false ), get_bloginfo( 'name' ) ) );
		}
		return self::clip( (string) get_bloginfo( 'description' ) );
	}

	public static function canonical(): string {
		if ( is_front_page() ) {
			return home_url( '/' );
		}
		if ( is_singular() ) {
			return (string) wp_get_canonical_url();
		}
		$paged = max( 1, (int) get_query_var( 'paged' ) );
		$url   = '';
		if ( is_post_type_archive() ) {
			$url = (string) get_post_type_archive_link( (string) get_query_var( 'post_type' ) ?: get_queried_object()->name );
		} elseif ( is_tax() || is_category() || is_tag() ) {
			$link = get_term_link( get_queried_object() );
			$url  = is_wp_error( $link ) ? '' : $link;
		} elseif ( is_home() ) {
			$url = (string) get_permalink( (int) get_option( 'page_for_posts' ) );
		}
		if ( $url && $paged > 1 ) {
			$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged, 'paged' );
		}
		return $url;
	}

	/** First image in the content, as an attachment id. */
	public static function content_image( \WP_Post $post ): int {
		if ( preg_match( '/wp-image-(\d+)/', (string) $post->post_content, $m ) ) {
			return (int) $m[1];
		}
		if ( preg_match( '/"id":(\d+)[^}]*"sizeSlug"/', (string) $post->post_content, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	/**
	 * Image for sharing: editor's pick, featured image, first image in the
	 * content, then a generated card with the title.
	 *
	 * @return array{url:string,width:int,height:int,alt:string,generated:bool}|null
	 */
	public static function image(): ?array {
		$post = is_singular() ? get_post() : null;
		$id   = 0;
		if ( $post ) {
			$id = (int) get_post_meta( $post->ID, '_uni_seo_image', true ) ?: (int) get_post_thumbnail_id( $post ) ?: self::content_image( $post );
		}
		if ( $id && wp_attachment_is_image( $id ) ) {
			$src = wp_get_attachment_image_src( $id, 'large' );
			if ( $src ) {
				return array(
					'url'       => $src[0],
					'width'     => (int) $src[1],
					'height'    => (int) $src[2],
					'alt'       => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
					'generated' => false,
				);
			}
		}
		$title = $post ? get_the_title( $post ) : ( is_front_page() ? (string) get_bloginfo( 'description' ) : wp_get_document_title() );
		$label = $post ? self::type_label( $post ) : '';
		$url   = ShareImage::url( wp_strip_all_tags( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) ), $label );
		return $url ? array(
			'url'       => $url,
			'width'     => ShareImage::W,
			'height'    => ShareImage::H,
			'alt'       => wp_strip_all_tags( $title ),
			'generated' => true,
		) : null;
	}

	public static function noindex(): bool {
		return is_singular() && (bool) get_post_meta( get_the_ID(), '_uni_seo_noindex', true );
	}

	public static function robots( array $robots ): array {
		if ( is_search() || is_404() || self::noindex() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['max-image-preview'] );
		} else {
			$robots['max-image-preview'] = 'large';
		}
		return $robots;
	}

	public static function head(): void {
		$desc  = self::description();
		$title = wp_get_document_title();
		$url   = self::canonical();
		$img   = self::image();
		$post  = is_singular() ? get_post() : null;
		$tags  = array();
		if ( '' !== $desc ) {
			$tags[] = array( 'name', 'description', $desc );
		}
		$tags[] = array( 'property', 'og:type', $post && in_array( $post->post_type, self::ARTICLES, true ) ? 'article' : ( 'rest_venue' === ( $post->post_type ?? '' ) ? 'restaurant.restaurant' : 'website' ) );
		$tags[] = array( 'property', 'og:title', $post && ! is_front_page() ? wp_strip_all_tags( get_the_title( $post ) ) : $title );
		$tags[] = array( 'property', 'og:site_name', (string) get_bloginfo( 'name' ) );
		$tags[] = array( 'property', 'og:locale', str_replace( '-', '_', get_locale() ) );
		if ( $url ) {
			$tags[] = array( 'property', 'og:url', $url );
		}
		if ( '' !== $desc ) {
			$tags[] = array( 'property', 'og:description', $desc );
		}
		if ( $img ) {
			$tags[] = array( 'property', 'og:image', $img['url'] );
			$tags[] = array( 'property', 'og:image:width', (string) $img['width'] );
			$tags[] = array( 'property', 'og:image:height', (string) $img['height'] );
			if ( '' !== $img['alt'] ) {
				$tags[] = array( 'property', 'og:image:alt', $img['alt'] );
			}
		}
		if ( $post && in_array( $post->post_type, self::ARTICLES, true ) ) {
			$tags[] = array( 'property', 'article:published_time', get_post_time( DATE_ATOM, true, $post ) );
			$tags[] = array( 'property', 'article:modified_time', get_post_modified_time( DATE_ATOM, true, $post ) );
		}
		$tags[] = array( 'name', 'twitter:card', $img ? 'summary_large_image' : 'summary' );
		$tags[] = array( 'name', 'twitter:title', $post && ! is_front_page() ? wp_strip_all_tags( get_the_title( $post ) ) : $title );
		if ( '' !== $desc ) {
			$tags[] = array( 'name', 'twitter:description', $desc );
		}
		if ( $img ) {
			$tags[] = array( 'name', 'twitter:image', $img['url'] );
		}
		$handle = (string) apply_filters( 'uni_seo_x_handle', '' );
		if ( '' !== $handle ) {
			$tags[] = array( 'name', 'twitter:site', '@' . ltrim( $handle, '@' ) );
		}
		$tags = apply_filters( 'uni_seo_meta_tags', $tags );
		if ( $url && ! self::noindex() ) {
			echo '<link rel="canonical" href="' . esc_url( $url ) . "\">\n";
		}
		foreach ( $tags as list( $attr, $key, $value ) ) {
			printf( "<meta %s=\"%s\" content=\"%s\">\n", esc_attr( $attr ), esc_attr( $key ), esc_attr( $value ) );
		}
	}

	/** Adds a WebPage or Article node when the item has none, and breadcrumbs. */
	public static function jsonld( array $graph ): array {
		if ( ! is_singular() || is_front_page() ) {
			return $graph;
		}
		$post  = get_post();
		$url   = get_permalink( $post );
		$types = array_column( $graph, '@type' );
		$own   = array_diff( $types, array( 'Organization', 'GovernmentOrganization', 'CollegeOrUniversity', 'BreadcrumbList', 'WebSite' ) );
		if ( ! $own ) {
			$img     = self::image();
			$article = in_array( $post->post_type, self::ARTICLES, true );
			$graph[] = array_filter(
				array(
					'@type'                            => $article ? 'Article' : 'WebPage',
					( $article ? 'headline' : 'name' ) => wp_strip_all_tags( get_the_title( $post ) ),
					'url'                              => $url,
					'description'                      => self::description_for( $post ),
					'image'                            => $img ? $img['url'] : null,
					'datePublished'                    => get_post_time( DATE_ATOM, true, $post ),
					'dateModified'                     => get_post_modified_time( DATE_ATOM, true, $post ),
					'inLanguage'                       => str_replace( '_', '-', get_locale() ),
				)
			);
		}
		$items   = array(
			array( (string) get_bloginfo( 'name' ), home_url( '/' ) ),
		);
		$archive = 'page' === $post->post_type ? '' : get_post_type_archive_link( $post->post_type );
		if ( $archive ) {
			$obj     = get_post_type_object( $post->post_type );
			$items[] = array( (string) $obj->labels->name, $archive );
		}
		foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor ) {
			$items[] = array( wp_strip_all_tags( get_the_title( $ancestor ) ), get_permalink( $ancestor ) );
		}
		$items[] = array( wp_strip_all_tags( get_the_title( $post ) ), $url );
		$list    = array();
		foreach ( $items as $i => list( $name, $link ) ) {
			$list[] = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $name,
				'item'     => $link,
			);
		}
		$graph[] = array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $list,
		);
		return $graph;
	}

	/** Items set to "hide from search engines" stay out of the sitemap. */
	public static function sitemap_args( array $args ): array {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- sitemap pages are cached and paged.
			'relation' => 'OR',
			array(
				'key'     => '_uni_seo_noindex',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_uni_seo_noindex',
				'value'   => '1',
				'compare' => '!=',
			),
		);
		return $args;
	}

	/** Only public content types with their own pages go in the sitemap. */
	public static function sitemap_types( array $types ): array {
		foreach ( $types as $name => $obj ) {
			if ( ! $obj->public || ( ! $obj->publicly_queryable && 'page' !== $name ) ) {
				unset( $types[ $name ] );
			}
		}
		return $types;
	}
}
