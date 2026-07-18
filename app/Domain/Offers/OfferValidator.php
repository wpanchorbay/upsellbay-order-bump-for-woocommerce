<?php
/**
 * Offer schema validator.
 *
 * @package UpsellBay\Domain\Offers
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Domain\Offers;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Domain\Rules\RuleDefinitions;

/**
 * Sanitizes, normalizes, and validates offer configuration metadata.
 *
 * @since 1.0.0
 */
final class OfferValidator {
	/**
	 * Offer schema.
	 *
	 * @since 1.0.0
	 *
	 * @var OfferSchema
	 */
	private OfferSchema $schema;

	/**
	 * Product existence callback.
	 *
	 * @var callable(int): bool
	 */
	private $product_exists;

	/**
	 * Product context callback.
	 *
	 * @var callable(int): array<string, mixed>|null
	 */
	private $product_context;

	/**
	 * Rule definitions.
	 *
	 * @since 1.0.0
	 *
	 * @var RuleDefinitions
	 */
	private RuleDefinitions $rule_definitions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param OfferSchema   $schema Product schema.
	 * @param callable|null $product_exists Optional product existence callback.
	 * @param callable|null $product_context Optional product context callback.
	 */
	public function __construct( OfferSchema $schema, ?callable $product_exists = null, ?callable $product_context = null ) {
		$this->schema           = $schema;
		$this->rule_definitions = new RuleDefinitions();
		$this->product_exists   = $product_exists ?? static function ( int $product_id ): bool {
			if ( $product_id <= 0 ) {
				return false;
			}

			return ! function_exists( 'wc_get_product' ) || false !== wc_get_product( $product_id );
		};
		$this->product_context  = $product_context ?? [ $this, 'load_product_context' ];
	}

	/**
	 * Validate raw meta.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $meta Raw meta.
	 */
	public function validate( array $meta ): ValidationResult {
		// Check the raw discount value before normalize() clamps it to zero —
		// otherwise a negative input always normalizes to a valid 0 first and
		// this check can never fire, silently turning a merchant's mistake
		// into "no discount" instead of a validation error.
		$raw_discount_negative = isset( $meta['_ub_discount_value'] ) && (float) $meta['_ub_discount_value'] < 0;

		$normalized = $this->normalize( $meta );
		$errors     = [];

		if ( '' === $normalized['_ub_offer_type'] ) {
			$errors['_ub_offer_type'] = 'Offer type is required.';
		} elseif ( ! in_array( $normalized['_ub_offer_type'], $this->schema->offer_types(), true ) ) {
			$errors['_ub_offer_type'] = 'Invalid offer type.';
		}

		if ( ! in_array( $normalized['_ub_status'], $this->schema->statuses(), true ) ) {
			$errors['_ub_status'] = 'Invalid offer status.';
		}

		if ( ! in_array( $normalized['_ub_discount_type'], $this->schema->discount_types(), true ) ) {
			$errors['_ub_discount_type'] = 'Invalid discount type.';
		}

		if ( $raw_discount_negative ) {
			$errors['_ub_discount_value'] = 'Discount value cannot be negative.';
		}

		if ( null !== $normalized['_ub_start_at'] && null !== $normalized['_ub_end_at'] && $normalized['_ub_start_at'] > $normalized['_ub_end_at'] ) {
			$errors['_ub_end_at'] = 'End date must be after start date.';
		}

		$rule_errors = $this->validate_rules( $normalized['_ub_rules'] );
		foreach ( $rule_errors as $index => $message ) {
			$errors[ '_ub_rules_' . $index ] = $message;
		}

		if ( 'active' === $normalized['_ub_status'] ) {
			$errors = array_replace( $errors, $this->validate_active_offer( $normalized ) );
		}

		return new ValidationResult( [] === $errors, $errors, $normalized );
	}

	/**
	 * Normalize raw meta into the schema shape.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $meta Raw meta.
	 * @return array<string, mixed>
	 */
	public function normalize( array $meta ): array {
		$normalized = array_replace( $this->schema->defaults(), $meta );

		$normalized['_ub_offer_type']               = $this->sanitize_key( $normalized['_ub_offer_type'] );
		$normalized['_ub_status']                   = $this->sanitize_key( $normalized['_ub_status'] );
		$normalized['_ub_offer_product_id']         = max( 0, (int) $normalized['_ub_offer_product_id'] );
		$normalized['_ub_trigger_product_ids']      = $this->int_list( $normalized['_ub_trigger_product_ids'] );
		$normalized['_ub_trigger_category_ids']     = $this->int_list( $normalized['_ub_trigger_category_ids'] );
		$normalized['_ub_discount_type']            = $this->sanitize_key( $normalized['_ub_discount_type'] );
		$normalized['_ub_discount_value']           = number_format( max( 0, (float) $normalized['_ub_discount_value'] ), 6, '.', '' );
		$normalized['_ub_offer_goal']               = in_array( $normalized['_ub_offer_goal'], [ 'add_on', 'upgrade', 'protection', 'threshold_helper', 'follow_on' ], true ) ? $normalized['_ub_offer_goal'] : 'add_on';
		$normalized['_ub_reason_label']             = substr( $this->sanitize_text( $normalized['_ub_reason_label'] ), 0, 80 );
		$normalized['_ub_conflict_override']        = $this->to_bool( $normalized['_ub_conflict_override'] );
		$normalized['_ub_conflict_override_reason'] = substr( $this->sanitize_text( $normalized['_ub_conflict_override_reason'] ), 0, 240 );
		$normalized['_ub_section_heading']          = substr( $this->sanitize_text( $normalized['_ub_section_heading'] ), 0, 80 );
		$normalized['_ub_headline']                 = substr( $this->sanitize_text( $normalized['_ub_headline'] ), 0, 80 );
		$normalized['_ub_body']                     = substr( $this->sanitize_html( $normalized['_ub_body'] ), 0, 240 );
		$normalized['_ub_button_text']              = substr( $this->sanitize_text( $normalized['_ub_button_text'] ), 0, 40 );
		$normalized['_ub_rules']                    = is_array( $normalized['_ub_rules'] ) ? $normalized['_ub_rules'] : [];
		$normalized['_ub_rules_match']              = in_array( $normalized['_ub_rules_match'], [ 'all', 'any' ], true ) ? $normalized['_ub_rules_match'] : 'all';
		$normalized['_ub_placement_config']         = is_array( $normalized['_ub_placement_config'] ) ? $normalized['_ub_placement_config'] : [];
		$normalized['_ub_show_image']               = $this->to_bool( $normalized['_ub_show_image'] );
		$normalized['_ub_hide_if_in_cart']          = $this->to_bool( $normalized['_ub_hide_if_in_cart'] ?? true );
		$normalized['_ub_start_at']                 = $this->normalize_datetime( $normalized['_ub_start_at'] );
		$normalized['_ub_end_at']                   = $this->normalize_datetime( $normalized['_ub_end_at'] );
		$normalized['_ub_priority']                 = (int) $normalized['_ub_priority'];

		return $normalized;
	}

	/**
	 * Normalize integer lists.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, int>
	 */
	private function int_list( $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}

		$ids = [];
		foreach ( $value as $item ) {
			$id = (int) $item;
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Sanitize a key.
	 *
	 * @param mixed $value Raw value.
	 */
	private function sanitize_key( $value ): string {
		return function_exists( 'sanitize_key' ) ? sanitize_key( (string) $value ) : strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) ?? '' );
	}

	/**
	 * Sanitize text.
	 *
	 * @param mixed $value Raw value.
	 */
	private function sanitize_text( $value ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) $value ) : trim( strip_tags( (string) $value ) );
	}

	/**
	 * Sanitize limited HTML.
	 *
	 * @param mixed $value Raw value.
	 */
	private function sanitize_html( $value ): string {
		if ( function_exists( 'wp_kses' ) ) {
			return wp_kses(
				(string) $value,
				[
					'a'      => [
						'href'  => true,
						'title' => true,
					],
					'br'     => [],
					'em'     => [],
					'strong' => [],
				]
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		return strip_tags( (string) $value, '<a><br><em><strong>' );
	}

	/**
	 * Normalize a datetime string.
	 *
	 * @param mixed $value Raw value.
	 */
	private function normalize_datetime( $value ): ?string {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}

		$timestamp = strtotime( $value );
		return false === $timestamp ? null : gmdate( 'Y-m-d H:i:s', $timestamp );
	}

	/**
	 * Cast common checkbox values.
	 *
	 * @param mixed $value Raw value.
	 */
	private function to_bool( $value ): bool {
		return in_array( $value, [ true, 1, '1', 'yes', 'on' ], true );
	}

	/**
	 * Validate fields required for a live storefront offer.
	 *
	 * @param array<string, mixed> $meta Normalized offer meta.
	 * @return array<string, string>
	 */
	private function validate_active_offer( array $meta ): array {
		$errors     = [];
		$product_id = (int) $meta['_ub_offer_product_id'];

		if ( $product_id <= 0 ) {
			$errors['_ub_offer_product_id'] = 'Offer product is required.';
		} elseif ( ! ( $this->product_exists )( $product_id ) ) {
			$errors['_ub_offer_product_id'] = 'Offer product does not exist.';
		}

		if ( '' === $meta['_ub_headline'] ) {
			$errors['_ub_headline'] = 'Headline is required.';
		}

		if ( '' === $meta['_ub_button_text'] ) {
			$errors['_ub_button_text'] = 'Button text is required.';
		}

		$product = $product_id > 0 ? ( $this->product_context )( $product_id ) : null;
		if ( is_array( $product ) ) {
			if ( false === ( $product['purchasable'] ?? true ) ) {
				$errors['_ub_offer_product_id_purchasable'] = 'Offer product is not currently purchasable.';
			}
			if ( false === ( $product['in_stock'] ?? true ) ) {
				$errors['_ub_offer_product_id_stock'] = 'Offer product is out of stock.';
			}
			if ( false === ( $product['visible'] ?? true ) ) {
				$errors['_ub_offer_product_id_visible'] = 'Offer product is not visible in the catalog.';
			}

			$product_type = (string) ( $product['type'] ?? 'simple' );
			if ( ! in_array( $product_type, [ 'simple', 'variation' ], true ) ) {
				$errors['_ub_offer_product_id_type'] = 'Offers require a simple product or variation. Composite, bundle, grouped, and variable-parent products are not supported as offer targets on any placement.';
			}

			if ( true === ( $product['subscription'] ?? false ) && 'none' !== $meta['_ub_discount_type'] ) {
				$errors['_ub_discount_type_subscription'] = 'Subscription products cannot receive UpsellBay discounts.';
			}
		}

		$discount_value = (float) $meta['_ub_discount_value'];
		if ( 'none' !== $meta['_ub_discount_type'] && $discount_value <= 0 ) {
			$errors['_ub_discount_value_required'] = 'Discount value is required when a discount type is selected.';
		}
		if ( 'percent' === $meta['_ub_discount_type'] && $discount_value > 100 ) {
			$errors['_ub_discount_value_percent'] = 'Percentage discount cannot be greater than 100.';
		}

		$position_error = $this->validate_placement_position( (string) $meta['_ub_offer_type'], $meta['_ub_placement_config'] );
		if ( '' !== $position_error ) {
			$errors['_ub_placement_config'] = $position_error;
		}

		if ( true === $meta['_ub_conflict_override'] && '' === $meta['_ub_conflict_override_reason'] ) {
			$errors['_ub_conflict_override_reason'] = 'Conflict override requires a reason.';
		}

		return $errors;
	}

	/**
	 * Validate normalized targeting rules.
	 *
	 * @param mixed $rules Rules.
	 * @return array<int, string>
	 */
	private function validate_rules( $rules ): array {
		if ( ! is_array( $rules ) ) {
			return [ 'Rules must be an array.' ];
		}

		$errors = [];
		foreach ( $rules as $index => $rule ) {
			if ( ! is_array( $rule ) ) {
				$errors[ $index ] = 'Each rule must be an object.';
				continue;
			}

			$type     = $this->rule_definitions->normalize_type( $this->sanitize_key( $rule['type'] ?? '' ) );
			$operator = $this->sanitize_key( $rule['operator'] ?? $this->rule_definitions->default_operator( $type ) );
			$value    = $rule['value'] ?? null;

			$definition = $this->rule_definitions->get( $type );
			if ( null === $definition ) {
				$errors[ $index ] = 'Rule type is not supported.';
				continue;
			}

			$operator = $this->rule_definitions->resolve_operator( $type, $operator );
			if ( null === $operator ) {
				$errors[ $index ] = RuleDefinitions::VALUE_NUMBER === ( $definition['value_type'] ?? '' )
					? 'Cart subtotal rules require a numeric comparison operator.'
					: 'Rule operator is not supported for this rule type.';
				continue;
			}

			if ( ! $this->validate_rule_value( $type, $definition, $value ) ) {
				$errors[ $index ] = $this->rule_value_error_message( $type );
				continue;
			}
		}

		return $errors;
	}

	/**
	 * Validate a rule value against its definition.
	 *
	 * @param string               $type       Rule type.
	 * @param array<string, mixed> $definition Rule definition.
	 * @param mixed                $value      Rule value.
	 */
	private function validate_rule_value( string $type, array $definition, $value ): bool {
		$value_type = (string) ( $definition['value_type'] ?? '' );

		if ( RuleDefinitions::VALUE_NUMBER === $value_type ) {
			if ( ! is_numeric( $value ) ) {
				return false;
			}

			$number = (float) $value;
			if ( $number < 0 ) {
				return false;
			}

			return 'customer_order_count' !== $type || (float) (int) $number === $number;
		}

		if ( RuleDefinitions::VALUE_STOCK_STATUS === $value_type ) {
			return isset( $this->rule_definitions->stock_statuses()[ (string) $value ] );
		}

		if ( RuleDefinitions::VALUE_ROLES === $value_type ) {
			$roles = $this->rule_value_list( $value, false );
			if ( [] === $roles ) {
				return false;
			}

			$available_roles = $this->available_role_keys();
			foreach ( $roles as $role ) {
				if ( ! in_array( (string) $role, $available_roles, true ) ) {
					return false;
				}
			}

			return true;
		}

		$ids = $this->rule_value_list( $value, true );
		if ( [] === $ids ) {
			return false;
		}

		foreach ( $ids as $id ) {
			if ( RuleDefinitions::VALUE_PRODUCTS === $value_type && ! ( $this->product_exists )( (int) $id ) ) {
				return false;
			}

			if ( RuleDefinitions::VALUE_CATEGORIES === $value_type && ! $this->term_exists( (int) $id, 'product_cat' ) ) {
				return false;
			}

			if ( RuleDefinitions::VALUE_TAGS === $value_type && ! $this->term_exists( (int) $id, 'product_tag' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Return an admin-safe validation message for a rule value.
	 *
	 * @param string $type Rule type.
	 */
	private function rule_value_error_message( string $type ): string {
		return match ( $type ) {
			'cart_product', 'viewed_product', 'exclude_if_product_in_cart' => 'Product rules require existing WooCommerce products.',
			'cart_category'                                                => 'Category rules require existing product categories.',
			'cart_tag'                                                     => 'Tag rules require existing product tags.',
			'user_role'                                                    => 'User role rules require existing role slugs.',
			'stock_status'                                                 => 'Stock status rule requires a supported stock status.',
			'customer_order_count'                                         => 'Customer order count rules require a non-negative whole number.',
			default                                                        => 'Numeric rules require a non-negative numeric value.',
		};
	}

	/**
	 * Normalize rule values to a non-empty list.
	 *
	 * @param mixed $value Rule value.
	 * @param bool  $require_integer Whether values must be numeric.
	 * @return array<int, int|string>
	 */
	private function rule_value_list( $value, bool $require_integer ): array {
		$values = is_array( $value ) ? $value : [ $value ];
		$list   = [];
		foreach ( $values as $item ) {
			if ( $require_integer ) {
				$item = (int) $item;
				if ( $item > 0 ) {
					$list[] = $item;
				}
			} else {
				$item = trim( (string) $item );
				if ( '' !== $item ) {
					$list[] = $item;
				}
			}
		}
		return $list;
	}

	/**
	 * Check whether a product taxonomy term exists.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	private function term_exists( int $term_id, string $taxonomy ): bool {
		if ( $term_id <= 0 ) {
			return false;
		}

		if ( function_exists( 'term_exists' ) ) {
			return 0 !== term_exists( $term_id, $taxonomy ) && null !== term_exists( $term_id, $taxonomy );
		}

		if ( function_exists( 'get_term' ) ) {
			$term = get_term( $term_id, $taxonomy );
			return ( ! function_exists( 'is_wp_error' ) || ! is_wp_error( $term ) ) && null !== $term;
		}

		return true;
	}

	/**
	 * Return available editable role keys.
	 *
	 * @return array<int, string>
	 */
	private function available_role_keys(): array {
		if ( function_exists( 'get_editable_roles' ) ) {
			return array_keys( get_editable_roles() );
		}

		if ( function_exists( 'wp_roles' ) ) {
			$roles = wp_roles();
			return array_keys( $roles->roles );
		}

		return [ 'administrator', 'editor', 'author', 'contributor', 'subscriber', 'customer', 'shop_manager' ];
	}

	/**
	 * Validate placement display metadata against the offer placement.
	 *
	 * @param string $offer_type Offer type.
	 * @param mixed  $config Placement config.
	 */
	private function validate_placement_position( string $offer_type, $config ): string {
		if ( ! is_array( $config ) || ! isset( $config['position'] ) || '' === (string) $config['position'] ) {
			return '';
		}

		$expected = [
			OfferSchema::TYPE_CHECKOUT_BUMP  => 'before_submit',
			OfferSchema::TYPE_PRODUCT_UPSELL => 'after_add_to_cart',
			OfferSchema::TYPE_CART_CROSSSELL => 'after_cart_table',
			OfferSchema::TYPE_THANKYOU_OFFER => 'order_received_actions',
		];

		if ( isset( $expected[ $offer_type ] ) && (string) $config['position'] !== $expected[ $offer_type ] ) {
			$messages = [
				OfferSchema::TYPE_CHECKOUT_BUMP  => 'Checkout bump display position must use the checkout bump area.',
				OfferSchema::TYPE_PRODUCT_UPSELL => 'Product page offer display position must use the product page area.',
				OfferSchema::TYPE_CART_CROSSSELL => 'Cart offer display position must use the cart offer area.',
				OfferSchema::TYPE_THANKYOU_OFFER => 'Thank-you offer display position must use the thank-you follow-on area.',
			];

			return $messages[ $offer_type ];
		}

		return '';
	}

	/**
	 * Load WooCommerce product state when WooCommerce is available.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>|null
	 */
	private function load_product_context( int $product_id ): ?array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product = wc_get_product( $product_id );
		if ( ! is_object( $product ) ) {
			return null;
		}

		return [
			'purchasable'  => ! method_exists( $product, 'is_purchasable' ) || $product->is_purchasable(),
			'visible'      => ! method_exists( $product, 'is_visible' ) || $product->is_visible(),
			'in_stock'     => ! method_exists( $product, 'is_in_stock' ) || $product->is_in_stock(),
			'stock_status' => method_exists( $product, 'get_stock_status' ) ? $product->get_stock_status() : '',
			'type'         => method_exists( $product, 'get_type' ) ? $product->get_type() : 'simple',
			'subscription' => class_exists( '\WC_Subscriptions_Product' ) && \WC_Subscriptions_Product::is_subscription( $product ),
		];
	}
}
