<?php
/**
 * Compatibility notices.
 *
 * @package UpsellBay\Admin
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds dismissible compatibility and coexistence notices.
 *
 * The Pro add-on provides a deep conflict scanner via the upsellbay_register_compatibility_checkers hook.
 *
 * @since 1.0.0
 */
final class CompatibilityNotice {
	/**
	 * Register notice hooks.
	 *
	 * @since 1.0.0
	 */
	public function register_hooks(): void {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'admin_notices', [ $this, 'render' ] );
			add_action( 'upsellbay_admin_page_heading_before', [ $this, 'render' ] );
		}
	}

	/**
	 * Return active notices.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array<string, string>>
	 */
	public function notices(): array {
		$notices = [];

		// Check for CartBay coexistence directly.
		if ( $this->is_cartbay_active() ) {
			$notices[] = [
				'type'    => 'warning',
				'message' => __( 'CartBay is also active. Review your offer placements to avoid duplicate order bumps at checkout.', 'upsellbay-order-bump-for-woocommerce' ),
				'url'     => admin_url( 'admin.php?page=upsellbay&tab=help' ),
			];
		}

		// Extension seam: Pro add-on can register additional compatibility checkers.
		$pro_findings = apply_filters( 'upsellbay_compatibility_findings', [] );
		foreach ( $pro_findings as $finding ) {
			$notices[] = [
				'type'    => $finding['severity'] ?? 'warning',
				'message' => $finding['message'] ?? '',
				'url'     => $finding['url'] ?? admin_url( 'admin.php?page=upsellbay&tab=help' ),
			];
		}

		return $notices;
	}

	/**
	 * Render notices.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		foreach ( $this->notices() as $notice ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible upsellbay-notice"><p>%2$s <a href="%3$s">%4$s</a></p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] ),
				esc_url( $notice['url'] ),
				esc_html__( 'Compatibility guide', 'upsellbay-order-bump-for-woocommerce' )
			);
		}
	}

	/**
	 * Check if CartBay (free or Pro) is active.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private function is_cartbay_active(): bool {
		$cartbay_plugins = [
			'cartbay-abandoned-cart-recovery-for-woocommerce/cartbay-abandoned-cart-recovery-for-woocommerce.php',
			'cartbay-pro/cartbay-pro.php',
		];

		foreach ( $cartbay_plugins as $basename ) {
			if ( $this->is_plugin_active( $basename ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if a plugin is active.
	 *
	 * @since 1.0.0
	 *
	 * @param string $plugin_basename Plugin basename.
	 * @return bool
	 */
	private function is_plugin_active( string $plugin_basename ): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( $plugin_basename );
	}
}
