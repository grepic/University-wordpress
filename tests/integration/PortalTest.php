<?php
/**
 * Members-only items: who can read them, and that their files are closed as well.
 */

use Grepic\Uni\Portal\Files;

final class PortalTest extends WP_UnitTestCase {

	private function file( string $name, int $parent = 0 ): int {
		$up = wp_upload_bits( $name, null, 'board packet' );
		$id = wp_insert_attachment(
			array(
				'post_title'     => $name,
				'post_mime_type' => 'text/plain',
				'post_status'    => 'inherit',
			),
			$up['file'],
			$parent
		);
		Files::finish_uploads();
		return $id;
	}

	private function path( int $file ): string {
		return wp_get_upload_dir()['basedir'] . '/' . get_post_meta( $file, '_wp_attached_file', true );
	}

	private function status( string $route, array $params = array() ): int {
		$req = new WP_REST_Request( 'GET', $route );
		$req->set_query_params( $params );
		return rest_do_request( $req )->get_status();
	}

	public function test_only_members_read_the_item(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$open = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $page, 'uni_members_only', '1' );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->status( '/wp/v2/pages/' . $page ) );
		$this->assertSame( 200, $this->status( '/wp/v2/pages/' . $open ) );
		$this->assertSame( 401, $this->status( '/wp/v2/comments', array( 'post' => array( $page ) ) ) );
		$this->assertSame( 0, apply_filters( 'oembed_request_post_id', $page, '' ) );
		$this->assertSame( $open, apply_filters( 'oembed_request_post_id', $open, '' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->status( '/wp/v2/pages/' . $page ) );

		$member = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$member->add_cap( 'read_uni_portal' );
		wp_set_current_user( $member->ID );
		$this->assertSame( 200, $this->status( '/wp/v2/pages/' . $page ) );
	}

	public function test_lists_with_their_own_conditions_leave_it_out(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$open = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $page, 'uni_members_only', '1' );
		wp_set_current_user( 0 );
		$args  = apply_filters( 'wp_sitemaps_posts_query_args', array( 'post_type' => 'page', 'fields' => 'ids', 'posts_per_page' => 50 ), 'page' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$found = ( new WP_Query( $args ) )->posts;
		$this->assertContains( $open, $found );
		$this->assertNotContains( $page, $found );
	}

	public function test_files_close_with_the_item_and_open_again(): void {
		$doc    = self::factory()->post->create( array( 'post_type' => 'uni_document' ) );
		$own    = $this->file( 'own.txt', $doc );
		$chosen = $this->file( 'chosen.txt' );
		update_post_meta( $doc, 'uni_file', (string) $chosen );
		update_post_meta( $doc, 'uni_members_only', '1' );

		foreach ( array( $own, $chosen ) as $file ) {
			$this->assertFileDoesNotExist( $this->path( $file ) );
			$this->assertFileExists( get_attached_file( $file ) );
			$this->assertStringStartsWith( Files::dir(), get_attached_file( $file ) );
			$url = (string) wp_parse_url( wp_get_attachment_url( $file ), PHP_URL_PATH );
			$this->assertSame( realpath( get_attached_file( $file ) ), Files::closed_path( $url ) );
			wp_set_current_user( 0 );
			$this->assertFalse( Files::can_open( Files::closed_path( $url ) ) );
			$this->assertSame( 401, $this->status( '/wp/v2/media/' . $file ) );
		}
		$this->assertSame( '', Files::closed_path( '/wp-content/uploads/../../wp-config.php' ) );
		$this->assertFileExists( Files::dir() . '/.htaccess' );

		// Same name again: not the address of the closed file.
		$again = wp_upload_bits( 'own.txt', null, 'public' );
		$this->assertNotSame( basename( $this->path( $own ) ), basename( $again['file'] ) );

		delete_post_meta( $doc, 'uni_members_only' );
		$this->assertFileExists( $this->path( $own ) );
		$this->assertFileExists( $this->path( $chosen ) );
		$this->assertSame( 200, $this->status( '/wp/v2/media/' . $own ) );
	}

	public function test_new_file_in_a_members_only_item_and_a_shared_file(): void {
		$shared = $this->file( 'shared.txt' );
		$link   = '<a href="' . wp_get_attachment_url( $shared ) . '">File</a>';
		self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => $link ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => $link ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $page, 'uni_members_only', '1' );
		$this->assertFileExists( $this->path( $shared ), 'A file that a public page uses stays public.' );

		$late = $this->file( 'late.txt', $page );
		$this->assertFileDoesNotExist( $this->path( $late ) );
	}
}
