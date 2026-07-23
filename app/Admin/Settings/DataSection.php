<?php
/**
 * Data settings section.
 *
 * @package UpsellBay\Admin\Settings
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin\Settings;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Normalizes retention and cleanup settings.
 *
 * @since 1.0.0
 */
final class DataSection extends AbstractSettingsSection {
	/**
	 * Section identifier.
	 *
	 * @since 1.0.0
	 */
	public function id(): string {
		return 'data';
	}

	/**
	 * Section label.
	 *
	 * @since 1.0.0
	 */
	public function label(): string {
		return __( 'Data', 'upsellbay-order-bump-for-woocommerce' );
	}

	/**
	 * Apply submitted data settings.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $request  Request data.
	 * @param array<string, mixed> $settings Current settings.
	 * @return array<string, mixed>
	 */
	public function apply( array $request, array $settings ): array {
		$settings['cleanup_on_delete'] = $this->bool_value( $request['cleanup_on_delete'] ?? false );

		return $settings;
	}
}
