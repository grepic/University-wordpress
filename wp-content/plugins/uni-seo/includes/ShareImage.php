<?php
/**
 * Share image for pages that have no picture of their own: a 1200×630 PNG
 * with the site name, the page title and its content type, in the header
 * colours of the active design. Files are cached in uploads/uni-share and
 * named by a hash of what they show, so a new title or design makes a new file.
 *
 * @package Grepic\Uni
 */

namespace Grepic\Uni\Seo;

final class ShareImage {

	public const W = 1200;
	public const H = 630;

	/** Header colours of the active design (theme.json or the chosen style). */
	public static function colors(): array {
		$bg = '#1e3a8a';
		$fg = '#ffffff';
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$palette = wp_get_global_settings( array( 'color', 'palette' ) );
			foreach ( array( 'custom', 'theme' ) as $origin ) {
				foreach ( (array) ( $palette[ $origin ] ?? array() ) as $c ) {
					if ( 'header' === ( $c['slug'] ?? '' ) ) {
						$bg = $c['color'];
					} elseif ( 'header-contrast' === ( $c['slug'] ?? '' ) ) {
						$fg = $c['color'];
					}
				}
			}
		}
		return array( self::hex( $bg, '#1e3a8a' ), self::hex( $fg, '#ffffff' ) );
	}

	private static function hex( string $c, string $fallback ): string {
		return preg_match( '/^#[0-9a-f]{6}$/i', $c ) ? strtolower( $c ) : $fallback;
	}

	public static function supported(): bool {
		return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' ) && is_readable( self::font() );
	}

	public static function font(): string {
		return dirname( __DIR__ ) . '/assets/DejaVuSans-Bold.ttf';
	}

	/** URL of the share image for a title, made on first use. '' when GD is missing. */
	public static function url( string $title, string $label = '' ): string {
		if ( ! self::supported() ) {
			return '';
		}
		$site            = wp_strip_all_tags( html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		list( $bg, $fg ) = self::colors();
		$hash            = substr( md5( wp_json_encode( array( $title, $label, $site, $bg, $fg, 2 ) ) ), 0, 16 );
		$up              = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) ) {
			return '';
		}
		$dir  = trailingslashit( $up['basedir'] ) . 'uni-share';
		$file = $dir . '/' . $hash . '.png';
		if ( ! file_exists( $file ) ) {
			if ( ! wp_mkdir_p( $dir ) || ! self::render( $file, $title, $label, $site, $bg, $fg ) ) {
				return '';
			}
		}
		return trailingslashit( $up['baseurl'] ) . 'uni-share/' . $hash . '.png';
	}

	/** Splits text into lines that fit $width pixels at $size. */
	public static function wrap( string $text, float $size, int $width, int $max_lines ): array {
		$words = preg_split( '/\s+/u', trim( $text ) ) ?: array();
		$lines = array();
		$line  = '';
		foreach ( $words as $word ) {
			$try = '' === $line ? $word : $line . ' ' . $word;
			$box = imagettfbbox( $size, 0, self::font(), $try );
			if ( abs( $box[2] - $box[0] ) > $width && '' !== $line ) {
				$lines[] = $line;
				$line    = $word;
			} else {
				$line = $try;
			}
		}
		if ( '' !== $line ) {
			$lines[] = $line;
		}
		if ( count( $lines ) > $max_lines ) {
			$lines                   = array_slice( $lines, 0, $max_lines );
			$lines[ $max_lines - 1 ] = rtrim( $lines[ $max_lines - 1 ], ' ,.;:' ) . '…';
		}
		return $lines;
	}

	public static function render( string $file, string $title, string $label, string $site, string $bg, string $fg ): bool {
		$im = imagecreatetruecolor( self::W, self::H );
		if ( ! $im ) {
			return false;
		}
		$rgb  = static fn( string $h ) => array( hexdec( substr( $h, 1, 2 ) ), hexdec( substr( $h, 3, 2 ) ), hexdec( substr( $h, 5, 2 ) ) );
		$b    = $rgb( $bg );
		$f    = $rgb( $fg );
		$back = imagecolorallocate( $im, $b[0], $b[1], $b[2] );
		$text = imagecolorallocate( $im, $f[0], $f[1], $f[2] );
		$soft = imagecolorallocatealpha( $im, $f[0], $f[1], $f[2], 50 );
		imagefilledrectangle( $im, 0, 0, self::W, self::H, $back );
		imagefilledrectangle( $im, 80, 92, 200, 100, $text );
		imagettftext( $im, 30, 0, 80, 160, $soft, self::font(), $site );
		$size  = mb_strlen( $title ) > 60 ? 50 : 62;
		$lines = self::wrap( '' !== $title ? $title : $site, $size, self::W - 160, 4 );
		$y     = 260;
		foreach ( $lines as $line ) {
			imagettftext( $im, $size, 0, 80, $y, $text, self::font(), $line );
			$y += (int) ( $size * 1.35 );
		}
		if ( '' !== $label ) {
			imagettftext( $im, 28, 0, 80, self::H - 70, $soft, self::font(), $label );
		}
		$ok = imagepng( $im, $file, 6 );
		imagedestroy( $im );
		return $ok;
	}
}
