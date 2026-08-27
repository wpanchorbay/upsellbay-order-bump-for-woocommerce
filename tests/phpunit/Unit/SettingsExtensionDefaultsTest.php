<?php
/**
 * Unit tests for extension-contributed settings defaults.
 *
 * The host and the Pro add-on share one option row. normalize() rebuilds
 * `placements` and `placement_max_display` strictly from the host's own
 * defaults, so every key the add-on owned was pruned the moment a merchant
 * saved the host's settings screen — silently switching off the add-on's
 * placements. Extensions need a way to declare their keys.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Core\Settings;

/**
 * Test that the settings defaults filter preserves extension keys.
 */
class SettingsExtensionDefaultsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['upsellbay_test_hooks'] = [];
	}

	protected function tearDown(): void {
		$GLOBALS['upsellbay_test_hooks'] = [];
		parent::tearDown();
	}

	/**
	 * Register an add-on that contributes a placement.
	 */
	private function givenExtensionPlacement(): void {
		add_filter(
			Constants::hook_name( 'settings_defaults' ),
			static function ( $defaults ) {
				$defaults['placements']['thank_you']            = true;
				$defaults['placement_max_display']['thank_you'] = 2;

				return $defaults;
			}
		);
	}

	/**
	 * Without the filter the host's own keys are all that exist.
	 */
	public function test_defaults_are_unchanged_when_nothing_is_registered(): void {
		$settings = new Settings();

		$this->assertSame( [ 'checkout_bump' => true ], $settings->defaults()['placements'] );
	}

	/**
	 * A saved settings round trip must not drop the add-on's placement.
	 */
	public function test_extension_placement_survives_normalize(): void {
		$this->givenExtensionPlacement();
		$settings = new Settings();

		$normalized = $settings->normalize(
			[
				'enabled'    => true,
				'placements' => [
					'checkout_bump' => true,
					'thank_you'     => false,
				],
			]
		);

		$this->assertArrayHasKey( 'thank_you', $normalized['placements'] );
		$this->assertFalse( $normalized['placements']['thank_you'], 'A merchant switching the add-on placement off must stick.' );
		$this->assertTrue( $normalized['placements']['checkout_bump'] );
	}

	/**
	 * A placement the merchant never touched falls back to the add-on's default
	 * rather than vanishing.
	 */
	public function test_untouched_extension_placement_keeps_its_default(): void {
		$this->givenExtensionPlacement();
		$settings = new Settings();

		$normalized = $settings->normalize( [ 'enabled' => true ] );

		$this->assertTrue( $normalized['placements']['thank_you'] );
		$this->assertSame( 2, $normalized['placement_max_display']['thank_you'] );
	}

	/**
	 * The filter can add, but it must never take away: an add-on that returns
	 * defaults without the host's own placement cannot switch the free plugin's
	 * only surface off.
	 */
	public function test_an_extension_cannot_remove_the_hosts_own_keys(): void {
		add_filter(
			Constants::hook_name( 'settings_defaults' ),
			static function ( $defaults ) {
				$defaults['placements']            = [ 'thank_you' => true ];
				$defaults['placement_max_display'] = [ 'thank_you' => 1 ];

				return $defaults;
			}
		);

		$defaults = ( new Settings() )->defaults();

		$this->assertArrayHasKey( 'checkout_bump', $defaults['placements'] );
		$this->assertTrue( $defaults['placements']['checkout_bump'] );
		$this->assertSame( 1, $defaults['placement_max_display']['checkout_bump'] );
	}

	/**
	 * A callback returning nonsense leaves the host's defaults intact.
	 */
	public function test_a_non_array_filter_result_is_ignored(): void {
		add_filter( Constants::hook_name( 'settings_defaults' ), static fn () => 'broken' );

		$this->assertSame( [ 'checkout_bump' => true ], ( new Settings() )->defaults()['placements'] );
	}
}
