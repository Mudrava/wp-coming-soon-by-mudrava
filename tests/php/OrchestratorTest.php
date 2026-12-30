<?php
/**
 * Integration tests for the orchestrator's countdown block renderer.
 *
 * Covers render_countdown_block: empty-date guard, structure, escaping,
 * the removed data-labels payload, and the role="timer" a11y hook.
 *
 * @package Mudrava\ComingSoon
 */

final class OrchestratorTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		/*
		 * render_countdown_block() calls get_block_wrapper_attributes(), which
		 * reads WP_Block_Supports::$block_to_render. That static is populated by
		 * the full block render pipeline in a real request; set a realistic
		 * context here so the callback runs the way it does in production and WP
		 * core does not warn on a null block context.
		 */
		\WP_Block_Supports::$block_to_render = [
			'blockName'    => 'mudrava/countdown',
			'attrs'        => [],
			'innerBlocks'  => [],
			'innerHTML'    => '',
			'innerContent' => [],
		];
	}

	public function tear_down(): void {
		\WP_Block_Supports::$block_to_render = null;
		parent::tear_down();
	}

	private function orchestrator(): Mudrava_Coming_Soon {
		return Mudrava_Coming_Soon::get_instance();
	}

	public function test_empty_target_date_renders_nothing() {
		$html = $this->orchestrator()->render_countdown_block( [ 'targetDate' => '' ] );
		$this->assertSame( '', $html );
	}

	public function test_valid_target_date_renders_structure() {
		$html = $this->orchestrator()->render_countdown_block( [
			'targetDate'    => '2030-01-15T12:00:00Z',
			'showDays'      => true,
			'showHours'     => true,
			'showMinutes'   => true,
			'showSeconds'   => true,
			'labelDays'     => 'Days',
			'labelHours'    => 'Hours',
			'labelMinutes'  => 'Minutes',
			'labelSeconds'  => 'Seconds',
			'expiredMessage' => 'We have launched!',
		] );

		$this->assertStringContainsString( 'data-target-date="2030-01-15T12:00:00Z"', $html );
		$this->assertStringContainsString( 'role="timer"', $html );
		$this->assertStringContainsString( 'aria-live="off"', $html );
		$this->assertStringContainsString( 'wp-block-mudrava-countdown__grid', $html );
		$this->assertStringNotContainsString( 'data-labels', $html, 'dead data-labels payload must be gone' );

		// All four units present.
		foreach ( [ 'days', 'hours', 'minutes', 'seconds' ] as $unit ) {
			$this->assertStringContainsString( 'data-unit="' . $unit . '"', $html );
		}
	}

	public function test_target_date_is_escaped() {
		$html = $this->orchestrator()->render_countdown_block( [
			'targetDate' => '2030-01-15T12:00:00Z" onfocus="alert(1)',
			'showDays'   => true,
		] );
		$this->assertStringNotContainsString( '" onfocus="alert(1)', $html, 'attribute injection must be escaped' );
	}

	public function test_labels_are_html_escaped() {
		$html = $this->orchestrator()->render_countdown_block( [
			'targetDate' => '2030-01-15T12:00:00Z',
			'showDays'   => true,
			'labelDays'  => '<script>alert(1)</script>',
		] );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_expired_message_is_attr_escaped() {
		$html = $this->orchestrator()->render_countdown_block( [
			'targetDate'     => '2030-01-15T12:00:00Z',
			'showDays'       => true,
			'expiredMessage' => '"><img src=x onerror=alert(1)>',
		] );
		$this->assertStringNotContainsString( '"><img src=x onerror=alert(1)>', $html );
	}

	public function test_hidden_units_are_omitted() {
		$html = $this->orchestrator()->render_countdown_block( [
			'targetDate'  => '2030-01-15T12:00:00Z',
			'showDays'    => true,
			'showHours'   => false,
			'showMinutes' => false,
			'showSeconds' => false,
		] );
		$this->assertStringContainsString( 'data-unit="days"', $html );
		$this->assertStringNotContainsString( 'data-unit="hours"', $html );
	}
}