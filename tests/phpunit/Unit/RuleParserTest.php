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
		$this->assertSame( 'in', $result[0]['operator'] );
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
	 * Test parse with unsupported rule type returns null.
	 */
	public function test_parse_unsupported_rule_type(): void {
		$parser = new RuleParser();
		$rules  = array(
			array(
				'type'     => 'user_role',
				'operator' => 'in',
				'value'    => array( 'customer' ),
			),
		);

		$result = $parser->parse( $rules );

		$this->assertNull( $result );
	}

	/**
	 * Test parse with invalid operator defaults to 'in'.
	 */
	public function test_parse_invalid_operator_defaults_to_in(): void {
		$parser = new RuleParser();
		$rules  = array(
			array(
				'type'     => 'cart_product',
				'operator' => 'invalid',
				'value'    => array( 123 ),
			),
		);

		$result = $parser->parse( $rules );

		$this->assertIsArray( $result );
		$this->assertSame( 'in', $result[0]['operator'] );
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
				'type'     => 'cart_category',
				'operator' => 'not_in',
				'value'    => array( 10 ),
			),
		);

		$result = $parser->parse( $rules );

		$this->assertIsArray( $result );
		$this->assertCount( 2, $result );
	}
}