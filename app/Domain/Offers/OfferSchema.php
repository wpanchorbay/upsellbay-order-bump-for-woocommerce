<?php
/**
 * Offer meta schema.
 *
 * @package UpsellBay\Domain\Offers
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Domain\Offers;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Hooks;

/**
 * Defines supported offer types, placements, and meta defaults.
 *
 * @since 1.0.0
 */
final class OfferSchema {
	public const TYPE_CHECKOUT_BUMP = 'checkout_bump';

	/**
	 * Return schema defaults.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		$defaults = [
			'_ub_offer_type'               => self::TYPE_CHECKOUT_BUMP,
			'_ub_status'                   => 'draft',
			'_ub_offer_product_id'         => 0,
			'_ub_trigger_product_ids'      => [],
			'_ub_trigger_category_ids'     => [],
			'_ub_discount_type'            => 'none',
			'_ub_discount_value'           => '0.000000',
			'_ub_offer_goal'               => 'add_on',
			'_ub_reason_label'             => '',
			'_ub_conflict_override'        => false,
			'_ub_conflict_override_reason' => '',
			'_ub_section_heading'          => '',
			'_ub_headline'                 => '',
			'_ub_body'                     => '',
			'_ub_button_text'              => '',
			'_ub_rules'                    => [],
			'_ub_rules_match'              => 'all',
			'_ub_placement_config'         => [],
			'_ub_show_image'               => true,
			'_ub_hide_if_in_cart'          => true,
			'_ub_start_at'                 => null,
			'_ub_end_at'                   => null,
			'_ub_priority'                 => 0,
		];

		/**
		 * Filter the public offer meta schema defaults.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $defaults Normalized offer meta defaults.
		 */
		return Hooks::filter( 'offer_schema', $defaults );
	}

	/**
	 * Valid offer types.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, string>
	 */
	public function offer_types(): array {
		/**
		 * Filter the offer types this install can create and validate.
		 *
		 * This plugin ships and renders only the checkout bump; it is the single
		 * source of truth for which types are selectable and saveable. Extensions
		 * register additional offer types here, and must supply matching labels
		 * (via `upsellbay_available_placements`), draft copy (via
		 * `upsellbay_offer_type_copy`), display positions (via
		 * `upsellbay_offer_type_positions`), and descriptions (via
		 * `upsellbay_offer_type_descriptions`) so a type is never exposed without
		 * the vocabulary needed to render it.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int, string> $types Available offer type keys.
		 */
		return Hooks::filter( 'offer_types', [ self::TYPE_CHECKOUT_BUMP ] );
	}

	/**
	 * Map of offer type to its required display position.
	 *
	 * The shared editor, defaults, and validator all read this map so they agree
	 * on where each offer type renders. Extensions add their `type => position`
	 * pairs here for the types they register.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public function offer_type_positions(): array {
		return Hooks::filter( 'offer_type_positions', [ self::TYPE_CHECKOUT_BUMP => 'before_submit' ] );
	}

	/**
	 * Return public placement labels.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public function placements(): array {
		$placements = [
			self::TYPE_CHECKOUT_BUMP => function_exists( '__' )
				? __( 'Checkout bump', 'upsellbay-order-bump-for-woocommerce' )
				: 'Checkout bump',
		];

		/**
		 * Filter the public placement map.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, string> $placements Placement key to label map.
		 */
		return Hooks::filter( 'available_placements', $placements );
	}

	/**
	 * Return predefined placement display position labels.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public function placement_config_positions(): array {
		$positions = [
			'before_submit' => function_exists( '__' )
				? __( 'Checkout bump, before Place order', 'upsellbay-order-bump-for-woocommerce' )
				: 'Checkout bump, before Place order',
		];

		/**
		 * Filter the predefined placement display position map.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, string> $positions Position key to label map.
		 */
		return Hooks::filter( 'placement_config_positions', $positions );
	}

	/**
	 * Valid statuses.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, string>
	 */
	public function statuses(): array {
		return [ 'active', 'paused', 'draft' ];
	}

	/**
	 * Valid discount types.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, string>
	 */
	public function discount_types(): array {
		return [ 'none', 'percent', 'fixed_amount', 'fixed_price' ];
	}
}
