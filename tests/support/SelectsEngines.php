<?php

/**
 * Engine selection shared by the tests that run once per engine.
 *
 * An unavailable engine is skipped, unless it is listed in
 * IME_TESTS_REQUIRE_ENGINES, which CI sets so an engine cannot silently drop out.
 */
trait SelectsEngines {

	public function engines(): array {
		return [
			'php'            => [ 'php' ],
			'gmagick'        => [ 'gmagick' ],
			'cli'            => [ 'cli' ],
			'graphicsmagick' => [ 'graphicsmagick' ],
		];
	}

	private function use_engine( string $engine ): void {
		global $ime_options;

		$ime_options['mode'] = $engine;

		if ( ime_mode_valid( $engine ) ) {
			return;
		}

		$required = array_filter( explode( ',', (string) getenv( 'IME_TESTS_REQUIRE_ENGINES' ) ) );

		if ( in_array( $engine, $required, true ) ) {
			$this->fail( "Engine {$engine} is required in this run but is not available." );
		}

		$this->markTestSkipped( "Engine {$engine} is not available." );
	}
}
