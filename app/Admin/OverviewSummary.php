<?php
/**
 * Admin overview summary.
 *
 * @package UpsellBay\Admin
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Settings;
use WPAnchorBay\UpsellBay\Data\OfferRepository;

/**
 * Provides compact operational summary data for admin screens.
 *
 * @since 1.0.0
 */
final class OverviewSummary {
	/**
	 * Offer repository.
	 *
	 * @since 1.0.0
	 *
	 * @var OfferRepository
	 */
	private OfferRepository $offers;

	/**
	 * Settings service.
	 *
	 * @since 1.0.0
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param OfferRepository $offers   Offer repository.
	 * @param Settings        $settings Settings service.
	 */
	public function __construct( OfferRepository $offers, ?Settings $settings = null ) {
		$this->offers   = $offers;
		$this->settings = $settings;
	}

	/**
	 * Return summary data.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function data(): array {
		$settings      = $this->settings->all();
		$offers        = $this->offers->query( [ 'limit' => 200 ] );
		$active_offers = 0;
		$views         = 0;
		$accepts       = 0;
		$dismissals    = 0;

		foreach ( $offers as $offer ) {
			$meta = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
			if ( 'active' === ( $meta['_ub_status'] ?? '' ) ) {
				++$active_offers;
			}

			$offer_id    = (int) ( $offer['id'] ?? 0 );
			$views      += $this->offers->get_counter( $offer_id, 'views' );
			$accepts    += $this->offers->get_counter( $offer_id, 'accepts' );
			$dismissals += $this->offers->get_counter( $offer_id, 'dismissals' );
		}

		return [
			'enabled'       => (bool) $settings['enabled'],
			'test_mode'     => (bool) $settings['test_mode'],
			'active_offers' => $active_offers,
			'views'         => $views,
			'accepts'       => $accepts,
			'dismissals'    => $dismissals,
			'warnings'      => [],
		];
	}
}
