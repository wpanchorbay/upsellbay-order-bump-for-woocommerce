<?php
/**
 * Dashboard overview admin tab.
 *
 * @package UpsellBay\Admin\Dashboard
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin\Dashboard;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Admin\OverviewSummary;
use WPAnchorBay\UpsellBay\Core\Hooks;

/**
 * Renders the default UpsellBay overview tab with analytics.
 *
 * @since 1.0.0
 */
final class DashboardPage {
	/**
	 * Overview summary service.
	 *
	 * @since 1.0.0
	 *
	 * @var OverviewSummary
	 */
	private OverviewSummary $summary;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param OverviewSummary $summary Overview summary service.
	 */
	public function __construct( OverviewSummary $summary ) {
		$this->summary = $summary;
	}

	/**
	 * Render dashboard content.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $request Request data.
	 */
	public function render( array $request = [] ): void {
		$data = $this->summary->data();

		if ( 0 === (int) $data['active_offers'] ) {
			echo '<div class="upsellbay-onboarding-panel" style="background: #fff; border: 1px solid #c3c4c7; padding: 30px; '
				. 'text-align: center; margin-bottom: 24px; border-radius: 4px;">';
			echo '<h2 style="margin-top: 0;">'
				. esc_html__( 'Welcome to UpsellBay!', 'upsellbay-order-bump-for-woocommerce' ) . '</h2>';
			echo '<p style="font-size: 16px; color: #50575e; max-width: 600px; margin: 0 auto 20px;">'
				. esc_html__(
					'Increase your average order value (AOV) instantly by creating your first highly-targeted upsell offer.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';
			echo '<a href="' . esc_url( 'admin.php?page=upsellbay&tab=offers&action=edit' )
				. '" class="button button-primary button-hero">'
				. esc_html__( 'Create your first offer', 'upsellbay-order-bump-for-woocommerce' ) . '</a>';
			echo '</div>';
		}

		echo '<div class="upsellbay-overview-header">';
		echo '<h3 class="upsellbay-overview-title">'
			. esc_html__( 'Store offer status', 'upsellbay-order-bump-for-woocommerce' ) . '</h3>';
		echo '</div>';
		echo '<div class="upsellbay-card-grid upsellbay-card-grid--metrics">';
		$this->summary_item(
			__( 'Offers enabled', 'upsellbay-order-bump-for-woocommerce' ),
			true === $data['enabled']
				? __( 'Yes', 'upsellbay-order-bump-for-woocommerce' )
				: __( 'No', 'upsellbay-order-bump-for-woocommerce' ),
			__(
				'Whether live eligible offers are allowed to render on enabled placements.',
				'upsellbay-order-bump-for-woocommerce'
			)
		);
		$this->summary_item(
			__( 'Test mode', 'upsellbay-order-bump-for-woocommerce' ),
			true === $data['test_mode']
				? __( 'On', 'upsellbay-order-bump-for-woocommerce' )
				: __( 'Off', 'upsellbay-order-bump-for-woocommerce' ),
			__(
				'Admin-only preview mode for checking offers before shoppers see them.',
				'upsellbay-order-bump-for-woocommerce'
			)
		);
		$this->summary_item(
			__( 'Active offers', 'upsellbay-order-bump-for-woocommerce' ),
			(string) $data['active_offers'],
			__( 'Published offers currently marked active in UpsellBay.', 'upsellbay-order-bump-for-woocommerce' )
		);
		echo '</div>';

		echo '<div class="upsellbay-overview-header">';
		echo '<h3 class="upsellbay-overview-title">'
			. esc_html__( 'Lifetime performance', 'upsellbay-order-bump-for-woocommerce' ) . '</h3>';
		echo '</div>';
		echo '<div class="upsellbay-card-grid upsellbay-card-grid--metrics">';
		$this->summary_item(
			__( 'Views', 'upsellbay-order-bump-for-woocommerce' ),
			(string) $data['views'],
			__( 'Total offer render events across all offers.', 'upsellbay-order-bump-for-woocommerce' )
		);
		$this->summary_item(
			__( 'Accepts', 'upsellbay-order-bump-for-woocommerce' ),
			(string) $data['accepts'],
			__( 'Total accepted offers across all offers.', 'upsellbay-order-bump-for-woocommerce' )
		);
		$this->summary_item(
			__( 'Dismissals', 'upsellbay-order-bump-for-woocommerce' ),
			(string) $data['dismissals'],
			__( 'Total dismissed offers across all offers.', 'upsellbay-order-bump-for-woocommerce' )
		);
		echo '</div>';

		/**
		 * Fires after the native dashboard metrics.
		 *
		 * Allows an add-on to add date-range revenue/AOV analytics.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $request Request data.
		 */
		Hooks::action( 'dashboard_after', $request );
	}

	/**
	 * Render one dashboard metric.
	 *
	 * @since 1.0.0
	 *
	 * @param string $label Metric label.
	 * @param string $value Metric value.
	 * @param string $help  Optional help tip text.
	 */
	private function summary_item( string $label, string $value, string $help = '' ): void {
		echo '<div class="upsellbay-metric-card">';
		if ( '' !== $help ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- help_tip() returns escaped WooCommerce help tip markup.
			echo '<span class="upsellbay-metric-card__help">' . $this->help_tip( $help ) . '</span>';
		}
		echo '<span class="upsellbay-metric-card__value">' . esc_html( $value ) . '</span>';
		echo '<span class="upsellbay-metric-card__label">' . esc_html( $label ) . '</span>';
		echo '</div>';
	}

	/**
	 * Render a WooCommerce help tip when available.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Tip text.
	 * @return string Help tip markup.
	 */
	private function help_tip( string $text ): string {
		if ( function_exists( 'wc_help_tip' ) ) {
			return wc_help_tip( $text, false );
		}

		return '<span class="description">' . esc_html( $text ) . '</span>';
	}
}
