<?php
/**
 * Integration tests for the settings REST API.
 *
 * Covers permission enforcement (manage_options) and the GET/POST round-trip
 * against the real REST dispatcher.
 *
 * @package Mudrava\ComingSoon
 */

final class RestTest extends WP_UnitTestCase {

	private const NS = 'mudrava/coming-soon/v1';

	public function set_up(): void {
		parent::set_up();
		/*
		 * Register routes exactly as the plugin does in production (hooked on
		 * rest_api_init) and fire the action. Registering outside the action
		 * would trip WP's _doing_it_wrong notice; the test framework snapshots
		 * and restores $wp_filter, so this does not leak between tests.
		 */
		$settings = Mudrava_Coming_Soon_Settings::get_instance();
		add_action( 'rest_api_init', [ $settings, 'register_rest_routes' ] );
		do_action( 'rest_api_init' );
	}

	public function tear_down(): void {
		delete_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );
		$s = Mudrava_Coming_Soon_Settings::get_instance();
		$ref = new ReflectionClass( $s );
		if ( $ref->hasProperty( 'cache' ) ) {
			$p = $ref->getProperty( 'cache' );
			$p->setAccessible( true );
			$p->setValue( $s, null );
		}
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function as_role( string $role ): int {
		$id = self::factory()->user->create( [ 'role' => $role ] );
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * Build a POST request with a JSON body. WP_REST_Request has no
	 * set_json_params(); get_json_params() parses the raw body, which requires
	 * a JSON Content-Type header.
	 */
	private function json_post( array $params ): WP_REST_Request {
		$request = new WP_REST_Request( 'POST', '/' . self::NS . '/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $params ) );
		return $request;
	}

	// ----------------------------------------------------------------//
	// Permission callback (direct)
	// ----------------------------------------------------------------//

	public function test_permission_check_admin() {
		$this->as_role( 'administrator' );
		$this->assertTrue( Mudrava_Coming_Soon_Settings::get_instance()->rest_permissions_check() );
	}

	public function test_permission_check_subscriber_denied() {
		$this->as_role( 'subscriber' );
		$this->assertFalse( Mudrava_Coming_Soon_Settings::get_instance()->rest_permissions_check() );
	}

	public function test_permission_check_anonymous_denied() {
		wp_set_current_user( 0 );
		$this->assertFalse( Mudrava_Coming_Soon_Settings::get_instance()->rest_permissions_check() );
	}

	// ----------------------------------------------------------------//
	// GET round-trip
	// ----------------------------------------------------------------//

	public function test_get_settings_as_admin_returns_200() {
		$this->as_role( 'administrator' );
		$request = new WP_REST_Request( 'GET', '/' . self::NS . '/settings' );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertArrayHasKey( 'enabled', $data );
		$this->assertArrayHasKey( 'show_admin_bar', $data );
	}

	public function test_get_settings_as_subscriber_is_rejected() {
		$this->as_role( 'subscriber' );
		$request = new WP_REST_Request( 'GET', '/' . self::NS . '/settings' );
		$response = rest_do_request( $request );
		$this->assertGreaterThanOrEqual( 400, $response->get_status(), 'subscriber must be rejected' );
	}

	public function test_get_settings_anonymous_is_rejected() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'GET', '/' . self::NS . '/settings' );
		$response = rest_do_request( $request );
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
	}

	// ----------------------------------------------------------------//
	// POST round-trip
	// ----------------------------------------------------------------//

	public function test_post_settings_as_admin_persists() {
		$this->as_role( 'administrator' );
		$request = $this->json_post( [ 'page_title' => 'Launch Soon!', 'enabled' => true ] );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );

		$stored = get_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );
		$this->assertSame( 'Launch Soon!', $stored['page_title'] );
		$this->assertTrue( $stored['enabled'] );
	}

	public function test_post_partial_update_keeps_other_keys() {
		$this->as_role( 'administrator' );
		// Seed a value.
		Mudrava_Coming_Soon_Settings::get_instance()->save( array_merge(
			Mudrava_Coming_Soon_Settings::get_defaults(),
			[ 'page_title' => 'Keep Me', 'meta_description' => 'desc' ]
		) );

		$request = $this->json_post( [ 'page_title' => 'Changed' ] );
		rest_do_request( $request );

		$stored = get_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );
		$this->assertSame( 'Changed', $stored['page_title'] );
		$this->assertSame( 'desc', $stored['meta_description'], 'absent key retains its value' );
	}

	public function test_post_as_subscriber_is_rejected() {
		$this->as_role( 'subscriber' );
		$request = $this->json_post( [ 'enabled' => true ] );
		$response = rest_do_request( $request );
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );

		$stored = get_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );
		$enabled = is_array( $stored ) ? ( $stored['enabled'] ?? null ) : null;
		$this->assertNotSame( true, $enabled, 'subscriber must not be able to enable' );
	}
}