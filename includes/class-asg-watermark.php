<?php
defined( 'ABSPATH' ) || exit;

/**
 * Watermark teks otomatis pada gambar yang baru diunggah (JPEG, PNG, WebP).
 * Gambar yang nama filenya mengandung "nowm" dilewati.
 */
class ASG_Watermark {

	public static function init() {
		if ( ASG_Options::get( 'watermark' ) ) {
			add_filter( 'wp_handle_upload', array( __CLASS__, 'on_upload' ), 10, 2 );
		}
	}

	public static function on_upload( $upload, $context = 'upload' ) {
		if ( empty( $upload['file'] ) || empty( $upload['type'] ) || ! empty( $upload['error'] ) ) {
			return $upload;
		}
		if ( false !== stripos( basename( $upload['file'] ), 'nowm' ) ) {
			return $upload;
		}
		try {
			self::apply( $upload['file'], $upload['type'] );
		} catch ( \Throwable $e ) {
			// Kalau gagal, biarkan gambar asli apa adanya.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Anti Scraper Guard watermark: ' . $e->getMessage() ); // phpcs:ignore
			}
		}
		return $upload;
	}

	public static function apply( $file, $mime ) {
		$loaders = array(
			'image/jpeg' => 'imagecreatefromjpeg',
			'image/png'  => 'imagecreatefrompng',
			'image/webp' => 'imagecreatefromwebp',
		);
		if ( ! isset( $loaders[ $mime ] ) || ! function_exists( $loaders[ $mime ] ) ) {
			return false;
		}
		$size = @getimagesize( $file ); // phpcs:ignore
		if ( ! $size || $size[0] < (int) ASG_Options::get( 'watermark_min' ) ) {
			return false;
		}
		$img = @call_user_func( $loaders[ $mime ], $file ); // phpcs:ignore
		if ( ! $img ) {
			return false;
		}

		if ( 'image/jpeg' === $mime ) {
			$img = self::fix_orientation( $img, $file );
		}

		$w       = imagesx( $img );
		$h       = imagesy( $img );
		$text    = trim( (string) ASG_Options::get( 'watermark_text' ) );
		$text    = '' !== $text ? $text : wp_parse_url( home_url(), PHP_URL_HOST );
		$percent = min( 80, max( 5, (int) ASG_Options::get( 'watermark_size' ) ) );
		$opacity = min( 100, max( 5, (int) ASG_Options::get( 'watermark_opacity' ) ) );
		$alpha   = (int) round( 127 - ( $opacity / 100 ) * 127 );
		$target  = max( 60, (int) round( $w * $percent / 100 ) );
		$margin  = max( 8, (int) round( $w * 0.02 ) );

		imagealphablending( $img, true );
		$font = self::find_font();

		if ( $font && function_exists( 'imagettftext' ) ) {
			$base = 20;
			$bbox = imagettfbbox( $base, 0, $font, $text );
			$tw   = max( 1, $bbox[2] - $bbox[0] );
			$pt   = $base * $target / $tw;
			$bbox = imagettfbbox( $pt, 0, $font, $text );
			$bw   = $bbox[2] - $bbox[0];
			$bh   = $bbox[1] - $bbox[7];
			list( $x, $y ) = self::position( $w, $h, $bw, $bh, $margin );
			$shadow = imagecolorallocatealpha( $img, 0, 0, 0, min( 127, $alpha + 25 ) );
			$white  = imagecolorallocatealpha( $img, 255, 255, 255, $alpha );
			$off    = max( 1, (int) round( $pt / 15 ) );
			imagettftext( $img, $pt, 0, $x - $bbox[0] + $off, $y - $bbox[7] + $off, $shadow, $font, $text );
			imagettftext( $img, $pt, 0, $x - $bbox[0], $y - $bbox[7], $white, $font, $text );
		} else {
			// Cadangan: font bawaan GD lalu diperbesar.
			$fw    = imagefontwidth( 5 ) * strlen( $text ) + 2;
			$fh    = imagefontheight( 5 ) + 2;
			$layer = self::transparent( $fw, $fh );
			imagestring( $layer, 5, 1, 1, $text, imagecolorallocatealpha( $layer, 0, 0, 0, min( 127, $alpha + 25 ) ) );
			imagestring( $layer, 5, 0, 0, $text, imagecolorallocatealpha( $layer, 255, 255, 255, $alpha ) );
			$th     = max( 1, (int) round( $target * $fh / $fw ) );
			$scaled = self::transparent( $target, $th );
			imagecopyresampled( $scaled, $layer, 0, 0, 0, 0, $target, $th, $fw, $fh );
			list( $x, $y ) = self::position( $w, $h, $target, $th, $margin );
			imagecopy( $img, $scaled, $x, $y, 0, 0, $target, $th );
			imagedestroy( $layer );
			imagedestroy( $scaled );
		}

		switch ( $mime ) {
			case 'image/png':
				imagesavealpha( $img, true );
				$ok = imagepng( $img, $file, 6 );
				break;
			case 'image/webp':
				$ok = imagewebp( $img, $file, 85 );
				break;
			default:
				$ok = imagejpeg( $img, $file, 90 );
		}
		imagedestroy( $img );
		return $ok;
	}

	private static function transparent( $w, $h ) {
		$im = imagecreatetruecolor( $w, $h );
		imagealphablending( $im, false );
		imagesavealpha( $im, true );
		imagefill( $im, 0, 0, imagecolorallocatealpha( $im, 0, 0, 0, 127 ) );
		return $im;
	}

	private static function position( $w, $h, $bw, $bh, $m ) {
		switch ( ASG_Options::get( 'watermark_pos' ) ) {
			case 'tl':
				return array( $m, $m );
			case 'tr':
				return array( $w - $bw - $m, $m );
			case 'bl':
				return array( $m, $h - $bh - $m );
			case 'c':
				return array( (int) ( ( $w - $bw ) / 2 ), (int) ( ( $h - $bh ) / 2 ) );
			default:
				return array( $w - $bw - $m, $h - $bh - $m );
		}
	}

	/** GD membuang data EXIF, jadi foto dari HP harus diputar dulu supaya tidak miring. */
	private static function fix_orientation( $img, $file ) {
		if ( ! function_exists( 'exif_read_data' ) ) {
			return $img;
		}
		$exif = @exif_read_data( $file ); // phpcs:ignore
		$o    = isset( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
		$deg  = array( 3 => 180, 6 => -90, 8 => 90 );
		if ( isset( $deg[ $o ] ) ) {
			$rot = imagerotate( $img, $deg[ $o ], 0 );
			if ( $rot ) {
				imagedestroy( $img );
				return $rot;
			}
		}
		return $img;
	}

	private static function find_font() {
		$candidates = apply_filters( 'asg_watermark_fonts', array(
			ASG_DIR . 'assets/watermark.ttf',
			'/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
			'/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
			'/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
			'/usr/share/fonts/liberation/LiberationSans-Bold.ttf',
		) );
		foreach ( $candidates as $f ) {
			if ( $f && @is_readable( $f ) ) { // phpcs:ignore
				return $f;
			}
		}
		return '';
	}
}
