<?php
/**
 * Rules for the shared WPAnchorBay deal banner and the sale line under the UpsellBay page.
 *
 * @package UpsellBay\Admin
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides where the shared deal banner may show and prints the sale line.
 *
 * The banner itself (`includes/wpab-banner/`) is shared by every WPAnchorBay plugin and is not
 * edited here. This class only narrows it for UpsellBay: never on a site that has UpsellBay Pro,
 * and when UpsellBay is the only WPAnchorBay plugin, only on the UpsellBay page and never again
 * once closed. The campaign dates come from the banner's own constants.
 *
 * @since 1.0.3
 */
final class DealPromo {
	/**
	 * First second after Black Friday 2026 (28 Nov 2026 00:00:00 UTC). From here the sale line
	 * stops saying "Black Friday". The other dates belong to the shared banner.
	 *
	 * @since 1.0.3
	 */
	public const BLACK_FRIDAY_OVER = 1795824000;

	/**
	 * The UpsellBay admin screen id prefix (WooCommerce > UpsellBay).
	 *
	 * @since 1.0.3
	 */
	private const SCREEN_PREFIX = 'woocommerce_page_upsellbay';

	/**
	 * Returns the current admin screen id, or '' when there is none.
	 *
	 * @since 1.0.3
	 *
	 * @var callable
	 */
	private $screen_id;

	/**
	 * Tells whether UpsellBay Pro is loaded.
	 *
	 * @since 1.0.3
	 *
	 * @var callable
	 */
	private $has_pro;

	/**
	 * Tells whether the current user has closed this campaign's banner.
	 *
	 * @since 1.0.3
	 *
	 * @var callable
	 */
	private $is_closed;

	/**
	 * Constructor. The callables exist so the rules can be tested without WordPress.
	 *
	 * @since 1.0.3
	 *
	 * @param callable|null $screen_id Returns the current screen id.
	 * @param callable|null $has_pro   Returns whether UpsellBay Pro is loaded.
	 * @param callable|null $is_closed Returns whether the current user closed the banner.
	 */
	public function __construct( ?callable $screen_id = null, ?callable $has_pro = null, ?callable $is_closed = null ) {
		$this->screen_id = $screen_id ?? static function (): string {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			return $screen ? (string) $screen->id : '';
		};

		$this->has_pro = $has_pro ?? static function (): bool {
			return class_exists( 'WPAnchorBay\\UpsellBayPro\\Core\\Plugin' );
		};

		$this->is_closed = $is_closed ?? static function (): bool {
			if ( ! defined( 'WPAB_BANNER_META' ) || ! defined( 'WPAB_BANNER_CAMPAIGN' ) ) {
				return false;
			}

			$closed = get_user_meta( get_current_user_id(), WPAB_BANNER_META, true );

			return is_array( $closed ) && isset( $closed[ WPAB_BANNER_CAMPAIGN ] );
		};
	}

	/**
	 * Register hooks.
	 *
	 * @since 1.0.3
	 */
	public function register_hooks(): void {
		add_filter( 'wpab_banner_show', [ $this, 'filter_banner_show' ], 10, 2 );
	}

	/**
	 * Decides whether the shared deal banner may show.
	 *
	 * Hidden on every screen when UpsellBay Pro is loaded. When UpsellBay is the only active
	 * WPAnchorBay plugin, it is kept to the UpsellBay page (not the Plugins screen) and stays closed
	 * once the user has closed it. With other WPAnchorBay plugins active, their own rules apply.
	 *
	 * @since 1.0.3
	 *
	 * @param mixed $show  Whether the banner shows.
	 * @param mixed $slugs Brand keys of the active WPAnchorBay plugins.
	 * @return bool
	 */
	public function filter_banner_show( $show, $slugs = [] ): bool {
		if ( ! $show || ( $this->has_pro )() ) {
			return false;
		}

		if ( [ 'upsellbay' ] !== array_values( (array) $slugs ) ) {
			return true;
		}

		if ( ! $this->on_upsellbay_screen() ) {
			return false;
		}

		return ! ( $this->is_closed )();
	}

	/**
	 * Which sale line to show at a given time.
	 *
	 * @since 1.0.3
	 *
	 * @param int $now Unix time.
	 * @return string 'blackfriday', 'sale', 'last_day', or '' for nothing.
	 */
	public static function promo_phase( int $now ): string {
		if ( ! defined( 'WPAB_BANNER_STARTS' ) || ! defined( 'WPAB_BANNER_ENDS' ) ) {
			return '';
		}

		$starts = (int) constant( 'WPAB_BANNER_STARTS' );
		$ends   = (int) constant( 'WPAB_BANNER_ENDS' );

		if ( $now < $starts || $now >= $ends ) {
			return '';
		}

		if ( $now >= $ends - DAY_IN_SECONDS ) {
			return 'last_day';
		}

		return $now < self::BLACK_FRIDAY_OVER ? 'blackfriday' : 'sale';
	}

	/**
	 * Print the sale line at the bottom of the UpsellBay page, for sites without UpsellBay Pro.
	 *
	 * The UpsellBay page hides the WordPress footer, so the line sits at the end of the page
	 * content instead. It is a plain link: no request is made unless it is clicked.
	 *
	 * @since 1.0.3
	 */
	public function render_footer_line(): void {
		if ( ! $this->on_upsellbay_screen() || ( $this->has_pro )() ) {
			return;
		}

		$now   = time();
		$phase = self::promo_phase( $now );
		if ( '' === $phase ) {
			return;
		}

		$url = add_query_arg(
			[
				'utm_source'   => 'upsellbay-plugin-admin',
				'utm_medium'   => 'blackfriday-footer',
				'utm_campaign' => 'blackfriday26',
				'utm_content'  => 'pro',
			],
			'https://wpanchorbay.com/deals/'
		);

		if ( 'blackfriday' === $phase ) {
			$text = esc_html__(
				'Get UpsellBay Pro with 70% OFF this Black Friday',
				'upsellbay-order-bump-for-woocommerce'
			);
		} elseif ( 'sale' === $phase ) {
			$text = esc_html__( 'Get UpsellBay Pro with 70% OFF', 'upsellbay-order-bump-for-woocommerce' );
		} else {
			$left  = max( 0, (int) constant( 'WPAB_BANNER_ENDS' ) - $now );
			$clock = sprintf(
				'%02d:%02d:%02d',
				intdiv( $left, HOUR_IN_SECONDS ),
				intdiv( $left % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ),
				$left % MINUTE_IN_SECONDS
			);
			$text  = sprintf(
				/* translators: %s: Countdown to the end of the sale, for example 05:32:10. */
				esc_html__(
					'Last day: Get UpsellBay Pro with 70%% OFF. Ends in %s',
					'upsellbay-order-bump-for-woocommerce'
				),
				sprintf(
					'<span class="upsellbay-footer-promo__clock" data-left="%1$s">%2$s</span>',
					esc_attr( (string) $left ),
					esc_html( $clock )
				)
			);
		}

		printf(
			'<p class="upsellbay-footer-promo"><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></p>',
			esc_url( $url ),
			wp_kses(
				$text,
				[
					'span' => [
						'class'     => true,
						'data-left' => true,
					],
				]
			)
		);

		if ( 'last_day' !== $phase ) {
			return;
		}

		// Tiny countdown, printed only in the last 24 hours. It counts down from the seconds left on
		// the server, so a wrong clock on the visitor's computer does not move it.
		wp_print_inline_script_tag(
			"( function () {
	var clock = document.querySelector( '.upsellbay-footer-promo__clock' );
	if ( ! clock ) { return; }
	var end = Date.now() + parseInt( clock.getAttribute( 'data-left' ), 10 ) * 1000;
	var line = clock.closest( '.upsellbay-footer-promo' );
	function pad( n ) { return ( n < 10 ? '0' : '' ) + n; }
	function tick() {
		var left = Math.max( 0, Math.round( ( end - Date.now() ) / 1000 ) );
		if ( left <= 0 ) { line.hidden = true; return; }
		clock.textContent = pad( Math.floor( left / 3600 ) ) + ':'
			+ pad( Math.floor( left % 3600 / 60 ) ) + ':' + pad( left % 60 );
		setTimeout( tick, 1000 );
	}
	tick();
}() );"
		);
	}

	/**
	 * Tells whether the current screen is the UpsellBay page.
	 *
	 * @since 1.0.3
	 *
	 * @return bool
	 */
	private function on_upsellbay_screen(): bool {
		return str_starts_with( (string) ( $this->screen_id )(), self::SCREEN_PREFIX );
	}
}
