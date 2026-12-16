<?php

/**
 * ime_exif_remove_thumbnail() on hand-built TIFF blocks, so every layout the
 * function decides on can be set up exactly.
 */
class ExifThumbnailTest extends WP_UnitTestCase {

	const PREVIEW = 'preview-bytes-preview-bytes';

	public function test_cuts_a_trailing_preview_and_keeps_the_rest() {
		$block  = $this->block( 'II', true );
		$result = ime_exif_remove_thumbnail( "Exif\0\0" . $block );

		$this->assertSame( "Exif\0\0" . substr( $this->without_link( $block, 'II' ), 0, 92 ), $result );
		$this->assertStringNotContainsString( self::PREVIEW, $result );
	}

	public function test_reads_big_endian_blocks() {
		$block = $this->block( 'MM', true );

		$this->assertSame( substr( $this->without_link( $block, 'MM' ), 0, 92 ), ime_exif_remove_thumbnail( $block ) );
	}

	public function test_only_unlinks_a_preview_that_sits_before_other_data() {
		$block  = $this->block( 'II', false );
		$result = ime_exif_remove_thumbnail( $block );

		$this->assertSame( $this->without_link( $block, 'II' ), $result );
	}

	public function test_leaves_a_block_without_preview_alone() {
		$block = substr( $this->without_link( $this->block( 'II', true ), 'II' ), 0, 92 );

		$this->assertSame( $block, ime_exif_remove_thumbnail( $block ) );
	}

	public function test_leaves_unparseable_input_alone() {
		foreach ( [ '', 'Exif', "Exif\0\0XX", "II*\0" . pack( 'V', 4000 ), null ] as $input ) {
			$this->assertSame( $input, ime_exif_remove_thumbnail( $input ) );
		}
	}

	public function test_cuts_at_ifd1_when_the_preview_offset_points_outside() {
		$block = $this->block( 'II', true );
		$block = substr_replace( $block, pack( 'V', 5000 ), 92 + 2 + 8, 4 );

		$this->assertSame( substr( $this->without_link( $block, 'II' ), 0, 92 ), ime_exif_remove_thumbnail( $block ) );
	}

	/**
	 * IFD0 (Orientation, GPS pointer) at 8, the GPS IFD at 38 with its
	 * rationals at 68, and IFD1 with the preview either after all of that
	 * ($trailing) or at 92 with the GPS data moved behind it.
	 */
	private function block( string $order, bool $trailing ): string {
		list( $s, $l ) = 'II' === $order ? [ 'v', 'V' ] : [ 'n', 'N' ];

		$preview_len = strlen( self::PREVIEW );
		if ( $trailing ) {
			list( $gps, $rationals, $ifd1, $preview ) = [ 38, 68, 92, 122 ];
		} else {
			list( $ifd1, $preview ) = [ 38, 68 ];
			$gps                    = $preview + $preview_len;
			$rationals              = $gps + 30;
		}

		$parts = [
			8          => pack( $s, 2 ) . pack( $s . $s . $l, 0x0112, 3, 1 ) . pack( $s . $s, 6, 0 )
				. pack( $s . $s . $l . $l, 0x8825, 4, 1, $gps ) . pack( $l, $ifd1 ),
			$gps       => pack( $s, 1 ) . pack( $s . $s . $l . $l, 2, 5, 3, $rationals ) . pack( $l, 0 ) . str_repeat( "\0", 12 ),
			$rationals => pack( $l . '*', 57, 1, 42, 1, 0, 1 ),
			$ifd1      => pack( $s, 2 ) . pack( $s . $s . $l . $l, 0x0201, 4, 1, $preview )
				. pack( $s . $s . $l . $l, 0x0202, 4, 1, $preview_len ) . pack( $l, 0 ),
			$preview   => self::PREVIEW,
		];
		ksort( $parts );

		$block = $order . ( 'II' === $order ? "*\0" : "\0*" ) . pack( $l, 8 );
		foreach ( $parts as $offset => $bytes ) {
			$block = str_pad( $block, $offset, "\0" ) . $bytes;
		}

		return $block;
	}

	/** The block with IFD0's link to IFD1 set to zero. */
	private function without_link( string $block, string $order ): string {
		return substr_replace( $block, pack( 'II' === $order ? 'V' : 'N', 0 ), 8 + 2 + 24, 4 );
	}
}
