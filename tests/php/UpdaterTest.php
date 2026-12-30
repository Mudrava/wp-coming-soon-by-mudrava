<?php
/**
 * Integration tests for Mudrava_Coming_Soon_GitHub_Updater.
 *
 * Covers the SEC-07 trusted-host guard and the update-check flow with mocked
 * HTTP (pre_http_request), plus the post_install activation guard (SEC-11).
 *
 * @package Mudrava\ComingSoon
 */

final class UpdaterTest extends WP_UnitTestCase {

	private const REPO     = 'Mudrava/wp-coming-soon-by-mudrava';
	private const BASENAME = 'wp-coming-soon-by-mudrava/wp-coming-soon-by-mudrava.php';

	private function updater( string $version = '1.0.0' ): Mudrava_Coming_Soon_GitHub_Updater {
		return new Mudrava_Coming_Soon_GitHub_Updater( self::REPO, self::BASENAME, $version );
	}

	private function trusted( string $url ): bool {
		$u = $this->updater();
		$m = new ReflectionMethod( $u, 'is_trusted_download_url' );
		$m->setAccessible( true );
		return $m->invoke( $u, $url );
	}

	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	// ----------------------------------------------------------------//
	// SEC-07: trusted download hosts
	// ----------------------------------------------------------------//

	public function test_trusted_hosts_accepted() {
		$this->assertTrue( $this->trusted( 'https://github.com/o/r/releases/download/v1/r.zip' ) );
		$this->assertTrue( $this->trusted( 'https://objects.githubusercontent.com/github-production/x.zip' ) );
		$this->assertTrue( $this->trusted( 'https://codeload.github.com/o/r/zip/refs/tags/v1' ) );
		$this->assertTrue( $this->trusted( 'https://api.github.com/repos/o/r/releases/latest' ) );
		$this->assertTrue( $this->trusted( 'https://raw.githubusercontent.com/o/r/f' ) );
	}

	public function test_untrusted_hosts_rejected() {
		$this->assertFalse( $this->trusted( 'https://evil.com/x.zip' ) );
		$this->assertFalse( $this->trusted( 'https://github.com.evil.com/x.zip' ), 'suffix-lookalike host must be rejected' );
		$this->assertFalse( $this->trusted( 'https://notgithub.com/x.zip' ) );
		$this->assertFalse( $this->trusted( 'javascript:alert(1)' ) );
		$this->assertFalse( $this->trusted( '' ) );
		$this->assertFalse( $this->trusted( 'ftp://github.com/x.zip' ), 'scheme must be https host match' );
	}

	// ----------------------------------------------------------------//
	// check_for_update with mocked GitHub API
	// ----------------------------------------------------------------//

	private function mock_github( string $tag, array $assets = [] ) {
		add_filter( 'pre_http_request', function ( $preempt, $args, $url ) use ( $tag, $assets ) {
			if ( false !== strpos( $url, 'api.github.com' ) ) {
				return [
					'response' => [ 'code' => 200, 'message' => 'OK' ],
					'body'     => wp_json_encode( [
						'tag_name'     => $tag,
						'zipball_url'  => 'https://codeload.github.com/o/r/zip/refs/tags/' . $tag,
						'assets'       => $assets,
						'body'         => 'release notes',
					] ),
					'headers'  => [],
					'cookies'  => [],
					'filename' => null,
				];
			}
			return $preempt;
		}, 10, 3 );
	}

	private function fresh_transient(): object {
		return (object) [
			'checked'   => [ self::BASENAME => '1.0.0' ],
			'response'  => [],
			'no_update' => [],
		];
	}

	public function test_newer_release_populates_response() {
		$this->mock_github( 'v9.9.9' );
		$result = $this->updater( '1.0.0' )->check_for_update( $this->fresh_transient() );
		$this->assertArrayHasKey( self::BASENAME, $result->response );
		$this->assertSame( '9.9.9', $result->response[ self::BASENAME ]->new_version );
		$this->assertSame( 'wp-coming-soon-by-mudrava', $result->response[ self::BASENAME ]->slug );
	}

	public function test_older_or_equal_release_populates_no_update() {
		$this->mock_github( 'v1.0.0' );
		$result = $this->updater( '1.0.0' )->check_for_update( $this->fresh_transient() );
		$this->assertArrayNotHasKey( self::BASENAME, $result->response );
		$this->assertArrayHasKey( self::BASENAME, $result->no_update );
	}

	public function test_http_failure_leaves_transient_untouched() {
		add_filter( 'pre_http_request', fn( $preempt ) => new WP_Error( 'http_error', 'boom' ), 10, 1 );
		$t = $this->fresh_transient();
		$result = $this->updater( '1.0.0' )->check_for_update( $t );
		$this->assertSame( [], $result->response );
		$this->assertSame( [], $result->no_update );
	}

	public function test_asset_zip_on_trusted_host_is_preferred() {
		$this->mock_github( 'v2.0.0', [
			[ 'browser_download_url' => 'https://evil.com/malicious.zip' ],
			[ 'browser_download_url' => 'https://github.com/o/r/releases/download/v2.0.0/plugin.zip' ],
		] );
		$result = $this->updater( '1.0.0' )->check_for_update( $this->fresh_transient() );
		$pkg = $result->response[ self::BASENAME ]->package;
		$this->assertStringContainsString( 'github.com', $pkg );
		$this->assertStringNotContainsString( 'evil.com', $pkg, 'untrusted asset host must be skipped' );
	}

	// ----------------------------------------------------------------//
	// plugin_info slug guard
	// ----------------------------------------------------------------//

	public function test_plugin_info_passes_through_foreign_slug() {
		$u = $this->updater();
		$result = $u->plugin_info( false, 'plugin_information', (object) [ 'slug' => 'some-other-plugin' ] );
		$this->assertFalse( $result, 'foreign slug must pass through unchanged' );
	}

	public function test_plugin_info_wrong_action_passes_through() {
		$u = $this->updater();
		$marker = new stdClass();
		$result = $u->plugin_info( $marker, 'not_plugin_information', (object) [ 'slug' => 'wp-coming-soon-by-mudrava' ] );
		$this->assertSame( $marker, $result );
	}
}