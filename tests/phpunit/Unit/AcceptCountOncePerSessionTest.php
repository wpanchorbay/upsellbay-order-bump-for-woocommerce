<?php
/**
 * Accept counting once per shopper session.
 *
 * @package WPAnchorBay\UpsellBay\Tests
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Data\CartSession;

/**
 * Switching a checkout bump off and on again is one accept, not several.
 */
final class AcceptCountOncePerSessionTest extends TestCase {
	/**
	 * Build a session backed by an array.
	 *
	 * @param array<string, mixed> $store Backing store.
	 */
	private function session( array &$store ): CartSession {
		return new CartSession(
			static function ( string $key ) use ( &$store ) {
				return $store[ $key ] ?? null;
			},
			static function ( string $key, $value ) use ( &$store ): void {
				$store[ $key ] = $value;
			}
		);
	}

	public function test_an_offer_is_claimed_once_per_session(): void {
		$store   = [];
		$session = $this->session( $store );

		$this->assertTrue( $session->claim_accept_count( 7 ) );
		$this->assertFalse( $session->claim_accept_count( 7 ) );
		$this->assertTrue( $session->claim_accept_count( 8 ) );
	}

	public function test_removing_the_offer_does_not_reset_the_claim(): void {
		$store   = [];
		$session = $this->session( $store );

		$session->accept_offer( 7, 'checkout_bump', 'item-key' );
		$this->assertTrue( $session->claim_accept_count( 7 ) );

		$session->forget_accepted_offer( 7 );

		$this->assertFalse( $session->claim_accept_count( 7 ) );
	}

	public function test_a_placed_order_lets_the_next_order_count_again(): void {
		$store   = [];
		$session = $this->session( $store );

		$this->assertTrue( $session->claim_accept_count( 7 ) );
		$session->reset_accept_claims();

		$this->assertTrue( $session->claim_accept_count( 7 ) );
		$this->assertFalse( $session->claim_accept_count( 7 ) );
	}
}
