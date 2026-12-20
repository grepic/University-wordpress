<?php
use Grepic\Uni\Accessibility\Checker;
use Grepic\Uni\Events\Ical;
use Grepic\Uni\Search\Synonyms;
use Grepic\Uni\Redirects\Redirects;
use Grepic\Uni\Forms\Spec;
use Grepic\Uni\Sso\Oidc;
use Grepic\Uni\Newsletter\Newsletter;
use Grepic\Uni\Social\Share;
use PHPUnit\Framework\TestCase;

final class FeaturesTest extends TestCase {

	private function codes( string $html ): array {
		return array_column( Checker::check( $html ), 'code' );
	}

	public function test_checker_finds_common_failures(): void {
		$this->assertContains( 'img-alt-missing', $this->codes( '<p><img src="/a/b.jpg"></p>' ) );
		$this->assertNotContains( 'img-alt-missing', $this->codes( '<img src="x.jpg" alt="">' ) );
		$this->assertContains( 'link-empty', $this->codes( '<a href="/x"></a>' ) );
		$this->assertNotContains( 'link-empty', $this->codes( '<a href="/x"><img src="i.png" alt="Home"></a>' ) );
		$this->assertContains( 'link-generic', $this->codes( '<a href="/x">Click here</a>' ) );
		$this->assertContains( 'link-new-window', $this->codes( '<a href="/x" target="_blank">Budget</a>' ) );
		$this->assertNotContains( 'link-new-window', $this->codes( '<a href="/x" target="_blank">Budget (opens in a new tab)</a>' ) );
		$this->assertContains( 'link-document-format', $this->codes( '<a href="/budget.pdf">Budget 2027</a>' ) );
		$this->assertNotContains( 'link-document-format', $this->codes( '<a href="/budget.pdf">Budget 2027 (PDF)</a>' ) );
		$this->assertContains( 'heading-skip', $this->codes( '<h2>A</h2><h4>B</h4>' ) );
		$this->assertContains( 'heading-h1', $this->codes( '<h1>Title again</h1>' ) );
		$this->assertContains( 'table-no-headers', $this->codes( '<table><tr><td>1</td></tr></table>' ) );
		$this->assertContains( 'iframe-title', $this->codes( '<iframe src="https://youtube.com/embed/x"></iframe>' ) );
		$this->assertSame( array(), Checker::check( '<h2>Parks</h2><p>Open <a href="/parks">all parks</a>.</p><h3>Hours</h3>' ) );
	}

	public function test_ical(): void {
		$ics = Ical::build(
			array(
				array( 'uid' => '1@city', 'title' => 'Council, budget; hearing', 'start' => '2027-01-06T13:00', 'end' => '2027-01-06T15:00', 'location' => 'City Hall', 'url' => 'https://city.edu/e', 'description' => str_repeat( 'Long text ', 20 ), 'modified' => 0 ),
				array( 'uid' => '2@city', 'title' => 'Bad', 'start' => 'nope' ),
			),
			'City',
			'America/Chicago'
		);
		$this->assertStringContainsString( "DTSTART;TZID=America/Chicago:20270106T130000\r\n", $ics );
		$this->assertStringContainsString( 'SUMMARY:Council\, budget\; hearing', $ics );
		$this->assertSame( 1, substr_count( $ics, 'BEGIN:VEVENT' ) );
		foreach ( explode( "\r\n", $ics ) as $line ) {
			$this->assertLessThanOrEqual( 75, strlen( $line ) );
		}
	}

	public function test_synonyms_and_best_bets(): void {
		$map = Synonyms::parse( "trash pickup, garbage = solid waste collection\nbad line\n= nothing" );
		$this->assertSame( 'solid waste collection', Synonyms::rewrite( 'Trash  Pickup', $map ) );
		$this->assertSame( 'solid waste collection schedule', Synonyms::rewrite( 'garbage schedule', $map ) );
		$this->assertSame( 'garbageman', Synonyms::rewrite( 'garbageman', $map ) );
		$this->assertSame( array( 'pay water bill' => array( 42, 108 ) ), Synonyms::parse_best_bets( "Pay Water Bill = 42, 108\nnope = abc" ) );
	}

	public function test_redirect_normalization_and_csv(): void {
		$this->assertSame( '/departments/parks', Redirects::normalize( '/Departments/Parks/' ) );
		$this->assertSame( '/departments', Redirects::normalize( '/Departments/Default.aspx' ) );
		$this->assertSame( '/page.aspx?id=12', Redirects::normalize( '/Page.aspx?ID=12&utm_source=x' ) );
		$this->assertSame( '/', Redirects::normalize( '/index.php' ) );
		$rows = Redirects::parse_csv( "source,target,code\n/Old.aspx,/new/,302\n/x,javascript:alert(1)\n/y,https://other.edu/y\n" );
		$this->assertCount( 2, $rows );
		$this->assertSame( array( 'source' => '/old.aspx', 'target' => '/new/', 'code' => 302 ), $rows[0] );
		$this->assertSame( 301, $rows[1]['code'] );
	}

	public function test_form_spec(): void {
		$fields = Spec::parse( "text | Full name | required\nemail | Email | required\nselect | Request type | required | Pothole, Streetlight\nselect | Broken\nbogus | X\ntextarea | Full name" );
		$this->assertCount( 4, $fields );
		$this->assertSame( 'full_name_2', $fields[3]['name'] );
		list( $values, $errors ) = Spec::validate( $fields, array( 'full_name' => '<b>Ann</b>', 'email' => 'bad', 'request_type' => 'Other' ) );
		$this->assertSame( 'Ann', $values['full_name'] );
		$this->assertArrayHasKey( 'email', $errors );
		$this->assertArrayHasKey( 'request_type', $errors );
		list( , $ok ) = Spec::validate( $fields, array( 'full_name' => 'Ann', 'email' => 'ann@example.org', 'request_type' => 'Pothole' ) );
		$this->assertSame( array(), $ok );
	}

	public function test_oidc_claims(): void {
		$now  = 1800000000;
		$good = array( 'iss' => 'https://idp.test/', 'aud' => 'client', 'exp' => $now + 300, 'iat' => $now, 'nonce' => 'n1', 'sub' => 'u1' );
		$this->assertSame( array(), Oidc::check_claims( $good, 'https://idp.test', 'client', 'n1', $now ) );
		$this->assertSame( array( 'issuer' ), Oidc::check_claims( array( 'iss' => 'https://evil.test' ) + $good, 'https://idp.test', 'client', 'n1', $now ) );
		$this->assertContains( 'audience', Oidc::check_claims( array( 'aud' => 'other' ) + $good, 'https://idp.test', 'client', 'n1', $now ) );
		$this->assertContains( 'azp', Oidc::check_claims( array( 'aud' => array( 'client', 'x' ) ) + $good, 'https://idp.test', 'client', 'n1', $now ) );
		$this->assertContains( 'expired', Oidc::check_claims( array( 'exp' => $now - 3600 ) + $good, 'https://idp.test', 'client', 'n1', $now ) );
		$this->assertContains( 'nonce', Oidc::check_claims( $good, 'https://idp.test', 'client', 'other', $now ) );
		$this->assertContains( 'nonce', Oidc::check_claims( $good, 'https://idp.test', 'client', '', $now ) );
	}

	public function test_oidc_helpers(): void {
		[ $v, $c ] = Oidc::pkce();
		$this->assertSame( Oidc::b64( hash( 'sha256', $v, true ) ), $c );
		$jwt = 'x.' . Oidc::b64( '{"sub":"a","email":"Ana@City.edu","email_verified":true}' ) . '.y';
		$this->assertSame( 'ana@city.edu', Oidc::email( Oidc::payload( $jwt ) ) );
		$this->assertSame( '', Oidc::email( array( 'email' => 'a@b.edu', 'email_verified' => false ) ) );
		$this->assertNull( Oidc::payload( 'not-a-jwt' ) );
		$this->assertTrue( Oidc::domain_allowed( 'a@city.edu', "city.edu\n@county.edu" ) );
		$this->assertFalse( Oidc::domain_allowed( 'a@evilcity.edu', 'city.edu' ) );
		$this->assertFalse( Oidc::domain_allowed( 'a@city.edu', '' ) );
		$this->assertSame( array( 'editor', 'uni_approver' ), Oidc::roles( array( 'web-editors', 'leads' ), "web-editors = editor\nleads = uni_approver\nnope", 'subscriber' ) );
		$this->assertSame( array( 'subscriber' ), Oidc::roles( array(), 'x = editor', 'subscriber' ) );
		$url = Oidc::authorize_url( 'https://idp.test/auth', 'c', 'https://site/cb', 's', 'n', 'ch' );
		$this->assertStringContainsString( 'code_challenge_method=S256', $url );
		$this->assertStringContainsString( 'redirect_uri=https%3A%2F%2Fsite%2Fcb', $url );
	}

	public function test_newsletter(): void {
		$lists = Newsletter::lists( "news | News\nEvents\n bad key! | Bad" );
		$this->assertSame( array( 'news' => 'News', 'events' => 'Events', 'badkey' => 'Bad' ), $lists );
		$this->assertSame( array( 'news' ), Newsletter::pick( array( 'news', 'hack' ), $lists ) );
		$t = Newsletter::token( 'confirm', 'A@b.edu', 'secret' );
		$this->assertTrue( Newsletter::verify( 'confirm', 'a@b.edu', $t, 'secret' ) );
		$this->assertFalse( Newsletter::verify( 'unsubscribe', 'a@b.edu', $t, 'secret' ) );
		$this->assertFalse( Newsletter::verify( 'confirm', 'a@b.edu', '', 'secret' ) );
	}

	public function test_form_routing_and_drafts(): void {
		$routing = "Pothole = streets@city.edu, roads@city.edu\nStreetlight = lights@city.edu\nbad line\nGraffiti = not-an-email";
		$this->assertSame( array( 'streets@city.edu', 'roads@city.edu' ), Spec::route( $routing, array( 'type' => 'Pothole' ), 'clerk@city.edu' ) );
		$this->assertSame( array( 'lights@city.edu' ), Spec::route( $routing, array( 'type' => 'streetlight' ), 'clerk@city.edu' ) );
		$this->assertSame( array( 'clerk@city.edu' ), Spec::route( $routing, array( 'type' => 'Graffiti' ), 'clerk@city.edu' ) );
		$this->assertSame( array(), Spec::route( '', array(), '' ) );
		$fields = Spec::parse( "text | Title | required\ndate | Start\ntext | Location\ntextarea | Description\nemail | Your email" );
		$draft  = Spec::draft( $fields, array( 'title' => 'Fall fair', 'start' => '2027-10-01', 'location' => 'Park', 'description' => 'Rides', 'your_email' => 'a@b.c' ), array( 'start', 'end', 'location' ) );
		$this->assertSame( 'Fall fair', $draft['title'] );
		$this->assertSame( 'Rides', $draft['body'] );
		$this->assertSame( array( 'start' => '2027-10-01', 'location' => 'Park' ), $draft['fields'] );
		$this->assertSame( 'Only text', Spec::draft( Spec::parse( 'text | Business name' ), array( 'business_name' => 'Only text' ), array() )['title'] );
	}

	public function test_notify_map(): void {
		$topics = Newsletter::lists( "news | News\nalerts | Alerts" );
		$this->assertSame( array( 'uni_news' => 'news', 'uni_alert' => 'alerts' ), Newsletter::notify_map( "uni_news = news\nuni_alert = alerts\nuni_event = events\nBad Type = news", $topics ) );
		$this->assertTrue( Newsletter::wants( 'news, alerts', 'alerts' ) );
		$this->assertFalse( Newsletter::wants( 'newsletter', 'news' ) );
	}

	public function test_share_links(): void {
		$links = Share::links( 'https://city.edu/a?b=1', 'Trash & recycling' );
		$this->assertSame( 'mailto:?subject=Trash%20%26%20recycling&body=https%3A%2F%2Fcity.edu%2Fa%3Fb%3D1', $links[0]['url'] );
		$this->assertCount( 5, $links );
		$p = Share::profiles( "https://www.facebook.com/city\nhttp://insecure.example\njavascript:alert(1)\nhttps://nextdoor.com/agency/city" );
		$this->assertSame( array( 'Facebook', 'Nextdoor' ), array_column( $p, 'name' ) );
	}
}
