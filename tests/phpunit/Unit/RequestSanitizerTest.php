<?php
/**
 * Unit tests for the request-boundary sanitizer.
 *
 * Sanitizing at the boundary must not change what fields mean: the offer body
 * legitimately carries limited HTML, and two fields carry JSON that plain-text
 * sanitization would corrupt. These lock both behaviours in.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Core\Request;

/**
 * Test Request::sanitize() and Request::nonce().
 */
class RequestSanitizerTest extends TestCase {

	/**
	 * Plain scalars are reduced to safe text.
	 */
	public function test_plain_values_are_text_sanitized(): void {
		$out = Request::sanitize( [ 'tab' => "offers<script>alert(1)</script>" ] );

		// The markup is removed so nothing can execute. Inner text survives as
		// inert characters, which is what sanitize_text_field() guarantees.
		$this->assertStringNotContainsString( '<script', $out['tab'] );
		$this->assertStringNotContainsString( '</script', $out['tab'] );
		$this->assertStringNotContainsString( '<', $out['tab'] );
	}

	/**
	 * Nested arrays are sanitized all the way down.
	 */
	public function test_nested_arrays_are_sanitized(): void {
		$out = Request::sanitize(
			[
				'placement_max_display' => [ 'checkout_bump' => '<b>3</b>' ],
			]
		);

		$this->assertStringNotContainsString( '<b>', $out['placement_max_display']['checkout_bump'] );
	}

	/**
	 * Non-string scalars keep their type.
	 */
	public function test_scalar_types_are_preserved(): void {
		$out = Request::sanitize(
			[
				'flag'  => true,
				'count' => 5,
				'rate'  => 1.5,
				'empty' => null,
			]
		);

		$this->assertTrue( $out['flag'] );
		$this->assertSame( 5, $out['count'] );
		$this->assertSame( 1.5, $out['rate'] );
		$this->assertSame( '', $out['empty'] );
	}

	/**
	 * A rich-text key keeps the limited HTML the offer body allows, while
	 * dangerous markup is still removed.
	 */
	public function test_rich_text_key_keeps_allowed_html(): void {
		$body = 'Save <strong>50%</strong> on this <a href="https://example.com">item</a>.<script>evil()</script>';
		$out  = Request::sanitize( [ '_ub_body' => $body ], [ '_ub_body' ] );

		$this->assertStringContainsString( '<strong>', $out['_ub_body'] );
		$this->assertStringContainsString( '<a href="https://example.com">', $out['_ub_body'] );
		// The script element is removed; its body remains only as inert text.
		$this->assertStringNotContainsString( '<script', $out['_ub_body'] );
		$this->assertStringNotContainsString( '</script', $out['_ub_body'] );
	}

	/**
	 * Without the rich-text opt-in, the same value loses its markup — proving
	 * the allowlist is what preserves it, not luck.
	 */
	public function test_rich_html_is_stripped_without_opt_in(): void {
		$out = Request::sanitize( [ '_ub_body' => 'Save <strong>50%</strong>' ] );

		$this->assertStringNotContainsString( '<strong>', $out['_ub_body'] );
	}

	/**
	 * A JSON key survives the round trip with its structure intact.
	 */
	public function test_json_key_round_trips(): void {
		$rules = '[{"type":"cart_product","operator":"contains","value":[26,34]}]';
		$out   = Request::sanitize( [ '_ub_rules' => $rules ], [], [ '_ub_rules' ] );

		$decoded = json_decode( $out['_ub_rules'], true );

		$this->assertIsArray( $decoded );
		$this->assertSame( 'cart_product', $decoded[0]['type'] );
		$this->assertSame( 'contains', $decoded[0]['operator'] );
		$this->assertSame( [ 26, 34 ], $decoded[0]['value'] );
	}

	/**
	 * Values inside a JSON payload are sanitized too.
	 */
	public function test_json_members_are_sanitized(): void {
		$rules = '[{"type":"cart_product<script>x</script>","operator":"contains","value":[1]}]';
		$out   = Request::sanitize( [ '_ub_rules' => $rules ], [], [ '_ub_rules' ] );

		$this->assertStringNotContainsString( '<script', $out['_ub_rules'] );
	}

	/**
	 * Malformed JSON is rejected outright rather than passed through raw.
	 */
	public function test_malformed_json_becomes_empty(): void {
		$out = Request::sanitize( [ '_ub_rules' => 'not json at all <script>x</script>' ], [], [ '_ub_rules' ] );

		$this->assertSame( '', $out['_ub_rules'] );
	}

	/**
	 * An empty JSON field stays empty rather than becoming "null".
	 */
	public function test_empty_json_stays_empty(): void {
		$out = Request::sanitize( [ '_ub_rules' => '' ], [], [ '_ub_rules' ] );

		$this->assertSame( '', $out['_ub_rules'] );
	}

	/**
	 * The nonce helper returns a sanitized string, never an array or object.
	 */
	public function test_nonce_is_sanitized(): void {
		$this->assertSame( 'abc123', Request::nonce( [ 'nonce' => 'abc123' ] ) );
		$this->assertSame( '', Request::nonce( [] ) );
		$this->assertSame( '', Request::nonce( [ 'nonce' => [ 'array' ] ] ) );
	}
}
