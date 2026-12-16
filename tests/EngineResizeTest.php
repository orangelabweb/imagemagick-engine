<?php

/**
 * Runs every engine through the same pixel and metadata checks.
 *
 * Imagick and Gmagick crash when loaded into one PHP process, so a single run
 * cannot cover both. An unavailable engine is skipped, unless it is listed in
 * IME_TESTS_REQUIRE_ENGINES, which CI sets so an engine cannot silently drop out.
 */
class EngineResizeTest extends WP_UnitTestCase {

	use ImageFixtures;
	use SelectsEngines;

	/** @var mixed */
	private $original_options;

	public function set_up() {
		parent::set_up();

		global $ime_options;
		$this->original_options = $ime_options;
		ime_setup_options();
	}

	public function tear_down() {
		global $ime_options, $ime_image_sizes, $ime_image_file, $ime_failed_sizes;

		$this->remove_fixture_dir();

		$ime_options      = $this->original_options;
		$ime_image_sizes  = null;
		$ime_image_file   = null;
		$ime_failed_sizes = [];

		parent::tear_down();
	}

	public function engines_and_orientations(): array {
		$cases = [];

		foreach ( array_keys( $this->engines() ) as $engine ) {
			foreach ( range( 1, 8 ) as $orientation ) {
				$cases[ "{$engine} orientation {$orientation}" ] = [ $engine, $orientation ];
			}
		}

		return $cases;
	}

	public function engines_and_modes(): array {
		$cases = [];

		foreach ( array_keys( $this->engines() ) as $engine ) {
			foreach ( [ 'quality', 'size' ] as $mode ) {
				$cases[ "{$engine} {$mode}" ] = [ $engine, $mode ];
			}
		}

		return $cases;
	}

	/** @dataProvider engines */
	public function test_resize_writes_the_requested_dimensions( string $engine ) {
		$this->use_engine( $engine );

		$output = $this->resize( $this->create_jpeg(), 100, 50, false );

		$this->assertSame( [ 100, 50 ], array_slice( getimagesize( $output ), 0, 2 ) );
		$this->assert_shows_reference_picture( $output );
	}

	/** @dataProvider engines */
	public function test_crop_writes_the_requested_dimensions_from_the_centre( string $engine ) {
		$this->use_engine( $engine );

		$output = $this->resize( $this->create_jpeg(), 60, 60, true );

		$this->assertSame( [ 60, 60 ], array_slice( getimagesize( $output ), 0, 2 ) );
		$this->assert_shows_reference_picture( $output );
	}

	/** @dataProvider engines_and_orientations */
	public function test_exif_orientation_is_applied_to_the_pixels( string $engine, int $orientation ) {
		$this->use_engine( $engine );

		$output = $this->resize( $this->create_jpeg( $orientation ), 100, 50, false );

		$this->assertSame( [ 100, 50 ], array_slice( getimagesize( $output ), 0, 2 ) );
		$this->assert_shows_reference_picture( $output, "{$engine} orientation {$orientation}:" );
	}

	/**
	 * A kept Exif block that still says "rotate" makes viewers rotate pixels
	 * that are already upright.
	 *
	 * @dataProvider engines_and_orientations
	 */
	public function test_kept_exif_does_not_ask_viewers_to_rotate_again( string $engine, int $orientation ) {
		global $ime_options;

		$this->use_engine( $engine );
		$ime_options['keep_exif'] = true;

		$output = $this->resize( $this->create_jpeg( $orientation ), 100, 50, false, 'size' );
		$exif   = @exif_read_data( $output );

		$this->assertSame( 1, (int) ( $exif['Orientation'] ?? 1 ) );
	}

	/** @dataProvider engines_and_modes */
	public function test_strips_all_metadata_by_default( string $engine, string $mode ) {
		global $ime_options;

		$this->use_engine( $engine );
		$ime_options['keep_exif'] = false;

		$output = $this->resize( $this->create_jpeg(), 100, 50, false, $mode );

		$this->assertFalse( $this->has_gps( $output ), 'GPS position survived' );
		$this->assertFalse( $this->has_xmp( $output ), 'XMP survived' );
		$this->assertFalse( $this->has_iptc( $output ), 'IPTC survived' );
		$this->assertFalse( $this->has_source_comment( $output ), 'Comment survived' );
		$this->assertFalse( $this->has_exif_preview( $output ), 'Exif preview survived' );
		$this->assertTrue( $this->has_icc( $output ), 'Colour profile was removed' );
	}

	/** @dataProvider engines_and_modes */
	public function test_keep_exif_keeps_gps_and_removes_the_other_profiles( string $engine, string $mode ) {
		global $ime_options;

		$this->use_engine( $engine );
		$ime_options['keep_exif'] = true;

		$output = $this->resize( $this->create_jpeg(), 100, 50, false, $mode );

		$this->assertTrue( $this->has_gps( $output ), 'GPS position was removed' );
		$this->assertFalse( $this->has_xmp( $output ), 'XMP survived' );
		$this->assertFalse( $this->has_iptc( $output ), 'IPTC survived' );
		$this->assertTrue( $this->has_icc( $output ), 'Colour profile was removed' );
		$this->assertFalse( $this->has_exif_preview( $output ), 'Exif preview survived' );
	}

	/**
	 * The command-line engines cannot edit a profile on its way through, so
	 * their output file is rewritten; WebP is the other container handled.
	 *
	 * @dataProvider engines
	 */
	public function test_keep_exif_drops_the_exif_preview_from_webp( string $engine ) {
		global $ime_options;

		$this->use_engine( $engine );
		$ime_options['keep_exif'] = true;

		$can_write = 'ime_im_' . $engine . '_can_write';
		if ( ! $can_write( 'WEBP' ) ) {
			$this->markTestSkipped( "Engine {$engine} cannot write WebP." );
		}

		$output = $this->fixture_dir() . '/output.webp';
		$this->assertTrue( (bool) ime_im_resize( $this->create_jpeg(), $output, 100, 50, false, 'quality' ) );

		$this->assertFalse( $this->has_exif_preview( $output ), 'Exif preview survived' );
		$this->assertSame( filesize( $output ) - 8, unpack( 'V', substr( file_get_contents( $output ), 4, 4 ) )[1], 'RIFF size is wrong' );
	}

	/** @dataProvider engines */
	public function test_quality_setting_reaches_the_encoder( string $engine ) {
		global $ime_options;

		$this->use_engine( $engine );
		$source = $this->create_jpeg();

		$ime_options['quality']['quality'] = 95;
		$high                              = strlen( file_get_contents( $this->resize( $source, 100, 50, false ) ) );

		$ime_options['quality']['quality'] = 10;
		$low                               = strlen( file_get_contents( $this->resize( $source, 100, 50, false ) ) );

		$this->assertLessThan( $high, $low );
	}

	/** @dataProvider engines */
	public function test_metadata_uses_the_rotated_dimensions( string $engine ) {
		global $ime_image_sizes, $ime_image_file;

		$this->use_engine( $engine );

		$source = $this->create_jpeg( 6 );
		$id     = self::factory()->attachment->create_object(
			[
				'file'           => $source,
				'post_mime_type' => 'image/jpeg',
			]
		);

		$ime_image_file  = $source;
		$ime_image_sizes = [
			'thumbnail' => [
				'width'  => 100,
				'height' => 100,
				'crop'   => false,
			],
		];

		$metadata = ime_filter_attachment_metadata( [], $id );

		$this->assertSame( 100, $metadata['sizes']['thumbnail']['width'] );
		$this->assertSame( 50, $metadata['sizes']['thumbnail']['height'] );
		$this->assertSame( 'IME', $metadata['image-converter']['thumbnail'] );
	}

	private function resize( string $source, int $width, int $height, bool $crop, string $resize_mode = 'quality' ): string {
		$output = $this->fixture_dir() . "/output-{$width}x{$height}.jpg";

		$this->assertTrue( (bool) ime_im_resize( $source, $output, $width, $height, $crop, $resize_mode ) );

		return $output;
	}
}
