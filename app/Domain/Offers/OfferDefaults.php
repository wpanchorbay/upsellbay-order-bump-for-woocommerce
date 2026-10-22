<?php
/**
 * Merchant-facing offer defaults.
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
 * Builds safe draft defaults for new offer forms and onboarding.
 *
 * @since 1.0.0
 */
final class OfferDefaults {
	/**
	 * Return defaults for an offer type.
	 *
	 * @since 1.0.0
	 *
	 * @param string $offer_type Offer type.
	 * @return array<string, mixed>
	 */
	public function for_type( string $offer_type ): array {
		$schema     = new OfferSchema();
		$offer_type = in_array( $offer_type, $schema->offer_types(), true )
			? $offer_type
			: OfferSchema::TYPE_CHECKOUT_BUMP;
		$copy       = $this->copy_for_type( $offer_type );

		return array_replace(
			$schema->defaults(),
			[
				'_ub_offer_type'               => $offer_type,
				'_ub_status'                   => 'draft',
				'_ub_discount_type'            => 'none',
				'_ub_discount_value'           => '0.000000',
				'_ub_offer_goal'               => $copy['offer_goal'],
				'_ub_reason_label'             => $copy['reason_label'],
				'_ub_conflict_override'        => false,
				'_ub_conflict_override_reason' => '',
				'_ub_section_heading'          => $copy['section_heading'],
				'_ub_headline'                 => $copy['headline'],
				'_ub_body'                     => $copy['body'],
				'_ub_button_text'              => $copy['button_text'],
				'_ub_placement_config'         => $this->placement_config( $offer_type ),
				'_ub_show_image'               => true,
				'_ub_priority'                 => 10,
			]
		);
	}

	/**
	 * Return placement-specific copy.
	 *
	 * @param string $offer_type Offer type.
	 * @return array{offer_goal: string, reason_label: string, section_heading: string, headline: string, body: string, button_text: string}
	 */
	private function copy_for_type( string $offer_type ): array {
		$copy = [
			OfferSchema::TYPE_CHECKOUT_BUMP => [
				'offer_goal'      => 'add_on',
				'reason_label'    => __( 'Special Offer', 'upsellbay-order-bump-for-woocommerce' ),
				'section_heading' => __( 'Recommended for you', 'upsellbay-order-bump-for-woocommerce' ),
				'headline'        => __(
					'Complete your order with this add-on',
					'upsellbay-order-bump-for-woocommerce'
				),
				'body'            => __(
					'Add a relevant product before placing the order.',
					'upsellbay-order-bump-for-woocommerce'
				),
				'button_text'     => __( 'Add to order', 'upsellbay-order-bump-for-woocommerce' ),
			],
		];

		/**
		 * Filter the draft copy used to seed new offers, keyed by offer type.
		 *
		 * Extensions that register additional offer types supply their draft copy
		 * here so the shared editor can seed sensible defaults for them.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, array<string, string>> $copy Offer-type copy map.
		 */
		$copy = Hooks::filter( 'offer_type_copy', $copy );

		return $copy[ $offer_type ] ?? $copy[ OfferSchema::TYPE_CHECKOUT_BUMP ];
	}

	/**
	 * Return placement defaults.
	 *
	 * @param string $offer_type Offer type.
	 * @return array<string, string>
	 */
	private function placement_config( string $offer_type ): array {
		$positions = ( new OfferSchema() )->offer_type_positions();

		return [ 'position' => $positions[ $offer_type ] ?? 'before_submit' ];
	}
}
