<?php

/**
 * Developers can add their own operations to a resize: a filter on the
 * command-line options, and an action on the Imagick or Gmagick object.
 */
class ExtensionHooksTest extends WP_UnitTestCase {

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
		global $ime_options;

		remove_all_filters( 'ime_cli_args' );
		remove_all_actions( 'ime_before_write_image' );
		$this->remove_fixture_dir();

		$ime_options = $this->original_options;

		parent::tear_down();
	}

	public function command_line_engines(): array {
		return [
			'cli'            => [ 'cli' ],
			'graphicsmagick' => [ 'graphicsmagick' ],
		];
	}

	public function extension_engines(): array {
		return [
			'php'     => [ 'php' ],
			'gmagick' => [ 'gmagick' ],
		];
	}

	/** @dataProvider command_line_engines */
	public function test_cli_args_filter_adds_operations( string $engine ) {
		$this->use_engine( $engine );

		add_filter(
			'ime_cli_args',
			function ( $args ) {
				return array_merge( $args, [ '-rotate', '90' ] );
			}
		);

		$output = $this->resize();

		$this->assertSame( [ 50, 100 ], array_slice( getimagesize( $output ), 0, 2 ) );
	}

	/** @dataProvider command_line_engines */
	public function test_cli_args_filter_receives_options_and_context( string $engine ) {
		$this->use_engine( $engine );

		$received = null;
		add_filter(
			'ime_cli_args',
			function ( $args, $context ) use ( &$received ) {
				$received = [ $args, $context ];

				return $args;
			},
			10,
			2
		);

		$source = $this->create_jpeg();
		$output = $this->resize( $source );

		list( $args, $context ) = $received;

		$this->assertContains( '-resize', $args );
		$this->assertNotContains( $source, $args );
		$this->assertNotContains( $output, $args );
		$this->assertSame( $engine, $context['engine'] );
		$this->assertSame( $source, $context['source'] );
		$this->assertSame( $output, $context['destination'] );
		$this->assertSame( 100, $context['width'] );
		$this->assertSame( 50, $context['height'] );
		$this->assertFalse( $context['crop'] );
		$this->assertSame( 'quality', $context['resize_mode'] );
	}

	/** @dataProvider command_line_engines */
	public function test_cli_args_filter_returning_garbage_is_ignored( string $engine ) {
		$this->use_engine( $engine );

		add_filter( 'ime_cli_args', '__return_null' );

		$output = $this->resize();

		$this->assertSame( [ 100, 50 ], array_slice( getimagesize( $output ), 0, 2 ) );
	}

	/** @dataProvider extension_engines */
	public function test_before_write_action_can_change_the_image( string $engine ) {
		$this->use_engine( $engine );

		$received = null;
		add_action(
			'ime_before_write_image',
			function ( $image, $context ) use ( &$received ) {
				$received = $context;
				$image->rotateimage( '#000000', 90 );
			},
			10,
			2
		);

		$output = $this->resize();

		$this->assertSame( [ 50, 100 ], array_slice( getimagesize( $output ), 0, 2 ) );
		$this->assertSame( $engine, $received['engine'] );
		$this->assertSame( $output, $received['destination'] );
	}

	private function resize( ?string $source = null ): string {
		$output = $this->fixture_dir() . '/output-100x50.jpg';

		$this->assertTrue( (bool) ime_im_resize( $source ?? $this->create_jpeg(), $output, 100, 50, false ) );

		return $output;
	}
}
