<?php
/**
 * University features: program finder, experts, audiences, academic calendar, disclosures, CRM and server SSO.
 *
 * @package Grepic\Uni
 */

use Grepic\UniCore\Registry;

class UniversityTest extends WP_UnitTestCase {

	private function degree( string $title, array $meta, array $terms = array() ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'uni_degree',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, 'uni_' . $k, $v );
		}
		foreach ( $terms as $tax => $names ) {
			wp_set_object_terms( $id, $names, $tax );
		}
		return $id;
	}

	public function test_program_finder_filters(): void {
		$bio = $this->degree( 'Biology', array( 'level' => 'bachelor', 'format' => 'on_campus' ), array( 'uni_interest' => array( 'Science & technology' ) ) );
		$mba = $this->degree( 'Business Administration', array( 'level' => 'master', 'format' => 'online' ), array( 'uni_interest' => array( 'Business' ), 'uni_campus' => array( 'Online' ) ) );
		$this->assertSame( array( $mba ), wp_list_pluck( uni_academics_find_programs( array( 'format' => 'online' ) ), 'ID' ) );
		$this->assertSame( array( $bio ), wp_list_pluck( uni_academics_find_programs( array( 'interest' => 'science-technology' ) ), 'ID' ) );
		$this->assertSame( array( $mba ), wp_list_pluck( uni_academics_find_programs( array( 'campus' => 'online', 'level' => 'master' ) ), 'ID' ) );
		$this->assertCount( 2, uni_academics_find_programs( array() ) );
		$_GET['pf_level'] = 'bachelor';
		$html             = do_shortcode( '[uni_program_finder]' );
		unset( $_GET['pf_level'] );
		$this->assertStringContainsString( '1 program', $html );
		$this->assertStringContainsString( 'Biology', $html );
		$this->assertStringContainsString( '<label for="pf-format">', $html );
	}

	public function test_experts_list_only_media_experts(): void {
		$yes = self::factory()->post->create( array( 'post_type' => 'uni_person', 'post_status' => 'publish', 'post_title' => 'Dr. Yes' ) );
		$no  = self::factory()->post->create( array( 'post_type' => 'uni_person', 'post_status' => 'publish', 'post_title' => 'Dr. No' ) );
		update_post_meta( $yes, 'uni_media_expert', '1' );
		wp_set_object_terms( $yes, array( 'Climate' ), 'uni_expertise' );
		$html = do_shortcode( '[uni_experts]' );
		$this->assertStringContainsString( 'Dr. Yes', $html );
		$this->assertStringNotContainsString( 'Dr. No', $html );
		$this->assertStringContainsString( 'Climate', $html );
		$this->assertGreaterThan( 0, $no );
	}

	public function test_audiences_menu_in_order(): void {
		foreach ( array( 'Alumni', 'Future students' ) as $name ) {
			wp_insert_term( $name, 'uni_audience' );
		}
		$html = do_shortcode( '[uni_audience_nav]' );
		$this->assertLessThan( strpos( $html, 'Alumni' ), strpos( $html, 'Future students' ) );
		$this->assertTrue( is_object_in_taxonomy( 'uni_service', 'uni_audience' ) );
		$this->assertTrue( is_object_in_taxonomy( 'uni_degree', 'uni_audience' ) );
	}

	public function test_academic_calendar_and_ics(): void {
		$past = self::factory()->post->create( array( 'post_type' => 'uni_term_date', 'post_status' => 'publish', 'post_title' => 'Old date' ) );
		update_post_meta( $past, 'uni_date', '2020-01-10' );
		$break = self::factory()->post->create( array( 'post_type' => 'uni_term_date', 'post_status' => 'publish', 'post_title' => 'Spring break' ) );
		update_post_meta( $break, 'uni_date', '2099-03-10' );
		update_post_meta( $break, 'uni_end', '2099-03-14' );
		update_post_meta( $break, 'uni_category', 'holiday' );
		wp_set_object_terms( $break, array( 'Spring' ), 'uni_term' );
		$html = do_shortcode( '[uni_academic_calendar]' );
		$this->assertStringContainsString( 'Spring break', $html );
		$this->assertStringNotContainsString( 'Old date', $html );
		$this->assertStringContainsString( 'Holiday or break', $html );
		$this->assertStringContainsString( '<h2>Spring</h2>', $html );
		$ics = uni_calendar_ics( array( get_post( $break ) ) );
		$this->assertStringContainsString( "DTSTART;VALUE=DATE:20990310\r\n", $ics );
		$this->assertStringContainsString( "DTEND;VALUE=DATE:20990315\r\n", $ics );
	}

	public function test_disclosures_hub_and_review_reminder(): void {
		$clery = self::factory()->post->create( array( 'post_type' => 'uni_disclosure', 'post_status' => 'publish', 'post_title' => 'Annual Security Report' ) );
		update_post_meta( $clery, 'uni_kind', 'clery' );
		update_post_meta( $clery, 'uni_updated', '2026-10-01' );
		update_post_meta( $clery, 'uni_review_by', '2027-10-01' );
		$late = self::factory()->post->create( array( 'post_type' => 'uni_disclosure', 'post_status' => 'publish', 'post_title' => 'Old net price' ) );
		update_post_meta( $late, 'uni_kind', 'cost_attendance' );
		update_post_meta( $late, 'uni_review_by', '2026-01-01' );
		$html = do_shortcode( '[uni_disclosures]' );
		$this->assertStringContainsString( 'Annual Security and Fire Safety Report (Clery Act)', $html );
		$this->assertStringContainsString( 'Updated Oct 1, 2026', $html );
		$this->assertSame( array( $late ), wp_list_pluck( uni_disclosures_overdue( '2027-01-01' ), 'ID' ) );
	}

	public function test_crm_send_maps_fields_and_logs_failures(): void {
		$form = self::factory()->post->create( array( 'post_type' => 'uni_form', 'post_status' => 'publish', 'post_title' => 'Request information' ) );
		update_option(
			'uni_crm',
			array(
				'endpoint' => 'https://crm.example.edu/in',
				'format'   => 'json',
				'header'   => 'Authorization: Basic abc',
				'mapping'  => "first_name = First\nutm_source = Source",
			)
		);
		$sent = null;
		$stub = static function ( $pre, $args, $url ) use ( &$sent ) {
			$sent = array( $url, $args );
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => '',
				'headers'  => array(),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $stub, 10, 3 );
		$this->assertTrue( uni_crm_send( $form, array( 'first_name' => 'Ana' ), array( 'utm_source' => 'google' ), 'juris-doctor' ) );
		remove_filter( 'pre_http_request', $stub, 10 );
		$this->assertSame( 'https://crm.example.edu/in', $sent[0] );
		$this->assertSame( 'Basic abc', $sent[1]['headers']['Authorization'] );
		$body = json_decode( $sent[1]['body'], true );
		$this->assertSame( 'Ana', $body['First'] );
		$this->assertSame( 'google', $body['Source'] );
		$this->assertSame( 'juris-doctor', $body['program'] );
		$fail = static fn() => new WP_Error( 'down', 'Timed out' );
		add_filter( 'pre_http_request', $fail );
		$this->assertFalse( uni_crm_send( $form, array( 'first_name' => 'Ana' ) ) );
		remove_filter( 'pre_http_request', $fail );
		$this->assertSame( 'Timed out', get_option( 'uni_crm_log' )[0]['err'] );
		update_option( 'uni_crm', array( 'endpoint' => 'http://insecure.example.edu' ) );
		$this->assertFalse( uni_crm_send( $form, array() ) );
	}

	public function test_server_sso_reads_only_server_attributes(): void {
		$_SERVER['mail']             = 'ana@northfield.example.edu';
		$_SERVER['HTTP_X_EMAIL']     = 'evil@example.com';
		$_SERVER['REDIRECT_isMemberOf'] = 'faculty;web-editors';
		$this->assertSame( 'ana@northfield.example.edu', uni_sso_server_attr( 'mail' ) );
		$this->assertSame( '', uni_sso_server_attr( 'HTTP_X_EMAIL' ) );
		$this->assertSame( 'faculty;web-editors', uni_sso_server_attr( 'isMemberOf' ) );
		unset( $_SERVER['mail'], $_SERVER['HTTP_X_EMAIL'], $_SERVER['REDIRECT_isMemberOf'] );
		update_option(
			'uni_sso',
			array(
				'domains'      => 'northfield.example.edu',
				'mapping'      => 'web-editors = editor',
				'default_role' => 'subscriber',
				'server_email' => 'mail',
			)
		);
		$user = uni_sso_sign_in_email( 'ben@northfield.example.edu', 'Ben', array( 'web-editors' ) );
		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertContains( 'editor', $user->roles );
		$this->assertNull( uni_sso_sign_in_email( 'eve@elsewhere.example.com', 'Eve', array() ) );
	}
}
