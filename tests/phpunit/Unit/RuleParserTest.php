<?php
/**
 * Unit tests for RuleParser class.
 *
 * @package WPAnchorBay\UpsellBay\Tests\Unit
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;

/**
 * Test RuleParser class.
 */
class RuleParserTest extends TestCase {

	/**
	 * Test parse with valid cart_product rule.
	 */
	public function test_parse_valid_cart_product_rule(): void {
		$parser = new RuleParser();
		$rules  = array(
			array(
				'type'     => 'cart_product',
				'operator' => 'in',
				'value'    => array( 123, 456 ),
			),
		);

		$result = $parser->parse( $rules );

		$this->assertIsArray( $result );
		$this->assertCount( 1, $result );
		$this->assertSame( 'cart_product', $result[0]['type'] );
		// The 'in' alias normalizes to the canonical runtime operator 'contains'.
		$this->assertSame( 'contains', $result[0]['operator'] );
		$this->assertSame( array( 123, 456 ), $result[0]['value'] );
	}

	/**
	 * Test parse with valid cart_category rule.
	 */
	public function test_parse_valid_cart_category_rule(): void {
		$parser = new RuleParser();
		$rules  = array(
			array(
				'type'     => 'cart_category',
				'operator' => 'in',
				'value'    => array( 10, 20 ),
			),
		);

		$result = $parser->parse( $rules );

		$this->assertIsArray( $result );
		$this->assertCount( 1, $result );
		$this->assertSame( 'cart_category', $result[0]['type'] );
	}

	/**
	 * Test parse with an unsupported rule type returns null.
	 *
	 * `user_role`/`customer_order_count`/etc. are supported rule types in the
	 * shared rule engine, so this uses a genuinely unknown type to exercise
	 * the rejection path.
	 */
	public function test_parse_unsupported_rule_type(): void {
		$parser = new RuleParser();
		$rules  = array(
			array(
				'type'     => 'totally_unsupported_type',
				'operator' => 'contains',
				'value'    => array( 'customer' ),
			),
		);

		$result = $parser->parse( $rules );

		$this->assertNull( $result );
	}

	/**
	 * Test parse rejects an operator the rule type does not support.
	 *
	 * The parser is strict: an operator that (after alias normalization) is
	 * not in the rule type's allowed set makes the whole parse fail (null),
	 * rather than silently defaulting.
	 */
	public function test_parse_rejects_invalid_operator(): void {
		$parser = new RuleParser();
		$rules  = array(
			array(
				'type'     => 'cart_product',
				'operator' => 'invalid',
				'value'    => array( 123 ),
			),
		);

		$result = $parser->parse( $rules );

		$this->assertNull( $result );
	}

	/**
	 * Test parse with not_in operator.
	 */
	public function test_parse_not_in_operator(): void {
		$parser = new RuleParser();
		$rules  = array(
			array(
				'type'     => 'cart_product',
				'operator' => 'not_in',
				'value'    => array( 123 ),
			),
		);

		$result = $parser->parse( $rules );

		$this->assertIsArray( $result );
		$this->assertSame( 'not_in', $result[0]['operator'] );
	}

	/**
	 * Test parse with non-array input returns null.
	 */
	public function test_parse_non_array_input(): void {
		$parser = new RuleParser();
		$result = $parser->parse( 'not an array' );

		$this->assertNull( $result );
	}

	/**
	 * Test parse with empty array returns empty array.
	 */
	public function test_parse_empty_array(): void {
		$parser = new RuleParser();
		$result = $parser->parse( array() );

		$this->assertIsArray( $result );
		$this->assertEmpty( $result );
	}

	/**
	 * Test parse with multiple rules.
	 */
	public function test_parse_multiple_rules(): void {
		$parser = new RuleParser();
		$rules  = array(
			array(
				'type'     => 'cart_product',
				'operator' => 'in',
				'value'    => array( 123 ),
			),
			array(
				// cart_category only supports 'contains'; use a valid operator
				// so this exercises multi-rule parsing, not operator rejection.
				'type'     => 'cart_category',
				'operator' => 'contains',
				'value'    => array( 10 ),
			),
		);

		$result = $parser->parse( $rules );

		$this->assertIsArray( $result );
		$this->assertCount( 2, $result );
	}
}