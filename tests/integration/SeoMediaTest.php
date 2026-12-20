<?php
/**
 * Automatic SEO, media text and speed settings.
 */

use Grepic\Uni\Media\AltText;
use Grepic\Uni\Seo\Meta;
use Grepic\Uni\Seo\ShareImage;

final class SeoMediaTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		// Security headers are sent on every request; tests print output first.
		remove_all_actions( 'send_headers' );
	}

	private function head( string $url ): string {
		$this->go_to( $url );
		ob_start();
		Meta::head();
		return (string) ob_get_clean();
	}

	public function test_file_names_become_words_but_camera_names_do_not(): void {
		$this->assertSame( 'City hall at sunset', AltText::from_filename( '/x/city-hall-at-sunset.jpg' ) );
		$this->assertSame( 'Riverside park playground', AltText::from_filename( 'Riverside_Park_Playground-1024x576.webp' ) );
		$this->assertSame( 'Mayor speaking', AltText::from_filename( 'mayor-speaking-final-v2.png' ) );
		foreach ( array( 'IMG_4821.jpg', 'DSC01234.JPG', 'PXL_20261220_101530.jpg', 'Screenshot 2026-12-20 at 10.15.30.png', 'image (3).png', '12345678.jpg' ) as $name ) {
			$this->assertSame( '', AltText::from_filename( $name ), $name );
		}
	}

	public function test_clip_cuts_at_a_word(): void {
		$text = str_repeat( 'word ', 60 );
		$clip = Meta::clip( $text, 155 );
		$this->assertLessThanOrEqual( 155, mb_strlen( $clip ) );
		$this->assertStringEndsWith( '…', $clip );
		$this->assertSame( 'Short text.', Meta::clip( '<p>Short   text.</p>' ) );
	}

	public function test_page_head_has_description_canonical_and_sharing_tags(): void {
		$id   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Trash pickup',
				'post_excerpt' => '',
				'post_content' => '<!-- wp:paragraph --><p>Carts go out by 6 AM on your pickup day.</p><!-- /wp:paragraph -->',
			)
		);
		$html = $this->head( get_permalink( $id ) );
		$this->assertStringContainsString( '<meta name="description" content="Carts go out by 6 AM on your pickup day.">', $html );
		$this->assertStringContainsString( '<link rel="canonical" href="' . get_permalink( $id ) . '">', $html );
		$this->assertStringContainsString( 'property="og:title" content="Trash pickup"', $html );
		$this->assertStringContainsString( 'name="twitter:card"', $html );
		if ( ShareImage::supported() ) {
			$this->assertMatchesRegularExpression( '#property="og:image" content="[^"]+/uni-share/[a-f0-9]{16}\.png"#', $html );
		}
	}

	public function test_editor_overrides_win(): void {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Long internal page title',
			)
		);
		update_post_meta( $id, '_uni_seo_title', 'Short title' );
		update_post_meta( $id, '_uni_seo_description', 'Hand-written description.' );
		update_post_meta( $id, '_uni_seo_noindex', '1' );
		$this->go_to( get_permalink( $id ) );
		$this->assertSame( 'Short title', Meta::title_parts( array( 'title' => 'Long internal page title' ) )['title'] );
		$this->assertSame( 'Hand-written description.', Meta::description() );
		$this->assertTrue( Meta::robots( array() )['noindex'] );
		$this->assertStringNotContainsString( 'rel="canonical"', $this->head( get_permalink( $id ) ) );
		$args = Meta::sitemap_args( array() );
		$this->assertSame( 'OR', $args['meta_query']['relation'] );
	}

	public function test_breadcrumbs_and_a_page_node_for_items_without_their_own(): void {
		$id    = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'About the city',
			)
		);
		$this->go_to( get_permalink( $id ) );
		$graph = Meta::jsonld( array() );
		$types = array_column( $graph, '@type' );
		$this->assertContains( 'WebPage', $types );
		$this->assertContains( 'BreadcrumbList', $types );
		$crumbs = $graph[ array_search( 'BreadcrumbList', $types, true ) ]['itemListElement'];
		$this->assertSame( 'About the city', end( $crumbs )['name'] );
	}

	public function test_share_image_is_a_1200_by_630_png(): void {
		if ( ! ShareImage::supported() ) {
			$this->markTestSkipped( 'GD with FreeType is not available.' );
		}
		$url  = ShareImage::url( 'Budget hearing on February 12', 'Meeting' );
		$file = str_replace( wp_get_upload_dir()['baseurl'], wp_get_upload_dir()['basedir'], $url );
		$size = getimagesize( $file );
		$this->assertSame( array( 1200, 630 ), array( $size[0], $size[1] ) );
		$this->assertSame( $url, ShareImage::url( 'Budget hearing on February 12', 'Meeting' ) );
	}

	public function test_upload_fills_alt_text_and_marks_it_for_review(): void {
		$parent = self::factory()->post->create( array( 'post_title' => 'Park renovation' ) );
		$tmp    = wp_tempnam( 'x.jpg' );
		$im     = imagecreatetruecolor( 400, 300 );
		imagejpeg( $im, $tmp );
		$id = self::factory()->attachment->create_upload_object( $this->copy_as( $tmp, 'new-playground-slide.jpg' ), $parent );
		$this->assertMatchesRegularExpression( '/^New playground slide( \d+)?$/', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'auto', get_post_meta( $id, AltText::FLAG, true ) );
		$this->assertMatchesRegularExpression( '/^New playground slide( \d+)?$/', get_the_title( $id ) );
		$id2 = self::factory()->attachment->create_upload_object( $this->copy_as( $tmp, 'IMG_4821.jpg' ), $parent );
		$this->assertSame( '', get_post_meta( $id2, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'missing', get_post_meta( $id2, AltText::FLAG, true ) );
		$this->assertCount( 1, AltText::to_review( 'missing' ) );
	}

	public function test_ai_alt_text_only_with_a_key_and_uses_the_answer(): void {
		$this->assertSame( '', AltText::ai_alt( 0, '' ) );
		update_option(
			'uni_media',
			array(
				'provider' => 'anthropic',
				'key'      => 'test-key',
				'model'    => '',
			)
		);
		$sent = null;
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$sent ) {
				$sent = array( $url, json_decode( $args['body'], true ) );
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( array( 'content' => array( array( 'text' => 'Children on a red slide in a park' ) ) ) ),
					'headers'  => array(),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
		$tmp = wp_tempnam( 'x.jpg' );
		imagejpeg( imagecreatetruecolor( 400, 300 ), $tmp );
		$id = self::factory()->attachment->create_upload_object( $this->copy_as( $tmp, 'photo.jpg' ) );
		$this->assertSame( 'https://api.anthropic.com/v1/messages', $sent[0] );
		$this->assertSame( 'claude-haiku-5-5', $sent[1]['model'] );
		$this->assertSame( 'Children on a red slide in a park', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'auto', get_post_meta( $id, AltText::FLAG, true ) );
		delete_option( 'uni_media' );
	}

	public function test_speed_settings(): void {
		$yes = static fn( string $m ) => true;
		$web = static fn( string $m ) => 'image/webp' === $m;
		$this->assertSame( array( 'image/jpeg' => 'image/webp', 'image/png' => 'image/webp' ), uni_performance_formats( 'webp', $yes ) );
		$this->assertSame( array( 'image/jpeg' => 'image/avif', 'image/png' => 'image/avif' ), uni_performance_formats( 'avif', $yes ) );
		$this->assertSame( 'image/webp', uni_performance_formats( 'avif', $web )['image/jpeg'] );
		$this->assertSame( array(), uni_performance_formats( 'original', $yes ) );
		$this->assertSame( 'public, max-age=300, s-maxage=300, stale-while-revalidate=1200', uni_performance_cache_header( 300, false ) );
		$this->assertSame( 'private, no-cache', uni_performance_cache_header( 300, true ) );
		$tag = uni_performance_settings()['defer'] ? apply_filters( 'script_loader_tag', '<script src="/a.js" id="uni-x-js"></script>', 'uni-x', '/a.js' ) : '';
		$this->assertStringContainsString( '<script defer src=', $tag );
	}

	private function copy_as( string $tmp, string $name ): string {
		$dir  = get_temp_dir() . uniqid( 'seo', true );
		wp_mkdir_p( $dir );
		$file = $dir . '/' . $name;
		copy( $tmp, $file );
		return $file;
	}
}
