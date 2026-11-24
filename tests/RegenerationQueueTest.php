<?php

/**
 * The AJAX endpoints and the resumable regeneration queue.
 *
 * @group ajax
 */
class RegenerationQueueTest extends WP_Ajax_UnitTestCase {

	use ImageFixtures;

	private const ACTIONS = [
		'ime_test_im_path'  => 'ime_ajax_test_im_path',
		'ime_process_image' => 'ime_ajax_process_image',
		'ime_regen_start'   => 'ime_ajax_regen_start',
		'ime_regen_batch'   => 'ime_ajax_regen_batch',
		'ime_regen_cancel'  => 'ime_ajax_regen_cancel',
		'ime_regen_state'   => 'ime_ajax_regen_state',
	];

	/** @var int[] */
	private $attachments = [];

	/** @var mixed */
	private $original_options;

	public function set_up() {
		parent::set_up();

		global $ime_options;
		$this->original_options = $ime_options;
		ime_setup_options();

		// These are registered on admin_init, which does not run in the suite.
		foreach ( self::ACTIONS as $action => $handler ) {
			add_action( 'wp_ajax_' . $action, $handler );
		}

		$this->_setRole( 'administrator' );
		ime_regen_queue_clear();
	}

	public function tear_down() {
		global $ime_options, $ime_image_sizes, $ime_image_file, $ime_failed_sizes;

		foreach ( $this->attachments as $id ) {
			wp_delete_attachment( $id, true );
		}

		$this->remove_fixture_dir();
		ime_regen_queue_clear();

		$ime_options      = $this->original_options;
		$ime_image_sizes  = null;
		$ime_image_file   = null;
		$ime_failed_sizes = [];
		$_REQUEST         = [];
		$_POST            = [];

		parent::tear_down();
	}

	public function actions(): array {
		$cases = [];

		foreach ( array_keys( self::ACTIONS ) as $action ) {
			$cases[ $action ] = [ $action ];
		}

		return $cases;
	}

	/** @dataProvider actions */
	public function test_endpoint_rejects_a_user_who_cannot_manage_options( string $action ) {
		$this->_setRole( 'editor' );

		$response = $this->ajax( $action );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( 'permission', $response['data']['message'] );
	}

	/** @dataProvider actions */
	public function test_endpoint_rejects_an_invalid_nonce( string $action ) {
		$response = $this->ajax( $action, [ 'ime_nonce' => 'invalid' ] );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( 'permission', $response['data']['message'] );
	}

	public function test_rejected_request_does_not_touch_a_running_queue() {
		$queue = $this->seed_queue();
		$this->_setRole( 'editor' );

		$this->ajax( 'ime_regen_cancel' );

		$this->assertSame( $queue['id'], get_option( IME_REGEN_OPTION )['id'] );
	}

	public function test_start_creates_a_queue_with_only_known_sizes() {
		$this->upload();

		$response = $this->ajax( 'ime_regen_start', [ 'sizes' => 'thumbnail|not_a_size' ] );
		$queue    = get_option( IME_REGEN_OPTION );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 1, $response['data']['total'] );
		$this->assertSame( [ 'thumbnail' ], $queue['sizes'] );
		$this->assertSame( IME_REGEN_BATCH_START, $queue['batch'] );
	}

	public function test_start_without_a_valid_size_is_an_error() {
		$this->upload();

		$response = $this->ajax( 'ime_regen_start', [ 'sizes' => 'not_a_size' ] );

		$this->assertFalse( $response['success'] );
		$this->assertFalse( get_option( IME_REGEN_OPTION ) );
	}

	public function test_start_without_images_is_an_error() {
		$response = $this->ajax( 'ime_regen_start', [ 'sizes' => 'thumbnail' ] );

		$this->assertFalse( $response['success'] );
		$this->assertFalse( get_option( IME_REGEN_OPTION ) );
	}

	public function test_queue_is_not_autoloaded() {
		global $wpdb;

		$this->seed_queue();

		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM $wpdb->options WHERE option_name = %s", IME_REGEN_OPTION ) );

		$this->assertContains( $autoload, [ 'no', 'off' ] );
	}

	public function test_batch_finishes_the_run_and_clears_the_queue() {
		$id = $this->upload();
		$this->ajax( 'ime_regen_start', [ 'sizes' => 'thumbnail', 'force' => 1 ] );

		$response = $this->ajax( 'ime_regen_batch' );

		$this->assertTrue( $response['data']['finished'] );
		$this->assertSame( 1, $response['data']['done'] );
		$this->assertSame( 0, $response['data']['failed_count'] );
		$this->assertSame( 'IME', wp_get_attachment_metadata( $id )['image-converter']['thumbnail'] );
		$this->assertFalse( get_option( IME_REGEN_OPTION ) );
	}

	public function test_interrupted_run_resumes_at_its_offset() {
		$first  = $this->upload();
		$second = $this->upload();

		$this->assertSame( [ $first, $second ], ime_regen_next_ids( 0, 2 ) );

		$this->seed_queue(
			[
				'offset' => 1,
				'total'  => 2,
				'batch'  => 1,
			]
		);

		$touched = [];
		add_filter(
			'wp_update_attachment_metadata',
			static function ( $metadata, $id ) use ( &$touched ) {
				$touched[] = $id;
				return $metadata;
			},
			10,
			2
		);

		$response = $this->ajax( 'ime_regen_batch' );

		$this->assertSame( 2, $response['data']['done'] );
		$this->assertSame( [ $second ], array_values( array_unique( $touched ) ) );
	}

	public function test_failed_image_is_recorded_and_the_run_continues() {
		$broken = $this->upload();
		$fine   = $this->upload();
		wp_delete_file( wp_get_original_image_path( $broken ) );

		$this->seed_queue( [ 'total' => 2 ] );

		$response = $this->ajax( 'ime_regen_batch' );

		$this->assertSame( 2, $response['data']['done'] );
		$this->assertSame( 1, $response['data']['failed_count'] );
		$this->assertSame( $broken, $response['data']['failed'][0]['id'] ?? null, wp_json_encode( $response ) );
		$this->assertArrayHasKey( 'thumbnail', wp_get_attachment_metadata( $fine )['sizes'] ?? [] );
	}

	public function test_failure_list_is_capped_while_the_count_continues() {
		$broken = $this->upload();
		wp_delete_file( wp_get_original_image_path( $broken ) );

		$this->seed_queue(
			[
				'failed'       => array_fill( 0, IME_REGEN_FAILED_CAP, [ 'id' => 1, 'title' => 'x', 'error' => 'x' ] ),
				'failed_count' => IME_REGEN_FAILED_CAP,
			]
		);

		$response = $this->ajax( 'ime_regen_batch' );

		$this->assertCount( IME_REGEN_FAILED_CAP, $response['data']['failed'] );
		$this->assertSame( IME_REGEN_FAILED_CAP + 1, $response['data']['failed_count'] );
	}

	public function test_batch_refreshes_the_idle_timer() {
		$this->upload();
		$this->upload();
		$this->seed_queue(
			[
				'total'   => 2,
				'batch'   => 1,
				'updated' => time() - HOUR_IN_SECONDS,
			]
		);

		$this->ajax( 'ime_regen_batch' );

		$this->assertGreaterThan( time() - 60, get_option( IME_REGEN_OPTION )['updated'] );
	}

	public function test_batch_from_a_stale_tab_does_not_overwrite_a_newer_run() {
		global $wpdb;

		$this->upload();
		$this->seed_queue( [ 'id' => 'old-run' ] );

		$newer = $this->queue( [ 'id' => 'new-run' ] );

		// Written straight to the table, as a concurrent request would: this
		// request's options cache must not see it unless the guard bypasses it.
		add_action(
			'ime_after_resize',
			static function () use ( $wpdb, $newer ) {
				$wpdb->update( $wpdb->options, [ 'option_value' => maybe_serialize( $newer ) ], [ 'option_name' => IME_REGEN_OPTION ] );
			}
		);

		$response = $this->ajax( 'ime_regen_batch' );

		$this->assertTrue( $response['data']['cancelled'] );
		$this->assertSame( 'new-run', ime_regen_queue_get_fresh()['id'] );
	}

	public function test_batch_without_a_queue_reports_no_queue() {
		$response = $this->ajax( 'ime_regen_batch' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'no_queue', $response['data']['code'] );
	}

	public function test_cancel_clears_the_queue() {
		$this->seed_queue();

		$response = $this->ajax( 'ime_regen_cancel' );

		$this->assertTrue( $response['data']['cancelled'] );
		$this->assertFalse( get_option( IME_REGEN_OPTION ) );
	}

	public function test_state_reports_a_running_queue() {
		$queue = $this->seed_queue( [ 'offset' => 3, 'total' => 9 ] );

		$data = $this->ajax( 'ime_regen_state' )['data'];

		$this->assertTrue( $data['running'] );
		$this->assertSame( $queue['id'], $data['run_id'] );
		$this->assertSame( 3, $data['done'] );
		$this->assertSame( 9, $data['total'] );
	}

	public function test_state_reports_no_run() {
		$this->assertFalse( $this->ajax( 'ime_regen_state' )['data']['running'] );
	}

	public function test_queue_idle_past_the_ttl_is_deleted() {
		$this->seed_queue( [ 'updated' => time() - IME_REGEN_TTL - 1 ] );

		$this->assertNull( ime_regen_queue_get() );
		$this->assertFalse( get_option( IME_REGEN_OPTION ) );
	}

	public function test_long_run_with_recent_activity_survives_the_ttl() {
		$this->seed_queue(
			[
				'started' => time() - ( 3 * IME_REGEN_TTL ),
				'updated' => time(),
			]
		);

		$this->assertNotNull( ime_regen_queue_get() );
	}

	public function test_queue_without_updated_falls_back_to_started() {
		$queue = $this->queue( [ 'started' => time() - IME_REGEN_TTL - 1 ] );
		unset( $queue['updated'] );
		ime_regen_queue_save( $queue );

		$this->assertNull( ime_regen_queue_get() );
	}

	public function test_fresh_read_sees_a_write_from_another_request() {
		global $wpdb;

		$this->seed_queue( [ 'id' => 'before' ] );
		get_option( IME_REGEN_OPTION );

		$wpdb->update(
			$wpdb->options,
			[ 'option_value' => maybe_serialize( $this->queue( [ 'id' => 'after' ] ) ) ],
			[ 'option_name' => IME_REGEN_OPTION ]
		);

		$this->assertSame( 'before', ime_regen_queue_get()['id'] );
		$this->assertSame( 'after', ime_regen_queue_get_fresh()['id'] );
	}

	public function test_image_count_leaves_out_svg_and_other_files_but_not_any_status() {
		$image = $this->upload();
		wp_update_post( [ 'ID' => $image, 'post_status' => 'private' ] );

		self::factory()->attachment->create_object( [ 'file' => 'a.svg', 'post_mime_type' => 'image/svg+xml' ] );
		self::factory()->attachment->create_object( [ 'file' => 'a.pdf', 'post_mime_type' => 'application/pdf' ] );

		$this->assertSame( 1, ime_regen_count_images() );
		$this->assertSame( [ $image ], ime_regen_next_ids( 0, 10 ) );
	}

	/**
	 * @dataProvider batch_sizes
	 */
	public function test_next_batch_size( int $current, float $elapsed, int $expected ) {
		$this->assertSame( $expected, ime_regen_next_batch_size( $current, $elapsed ) );
	}

	public function batch_sizes(): array {
		return [
			'fast doubles'           => [ 5, 4.9, 10 ],
			'exactly 5s holds'       => [ 5, 5.0, 5 ],
			'exactly 15s holds'      => [ 5, 15.0, 5 ],
			'slow halves'            => [ 10, 15.1, 5 ],
			'odd size rounds down'   => [ 5, 20.0, 2 ],
			'never above the max'    => [ 20, 1.0, 25 ],
			'never below the min'    => [ 1, 60.0, 1 ],
		];
	}

	public function test_uninstall_removes_the_queue() {
		$this->seed_queue();

		ime_uninstall();

		$this->assertFalse( get_option( IME_REGEN_OPTION ) );
	}

	private function ajax( string $action, array $params = [] ): array {
		$_REQUEST = array_merge( [ 'ime_nonce' => wp_create_nonce( 'ime-admin-nonce' ) ], $params );
		$_POST    = $_REQUEST;

		$this->_last_response = '';

		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}

		$response = json_decode( $this->_last_response, true );
		$this->assertIsArray( $response, "{$action} did not answer with JSON: {$this->_last_response}" );

		return $response;
	}

	private function queue( array $overrides = [] ): array {
		return array_merge(
			[
				'id'           => wp_generate_uuid4(),
				'sizes'        => [ 'thumbnail' ],
				'force'        => true,
				'offset'       => 0,
				'total'        => 1,
				'failed'       => [],
				'failed_count' => 0,
				'batch'        => IME_REGEN_BATCH_START,
				'started'      => time(),
				'updated'      => time(),
			],
			$overrides
		);
	}

	private function seed_queue( array $overrides = [] ): array {
		$queue = $this->queue( $overrides );
		ime_regen_queue_save( $queue );

		return $queue;
	}

	private function upload(): int {
		$id = self::factory()->attachment->create_upload_object( $this->create_jpeg() );

		$this->attachments[] = $id;

		return $id;
	}
}
