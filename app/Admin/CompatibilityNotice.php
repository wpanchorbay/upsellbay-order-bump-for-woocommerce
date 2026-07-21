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
}
