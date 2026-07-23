<?php
/**
 * Offer attribution writer.
 *
 * @package UpsellBay\Domain\Attribution
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Domain\Attribution;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Constants;
use WPAnchorBay\UpsellBay\Core\Hooks;

/**
 * Writes attribution metadata through WooCommerce CRUD object methods.
 *
 * @since 1.0.0
 */
final class AttributionWriter {
	/**
	 * Write attribution to an order item.
	 *
	 * @since 1.0.0
	 *
	 * @param object               $item            WC order item-like object.
	 * @param array<string, mixed> $offer           Offer.
	 * @param string               $placement       Placement.
	 * @param string               $discount_amount Discount amount.
	 * @param string               $source_context  Source context.
	 */
	public function write_order_item( object $item, array $offer, string $placement, string $discount_amount, string $source_context ): void {
		if ( ! method_exists( $item, 'add_meta_data' ) ) {
			return;
		}

		$offer_meta       = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
		$attribution_meta = [
			Constants::ATTRIBUTION_OFFER_ID        => (int) ( $offer['id'] ?? 0 ),
			Constants::ATTRIBUTION_OFFER_TYPE      => (string) ( $offer_meta['_ub_offer_type'] ?? '' ),
			Constants::ATTRIBUTION_OFFER_PLACEMENT => $placement,
			Constants::ATTRIBUTION_DISCOUNT_TYPE   => (string) ( $offer_meta['_ub_discount_type'] ?? 'none' ),
			Constants::ATTRIBUTION_DISCOUNT_AMOUNT => $discount_amount,
			Constants::ATTRIBUTION_SOURCE_CONTEXT  => $source_context,
		];
		$attribution_meta = Hooks::filter( 'attribution_meta', $attribution_meta, $offer, $placement );

		foreach ( $attribution_meta as $key => $value ) {
			$item->add_meta_data( (string) $key, $value );
		}

		Hooks::action( 'attribution_written', $item, $attribution_meta, $offer, $placement );
	}
}
