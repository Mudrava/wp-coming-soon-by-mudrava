<?php
/**
 * Integration tests for Mudrava_Coming_Soon_Settings sanitization + storage.
 *
 * Exercises the private sanitizers via reflection (deterministic, no REST/nonce
 * coupling) and the public storage API. Covers SEC-03 (IP/CIDR), SEC-09
 * (background_position), SEC-04 (token regeneration), BUG-01 (show_admin_bar),
 * BUG-22 (hex normalization), BUG-03 (launch_date).
 *
 * @package Mudrava\ComingSoon
 */

final class SettingsTest extends WP_UnitTestCase {

	private function instance(): Mudrava_Coming_Soon_Settings {
		return Mudrava_Coming_Soon_Settings::get_instance();
	}

	private function sanitize( array $input, ?array $current = null ): array {
		$s = $this->instance();
		$m = new ReflectionMethod( $s, 'sanitize_settings' );
		$m->setAccessible( true );
		return $m->invoke( $s, $input, $current ?? $s->get_all() );
	}

	private function call_private( string $method, array $args ) {
		$s = $this->instance();
		$m = new ReflectionMethod( $s, $method );
		$m->setAccessible( true );
		return $m->invokeArgs( $s, $args );
	}

	public function tear_down(): void {
		delete_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );
		$s = $this->instance();
		$ref = new ReflectionClass( $s );
		if ( $ref->hasProperty( 'cache' ) ) {
			$p = $ref->getProperty( 'cache' );
			$p->setAccessible( true );
			$p->setValue( $s, null );
		}
		parent::tear_down();
	}

	// ----------------------------------------------------------------//
	// Defaults
	// ----------------------------------------------------------------//

	public function test_defaults_contains_expected_keys() {
		$d = Mudrava_Coming_Soon_Settings::get_defaults();
		foreach ( [
			'enabled', 'use_launch_date', 'launch_date', 'page_title', 'retry_after',
			'bypass_roles', 'ip_whitelist', 'trust_proxy_headers', 'preview_token',
			'custom_css', 'background_color', 'background_size', 'background_position',
			'social_links', 'show_admin_bar',
		] as $key ) {
			$this->assertArrayHasKey( $key, $d, "defaults missing key: $key" );
		}
		$this->assertTrue( $d['show_admin_bar'], 'show_admin_bar defaults true' );
		$this->assertFalse( $d['trust_proxy_headers'], 'trust_proxy_headers defaults false' );
		$this->assertArrayNotHasKey( 'show_admin_notice', $d, 'dead show_admin_notice key must be gone' );
	}

	// ----------------------------------------------------------------//
	// SEC-03: IP whitelist sanitization
	// ----------------------------------------------------------------//

	public function test_sanitize_ip_list_accepts_valid() {
		$out = $this->call_private( 'sanitize_ip_list', [ [ '8.8.8.8', '10.0.0.0/8', '2001:db8::/32', '192.168.1.1' ] ] );
		$this->assertSame( [ '8.8.8.8', '10.0.0.0/8', '2001:db8::/32', '192.168.1.1' ], $out );
	}

	public function test_sanitize_ip_list_rejects_garbage() {
		$out = $this->call_private( 'sanitize_ip_list', [
			[ 'abc/99', '1.2.3.4/33', '999.1.1.1/24', '2001:db8::/200', '', 'not-an-ip', '1.2.3.4/999' ],
		] );
		$this->assertSame( [], $out, 'all garbage must be rejected' );
	}

	public function test_sanitize_ip_list_dedups_and_reindexes() {
		$out = $this->call_private( 'sanitize_ip_list', [ [ '8.8.8.8', '8.8.8.8', '8.8.4.4' ] ] );
		$this->assertSame( [ '8.8.8.8', '8.8.4.4' ], $out );
		$this->assertSame( [ 0, 1 ], array_keys( $out ), 'keys must be reindexed (array_values)' );
	}

	public function test_sanitize_ip_list_via_rest_input() {
		$out = $this->sanitize( [ 'ip_whitelist' => [ '10.0.0.0/33', '8.8.8.8' ] ] );
		$this->assertSame( [ '8.8.8.8' ], $out['ip_whitelist'] );
	}

	// ----------------------------------------------------------------//
	// SEC-09: background_position validation
	// ----------------------------------------------------------------//

	public function test_background_position_accepts_safe_values() {
		$this->assertSame( 'center center', $this->call_private( 'sanitize_background_position', [ 'center center' ] ) );
		$this->assertSame( 'top left', $this->call_private( 'sanitize_background_position', [ 'top left' ] ) );
		$this->assertSame( '50% 50%', $this->call_private( 'sanitize_background_position', [ '50% 50%' ] ) );
	}

	public function test_background_position_rejects_css_injection() {
		$this->assertSame( '', $this->call_private( 'sanitize_background_position', [ 'center; } body { display:none } /*' ] ) );
		$this->assertSame( '', $this->call_private( 'sanitize_background_position', [ 'url(javascript:alert(1))' ] ) );
		$this->assertSame( '', $this->call_private( 'sanitize_background_position', [ 'x}</style><script>' ] ) );
	}

	public function test_invalid_position_keeps_current_via_sanitize() {
		$current = Mudrava_Coming_Soon_Settings::get_defaults();
		$current['background_position'] = 'top left';
		$out = $this->sanitize( [ 'background_position' => 'evil; }' ], $current );
		$this->assertSame( 'top left', $out['background_position'], 'invalid position keeps current' );
	}

	// ----------------------------------------------------------------//
	// BUG-22: hex normalization (3-digit -> 6-digit)
	// ----------------------------------------------------------------//

	public function test_normalize_hex_color() {
		$this->assertSame( '#ff0000', $this->call_private( 'normalize_hex_color', [ '#f00' ] ) );
		$this->assertSame( '#abcdef', $this->call_private( 'normalize_hex_color', [ '#abcdef' ] ) );
		$this->assertSame( '#ABCDEF', $this->call_private( 'normalize_hex_color', [ '#ABCDEF' ] ) );
		$this->assertNull( $this->call_private( 'normalize_hex_color', [ 'red' ] ) );
		$this->assertNull( $this->call_private( 'normalize_hex_color', [ '#12' ] ) );
		$this->assertNull( $this->call_private( 'normalize_hex_color', [ '' ] ) );
	}

	public function test_background_color_normalized_to_6_digits() {
		$out = $this->sanitize( [ 'background_color' => '#f00' ] );
		$this->assertSame( '#ff0000', $out['background_color'] );
	}

	// ----------------------------------------------------------------//
	// BUG-01: show_admin_bar + trust_proxy_headers booleans
	// ----------------------------------------------------------------//

	public function test_show_admin_bar_persists_as_bool() {
		$out = $this->sanitize( [ 'show_admin_bar' => false ] );
		$this->assertArrayHasKey( 'show_admin_bar', $out );
		$this->assertFalse( $out['show_admin_bar'] );

		$out2 = $this->sanitize( [ 'show_admin_bar' => true ] );
		$this->assertTrue( $out2['show_admin_bar'] );
	}

	public function test_trust_proxy_headers_bool() {
		$out = $this->sanitize( [ 'trust_proxy_headers' => true ] );
		$this->assertTrue( $out['trust_proxy_headers'] );
	}

	public function test_unknown_keys_are_dropped() {
		$out = $this->sanitize( [ 'evil_key' => 'x', 'show_admin_notice' => true, 'enabled' => true ] );
		$this->assertArrayNotHasKey( 'evil_key', $out );
		$this->assertArrayNotHasKey( 'show_admin_notice', $out, 'dead key must not be re-added' );
		$this->assertTrue( $out['enabled'] );
	}

	// ----------------------------------------------------------------//
	// retry_after clamping
	// ----------------------------------------------------------------//

	public function test_retry_after_clamped() {
		$this->assertSame( 3600, $this->sanitize( [ 'retry_after' => 0 ] )['retry_after'] );
		$this->assertSame( 3600, $this->sanitize( [ 'retry_after' => -100 ] )['retry_after'] );
		$this->assertSame( 2592000, $this->sanitize( [ 'retry_after' => 99999999 ] )['retry_after'] );
		$this->assertSame( 86400, $this->sanitize( [ 'retry_after' => 86400 ] )['retry_after'] );
	}

	// ----------------------------------------------------------------//
	// bypass_roles forces administrator (anti-lockout)
	// ----------------------------------------------------------------//

	public function test_bypass_roles_forces_administrator() {
		$out = $this->sanitize( [ 'bypass_roles' => [ 'editor', 'subscriber' ] ] );
		$this->assertContains( 'administrator', $out['bypass_roles'] );

		$out2 = $this->sanitize( [ 'bypass_roles' => [ 'nonexistent-role-xyz' ] ] );
		$this->assertSame( [ 'administrator' ], array_values( $out2['bypass_roles'] ), 'only valid + forced admin survive' );
	}

	// ----------------------------------------------------------------//
	// BUG-03: launch_date normalization to UTC ISO
	// ----------------------------------------------------------------//

	public function test_normalize_launch_date_iso_passthrough() {
		$out = $this->call_private( 'normalize_launch_date', [ '2030-01-15T12:00:00Z' ] );
		$this->assertStringEndsWith( 'Z', $out );
		$this->assertSame( '2030-01-15T12:00:00Z', $out );
	}

	public function test_normalize_launch_date_offset_converted_to_utc() {
		// 12:00+00:00 is UTC; an offset should be converted.
		$out = $this->call_private( 'normalize_launch_date', [ '2030-01-15T12:00:00+00:00' ] );
		$this->assertStringEndsWith( 'Z', $out );
	}

	public function test_normalize_launch_date_empty_and_garbage() {
		$this->assertSame( '', $this->call_private( 'normalize_launch_date', [ '' ] ) );
		$this->assertSame( '', $this->call_private( 'normalize_launch_date', [ 'not-a-date' ] ) );
	}

	// ----------------------------------------------------------------//
	// SEC-04: server-side token regeneration via REST
	// ----------------------------------------------------------------//

	public function test_regenerate_preview_token_via_rest() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		// Seed a known token.
		$this->instance()->save( array_merge( Mudrava_Coming_Soon_Settings::get_defaults(), [ 'preview_token' => 'oldtoken' ] ) );

		$request = new WP_REST_Request( 'POST', '/mudrava/coming-soon/v1/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'regenerate_preview_token' => true ] ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status(), 'REST regenerate should succeed for admin' );
		$body = $response->get_data();
		$this->assertArrayHasKey( 'preview_token', $body );
		$this->assertNotSame( 'oldtoken', $body['preview_token'], 'token must change' );
		$this->assertSame( 32, strlen( $body['preview_token'] ), 'token is 32 chars' );
		$this->assertArrayNotHasKey( 'regenerate_preview_token', $body, 'flag must not persist into settings' );

		// Stored option reflects the new token.
		$stored = get_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );
		$this->assertSame( $body['preview_token'], $stored['preview_token'] );
	}

	// ----------------------------------------------------------------//
	// ensure_defaults edge: corrupted (non-array) option
	// ----------------------------------------------------------------//

	public function test_ensure_defaults_repairs_corrupted_option() {
		update_option( Mudrava_Coming_Soon_Settings::OPTION_KEY, 'garbage-string', true );
		$this->instance()->ensure_defaults();
		$stored = get_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );
		$this->assertIsArray( $stored );
		$this->assertNotEmpty( $stored['preview_token'] );
	}

	public function test_ensure_defaults_generates_token_when_missing() {
		update_option( Mudrava_Coming_Soon_Settings::OPTION_KEY, [ 'enabled' => true ], true );
		$this->instance()->ensure_defaults();
		$stored = get_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );
		$this->assertNotEmpty( $stored['preview_token'] );
		$this->assertTrue( $stored['enabled'], 'existing values preserved' );
	}

	// ----------------------------------------------------------------//
	// social_links sanitization
	// ----------------------------------------------------------------//

	public function test_sanitize_social_links() {
		$out = $this->sanitize( [ 'social_links' => [
			[ 'platform' => 'Facebook', 'url' => 'https://fb.com/x', 'label' => 'FB' ],
			[ 'platform' => '', 'url' => 'https://x.com' ],          // no platform -> skip
			[ 'platform' => 'twitter', 'url' => '' ],                 // no url -> skip
			'not-an-array',                                           // skip
			[ 'platform' => 'github', 'url' => 'javascript:alert(1)' ], // esc_url_raw kills scheme
		 ] ] );

		$links = $out['social_links'];
		$this->assertCount( 1, $links, 'only the fully valid link survives' );
		$this->assertSame( 'facebook', $links[0]['platform'] );
		$this->assertSame( 'https://fb.com/x', $links[0]['url'] );
	}
}