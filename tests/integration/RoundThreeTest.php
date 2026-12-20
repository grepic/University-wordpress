<?php
/**
 * Integration tests for attachments, tracked requests, bookings, department calendars,
 * media consent, academics, quick links, the accessibility report and llms.txt.
 */

use Grepic\UniCore\Registry;

final class RoundThreeTest extends WP_UnitTestCase {

	private function form( string $spec, array $fields = array() ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'uni_form',
				'post_title' => 'Report a problem',
			)
		);
		update_post_meta( $id, 'uni_spec', $spec );
		foreach ( $fields as $k => $v ) {
			update_post_meta( $id, 'uni_' . $k, $v );
		}
		return $id;
	}

	public function test_new_types_exist(): void {
		foreach ( array( 'uni_album', 'uni_stat', 'uni_degree', 'uni_course', 'uni_center', 'uni_booking', 'uni_sponsor' ) as $type ) {
			$this->assertTrue( post_type_exists( $type ), $type );
		}
		foreach ( array( 'uni_collection', 'uni_school', 'uni_subject', 'uni_interest', 'uni_campus', 'uni_expertise', 'uni_audience', 'uni_term' ) as $tax ) {
			$this->assertTrue( taxonomy_exists( $tax ), $tax );
		}
		$person = Registry::instance()->fields( 'uni_person' );
		foreach ( array( 'job_title', 'expertise', 'publications', 'cv', 'office_hours' ) as $key ) {
			$this->assertArrayHasKey( $key, $person, $key );
		}
		$this->assertArrayHasKey( 'department', Registry::instance()->fields( 'uni_event' ) );
		$this->assertArrayHasKey( 'tour_url', Registry::instance()->fields( 'uni_facility' ) );
		$this->assertFalse( get_post_type_object( 'uni_booking' )->show_in_rest );
	}

	public function test_attachment_is_stored_privately_and_tracked(): void {
		reset_phpmailer_instance();
		add_filter( 'uni_forms_allow_local_files', '__return_true' );
		$tmp = wp_tempnam( 'photo.jpg' );
		file_put_contents( $tmp, 'jpeg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$id = $this->form(
			"select | Problem | required | Pothole, Streetlight\nemail | Email | required\nfile | Photo",
			array(
				'recipients' => 'clerk@city.edu',
				'track'      => '1',
			)
		);
		$bad = uni_forms_process( $id, array( 'problem' => 'Pothole', 'email' => 'ana@example.com' ), array( 'photo' => array( 'name' => 'x.exe', 'size' => 1, 'error' => 0, 'tmp_name' => $tmp ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertFalse( $bad['ok'] );
		$this->assertArrayHasKey( 'photo', $bad['errors'] );

		$r = uni_forms_process( $id, array( 'problem' => 'Pothole', 'email' => 'ana@example.com' ), array( 'photo' => array( 'name' => 'Hole on 5th.JPG', 'size' => 4, 'error' => 0, 'tmp_name' => $tmp ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertTrue( $r['ok'] );
		$this->assertMatchesRegularExpression( '/^\d+-[A-Z2-9]{4}$/', $r['ref'] );
		$this->assertStringContainsString( $r['ref'], $r['message'] );

		$entry = get_posts( array( 'post_type' => 'uni_form_entry', 'post_status' => 'private', 'numberposts' => 1, 'meta_key' => 'uni_form', 'meta_value' => (string) $id ) ); // phpcs:ignore
		$files = get_post_meta( $entry[0]->ID, '_uni_files', true );
		$this->assertSame( 'Hole-on-5th.JPG', $files['photo']['name'] );
		$this->assertFileExists( uni_forms_upload_dir() . '/' . $files['photo']['file'] );
		$this->assertFileExists( uni_forms_upload_dir() . '/.htaccess' );

		// Staff and the resident both got mail; the resident's has the reference.
		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertSame( 'clerk@city.edu', $mailer->get_recipient( 'to', 0 )->address );
		$this->assertSame( 'ana@example.com', $mailer->get_recipient( 'to', 1 )->address );
		$this->assertStringContainsString( $r['ref'], $mailer->get_sent( 1 )->subject );

		// Public status: no personal answers.
		$status = rest_do_request( new WP_REST_Request( 'GET', '/uni/v1/requests/' . $r['ref'] ) );
		$this->assertSame( 200, $status->get_status() );
		$this->assertSame( 'Received', $status->get_data()['label'] );
		$this->assertStringNotContainsString( 'ana@example.com', wp_json_encode( $status->get_data() ) );
		$this->assertSame( 404, rest_do_request( new WP_REST_Request( 'GET', '/uni/v1/requests/' . ( (int) $r['ref'] + 1 ) . '-AAAA' ) )->get_status() );

		// Staff move it on; the resident hears about it.
		reset_phpmailer_instance();
		update_post_meta( $entry[0]->ID, 'uni_status', 'in_progress' );
		$this->assertStringContainsString( 'In progress', tests_retrieve_phpmailer_instance()->get_sent()->subject );
		$this->assertStringContainsString( 'In progress', do_shortcode( '[uni_request_status]' ) . uni_forms_status( $r['ref'] )['label'] );
	}

	public function test_facility_booking_refuses_taken_times_and_confirms_on_publish(): void {
		$facility = self::factory()->post->create( array( 'post_type' => 'uni_facility', 'post_title' => 'Lakeside Pavilion' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$booked   = self::factory()->post->create( array( 'post_type' => 'uni_booking', 'post_title' => 'Smith reunion' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $booked, 'uni_facility', (string) $facility );
		$day = gmdate( 'Y-m-d', strtotime( '+10 days' ) );
		update_post_meta( $booked, 'uni_start', $day . 'T10:00' );
		update_post_meta( $booked, 'uni_end', $day . 'T14:00' );
		$form = $this->form( "text | Name | required\nemail | Email | required\ntext | Start | required\ntext | End", array( 'creates' => 'uni_booking' ) );

		$clash = uni_forms_process( $form, array( 'name' => 'Lee party', 'email' => 'lee@example.com', 'start' => $day . 'T13:00', 'end' => $day . 'T16:00' ), array(), $facility ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertFalse( $clash['ok'] );
		$this->assertArrayHasKey( 'start', $clash['errors'] );

		$ok = uni_forms_process( $form, array( 'name' => 'Lee party', 'email' => 'lee@example.com', 'start' => $day . 'T15:00', 'end' => $day . 'T18:00' ), array(), $facility ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertTrue( $ok['ok'] );
		$pending = get_posts( array( 'post_type' => 'uni_booking', 'post_status' => 'pending' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertCount( 1, $pending );
		$this->assertSame( (string) $facility, get_post_meta( $pending[0]->ID, 'uni_facility', true ) );

		reset_phpmailer_instance();
		wp_publish_post( $pending[0]->ID );
		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertSame( 'lee@example.com', tests_retrieve_phpmailer_instance()->get_recipient( 'to' )->address );
		$this->assertStringContainsString( 'Lakeside Pavilion', $mail->body );

		$busy = rest_do_request( new WP_REST_Request( 'GET', '/uni/v1/facilities/' . $facility . '/availability' ) );
		$this->assertCount( 2, $busy->get_data()['busy'] );
		$this->assertStringNotContainsString( 'Lee', wp_json_encode( $busy->get_data() ) );
	}

	public function test_department_calendar(): void {
		$parks = self::factory()->post->create( array( 'post_type' => 'uni_department', 'post_title' => 'Parks' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$a     = self::factory()->post->create( array( 'post_type' => 'uni_event', 'post_title' => 'Tree planting' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$b     = self::factory()->post->create( array( 'post_type' => 'uni_event', 'post_title' => 'Council' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		foreach ( array( $a, $b ) as $e ) {
			update_post_meta( $e, 'uni_start', '2031-01-01T10:00' );
		}
		update_post_meta( $a, 'uni_department', (string) $parks );
		$q = new WP_Query(
			array(
				'post_type'  => 'uni_event',
				'meta_query' => uni_events_in_department( $parks, array( array( 'key' => 'uni_start', 'value' => '2030-01-01', 'compare' => '>=' ) ) ), // phpcs:ignore
			)
		);
		$this->assertSame( array( 'Tree planting' ), wp_list_pluck( $q->posts, 'post_title' ) );
	}

	public function test_stories_need_consent(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'uni_album', 'post_status' => 'draft', 'post_title' => 'My SOIC years' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $id, 'uni_kind', 'oral_history' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'pending', get_post_status( $id ) );
		update_post_meta( $id, 'uni_consent', '1' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_quick_links_stats_and_sponsors(): void {
		$svc = self::factory()->post->create( array( 'post_type' => 'uni_service', 'post_title' => 'Pay a water bill' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $svc, 'uni_icon', 'pay' );
		$html = do_shortcode( '[uni_quick_links]' );
		$this->assertStringContainsString( 'Pay a water bill', $html );
		$this->assertStringContainsString( '<svg', $html );
		update_option( 'uni_quick_links', array( array( 'label' => 'Report a concern', 'url' => '/report', 'icon' => 'report' ) ) );
		$this->assertStringContainsString( 'Report a concern', do_shortcode( '[uni_quick_links]' ) );
		$this->assertStringNotContainsString( 'Pay a water bill', do_shortcode( '[uni_quick_links]' ) );

		$stat = self::factory()->post->create( array( 'post_type' => 'uni_stat', 'post_title' => 'residents' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $stat, 'uni_value', '28,000' );
		$this->assertStringContainsString( '28,000', do_shortcode( '[uni_stats]' ) );

		$gold   = self::factory()->post->create( array( 'post_type' => 'uni_sponsor', 'post_title' => 'Zeta Bank' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$bronze = self::factory()->post->create( array( 'post_type' => 'uni_sponsor', 'post_title' => 'Alpha Cafe' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $gold, 'uni_level', 'gold' );
		update_post_meta( $bronze, 'uni_level', 'bronze' );
		$html = do_shortcode( '[uni_sponsors]' );
		$this->assertLessThan( strpos( $html, 'Alpha Cafe' ), strpos( $html, 'Zeta Bank' ) );
	}

	public function test_accessibility_report_scans_everything(): void {
		self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '<img src="a.jpg">' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '<p>Fine</p>' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$sum = uni_a11y_scan_all();
		$this->assertGreaterThanOrEqual( 2, $sum['scanned'] );
		$this->assertGreaterThanOrEqual( 1, $sum['with_issues'] );
	}

	public function test_demo_file_fills_the_site(): void {
		list( $data, $errors ) = \Grepic\UniCore\Demo::parse( (string) file_get_contents( dirname( __DIR__, 2 ) . '/wp-content/plugins/uni-core/demo/northfield-university.json' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( array(), $errors );
		$r = \Grepic\UniCore\DemoImport::run( $data );
		$this->assertSame( array(), $r['skipped'] );
		$this->assertSame( 'Northfield University', get_option( 'blogname' ) );
		$this->assertSame( (string) $r['ids']['admissions'], get_post_meta( $r['ids']['apply'], 'uni_department', true ) );
		$this->assertSame( '1', get_post_meta( $r['ids']['request-information-form'], 'uni_crm', true ) );
		$this->assertSame( (string) $r['ids']['request-information-form'], get_post_meta( $r['ids']['request-information'], 'uni_form', true ) );
		$this->assertStringContainsString( 'Request info', do_shortcode( '[uni_quick_links]' ) );
		$links = rest_do_request( new WP_REST_Request( 'GET', '/uni/v1/quick-links' ) )->get_data();
		$this->assertSame( '/request-information/', $links['links'][1]['url'] );
		uni_forms_register_page_meta(); // The test framework drops registered meta between tests.
		$page = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/pages/' . $r['ids']['request-information'] ) )->get_data();
		$this->assertSame( (string) $r['ids']['request-information-form'], $page['meta']['uni_form'] );
		// Running it again updates instead of duplicating.
		$again = \Grepic\UniCore\DemoImport::run( $data );
		$this->assertSame( $r['ids'], $again['ids'] );
		$this->assertSame( count( $r['ids'] ), \Grepic\UniCore\DemoImport::remove() );
	}
}
