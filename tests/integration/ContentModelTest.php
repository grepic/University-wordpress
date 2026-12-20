<?php
/**
 * Integration tests: run inside WordPress (CI provides MySQL).
 */

use Grepic\UniCore\Registry;
use Grepic\UniCore\Features;
use Grepic\UniCore\Profiles;
use Grepic\UniCore\FieldDisplay;
use Grepic\Uni\Redirects\Redirects;

final class ContentModelTest extends WP_UnitTestCase {

	public function test_every_feature_registers_its_content_types(): void {
		foreach ( array( 'uni_news', 'uni_event', 'uni_department', 'uni_service', 'uni_person', 'uni_document', 'uni_meeting', 'uni_alert', 'uni_bid', 'uni_faq', 'uni_job', 'uni_location', 'uni_form', 'uni_form_entry', 'uni_degree', 'uni_course', 'uni_term_date', 'uni_disclosure' ) as $type ) {
			$this->assertTrue( post_type_exists( $type ), $type );
		}
		$this->assertTrue( get_post_type_object( 'uni_event' )->show_in_rest );
		$this->assertFalse( get_post_type_object( 'uni_alert' )->public );
		$this->assertFalse( get_post_type_object( 'uni_form_entry' )->show_in_rest );
	}

	public function test_default_terms_are_seeded(): void {
		Registry::instance()->seed_default_terms();
		$this->assertNotEmpty( term_exists( 'Press releases', 'uni_news_category' ) );
		$this->assertNotEmpty( term_exists( 'City Council', 'uni_public_body' ) );
	}

	public function test_meta_is_sanitized_on_save(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'uni_event' ) );
		update_post_meta( $id, 'uni_start', '2027-05-01 18:30' );
		update_post_meta( $id, 'uni_online_url', 'javascript:alert(1)' );
		$this->assertSame( '2027-05-01T18:30', get_post_meta( $id, 'uni_start', true ) );
		$this->assertSame( '', get_post_meta( $id, 'uni_online_url', true ) );
	}

	public function test_fields_are_displayed_as_description_list(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'uni_department' ) );
		update_post_meta( $id, 'uni_phone', '662-232-2400' );
		$html = FieldDisplay::render( get_post( $id ) );
		$this->assertStringContainsString( '<dl class="uni-fields">', $html );
		$this->assertStringContainsString( 'href="tel:6622322400"', $html );
	}

	public function test_alerts_hide_expired_and_announce_emergencies(): void {
		$live = self::factory()->post->create( array( 'post_type' => 'uni_alert', 'post_title' => 'Boil water notice' ) );
		update_post_meta( $live, 'uni_severity', 'emergency' );
		$old = self::factory()->post->create( array( 'post_type' => 'uni_alert', 'post_title' => 'Old closure' ) );
		update_post_meta( $old, 'uni_expires', '2020-01-01T00:00' );
		$html = uni_alerts_render();
		$this->assertStringContainsString( 'Boil water notice', $html );
		$this->assertStringContainsString( 'role="alert"', $html );
		$this->assertStringNotContainsString( 'Old closure', $html );
	}

	public function test_expired_bids_are_closed(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'uni_bid' ) );
		update_post_meta( $id, 'uni_status', 'open' );
		update_post_meta( $id, 'uni_due', '2020-01-01T10:00' );
		$this->assertSame( 1, uni_bids_close_expired() );
		$this->assertSame( 'closed', get_post_meta( $id, 'uni_status', true ) );
	}

	public function test_redirects(): void {
		$this->assertTrue( Redirects::add( '/Departments/Parks.aspx', '/departments/parks/' ) );
		$row = Redirects::lookup( Redirects::normalize( '/departments/PARKS.aspx' ) );
		$this->assertSame( '/departments/parks/', $row['target'] );
	}

	public function test_accessibility_issues_are_stored_on_save(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '<p><img src="x.jpg"> <a href="/a">click here</a></p>' ) );
		$codes = array_column( (array) get_post_meta( $id, '_uni_a11y_issues', true ), 'code' );
		$this->assertContains( 'img-alt-missing', $codes );
		$this->assertContains( 'link-generic', $codes );
	}

	public function test_search_api_uses_synonyms(): void {
		update_option( 'uni_search_synonyms', 'trash pickup = solid waste collection' );
		self::factory()->post->create( array( 'post_type' => 'uni_service', 'post_title' => 'Solid waste collection' ) );
		$req = new WP_REST_Request( 'GET', '/uni/v1/search' );
		$req->set_param( 'q', 'trash pickup' );
		$data = rest_do_request( $req )->get_data();
		$this->assertSame( 'Solid waste collection', $data['results'][0]['title'] );
	}

	public function test_profiles_plan_against_installed_features(): void {
		$features = Features::all();
		$this->assertArrayHasKey( 'uni-events', $features );
		$this->assertTrue( $features['uni-accessibility']['required'] );
		$plan = Profiles::plan( Profiles::all()['online-programs'], $features );
		$this->assertSame( array(), $plan['missing'] );
		$this->assertContains( 'uni-meetings', $plan['disable'] );
		$this->assertNotContains( 'uni-security', $plan['disable'] );
	}

	public function test_anonymous_users_cannot_list_users(): void {
		wp_set_current_user( 0 );
		$this->assertArrayNotHasKey( '/wp/v2/users', apply_filters( 'rest_endpoints', array( '/wp/v2/users' => array() ) ) );
	}

	public function test_members_only_content_is_hidden(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'uni_document', 'post_title' => 'Board packet' ) );
		update_post_meta( $id, 'uni_members_only', '1' );
		wp_set_current_user( 0 );
		$q = new WP_Query( array( 'post_type' => 'uni_document', 's' => 'Board packet' ) );
		$this->assertSame( 0, $q->found_posts );
	}

	public function test_testimonial_type_exists(): void {
		$this->assertTrue( post_type_exists( 'uni_testimonial' ) );
	}

	public function test_testimonials_need_consent(): void {
		$with    = self::factory()->post->create( array( 'post_type' => 'uni_testimonial', 'post_status' => 'publish', 'post_content' => 'Great service' ) );
		$without = self::factory()->post->create( array( 'post_type' => 'uni_testimonial', 'post_status' => 'publish', 'post_content' => 'Not cleared' ) );
		update_post_meta( $with, 'uni_consent', '1' );
		update_post_meta( $with, 'uni_person', 'Ana' );
		$ids = wp_list_pluck( uni_testimonials_get( 10 ), 'ID' );
		$this->assertContains( $with, $ids );
		$this->assertNotContains( $without, $ids );
	}

	public function test_newsletter_double_opt_in(): void {
		global $wpdb;
		reset_phpmailer_instance();
		$this->assertSame( 'lists', uni_newsletter_subscribe( 'ana@example.com', array( 'nope' ) ) );
		$this->assertSame( '', uni_newsletter_subscribe( 'Ana@Example.com', array( 'news' ) ) );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', uni_newsletter_table(), 'ana@example.com' ) );
		$this->assertSame( 'pending', $row->status );
		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertStringContainsString( 'uni_nl=confirm', $mail->body );
	}

	public function test_multilingual_registers_types_for_polylang(): void {
		$types = apply_filters( 'pll_get_post_types', array(), false );
		$this->assertArrayHasKey( 'uni_event', $types );
		$this->assertArrayNotHasKey( 'uni_form_entry', $types );
		$this->assertSame( '', uni_multilingual_switcher() );
	}

	public function test_full_profile_switches_everything_on(): void {
		$plan = Profiles::plan( Profiles::all()['full'], Features::all() );
		$this->assertSame( array(), $plan['disable'] );
	}

	public function test_new_city_types_exist(): void {
		foreach ( array( 'uni_facility', 'uni_program', 'uni_board', 'uni_campaign', 'uni_milestone', 'uni_slide' ) as $type ) {
			$this->assertTrue( post_type_exists( $type ), $type );
		}
		$this->assertTrue( taxonomy_exists( 'uni_facility_type' ) );
	}

	private function form( string $spec, array $meta = array() ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'uni_form', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $id, 'uni_spec', $spec );
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, 'uni_' . $k, $v );
		}
		return $id;
	}

	public function test_service_requests_go_to_the_right_department(): void {
		reset_phpmailer_instance();
		$id = $this->form( "select | Request type | required | Pothole, Streetlight\ntextarea | Details", array( 'recipients' => 'clerk@city.edu', 'routing' => 'Streetlight = lights@city.edu' ) );
		$r  = uni_forms_process( $id, array( 'request_type' => 'Streetlight', 'details' => 'Out on 5th' ) );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 'lights@city.edu', tests_retrieve_phpmailer_instance()->get_recipient( 'to' )->address );
	}

	public function test_limited_registration_closes_when_full(): void {
		$id = $this->form( 'text | Name | required', array( 'limit' => '1', 'full' => 'Class is full.' ) );
		$this->assertTrue( uni_forms_process( $id, array( 'name' => 'Ana' ) )['ok'] );
		$this->assertTrue( uni_forms_is_full( $id ) );
		$second = uni_forms_process( $id, array( 'name' => 'Ben' ) );
		$this->assertFalse( $second['ok'] );
		$this->assertSame( 'Class is full.', $second['errors']['form'] );
	}

	public function test_public_event_suggestion_becomes_pending_event(): void {
		$id = $this->form( "text | Title | required\ntext | Start\ntext | Location", array( 'creates' => 'uni_event' ) );
		$this->assertTrue( uni_forms_process( $id, array( 'title' => 'Block party', 'start' => '2027-06-01T17:00', 'location' => 'Elm St' ) )['ok'] );
		$events = get_posts( array( 'post_type' => 'uni_event', 'post_status' => 'pending', 'title' => 'Block party' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertCount( 1, $events );
		$this->assertSame( 'Elm St', get_post_meta( $events[0]->ID, 'uni_location', true ) );
	}

	public function test_forms_rest_api(): void {
		$id  = $this->form( 'email | Email | required' );
		$get = rest_do_request( new WP_REST_Request( 'GET', '/uni/v1/forms/' . $id ) );
		$this->assertSame( 'email', $get->get_data()['fields'][0]['type'] );
		$post = new WP_REST_Request( 'POST', '/uni/v1/forms/' . $id );
		$post->set_header( 'Content-Type', 'application/json' );
		$post->set_body( wp_json_encode( array( 'values' => array( 'email' => 'bad' ) ) ) );
		$this->assertSame( 422, rest_do_request( $post )->get_status() );
	}

	public function test_expired_content_goes_back_to_draft(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $id, 'uni_expires_on', '2020-01-01' );
		$this->assertGreaterThanOrEqual( 1, uni_workflow_expire( '2026-12-20' ) );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_redirect_api_and_search_log(): void {
		Redirects::add( '/Departments/Parks.aspx', '/departments/parks/', 301 );
		$req = new WP_REST_Request( 'GET', '/uni/v1/redirect' );
		$req->set_param( 'path', '/departments/parks.aspx' );
		$this->assertSame( '/departments/parks/', rest_do_request( $req )->get_data()['target'] );
		uni_search_log( 'Trash Pickup', 0 );
		$this->assertSame( 1, get_option( 'uni_search_log' )['trash pickup']['zero'] );
	}

	public function test_publish_notifies_mailing_tool(): void {
		update_option( 'uni_newsletter', array( 'send' => '1' ) );
		$id = self::factory()->post->create( array( 'post_type' => 'uni_news', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( '1', get_post_meta( $id, '_uni_notified', true ) );
		$this->assertNotFalse( wp_next_scheduled( 'uni_newsletter_send', array( $id, 'news' ) ) );
	}
}
