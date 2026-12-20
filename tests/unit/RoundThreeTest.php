<?php
use Grepic\Uni\Forms\Spec;
use Grepic\UniCore\Demo;
use Grepic\UniCore\Icons;
use Grepic\UniCore\Importer;
use Grepic\UniCore\Llms;
use PHPUnit\Framework\TestCase;

/** File uploads, reference numbers, bookings, llms.txt, old-site import, demo files, icons. */
final class RoundThreeTest extends TestCase {

	public function test_file_fields_and_upload_checks(): void {
		$f = Spec::parse( "file | Photo of the problem | required\nfile | Plan" );
		$this->assertSame( 'file', $f[0]['type'] );
		$this->assertSame( 'Attach photo of the problem', Spec::upload_error( $f[0], null ) );
		$this->assertSame( '', Spec::upload_error( $f[1], array( 'name' => '', 'size' => 0, 'error' => 4 ) ) );
		$this->assertSame( '', Spec::upload_error( $f[0], array( 'name' => 'pothole.JPG', 'size' => 2000, 'error' => 0 ) ) );
		$this->assertStringContainsString( 'PDF, photo', Spec::upload_error( $f[0], array( 'name' => 'virus.exe', 'size' => 10, 'error' => 0 ) ) );
		$this->assertStringContainsString( '10 MB', Spec::upload_error( $f[0], array( 'name' => 'big.pdf', 'size' => 11000000, 'error' => 0 ) ) );
		$this->assertStringContainsString( '10 MB', Spec::upload_error( $f[0], array( 'name' => 'big.pdf', 'size' => 1, 'error' => 1 ) ) );
		// File fields never come from the text answers.
		list( $values, $errors ) = Spec::validate( $f, array( 'photo_of_the_problem' => 'x' ) );
		$this->assertArrayNotHasKey( 'photo_of_the_problem', $values );
		$this->assertSame( array(), $errors );
		$this->assertMatchesRegularExpression( '/^abc123-site-plan-v2\.pdf$/', Spec::stored_name( '../Site Plan v2.PDF', 'ABC123' ) );
	}

	public function test_reference_numbers(): void {
		$ref = Spec::ref( 1234, 'secret' );
		$this->assertMatchesRegularExpression( '/^1234-[A-Z2-9]{4}$/', $ref );
		$this->assertSame( 1234, Spec::ref_id( $ref, 'secret' ) );
		$this->assertSame( 1234, Spec::ref_id( ' ' . strtolower( $ref ) . ' ', 'secret' ) );
		$this->assertSame( 0, Spec::ref_id( $ref, 'other' ) );
		$this->assertSame( 0, Spec::ref_id( '1235-' . substr( $ref, 5 ), 'secret' ) );
		$this->assertSame( 0, Spec::ref_id( 'nonsense', 'secret' ) );
	}

	public function test_booking_overlaps(): void {
		$booked = array( array( '2027-03-06T10:00', '2027-03-06T12:00' ), array( '2027-03-08', '' ) );
		$this->assertTrue( Spec::overlaps( '2027-03-06T11:00', '2027-03-06T13:00', $booked ) );
		$this->assertFalse( Spec::overlaps( '2027-03-06T12:00', '2027-03-06T14:00', $booked ) );
		$this->assertTrue( Spec::overlaps( '2027-03-06', '', $booked ) );
		$this->assertTrue( Spec::overlaps( '2027-03-08 18:00', '', $booked ) );
		$this->assertFalse( Spec::overlaps( '2027-03-07T09:00', '', $booked ) );
		$this->assertFalse( Spec::overlaps( '', '', $booked ) );
	}

	public function test_llms_txt(): void {
		$txt = Llms::build(
			array( 'name' => 'City of Riverton', 'description' => 'Services & news', 'url' => 'https://riverton.edu/' ),
			array( array( 'label' => 'Services', 'url' => 'https://riverton.edu/services/' ) ),
			array( array( 'title' => 'Pay a [water] bill', 'url' => 'https://riverton.edu/services/pay/', 'summary' => "<p>Pay\n online</p>", 'section' => 'Services' ) )
		);
		$this->assertStringStartsWith( "# City of Riverton\n\n> Services & news\n", $txt );
		$this->assertStringContainsString( '- [Services](https://riverton.edu/services/)', $txt );
		$this->assertStringContainsString( '- [Pay a (water) bill](https://riverton.edu/services/pay/): Pay online', $txt );
	}

	public function test_import_from_old_site(): void {
		$index = Importer::sitemap( '<?xml version="1.0"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://old.edu/s1.xml</loc></sitemap></sitemapindex>' );
		$this->assertSame( array( 'https://old.edu/s1.xml' ), $index['sitemaps'] );
		$map = Importer::sitemap( '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://old.edu/Departments/Parks.aspx</loc></url><url><loc>javascript:x</loc></url></urlset>' );
		$this->assertSame( array( 'https://old.edu/Departments/Parks.aspx' ), $map['pages'] );
		$this->assertSame( array( 'pages' => array(), 'sitemaps' => array() ), Importer::sitemap( 'not xml' ) );

		$html = '<html><head><title>Parks | Old City</title><meta name="description" content="Our parks."></head><body><header><nav><a href="/">Home</a></nav></header><main><h1>Parks &amp; Recreation</h1><p class="x" style="color:red" onclick="evil()">Visit our <a href="/parks/map">parks</a>.</p><script>bad()</script><form><input></form></main><footer>Footer</footer></body></html>';
		$p    = Importer::extract( $html, 'https://old.edu/Departments/Parks.aspx' );
		$this->assertSame( 'Parks & Recreation', $p['title'] );
		$this->assertSame( 'Our parks.', $p['description'] );
		$this->assertSame( '/Departments/Parks.aspx', $p['path'] );
		$this->assertStringContainsString( '<a href="https://old.edu/parks/map">parks</a>', $p['html'] );
		foreach ( array( 'onclick', 'style=', 'class=', 'bad()', '<form', 'Footer', 'Home', '<h1' ) as $gone ) {
			$this->assertStringNotContainsString( $gone, $p['html'] );
		}
		$this->assertSame( 'parks', Importer::slug( '/Departments/Parks.aspx' ) );
		$this->assertSame( 'trash-recycling', Importer::slug( '/services/Trash%20&%20Recycling/' ) );
		$this->assertSame( 'home', Importer::slug( '/' ) );
		$no_h1 = Importer::extract( '<html><head><title>Pay a Bill - Old City</title></head><body><div id="content"><p>Pay here.</p></div></body></html>', 'https://old.edu/pay' );
		$this->assertSame( 'Pay a Bill', $no_h1['title'] );
	}

	public function test_demo_files(): void {
		list( $data, $errors ) = Demo::parse( '{"site":{"name":"X"},"items":[{"type":"uni_department","title":"Public Works"},{"type":"uni_service","title":"Report a pothole","fields":{"department":"@public-works"}}],"quick_links":[{"label":"Pay","url":"/pay","icon":"pay"}]}' );
		$this->assertSame( array(), $errors );
		$this->assertSame( 'public-works', $data['items'][0]['slug'] );
		$this->assertSame( 'public-works', Demo::ref( '@public-works' ) );
		$this->assertNull( Demo::ref( 'plain text' ) );
		list( , $errors ) = Demo::parse( '{"items":[{"type":"uni_service","title":"A","fields":{"department":"@nowhere"}},{"type":"Bad Type","title":"B"},{"type":"page","title":"A"},{"type":"page","title":"A"}],"quick_links":[{"label":"x","url":"/x","icon":"unicorn"}]}' );
		$this->assertCount( 4, $errors );
		list( , $errors ) = Demo::parse( 'nope' );
		$this->assertSame( array( 'The file is not valid JSON.' ), $errors );
	}

	public function test_relative_demo_dates(): void {
		$now = new DateTimeImmutable( '2027-01-30 15:00' );
		$this->assertSame( '2027-02-02T18:30', Demo::when( 'today+3 18:30', $now ) );
		$this->assertSame( '2027-01-20', Demo::when( 'today-10', $now ) );
		$this->assertSame( '2027-01-30', Demo::when( 'today', $now ) );
		$this->assertSame( 'today is fine', Demo::when( 'today is fine', $now ) );
		$this->assertSame( 5, Demo::when( 5, $now ) );
	}

	public function test_icons(): void {
		$this->assertSame( Demo::ICONS, array_keys( Icons::PATHS ) );
		$svg = Icons::svg( 'pay' );
		$this->assertStringContainsString( 'aria-hidden="true"', $svg );
		$this->assertStringContainsString( Icons::PATHS['info'], Icons::svg( 'nonexistent' ) );
	}
}
