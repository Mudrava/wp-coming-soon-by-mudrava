<?php
/**
 * Integration tests for Mudrava_Coming_Soon_Access.
 *
 * Covers the full access-decision matrix and the IP/CIDR/token guards that
 * back the security fixes (SEC-02, SEC-03, SEC-05, SEC-13). Runs against the
 * real WP test framework + DB in Docker.
 *
 * @package Mudrava\ComingSoon
 */

use PHPUnit\Framework\TestCase;

/**
 * Access control tests.
 */
final class AccessTest extends WP_UnitTestCase {

	/**
	 * Saved superglobal slices to restore after each test.
	 *
	 * @var array
	 */
	private $backup;

	public function set_up(): void {
		parent::set_up();
		$this->backup = [
			'GET'    => $_GET,
			'COOKIE' => $_COOKIE,
			'SERVER' => $_SERVER,
		];
		$_GET    = [];
		$_COOKIE = [];
	}

	public function tear_down(): void {
		$_GET    = $this->backup['GET'];
		$_COOKIE = $this->backup['COOKIE'];
		$_SERVER = $this->backup['SERVER'];

		// Reset the settings singleton cache + option between tests.
		$settings = Mudrava_Coming_Soon_Settings::get_instance();
		$ref      = new ReflectionClass( $settings );
		if ( $ref->hasProperty( 'cache' ) ) {
			$p = $ref->getProperty( 'cache' );
			$p->setAccessible( true );
			$p->setValue( $settings, null );
		}
		delete_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );

		// Log out any user.
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Write a settings array (merging over defaults) and prime the cache.
	 */
	private function set_settings( array $overrides ): void {
		$settings = array_merge( Mudrava_Coming_Soon_Settings::get_defaults(), $overrides );
		Mudrava_Coming_Soon_Settings::get_instance()->save( $settings );
	}

	/**
	 * Invoke a private Access method.
	 */
	private function invoke( string $method, array $args = [] ) {
		$access = new Mudrava_Coming_Soon_Access();
		$m      = new ReflectionMethod( $access, $method );
		$m->setAccessible( true );
		return $m->invokeArgs( $access, $args );
	}

	// ----------------------------------------------------------------//
	// Decision matrix: should_show_coming_soon()
	// ----------------------------------------------------------------//

	public function test_disabled_mode_never_shows() {
		$this->set_settings( [ 'enabled' => false ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/';
		$this->assertFalse( $this->invoke( 'should_show_coming_soon' ) );
	}

	public function test_enabled_anonymous_shows_coming_soon() {
		$this->set_settings( [ 'enabled' => true ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/';
		$this->assertTrue( $this->invoke( 'should_show_coming_soon' ) );
	}

	public function test_admin_request_is_bypassed() {
		$this->set_settings( [ 'enabled' => true ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		// is_admin() is false in tests; simulate via the script-name guard is
		// not enough, so we test the login-script branch instead.
		$_SERVER['SCRIPT_NAME']  = '/wp-login.php';
		$_SERVER['REQUEST_URI'] = '/wp-login.php';
		$this->assertFalse( $this->invoke( 'should_show_coming_soon' ) );
	}

	public function test_robots_txt_exact_path_is_bypassed() {
		$this->set_settings( [ 'enabled' => true ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/robots.txt';
		$this->assertFalse( $this->invoke( 'should_show_coming_soon' ), 'exact /robots.txt must bypass' );
	}

	public function test_robots_txt_substring_does_NOT_bypass() {
		// SEC-05: a page slug containing "robots.txt" must NOT bypass.
		$this->set_settings( [ 'enabled' => true ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/robots.txt-guide/';
		$this->assertTrue( $this->invoke( 'should_show_coming_soon' ), 'substring must not bypass' );
	}

	public function test_valid_preview_token_bypasses_and_sets_cookie() {
		$this->set_settings( [ 'enabled' => true, 'preview_token' => 'secrettoken123' ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/';

		$_GET['mudrava_preview'] = 'secrettoken123';
		$this->assertFalse( $this->invoke( 'should_show_coming_soon' ), 'valid token bypasses' );

		// A valid token visit persists a preview cookie (sha256 of the token).
		$this->assertSame(
			hash( 'sha256', 'secrettoken123' ),
			$_COOKIE['mudrava_cs_preview'] ?? null,
			'valid token sets the preview cookie for the current request'
		);
	}

	public function test_array_preview_token_is_ignored_not_fatal() {
		// SEC-13b: ?mudrava_preview[]=x must not fatal and must NOT bypass.
		// Cookie state is clean (set_up clears $_COOKIE), so only the GET
		// token path is exercised here.
		$this->set_settings( [ 'enabled' => true, 'preview_token' => 'secrettoken123' ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/';

		$_GET['mudrava_preview'] = [ 'x' ];
		$this->assertTrue( $this->invoke( 'should_show_coming_soon' ), 'array token is ignored, not fatal' );
	}

	public function test_preview_cookie_from_prior_visit_bypasses() {
		// A cookie minted by an earlier token visit grants access on later
		// requests even without the token in the query string.
		$this->set_settings( [ 'enabled' => true, 'preview_token' => 'secrettoken123' ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/';

		$_COOKIE['mudrava_cs_preview'] = hash( 'sha256', 'secrettoken123' );
		$this->assertFalse( $this->invoke( 'should_show_coming_soon' ), 'valid preview cookie bypasses' );

		// A cookie that does not match the current token must NOT bypass.
		$_COOKIE['mudrava_cs_preview'] = hash( 'sha256', 'wrongtoken' );
		$this->assertTrue( $this->invoke( 'should_show_coming_soon' ), 'stale/mismatched cookie does not bypass' );
	}

	public function test_preview_cookie_array_does_NOT_fatal() {
		// SEC-13: array cookie must not fatal hash_equals().
		$this->set_settings( [ 'enabled' => true, 'preview_token' => 'secrettoken123' ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/';
		$_COOKIE['mudrava_cs_preview'] = [ 'x' ];
		$this->assertTrue( $this->invoke( 'should_show_coming_soon' ), 'array cookie ignored, not fatal' );
	}

	public function test_ip_whitelist_exact_bypass() {
		$this->set_settings( [ 'enabled' => true, 'ip_whitelist' => [ '1.2.3.4' ] ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/';
		$this->assertFalse( $this->invoke( 'should_show_coming_soon' ), 'exact IP bypasses' );
	}

	public function test_launch_date_in_past_bypasses() {
		$past = gmdate( 'Y-m-d\TH:i:s\Z', time() - 3600 );
		$this->set_settings( [ 'enabled' => true, 'use_launch_date' => true, 'launch_date' => $past ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/';
		$this->assertFalse( $this->invoke( 'should_show_coming_soon' ), 'past launch date bypasses' );
	}

	public function test_launch_date_in_future_shows() {
		$future = gmdate( 'Y-m-d\TH:i:s\Z', time() + 3600 );
		$this->set_settings( [ 'enabled' => true, 'use_launch_date' => true, 'launch_date' => $future ] );
		$_SERVER['REMOTE_ADDR'] = '1.2.3.4';
		$_SERVER['REQUEST_URI'] = '/';
		$this->assertTrue( $this->invoke( 'should_show_coming_soon' ), 'future launch date shows coming soon' );
	}

	// ----------------------------------------------------------------//
	// SEC-03: ip_in_cidr (via reflection) — no fatal on bad masks, IPv6.
	// ----------------------------------------------------------------//

	public function test_ip_in_cidr_ipv4() {
		$this->assertTrue( $this->invoke( 'ip_in_cidr', [ '10.1.2.3', '10.0.0.0/8' ] ) );
		$this->assertFalse( $this->invoke( 'ip_in_cidr', [ '11.1.1.1', '10.0.0.0/8' ] ) );
		$this->assertTrue( $this->invoke( 'ip_in_cidr', [ '1.2.3.4', '1.2.3.4/32' ] ) );
		$this->assertTrue( $this->invoke( 'ip_in_cidr', [ '8.8.8.8', '0.0.0.0/0' ] ), '/0 matches all' );
		$this->assertTrue( $this->invoke( 'ip_in_cidr', [ '192.168.1.55', '192.168.1.0/24' ] ) );
		$this->assertFalse( $this->invoke( 'ip_in_cidr', [ '192.168.2.55', '192.168.1.0/24' ] ) );
	}

	public function test_ip_in_cidr_bad_mask_does_NOT_fatal() {
		// SEC-03: these must return false, never throw ArithmeticError.
		$this->assertFalse( $this->invoke( 'ip_in_cidr', [ '1.2.3.4', '10.0.0.0/33' ] ) );
		$this->assertFalse( $this->invoke( 'ip_in_cidr', [ '1.2.3.4', '10.0.0.0/999' ] ) );
		$this->assertFalse( $this->invoke( 'ip_in_cidr', [ '1.2.3.4', 'abc/99' ] ) );
		$this->assertFalse( $this->invoke( 'ip_in_cidr', [ '1.2.3.4', '10.0.0.0/' ] ) );
	}

	public function test_ip_in_cidr_ipv6() {
		$this->assertTrue( $this->invoke( 'ip_in_cidr', [ '2001:db8::1', '2001:db8::/32' ] ) );
		$this->assertFalse( $this->invoke( 'ip_in_cidr', [ '2001:dba::1', '2001:db8::/32' ] ) );
		$this->assertFalse( $this->invoke( 'ip_in_cidr', [ '1.2.3.4', '2001:db8::/32' ] ), 'family mismatch' );
		$this->assertFalse( $this->invoke( 'ip_in_cidr', [ '2001:db8::1', '2001:db8::/129' ] ), 'mask > 128' );
	}

	// ----------------------------------------------------------------//
	// SEC-02: get_client_ip trust model (via reflection).
	// ----------------------------------------------------------------//

	public function test_get_client_ip_uses_remote_addr_when_trust_off() {
		$this->set_settings( [ 'trust_proxy_headers' => false ] );
		$_SERVER['REMOTE_ADDR']          = '172.24.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
		$this->assertSame( '172.24.0.1', $this->invoke( 'get_client_ip' ), 'XFF ignored when trust off' );
	}

	public function test_get_client_ip_trusts_xff_when_on() {
		$this->set_settings( [ 'trust_proxy_headers' => true ] );
		$_SERVER['REMOTE_ADDR']          = '172.24.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4, 10.0.0.1';
		$this->assertSame( '1.2.3.4', $this->invoke( 'get_client_ip' ), 'leftmost XFF when trusted' );
	}

	public function test_get_client_ip_prefers_cf_when_trusted() {
		$this->set_settings( [ 'trust_proxy_headers' => true ] );
		$_SERVER['REMOTE_ADDR']             = '172.24.0.1';
		$_SERVER['HTTP_CF_CONNECTING_IP']   = '9.9.9.9';
		$_SERVER['HTTP_X_FORWARDED_FOR']    = '1.2.3.4';
		$this->assertSame( '9.9.9.9', $this->invoke( 'get_client_ip' ), 'CF header wins when trusted' );
	}

	public function test_get_client_ip_ignores_invalid_xff() {
		$this->set_settings( [ 'trust_proxy_headers' => true ] );
		$_SERVER['REMOTE_ADDR']          = '172.24.0.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = 'not-an-ip';
		$this->assertSame( '172.24.0.1', $this->invoke( 'get_client_ip' ), 'invalid XFF falls back to REMOTE_ADDR' );
	}

	// ----------------------------------------------------------------//
	// has_launch_date_passed (via reflection) — timezone/UTC handling.
	// ----------------------------------------------------------------//

	public function test_has_launch_date_passed() {
		$this->assertFalse( $this->invoke( 'has_launch_date_passed', [ '' ] ) );
		$this->assertFalse( $this->invoke( 'has_launch_date_passed', [ 'garbage' ] ) );
		$this->assertFalse( $this->invoke( 'has_launch_date_passed', [ gmdate( 'Y-m-d\TH:i:s\Z', time() + 3600 ) ] ) );
		$this->assertTrue( $this->invoke( 'has_launch_date_passed', [ gmdate( 'Y-m-d\TH:i:s\Z', time() - 3600 ) ] ) );
	}
}