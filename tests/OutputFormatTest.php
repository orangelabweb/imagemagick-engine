<?php

/**
 * Sub-sizes follow core's image_editor_output_format mapping, so a site that
 * converts uploads to another format gets the same format for the sizes this
 * plugin makes as for the sizes core makes.
 */
class OutputFormatTest extends WP_UnitTestCase {

	use ImageFixtures;
	use SelectsEngines;

	/** @var mixed */
	private $original_options;

	/** @var array<string, string> */
	private $output_format = [];

	public function set_up() {
		parent::set_up();

		global $ime_options;
		$this->original_options = $ime_options;
		ime_setup_options();

		// Modern Image Formats maps JPEG to AVIF by default; these tests set
		// the mapping themselves.
		remove_filter( 'image_editor_output_format', 'webp_uploads_filter_image_editor_output_format' );
		add_filter( 'image_editor_output_format', [ $this, 'filter_output_format' ] );
	}

	public function tear_down() {
		global $ime_options, $ime_image_sizes, $ime_image_file, $ime_failed_sizes;

		remove_filter( 'image_editor_output_format', [ $this, 'filter_output_format' ] );
		if ( function_exists( 'webp_uploads_filter_image_editor_output_format' ) ) {
			add_filter( 'image_editor_output_format', 'webp_uploads_filter_image_editor_output_format', 10, 3 );
		}
		$this->remove_fixture_dir();

		$ime_options      = $this->original_options;
		$ime_image_sizes  = null;
		$ime_image_file   = null;
		$ime_failed_sizes = [];

		parent::tear_down();
	}

	public function filter_output_format( $formats ): array {
		return array_merge( (array) $formats, $this->output_format );
	}

	/** @dataProvider engines */
	public function test_sizes_keep_the_source_format_without_a_mapping( string $engine ) {
		$this->use_engine( $engine );

		$size = $this->generate_thumbnail();

		$this->assertStringEndsWith( '.jpg', $size['file'] );
		$this->assertSame( 'image/jpeg', $size['mime-type'] );
	}

	/** @dataProvider engines */
	public function test_sizes_are_written_in_the_mapped_format( string $engine ) {
		$this->use_engine( $engine );
		$this->output_format = [ 'image/jpeg' => 'image/webp' ];

		$size = $this->generate_thumbnail();
		$path = $this->fixture_dir() . '/' . $size['file'];

		$this->assertStringEndsWith( '.webp', $size['file'] );
		$this->assertSame( 'image/webp', $size['mime-type'] );
		$this->assertSame( 'image/webp', wp_getimagesize( $path )['mime'] );
		$this->assertSame( wp_filesize( $path ), $size['filesize'] );
		$this->assertSame( [ 100, 50 ], [ $size['width'], $size['height'] ] );
	}

	/** @dataProvider engines */
	public function test_a_format_the_engine_cannot_write_falls_back_to_the_source_format( string $engine ) {
		$this->use_engine( $engine );
		$this->output_format = [ 'image/jpeg' => 'image/x-ime-unknown' ];

		$size = $this->generate_thumbnail();

		$this->assertStringEndsWith( '.jpg', $size['file'] );
		$this->assertSame( 'image/jpeg', $size['mime-type'] );
	}

	/** @dataProvider engines */
	public function test_engine_reports_which_formats_it_can_write( string $engine ) {
		$this->use_engine( $engine );

		$this->assertTrue( ime_engine_can_write( 'image/jpeg' ) );
		$this->assertTrue( ime_engine_can_write( 'image/webp' ) );
		$this->assertFalse( ime_engine_can_write( 'image/x-ime-unknown' ) );
	}

	/** @dataProvider engines */
	public function test_engine_answer_for_avif_matches_what_it_can_write( string $engine ) {
		$this->use_engine( $engine );

		// GraphicsMagick without an AVIF encoder writes a JPEG named .avif and
		// exits 0, so only the bytes tell whether the engine wrote AVIF.
		$output  = $this->fixture_dir() . '/output.avif';
		$written = ime_im_resize( $this->create_jpeg(), $output, 100, 50, false )
			&& 'image/avif' === wp_get_image_mime( $output );

		$this->assertSame( $written, ime_engine_can_write( 'image/avif' ) );
	}

	/** @dataProvider engines */
	public function test_quality_setting_reaches_the_webp_encoder( string $engine ) {
		global $ime_options;

		$this->use_engine( $engine );
		$source = $this->create_jpeg();
		$output = $this->fixture_dir() . '/output.webp';

		$ime_options['quality']['quality'] = 95;
		$this->assertTrue( (bool) ime_im_resize( $source, $output, 100, 50, false ) );
		$high = filesize( $output );

		clearstatcache();

		$ime_options['quality']['quality'] = 10;
		$this->assertTrue( (bool) ime_im_resize( $source, $output, 100, 50, false ) );
		$low = filesize( $output );

		$this->assertLessThan( $high, $low );
	}

	private function generate_thumbnail(): array {
		global $ime_image_sizes, $ime_image_file;

		$source = $this->create_jpeg();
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

		$this->assertArrayHasKey( 'thumbnail', $metadata['sizes'] ?? [] );

		return $metadata['sizes']['thumbnail'];
	}
}
