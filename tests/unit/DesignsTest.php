<?php
use PHPUnit\Framework\TestCase;

/**
 * The theme's designs (theme.json and styles/*.json): same colour slugs in
 * every design, so the markup never changes, and WCAG 2.1 AA contrast.
 */
final class DesignsTest extends TestCase {

	private const SLUGS = array( 'base', 'surface', 'contrast', 'muted', 'primary', 'border', 'error', 'heading', 'link', 'header', 'header-contrast', 'footer', 'footer-contrast', 'hero', 'hero-contrast', 'button', 'button-contrast' );

	private const PAIRS = array( array( 'contrast', 'base' ), array( 'heading', 'base' ), array( 'muted', 'base' ), array( 'link', 'base' ), array( 'primary', 'base' ), array( 'contrast', 'surface' ), array( 'header-contrast', 'header' ), array( 'footer-contrast', 'footer' ), array( 'hero-contrast', 'hero' ), array( 'button-contrast', 'button' ) );

	/** @return array<string, array{0: array<string, string>}> */
	public static function designs(): array {
		$dir   = dirname( __DIR__, 2 ) . '/wp-content/themes/uni-base';
		$files = array_merge( array( $dir . '/theme.json' ), glob( $dir . '/styles/*.json' ) );
		$out   = array();
		foreach ( $files as $file ) {
			$json    = json_decode( (string) file_get_contents( $file ), true );
			$palette = array();
			foreach ( $json['settings']['color']['palette'] as $p ) {
				$palette[ $p['slug'] ] = $p['color'];
			}
			$out[ basename( $file ) ] = array( $palette );
		}
		return $out;
	}

	public function test_there_are_4_designs(): void {
		$this->assertCount( 4, self::designs() );
	}

	/** @dataProvider designs */
	public function test_design_has_every_slug_and_aa_contrast( array $palette ): void {
		foreach ( self::SLUGS as $slug ) {
			$this->assertArrayHasKey( $slug, $palette, $slug );
		}
		foreach ( self::PAIRS as list( $fg, $bg ) ) {
			$this->assertGreaterThanOrEqual( 4.5, self::ratio( $palette[ $fg ], $palette[ $bg ] ), "$fg on $bg" );
		}
	}

	private static function lum( string $hex ): float {
		$c = array();
		foreach ( array( 1, 3, 5 ) as $i ) {
			$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c[] = $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
		}
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	}

	private static function ratio( string $a, string $b ): float {
		$x = array( self::lum( $a ), self::lum( $b ) );
		rsort( $x );
		return ( $x[0] + 0.05 ) / ( $x[1] + 0.05 );
	}
}
