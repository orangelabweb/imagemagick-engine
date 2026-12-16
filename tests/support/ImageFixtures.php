<?php

/**
 * Builds JPEG fixtures with a known picture and known metadata.
 *
 * The picture is 200x100 as displayed, with four coloured quadrants, so a wrong
 * rotation or mirroring shows up as the wrong colour in a corner. The Exif block
 * is written byte by byte to avoid depending on a tool that may normalise it.
 * It carries an embedded preview (IFD1) as camera photos do.
 */
trait ImageFixtures {

	/** @var string|null */
	private $fixture_dir;

	/** @var string */
	private static $preview_marker = 'ime-exif-preview';

	/** @var array<string, int[]> */
	private static $quadrants = [
		'top_left'     => [ 255, 0, 0 ],
		'top_right'    => [ 0, 255, 0 ],
		'bottom_left'  => [ 0, 0, 255 ],
		'bottom_right' => [ 255, 255, 0 ],
	];

	private function fixture_dir(): string {
		if ( null === $this->fixture_dir ) {
			$this->fixture_dir = trailingslashit( sys_get_temp_dir() ) . 'ime-tests-' . wp_generate_password( 12, false );
			wp_mkdir_p( $this->fixture_dir );
		}

		return $this->fixture_dir;
	}

	private function remove_fixture_dir(): void {
		if ( null === $this->fixture_dir ) {
			return;
		}

		foreach ( (array) glob( $this->fixture_dir . '/*' ) as $file ) {
			unlink( $file );
		}

		rmdir( $this->fixture_dir );
		$this->fixture_dir = null;
	}

	/**
	 * Write a JPEG that displays as the reference picture under the given Exif
	 * orientation, carrying Exif with GPS, XMP, IPTC, an ICC colour profile and
	 * the comment GD writes.
	 */
	private function create_jpeg( int $orientation = 1 ): string {
		$display_w = 200;
		$display_h = 100;
		$quarter   = $orientation >= 5;
		$image     = imagecreatetruecolor( $quarter ? $display_h : $display_w, $quarter ? $display_w : $display_h );

		for ( $x = 0; $x < $display_w; $x++ ) {
			for ( $y = 0; $y < $display_h; $y++ ) {
				$key = ( $y < $display_h / 2 ? 'top' : 'bottom' ) . '_' . ( $x < $display_w / 2 ? 'left' : 'right' );
				list( $red, $green, $blue ) = self::$quadrants[ $key ];
				list( $stored_x, $stored_y ) = $this->stored_position( $orientation, $x, $y, $display_w, $display_h );

				imagesetpixel( $image, $stored_x, $stored_y, imagecolorallocate( $image, $red, $green, $blue ) );
			}
		}

		$path = $this->fixture_dir() . '/source-' . $orientation . '.jpg';
		imagejpeg( $image, $path, 100 );
		imagedestroy( $image );

		$jpeg = file_get_contents( $path );
		file_put_contents(
			$path,
			substr( $jpeg, 0, 2 )
				. $this->jpeg_segment( 0xE1, "Exif\0\0" . $this->exif_block( $orientation ) )
				. $this->jpeg_segment( 0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta xmlns:x=\"adobe:ns:meta/\"></x:xmpmeta>" )
				. $this->jpeg_segment( 0xED, $this->iptc_block() )
				. $this->jpeg_segment( 0xE2, "ICC_PROFILE\0\x01\x01" . $this->icc_profile() )
				. substr( $jpeg, 2 )
		);

		return $path;
	}

	/**
	 * Where a displayed pixel lives in the stored image, per the Exif definition
	 * of orientation.
	 *
	 * @return int[] Stored column and row.
	 */
	private function stored_position( int $orientation, int $x, int $y, int $width, int $height ): array {
		switch ( $orientation ) {
			case 2:
				return [ $width - 1 - $x, $y ];
			case 3:
				return [ $width - 1 - $x, $height - 1 - $y ];
			case 4:
				return [ $x, $height - 1 - $y ];
			case 5:
				return [ $y, $x ];
			case 6:
				return [ $y, $width - 1 - $x ];
			case 7:
				return [ $height - 1 - $y, $width - 1 - $x ];
			case 8:
				return [ $height - 1 - $y, $x ];
			default:
				return [ $x, $y ];
		}
	}

	private function jpeg_segment( int $marker, string $payload ): string {
		return "\xFF" . chr( $marker ) . pack( 'n', strlen( $payload ) + 2 ) . $payload;
	}

	/**
	 * A little-endian TIFF block with Orientation, a GPS latitude and, after
	 * those, an IFD1 pointing to a JPEG preview, where cameras put it.
	 */
	private function exif_block( int $orientation ): string {
		$gps_offset       = 38;
		$rationals_offset = 68;
		$ifd1_offset      = 92;
		$preview_offset   = 122;
		$preview          = $this->exif_preview();

		return "II*\0" . pack( 'V', 8 )
			. pack( 'v', 2 )
			. pack( 'vvV', 0x0112, 3, 1 ) . pack( 'vv', $orientation, 0 )
			. pack( 'vvVV', 0x8825, 4, 1, $gps_offset )
			. pack( 'V', $ifd1_offset )
			. pack( 'v', 2 )
			. pack( 'vvV', 1, 2, 2 ) . "N\0\0\0"
			. pack( 'vvVV', 2, 5, 3, $rationals_offset )
			. pack( 'V', 0 )
			. pack( 'V*', 57, 1, 42, 1, 0, 1 )
			. pack( 'v', 2 )
			. pack( 'vvVV', 0x0201, 4, 1, $preview_offset )
			. pack( 'vvVV', 0x0202, 4, 1, strlen( $preview ) )
			. pack( 'V', 0 )
			. $preview;
	}

	/**
	 * A noisy JPEG of about 20 KB, the weight of a real camera preview, with a
	 * comment that shows whether it survived.
	 */
	private function exif_preview(): string {
		mt_srand( 72 );
		$image = imagecreatetruecolor( 200, 150 );
		for ( $x = 0; $x < 200; $x++ ) {
			for ( $y = 0; $y < 150; $y++ ) {
				imagesetpixel( $image, $x, $y, mt_rand( 0, 0xFFFFFF ) );
			}
		}

		ob_start();
		imagejpeg( $image, null, 75 );
		$jpeg = ob_get_clean();
		imagedestroy( $image );

		return "\xFF\xD8" . $this->jpeg_segment( 0xFE, self::$preview_marker ) . substr( $jpeg, 2 );
	}

	private function iptc_block(): string {
		$iptc = "\x1C\x02\x78" . pack( 'n', 7 ) . 'caption';

		return "Photoshop 3.0\0" . '8BIM' . pack( 'n', 0x0404 ) . "\0\0" . pack( 'N', strlen( $iptc ) ) . $iptc;
	}

	/** The smallest ICC profile engines accept: a header and no tags. */
	private function icc_profile(): string {
		return pack( 'N', 132 ) . 'none' . pack( 'N', 0x02100000 ) . 'mntrRGB XYZ '
			. pack( 'n6', 2026, 1, 1, 0, 0, 0 ) . 'acspAPPL' . pack( 'N', 0 ) . 'none'
			. pack( 'N4', 0, 0, 0, 0 ) . pack( 'N3', 0xF6D6, 0x10000, 0xD32D ) . 'none'
			. str_repeat( "\0", 44 )
			. pack( 'N', 0 );
	}

	private function assert_shows_reference_picture( string $file, string $message = '' ): void {
		$image  = imagecreatefromjpeg( $file );
		$width  = imagesx( $image );
		$height = imagesy( $image );

		$points = [
			'top_left'     => [ (int) ( $width * 0.25 ), (int) ( $height * 0.25 ) ],
			'top_right'    => [ (int) ( $width * 0.75 ), (int) ( $height * 0.25 ) ],
			'bottom_left'  => [ (int) ( $width * 0.25 ), (int) ( $height * 0.75 ) ],
			'bottom_right' => [ (int) ( $width * 0.75 ), (int) ( $height * 0.75 ) ],
		];

		foreach ( $points as $corner => list( $x, $y ) ) {
			$rgb      = imagecolorat( $image, $x, $y );
			$actual   = [ ( $rgb >> 16 ) & 0xFF, ( $rgb >> 8 ) & 0xFF, $rgb & 0xFF ];
			$expected = self::$quadrants[ $corner ];

			foreach ( $expected as $channel => $value ) {
				$this->assertEqualsWithDelta(
					$value,
					$actual[ $channel ],
					60,
					trim( "{$message} wrong colour in {$corner}: " . implode( ',', $actual ) )
				);
			}
		}

		imagedestroy( $image );
	}

	private function has_gps( string $file ): bool {
		$exif = @exif_read_data( $file );

		return is_array( $exif ) && isset( $exif['GPSLatitudeRef'] );
	}

	private function has_xmp( string $file ): bool {
		return false !== strpos( file_get_contents( $file ), 'http://ns.adobe.com/xap/1.0/' );
	}

	private function has_iptc( string $file ): bool {
		return false !== strpos( file_get_contents( $file ), 'Photoshop 3.0' );
	}

	private function has_exif_preview( string $file ): bool {
		return false !== strpos( file_get_contents( $file ), self::$preview_marker );
	}

	private function has_icc( string $file ): bool {
		return false !== strpos( file_get_contents( $file ), 'ICC_PROFILE' );
	}

	private function has_source_comment( string $file ): bool {
		return false !== strpos( file_get_contents( $file ), 'CREATOR: gd-jpeg' );
	}
}
