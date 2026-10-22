<?php
/**
 * Placement renderer coordinator.
 *
 * @package UpsellBay\Domain\Storefront
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Domain\Storefront;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Hooks;
use WPAnchorBay\UpsellBay\Data\OfferRepository;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferPrioritizer;

/**
 * Coordinates placement eligibility and delegates markup to renderers.
 *
 * This plugin ships the checkout_bump renderer by default. Additional
 * renderers can be registered through the upsellbay_register_placements hook.
 *
 * @since 1.0.0
 */
final class PlacementRenderer {

	/**
	 * Offer prioritizer.
	 *
	 * @var OfferPrioritizer
	 */
	private OfferPrioritizer $prioritizer;

	/**
	 * Placement renderers.
	 *
	 * @var array<string, OfferRendererInterface>
	 */
	private array $renderers;

	/**
	 * Offer repository for counter increments.
	 *
	 * @var OfferRepository|null
	 */
	private ?OfferRepository $repository;

	/**
	 * Date callback.
	 *
	 * @var callable(): string
	 */
	private $date_provider;

	/**
	 * Placements already rendered during this request.
	 *
	 * @since 1.0.1
	 *
	 * @var array<string, bool>
	 */
	private static array $rendered = [];

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param OfferPrioritizer                      $prioritizer  Offer prioritizer.
	 * @param array<string, OfferRendererInterface> $renderers    Renderers.
	 * @param OfferRepository|null                  $repository   Offer repository for counter increments.
	 * @param callable|null                         $date_provider Store-date callback.
	 */
	public function __construct(
		OfferPrioritizer $prioritizer,
		array $renderers,
		?OfferRepository $repository = null,
		?callable $date_provider = null
	) {
		$this->prioritizer   = $prioritizer;
		$this->renderers     = $renderers;
		$this->repository    = $repository;
		$this->date_provider = $date_provider ?? [ $this, 'store_date' ];

		/**
		 * Filter the placement renderers so an add-on can register additional placements.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, OfferRendererInterface> $renderers Renderers.
		 */
		$this->renderers = Hooks::filter( 'register_placements', $this->renderers );
	}

	/**
	 * Render eligible offers for a placement.
	 *
	 * @since 1.0.0
	 *
	 * @param string                           $placement Placement.
	 * @param array<int, array<string, mixed>> $offers    Offers.
	 * @param array<string, mixed>             $context   Context.
	 * @param int                              $limit     Limit.
	 */
	public function render( string $placement, array $offers, array $context = [], int $limit = 1 ): string {
		if ( ! isset( $this->renderers[ $placement ] ) ) {
			return '';
		}

		// A placement renders at most once per request. WooCommerce fires the
		// classic checkout hooks once per page load, so a second call means
		// something else is also rendering this placement — an add-on attached
		// to the same native hook, most often — and the shopper would see the
		// same offer twice.
		$claimed = self::has_rendered( $placement )
			|| true === Hooks::filter( 'placement_already_rendered', false, $placement );

		if ( $claimed ) {
			return '';
		}

		$selected     = $this->prioritizer->select( $offers, $placement, $context, $limit );
		$selected_ids = array_map(
			static fn ( array $offer ): int => (int) ( $offer['id'] ?? 0 ),
			$selected
		);
		$html         = '';
		$date         = ( $this->date_provider )();

		foreach ( $offers as $offer ) {
			$meta = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
			if ( (string) ( $meta['_ub_offer_type'] ?? '' ) !== $placement ) {
				continue;
			}

			$offer_id     = (int) ( $offer['id'] ?? 0 );
			$evaluation   = $this->prioritizer->evaluate( $offer, $placement, $context );
			$skip_reasons = [];

			if ( ! $evaluation['eligible'] ) {
				$skip_reasons = $evaluation['reasons'];
			} elseif ( ! in_array( $offer_id, $selected_ids, true ) ) {
				$skip_reasons = [ 'lost_priority_competition' ];
			}

			if ( [] !== $skip_reasons ) {
				Hooks::action( 'offer_skipped', $offer_id, $placement, $offer, $context, $skip_reasons );
			}
		}

		foreach ( $selected as $offer ) {
			$offer_id = (int) ( $offer['id'] ?? 0 );

			// Views are recorded as aggregate per-offer postmeta counters.
			if ( null !== $this->repository ) {
				$this->repository->increment_counter( $offer_id, 'views' );
			}

			$offer_html = $this->renderers[ $placement ]->render_offer( $offer, $context );
			/**
			 * Filter escaped offer HTML for a rendered storefront placement.
			 *
			 * @since 1.0.0
			 *
			 * @param string               $offer_html Escaped offer HTML.
			 * @param array<string, mixed> $offer      Offer payload.
			 * @param string               $placement  Placement key.
			 * @param array<string, mixed> $context    Render context.
			 */
			$offer_html = Hooks::filter( 'render_offer_html', $offer_html, $offer, $placement, $context );
			$html      .= $offer_html;
			Hooks::action( 'offer_rendered', $offer_id, $placement, $offer, $context );
		}

		if ( '' !== $html ) {
			self::mark_rendered( $placement );
		}

		return $html;
	}

	/**
	 * Whether a placement has already produced output in this request.
	 *
	 * Add-ons that render through their own controller should consult the
	 * public `upsellbay_placement_already_rendered` filter, which the host
	 * answers from this registry, before emitting their own markup.
	 *
	 * @since 1.0.1
	 *
	 * @param string $placement Placement key.
	 */
	public static function has_rendered( string $placement ): bool {
		return isset( self::$rendered[ $placement ] );
	}

	/**
	 * Record that a placement has produced output in this request.
	 *
	 * @since 1.0.1
	 *
	 * @param string $placement Placement key.
	 */
	public static function mark_rendered( string $placement ): void {
		self::$rendered[ $placement ] = true;
		Hooks::action( 'placement_rendered', $placement );
	}

	/**
	 * Clear the per-request render registry.
	 *
	 * @since 1.0.1
	 */
	public static function reset_rendered(): void {
		self::$rendered = [];
	}

	/**
	 * Return current store date.
	 */
	private function store_date(): string {
		return function_exists( 'current_time' ) ? current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );
	}
}
