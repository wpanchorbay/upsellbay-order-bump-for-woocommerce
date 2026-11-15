<?php
/**
 * Unit tests for the deal banner rules and the sale line phases.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Admin\DealPromo;

/**
 * Test when the shared banner may show and which sale line is due.
 */
class DealPromoTest extends TestCase {

	/**
	 * The shared banner defines the campaign window; unit tests load no banner, so set the same values.
	 */
	public static function setUpBeforeClass(): void {
		if ( ! defined( 'WPAB_BANNER_STARTS' ) ) {
			define( 'WPAB_BANNER_STARTS', 1794470400 );
		}
		if ( ! defined( 'WPAB_BANNER_ENDS' ) ) {
			define( 'WPAB_BANNER_ENDS', 1797811199 );
		}
	}

	/**
	 * Build the rules with a fixed screen, Pro state and closed state.
	 *
	 * @param string $screen    Screen id.
	 * @param bool   $has_pro   Whether Pro is loaded.
	 * @param bool   $is_closed Whether the user closed the banner.
	 * @return DealPromo
	 */
	private function promo( string $screen, bool $has_pro = false, bool $is_closed = false ): DealPromo {
		return new DealPromo(
			static fn (): string => $screen,
			static fn (): bool => $has_pro,
			static fn (): bool => $is_closed
		);
	}

	/**
	 * Boundary times from the shared footer guide (UTC).
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function phase_provider(): array {
		return [
			'before the start'      => [ '2026-11-12 07:59:59', '' ],
			'at the start'          => [ '2026-11-12 08:00:00', 'blackfriday' ],
			'last black friday sec' => [ '2026-11-27 23:59:59', 'blackfriday' ],
			'after black friday'    => [ '2026-11-28 00:00:00', 'sale' ],
			'before the last day'   => [ '2026-12-19 23:59:58', 'sale' ],
			'last day starts'       => [ '2026-12-19 23:59:59', 'last_day' ],
			'last second'           => [ '2026-12-20 23:59:58', 'last_day' ],
			'at the end'            => [ '2026-12-20 23:59:59', '' ],
		];
	}

	/**
	 * @dataProvider phase_provider
	 *
	 * @param string $utc      UTC time.
	 * @param string $expected Expected phase.
	 */
	public function test_phase_follows_the_campaign_dates( string $utc, string $expected ): void {
		$now = ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->getTimestamp();

		$this->assertSame( $expected, DealPromo::promo_phase( $now ) );
	}

	public function test_black_friday_over_is_28_november_utc(): void {
		$this->assertSame( '2026-11-28 00:00:00', gmdate( 'Y-m-d H:i:s', DealPromo::BLACK_FRIDAY_OVER ) );
	}

	public function test_a_hidden_banner_stays_hidden(): void {
		$this->assertFalse( $this->promo( 'woocommerce_page_upsellbay' )->filter_banner_show( false, [ 'upsellbay' ] ) );
	}

	public function test_pro_hides_the_banner_everywhere(): void {
		$this->assertFalse( $this->promo( 'plugins', true )->filter_banner_show( true, [ 'cartbay', 'upsellbay' ] ) );
		$this->assertFalse( $this->promo( 'woocommerce_page_upsellbay', true )->filter_banner_show( true, [ 'upsellbay' ] ) );
	}

	public function test_other_plugins_keep_their_own_rules(): void {
		$this->assertTrue( $this->promo( 'plugins' )->filter_banner_show( true, [ 'cartbay', 'upsellbay' ] ) );
	}

	public function test_alone_it_stays_off_the_plugins_screen(): void {
		$this->assertFalse( $this->promo( 'plugins' )->filter_banner_show( true, [ 'upsellbay' ] ) );
	}

	public function test_alone_it_shows_on_the_upsellbay_page(): void {
		$this->assertTrue( $this->promo( 'woocommerce_page_upsellbay' )->filter_banner_show( true, [ 'upsellbay' ] ) );
	}

	public function test_alone_it_stays_closed_once_closed(): void {
		$this->assertFalse( $this->promo( 'woocommerce_page_upsellbay', false, true )->filter_banner_show( true, [ 'upsellbay' ] ) );
	}
}
