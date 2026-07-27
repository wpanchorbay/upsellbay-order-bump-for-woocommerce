<?php
/**
 * Unit tests for CartSession token validation.
 *
 * These lock in the fail-closed contract. An earlier revision adopted whatever
 * token a caller supplied when the session had none, which let the caller pick
 * its own credential and defeated the token's purpose entirely.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Data\CartSession;
use WPAnchorBay\UpsellBay\Utils\TokenHelper;

/**
 * Test CartSession token issuance and validation.
 */
class CartSessionTokenTest extends TestCase {

	/**
	 * In-memory session store.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * Session key observed via the writer, so the test does not need access to
	 * the class's private constant.
	 *
	 * @var string
	 */
	private string $written_key = '';

	/**
	 * Build a CartSession backed by an in-memory store.
	 */
	private function session(): CartSession {
		return new CartSession(
			function ( string $key ) {
				return $this->store[ $key ] ?? [];
			},
			function ( string $key, $value ): void {
				$this->written_key     = $key;
				$this->store[ $key ] = $value;
			},
			new TokenHelper()
		);
	}

	protected function setUp(): void {
		parent::setUp();
		$this->store       = [];
		$this->written_key = '';
	}

	/**
	 * A token issued by the session validates.
	 */
	public function test_issued_token_validates(): void {
		$session = $this->session();
		$token   = $session->ensure_token();

		$this->assertNotSame( '', $token );
		$this->assertTrue( $session->validate_token( $token ) );
	}

	/**
	 * An arbitrary token is rejected when the session has never issued one.
	 */
	public function test_unissued_token_is_rejected(): void {
		$this->assertFalse( $this->session()->validate_token( 'attacker-chosen-value' ) );
	}

	/**
	 * A rejected token must not be adopted as the session token, so a second
	 * attempt with the same value still fails.
	 */
	public function test_rejected_token_is_not_adopted(): void {
		$session = $this->session();

		$this->assertFalse( $session->validate_token( 'attacker-chosen-value' ) );
		$this->assertFalse( $session->validate_token( 'attacker-chosen-value' ) );
	}

	/**
	 * An empty token is rejected.
	 */
	public function test_empty_token_is_rejected(): void {
		$session = $this->session();
		$session->ensure_token();

		$this->assertFalse( $session->validate_token( '' ) );
	}

	/**
	 * A token that does not match the issued one is rejected.
	 */
	public function test_mismatched_token_is_rejected(): void {
		$session = $this->session();
		$session->ensure_token();

		$this->assertFalse( $session->validate_token( 'not-the-issued-token' ) );
	}

	/**
	 * A token issued outside the rotation window is rejected even though its
	 * hash still matches.
	 */
	public function test_expired_token_is_rejected(): void {
		$session = $this->session();
		$token   = $session->ensure_token();

		$state                    = $this->store[ $this->written_key ];
		$state['token_issued_at'] = time() - ( 5 * DAY_IN_SECONDS );

		$this->store[ $this->written_key ] = $state;

		$this->assertFalse( $session->validate_token( $token ) );
	}
}
