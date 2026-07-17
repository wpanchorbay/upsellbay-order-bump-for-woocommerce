<?php
/**
 * Settings section navigation.
 *
 * @package UpsellBay\Admin\Settings
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Renders WooCommerce-style section links inside the Settings tab.
 *
 * The free plugin only includes General and Data sections.
 * The Pro add-on adds License and Logs sections via the upsellbay_settings_sections filter.
 *
 * @since 1.0.0
 */
final class SettingsSectionNavigation {

	/**
	 * Render section links.
	 *
	 * @since 1.0.0
	 *
	 * @param string $active_section Active section key.
	 */
	public function render( string $active_section ): void {
		$sections = $this->sections();
		$last_key = array_key_last( $sections );

		echo '<ul id="upsellbay-settings-section-menu" class="subsubsub upsellbay-settings-section-menu" aria-label="' . esc_attr__( 'Settings sections', 'upsellbay-order-bump-for-woocommerce' ) . '">';
		foreach ( $sections as $section_id => $section ) {
			$is_active = $section_id === $active_section;
			echo '<li><a href="' . esc_url( $section['url'] ) . '"';
			if ( $is_active ) {
				echo ' class="current" aria-current="page"';
			}
			echo '>' . esc_html( $section['label'] ) . '</a>';
			if ( $section_id !== $last_key ) {
				echo ' | ';
			}
			echo '</li>';
		}
		echo '</ul><br class="clear">';
	}

	/**
	 * Return Settings tab section links.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{label: string, url: string}>
	 */
	public function sections(): array {
		$sections = [
			'general' => [
				'label' => __( 'General', 'upsellbay-order-bump-for-woocommerce' ),
				'url'   => 'admin.php?page=upsellbay&tab=settings',
			],
			'data'    => [
				'label' => __( 'Data', 'upsellbay-order-bump-for-woocommerce' ),
				'url'   => 'admin.php?page=upsellbay&tab=settings&section=data',
			],
		];

		/**
		 * Filter Settings tab sections.
		 *
		 * The Pro add-on uses this filter to add License and Logs sections.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, array{label: string, url: string}> $sections Section map.
		 */
		return apply_filters( 'upsellbay_settings_sections', $sections );
	}
}
