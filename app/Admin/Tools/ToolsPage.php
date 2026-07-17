<?php
/**
 * Tools admin page.
 *
 * @package UpsellBay\Admin\Tools
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin\Tools;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WPAnchorBay\UpsellBay\Core\Hooks;

/**
 * Renders the Tools tab shell.
 *
 * The free plugin has no tools of its own. The Pro add-on renders
 * import/export and other utilities here via the upsellbay_tools_tab_content action.
 *
 * @since 1.0.0
 */
final class ToolsPage {
	/**
	 * Render tools shell.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		echo '<div class="wrap woocommerce upsellbay-admin">';
		$this->render_content();
		echo '</div>';
	}

	/**
	 * Render tools tab content.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $request Request data.
	 */
	public function render_content( array $request = [] ): void {
		if ( $this->is_pro_active() ) {
			Hooks::action( 'tools_tab_content', $request );
			return;
		}

		echo '<div class="upsellbay-card" style="background: #fff; padding: 20px; border: 1px solid #c3c4c7; box-shadow: 0 1px 1px rgba(0,0,0,.04);">';
		echo '<h2 style="margin-top:0;">' . esc_html__( 'Import & Export', 'upsellbay-order-bump-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Backing up, migrating, and bulk-importing UpsellBay offers is available in UpsellBay Pro.', 'upsellbay-order-bump-for-woocommerce' ) . '</p>';
		echo '<p><a href="https://wpanchorbay.com/plugins/upsellbay/pricing" class="button button-primary" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to UpsellBay Pro', 'upsellbay-order-bump-for-woocommerce' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Check whether the UpsellBay Pro add-on is active.
	 *
	 * @since 1.0.0
	 */
	private function is_pro_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			if ( ! defined( 'ABSPATH' ) ) {
				return false;
			}

			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'upsellbay/upsellbay.php' );
	}
}
