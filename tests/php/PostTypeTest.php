<?php
/**
 * Integration tests for Mudrava_Coming_Soon_Post_Type.
 *
 * Covers page creation/self-heal, the BUG-02 UTC "Z" suffix on the default
 * countdown targetDate, and the PERF-01 guard that skips work on frontend
 * requests while the mode is disabled.
 *
 * @package Mudrava\ComingSoon
 */

final class PostTypeTest extends WP_UnitTestCase {

	private function settings(): Mudrava_Coming_Soon_Settings {
		return Mudrava_Coming_Soon_Settings::get_instance();
	}

	private function set_enabled( bool $on ): void {
		$s = $this->settings();
		$s->save( array_merge( Mudrava_Coming_Soon_Settings::get_defaults(), [ 'enabled' => $on ] ) );
	}

	public function tear_down(): void {
		delete_option( Mudrava_Coming_Soon_Post_Type::PAGE_ID_OPTION );
		delete_option( Mudrava_Coming_Soon_Settings::OPTION_KEY );
		$s = $this->settings();
		$ref = new ReflectionClass( $s );
		if ( $ref->hasProperty( 'cache' ) ) {
			$p = $ref->getProperty( 'cache' );
			$p->setAccessible( true );
			$p->setValue( $s, null );
		}
		parent::tear_down();
	}

	public function test_cpt_is_registered() {
		$pt = new Mudrava_Coming_Soon_Post_Type();
		$pt->register();
		$this->assertTrue( post_type_exists( Mudrava_Coming_Soon_Post_Type::POST_TYPE ) );
		$obj = get_post_type_object( Mudrava_Coming_Soon_Post_Type::POST_TYPE );
		$this->assertTrue( $obj->show_in_rest );
		$this->assertFalse( $obj->public );
	}

	public function test_ensure_page_exists_creates_page_with_z_suffix() {
		// BUG-02: default countdown targetDate must carry the Z (UTC) designator.
		$this->set_enabled( true );
		$pt = new Mudrava_Coming_Soon_Post_Type();
		$pt->register();
		$pt->ensure_page_exists();

		$id = Mudrava_Coming_Soon_Post_Type::get_page_id();
		$this->assertGreaterThan( 0, $id, 'page id stored' );

		$post = get_post( $id );
		$this->assertNotNull( $post );
		$this->assertSame( 'publish', $post->post_status );
		$this->assertStringContainsString( 'wp:mudrava/countdown', $post->post_content );
		$this->assertMatchesRegularExpression( '/targetDate":"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z"/', $post->post_content, 'targetDate must be UTC with Z' );
	}

	public function test_ensure_page_exists_is_idempotent() {
		$this->set_enabled( true );
		$pt = new Mudrava_Coming_Soon_Post_Type();
		$pt->register();
		$pt->ensure_page_exists();
		$first = Mudrava_Coming_Soon_Post_Type::get_page_id();
		$pt->ensure_page_exists();
		$second = Mudrava_Coming_Soon_Post_Type::get_page_id();
		$this->assertSame( $first, $second, 'must not create a duplicate page' );
	}

	public function test_ensure_restores_trashed_page() {
		$this->set_enabled( true );
		$pt = new Mudrava_Coming_Soon_Post_Type();
		$pt->register();
		$pt->ensure_page_exists();
		$id = Mudrava_Coming_Soon_Post_Type::get_page_id();

		wp_trash_post( $id );
		$this->assertSame( 'trash', get_post( $id )->post_status );

		$pt->ensure_page_exists();
		$this->assertSame( 'publish', get_post( $id )->post_status, 'trashed page must be restored to publish' );
	}

	public function test_ensure_recreates_deleted_page() {
		$this->set_enabled( true );
		$pt = new Mudrava_Coming_Soon_Post_Type();
		$pt->register();
		$pt->ensure_page_exists();
		$id = Mudrava_Coming_Soon_Post_Type::get_page_id();

		wp_delete_post( $id, true );
		$this->assertNull( get_post( $id ) );

		$pt->ensure_page_exists();
		$new_id = Mudrava_Coming_Soon_Post_Type::get_page_id();
		$this->assertGreaterThan( 0, $new_id );
		$this->assertNotNull( get_post( $new_id ), 'a fresh page must exist' );
	}

	public function test_perf_guard_skips_when_disabled_on_frontend() {
		// In the test runner is_admin() is false. With the mode disabled,
		// ensure_page_exists must bail early and NOT create a page.
		$this->set_enabled( false );
		delete_option( Mudrava_Coming_Soon_Post_Type::PAGE_ID_OPTION );
		$pt = new Mudrava_Coming_Soon_Post_Type();
		$pt->register();
		$pt->ensure_page_exists();
		$this->assertSame( 0, Mudrava_Coming_Soon_Post_Type::get_page_id(), 'no page created while disabled on frontend' );
	}

	public function test_get_page_id_defaults_to_zero() {
		delete_option( Mudrava_Coming_Soon_Post_Type::PAGE_ID_OPTION );
		$this->assertSame( 0, Mudrava_Coming_Soon_Post_Type::get_page_id() );
	}
}