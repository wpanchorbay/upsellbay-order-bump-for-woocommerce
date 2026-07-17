<?php
/**
 * Settings admin page.
 *
 * @package UpsellBay\Admin\Settings
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Core\Hooks;
use WPAnchorBay\UpsellBay\Core\Settings;

/**
 * Handles the settings page for the free plugin.
 *
 * The free plugin only includes basic settings. The Pro add-on adds
 * the License and Logs sections through hooks.
 *
 * @since 1.0.0
 */
final class SettingsPage {

	/**
	 * Settings service.
	 *
	 * @since 1.0.0
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Capability callback.
	 *
	 * @var callable(): bool
	 */
	private $can_manage;

	/**
	 * Nonce verifier.
	 *
	 * @var callable(string): bool
	 */
	private $verify_nonce;

	/**
	 * Settings sections.
	 *
	 * @var array<string, SettingsSectionInterface>
	 */
	private array $sections;

	/**
	 * Settings section navigation.
	 *
	 * @since 1.0.0
	 *
	 * @var SettingsSectionNavigation
	 */
	private SettingsSectionNavigation $section_navigation;

	/**
	 * Settings save result prepared for the current render.
	 *
	 * @since 1.0.0
	 *
	 * @var array{success: bool, message: string}|null
	 */
	private ?array $prepared_save_result = null;

	/**
	 * Whether the prepared save notice hook has been registered.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	private bool $prepared_notice_registered = false;

	/**
	 * Whether the prepared save notice has already been rendered.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	private bool $prepared_notice_rendered = false;

	/**
	 * Whether posted settings were already handled for this render.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	private bool $posted_settings_handled = false;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Settings                             $settings       Settings service.
	 * @param callable|null                        $can_manage     Capability callback.
	 * @param callable|array<int, string>|null     $verify_nonce Nonce callback.
	 * @param array<SettingsSectionInterface>|null $sections       Sections.
	 * @param SettingsSectionNavigation|null       $section_navigation Settings section navigation.
	 */
	public function __construct( Settings $settings, ?callable $can_manage = null, callable|array|null $verify_nonce = null, ?array $sections = null, ?SettingsSectionNavigation $section_navigation = null ) {
		$this->settings           = $settings;
		$this->can_manage         = $can_manage ?? static fn (): bool => function_exists( 'current_user_can' ) && current_user_can( 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown
		$this->verify_nonce       = is_callable( $verify_nonce ) ? $verify_nonce : static fn ( string $nonce ): bool => function_exists( 'wp_verify_nonce' ) && (bool) wp_verify_nonce( $nonce, 'upsellbay_save_settings' );
		$this->sections           = [];
		$this->section_navigation = $section_navigation ?? new SettingsSectionNavigation();

		foreach ( $sections ?? [ new BasicSection(), new StyleSection(), new DataSection() ] as $section ) {
			$this->sections[ $section->id() ] = $section;
		}
	}

	/**
	 * Return sections keyed by ID.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, SettingsSectionInterface>
	 */
	public function sections(): array {
		return $this->sections;
	}

	/**
	 * Save settings.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $request Request data.
	 * @return array{success: bool, message: string}
	 */
	public function save( array $request ): array {
		if ( ! ( $this->can_manage )() ) {
			return [
				'success' => false,
				'message' => __( 'You do not have permission to manage UpsellBay settings.', 'upsellbay-order-bump-for-woocommerce' ),
			];
		}

		if ( ! ( $this->verify_nonce )( (string) ( $request['nonce'] ?? '' ) ) ) {
			return [
				'success' => false,
				'message' => __( 'Settings save could not be verified. Please try again.', 'upsellbay-order-bump-for-woocommerce' ),
			];
		}

		$active_section = $this->current_section( $request );

		if ( 'general' !== $active_section && 'data' !== $active_section ) {
			/**
			 * Fires when a non-native Settings section form is submitted.
			 *
			 * The Pro add-on uses this to handle saving its own sections
			 * (e.g. license activation) instead of the native settings option.
			 *
			 * @since 1.0.0
			 *
			 * @param string               $active_section Active section id.
			 * @param array<string, mixed> $request         Request data.
			 */
			Hooks::action( 'settings_section_save', $active_section, $request );

			return [
				'success' => true,
				'message' => __( 'Settings saved.', 'upsellbay-order-bump-for-woocommerce' ),
			];
		}

		$next = $this->settings->all();
		foreach ( $this->sections as $section ) {
			$next = $section->apply( $request, $next );
		}

		$this->settings->update( $next );

		return [
			'success' => true,
			'message' => __( 'Settings saved.', 'upsellbay-order-bump-for-woocommerce' ),
		];
	}

	/**
	 * Render settings shell.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		echo '<div class="wrap woocommerce upsellbay-admin">';
		$this->render_content();
		echo '</div>';
	}

	/**
	 * Render settings tab content.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $request Request data.
	 */
	public function render_content( array $request = [] ): void {
		$this->prepare_render();
		if ( null !== $this->prepared_save_result && ! $this->prepared_notice_rendered ) {
			$this->render_prepared_save_notice( true );
		}

		$settings       = $this->settings->all();
		$active_section = $this->current_section( $request );

		echo '<form method="post">';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( 'upsellbay_save_settings', 'nonce' );
		}

		$this->section_navigation->render( $active_section );

		if ( 'data' === $active_section ) {
			$this->render_data_section( $settings );
		} elseif ( 'general' === $active_section ) {
			$this->render_general_settings_section( $settings );
		} else {
			Hooks::action( 'settings_section_content', $active_section, $settings );
		}

		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'upsellbay-order-bump-for-woocommerce' ) . '</button></p>';
		echo '</form>';

		if ( ! $this->is_pro_active() ) {
			echo '<div class="upsellbay-pro-notice">';
			echo '<p>' . esc_html__( 'Looking for license management, analytics, import/export, and advanced rules?', 'upsellbay-order-bump-for-woocommerce' ) . '</p>';
			echo '<p><a href="https://wpanchorbay.com/plugins/upsellbay/pricing" class="button button-primary" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to UpsellBay Pro', 'upsellbay-order-bump-for-woocommerce' ) . '</a></p>';
			echo '</div>';
		}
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

	/**
	 * Render the General menu section.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 */
	private function render_general_settings_section( array $settings ): void {
		$placements = is_array( $settings['placements'] ?? null ) ? $settings['placements'] : [];
		$style      = is_array( $settings['style_tokens'] ?? null ) ? $settings['style_tokens'] : [];

		echo '<h2>' . esc_html__( 'Basic', 'upsellbay-order-bump-for-woocommerce' ) . '</h2>';
		echo '<table class="form-table upsellbay-settings-table" role="presentation"><tbody>';
		$this->checkbox_row( 'enabled', __( 'Enable offers', 'upsellbay-order-bump-for-woocommerce' ), (bool) $settings['enabled'], __( 'Allow eligible live offers to render on enabled placements.', 'upsellbay-order-bump-for-woocommerce' ), __( 'Turn this off to pause all shopper-facing UpsellBay offers without changing individual offer status.', 'upsellbay-order-bump-for-woocommerce' ) );
		$this->checkbox_row( 'test_mode', __( 'Test mode', 'upsellbay-order-bump-for-woocommerce' ), (bool) $settings['test_mode'], __( 'Limit previews and draft offer checks to store managers before shoppers see them.', 'upsellbay-order-bump-for-woocommerce' ), __( 'Use test mode while configuring offers. It should be disabled before live shoppers need to see offers.', 'upsellbay-order-bump-for-woocommerce' ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- help_tip() returns escaped WooCommerce help tip markup.
		echo '<tr><th scope="row">' . esc_html__( 'Placements', 'upsellbay-order-bump-for-woocommerce' ) . ' ' . $this->help_tip( __( 'Choose where UpsellBay is allowed to render active, eligible offers. Individual offers still need matching placement settings.', 'upsellbay-order-bump-for-woocommerce' ) ) . '</th><td>';
		echo '<div class="upsellbay-placements-grid">';
		foreach ( $this->placement_data() as $key => $data ) {
			$is_checked   = true === (bool) ( $placements[ $key ] ?? false );
			$max_display  = (int) ( $settings['placement_max_display'][ $key ] ?? 1 );
			$icon         = $data['icon'];
			$card_classes = 'upsellbay-placement-card';
			if ( $is_checked ) {
				$card_classes .= ' upsellbay-placement-card--active';
			} else {
				$card_classes .= ' upsellbay-placement-card--inactive';
			}

			echo '<div class="' . esc_attr( $card_classes ) . '" data-placement="' . esc_attr( $key ) . '">';
			echo '<div class="upsellbay-placement-card__top-row">';
			echo '<div class="upsellbay-placement-card__icon-wrapper ' . esc_attr( 'upsellbay-placement-card__icon-wrapper--' . str_replace( '_', '-', $key ) ) . '">';
			echo '<span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
			echo '</div>';

			// translators: %s: placement label.
			echo '<label class="upsellbay-placement-toggle" aria-label="' . esc_attr( sprintf( __( 'Enable %s', 'upsellbay-order-bump-for-woocommerce' ), $data['label'] ) ) . '">';
			echo '<input type="checkbox" name="placements[' . esc_attr( $key ) . ']" value="1"';
			if ( $is_checked ) {
				echo ' checked="checked"';
			}
			echo '>';
			echo '<span class="upsellbay-placement-toggle__switch" aria-hidden="true"></span>';
			echo '</label>';
			echo '</div>'; // upsellbay-placement-card__top-row.

			echo '<h3 class="upsellbay-placement-card__title">' . esc_html( $data['label'] ) . '</h3>';
			echo '<p class="upsellbay-placement-card__description">' . esc_html( $data['description'] ) . '</p>';

			echo '<hr class="upsellbay-placement-card__divider" />';

			echo '<div class="upsellbay-placement-card__control">';
			echo '<label for="upsellbay-max-display-' . esc_attr( $key ) . '" class="upsellbay-placement-card__control-label">' . esc_html__( 'Max active offers', 'upsellbay-order-bump-for-woocommerce' ) . '</label>';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- help_tip() returns escaped WooCommerce help tip markup.
			echo $this->help_tip( __( 'Maximum number of offers to show simultaneously in this placement.', 'upsellbay-order-bump-for-woocommerce' ) );
			echo '<input type="number" id="upsellbay-max-display-' . esc_attr( $key ) . '" name="placement_max_display[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $max_display ) . '" min="1" max="5" class="small-text upsellbay-placement-card__number-input" ' . ( ! $is_checked ? 'disabled' : '' ) . '>';
			echo '</div>'; // upsellbay-placement-card__control.
			echo '</div>'; // upsellbay-placement-card.
		}
		echo '</div>';
		echo '</td></tr></tbody></table>';

		echo '<h2>' . esc_html__( 'Style', 'upsellbay-order-bump-for-woocommerce' ) . '</h2>';
		echo '<table class="form-table upsellbay-settings-table" role="presentation"><tbody>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- help_tip() returns escaped WooCommerce help tip markup.
		echo '<tr><th scope="row"><label for="upsellbay-accent-color">' . esc_html__( 'Accent color', 'upsellbay-order-bump-for-woocommerce' ) . '</label> ' . $this->help_tip( __( 'Used for UpsellBay offer accents while preserving the theme and WooCommerce layout.', 'upsellbay-order-bump-for-woocommerce' ) ) . '</th><td><input id="upsellbay-accent-color" name="accent_color" type="text" class="upsellbay-color-picker" value="' . esc_attr( (string) ( $style['accent_color'] ?? Settings::DEFAULT_ACCENT_COLOR ) ) . '" data-default-color="' . esc_attr( Settings::DEFAULT_ACCENT_COLOR ) . '"></td></tr>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- help_tip() returns escaped WooCommerce help tip markup.
		echo '<tr><th scope="row"><label for="upsellbay-button-style">' . esc_html__( 'Button style', 'upsellbay-order-bump-for-woocommerce' ) . '</label> ' . $this->help_tip( __( 'Theme buttons inherit the storefront button styling. Outline keeps the offer action visually lighter.', 'upsellbay-order-bump-for-woocommerce' ) ) . '</th><td><select id="upsellbay-button-style" name="button_style">';
		foreach (
			[
				'theme'   => __( 'Use theme buttons', 'upsellbay-order-bump-for-woocommerce' ),
				'outline' => __( 'Outline', 'upsellbay-order-bump-for-woocommerce' ),
			] as $value => $label
		) {
			echo '<option value="' . esc_attr( $value ) . '"';
			if ( ( $style['button_style'] ?? 'theme' ) === $value ) {
				echo ' selected="selected"';
			}
			echo '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr></tbody></table>';
	}

	/**
	 * Render the Data menu section.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 */
	private function render_data_section( array $settings ): void {
		$retention = is_array( $settings['data_retention'] ?? null ) ? $settings['data_retention'] : [];

		echo '<h2>' . esc_html__( 'Data', 'upsellbay-order-bump-for-woocommerce' ) . '</h2>';
		echo '<table class="form-table upsellbay-settings-table" role="presentation"><tbody>';
		foreach (
			[
				'stats_days'   => __( 'Stats retention days', 'upsellbay-order-bump-for-woocommerce' ),
				'session_days' => __( 'Session retention days', 'upsellbay-order-bump-for-woocommerce' ),
				'log_days'     => __( 'Log retention days', 'upsellbay-order-bump-for-woocommerce' ),
			] as $key => $label
		) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- help_tip() returns escaped WooCommerce help tip markup.
			echo '<tr><th scope="row"><label for="upsellbay-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label> ' . $this->help_tip( $this->retention_help_text( $key ) ) . '</th><td><input id="upsellbay-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" type="number" min="1" class="small-text" value="' . esc_attr( (string) ( $settings['data_retention'][ $key ] ?? 30 ) ) . '"></td></tr>';
		}
		$this->checkbox_row( 'cleanup_on_delete', __( 'Delete data on uninstall', 'upsellbay-order-bump-for-woocommerce' ), (bool) $settings['cleanup_on_delete'], __( 'Keep this off unless the merchant explicitly wants plugin data removed during uninstall.', 'upsellbay-order-bump-for-woocommerce' ), __( 'When enabled, uninstall cleanup can remove UpsellBay settings, offers, and aggregate stats instead of preserving them.', 'upsellbay-order-bump-for-woocommerce' ) );
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Clear All Data', 'upsellbay-order-bump-for-woocommerce' ) . '</h2>';
		echo '<table class="form-table upsellbay-settings-table" role="presentation"><tbody>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th scope="row">' . esc_html__( 'Reset Application', 'upsellbay-order-bump-for-woocommerce' ) . ' ' . $this->help_tip( __( 'This will permanently delete all UpsellBay data and reset the plugin to a fresh installation state.', 'upsellbay-order-bump-for-woocommerce' ) ) . '</th>';
		echo '<td>';
		$clear_nonce = wp_create_nonce( 'upsellbay_clear_all_data' );
		$clear_url   = admin_url( 'admin-post.php?action=upsellbay_clear_all_data&_wpnonce=' . $clear_nonce );

		echo '<a href="' . esc_url( $clear_url ) . '" class="button button-secondary upsellbay-button-danger upsellbay-modal-trigger" data-modal-title="' . esc_attr__( 'Clear All Data', 'upsellbay-order-bump-for-woocommerce' ) . '" data-modal-message="' . esc_attr__( 'Are you sure you want to permanently delete all records, configurations, settings, generated data, analytics, offers and any other data stored by UpsellBay? This action is irreversible.', 'upsellbay-order-bump-for-woocommerce' ) . '" data-modal-confirm="' . esc_attr__( 'Yes, Clear All Data', 'upsellbay-order-bump-for-woocommerce' ) . '" data-modal-cancel="' . esc_attr__( 'Cancel', 'upsellbay-order-bump-for-woocommerce' ) . '">' . esc_html__( 'Clear All Data', 'upsellbay-order-bump-for-woocommerce' ) . '</a>';
		echo '<p class="description">' . esc_html__( 'Warning: This action will permanently delete all offers, configurations, analytics, and session data. It cannot be undone.', 'upsellbay-order-bump-for-woocommerce' ) . '</p>';
		echo '</td></tr>';
		echo '</tbody></table>';
	}

	/**
	 * Return the active visible Settings section.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $request Request data.
	 */
	private function current_section( array $request ): string {
		$section = $this->request_key( $request['section'] ?? '' );

		if ( isset( $this->section_navigation->sections()[ $section ] ) ) {
			return $section;
		}

		return 'general';
	}

	/**
	 * Sanitize a request key with a fallback for isolated tests.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw value.
	 */
	private function request_key( $value ): string {
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( (string) $value );
		}

		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ?? '' );
	}

	/**
	 * Process posted settings before rendering any page-level notices.
	 *
	 * @since 1.0.0
	 *
	 * @return array{success: bool, message: string}|null
	 */
	public function prepare_render(): ?array {
		if ( $this->posted_settings_handled ) {
			return $this->prepared_save_result;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$request = wp_unslash( $_REQUEST );
		$section = $this->current_section( $request );

		$this->prepared_save_result = $this->maybe_handle_posted_settings();

		$this->posted_settings_handled = true;
		if ( null !== $this->prepared_save_result && ! $this->prepared_notice_registered ) {
			add_action( 'upsellbay_admin_page_heading_before', [ $this, 'render_prepared_save_notice' ] );
			$this->prepared_notice_registered = true;
		}

		return $this->prepared_save_result;
	}

	/**
	 * Render the prepared settings save notice above the attached page header.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $inline Whether to render the notice inline for standalone settings pages.
	 */
	public function render_prepared_save_notice( bool $inline = false ): void {
		if ( null === $this->prepared_save_result ) {
			return;
		}

		$notice_class                   = true === $this->prepared_save_result['success'] ? 'notice-success' : 'notice-error';
		$this->prepared_notice_rendered = true;

		if ( $inline ) {
			echo '<div class="notice ' . esc_attr( $notice_class ) . ' inline is-dismissible"><p>' . esc_html( $this->prepared_save_result['message'] ) . '</p></div>';
			return;
		}

		echo '<div class="notice ' . esc_attr( $notice_class ) . ' upsellbay-page-notice is-dismissible"><p>' . esc_html( $this->prepared_save_result['message'] ) . '</p></div>';
	}

	/**
	 * Save settings when the settings tab form posts back to itself.
	 *
	 * @since 1.0.0
	 *
	 * @return array{success: bool, message: string}|null
	 */
	private function maybe_handle_posted_settings(): ?array {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Presence is checked before sanitizing the method string.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';

		if ( 'POST' !== $method ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save() verifies the submitted nonce and sanitizes section values; $_REQUEST is used so the ?section= query var is available alongside posted fields.
		$request = wp_unslash( $_REQUEST );

		return $this->save( $request );
	}

	/**
	 * Return placement data with labels and descriptions.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{label: string, description: string, icon: string}>
	 */
	private function placement_data(): array {
		return [
			'checkout_bump'  => [
				'label'       => __( 'Checkout bump', 'upsellbay-order-bump-for-woocommerce' ),
				'description' => __( 'Render order bumps on the checkout page before the place order button.', 'upsellbay-order-bump-for-woocommerce' ),
				'icon'        => 'dashicons-money-alt',
			],
			'product_upsell' => [
				'label'       => __( 'Product page offer (Pro)', 'upsellbay-order-bump-for-woocommerce' ),
				'description' => __( 'Show offers on product pages as add-ons or frequently bought together suggestions. Requires UpsellBay Pro.', 'upsellbay-order-bump-for-woocommerce' ),
				'icon'        => 'dashicons-store',
			],
			'cart_crosssell' => [
				'label'       => __( 'Cart offer (Pro)', 'upsellbay-order-bump-for-woocommerce' ),
				'description' => __( 'Display cross-sell and threshold offers in the cart and mini-cart. Requires UpsellBay Pro.', 'upsellbay-order-bump-for-woocommerce' ),
				'icon'        => 'dashicons-cart',
			],
			'thankyou_offer' => [
				'label'       => __( 'Thank-you offer (Pro)', 'upsellbay-order-bump-for-woocommerce' ),
				'description' => __( 'Present follow-on offers on the order received page after purchase. Requires UpsellBay Pro.', 'upsellbay-order-bump-for-woocommerce' ),
				'icon'        => 'dashicons-awards',
			],
		];
	}

	/**
	 * Render a checkbox table row.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name        Field name.
	 * @param string $label       Field label.
	 * @param bool   $checked     Whether the field is checked.
	 * @param string $description Field description.
	 * @param string $help        Optional help tip text.
	 */
	private function checkbox_row( string $name, string $label, bool $checked, string $description, string $help = '' ): void {
		echo '<tr><th scope="row">' . esc_html( $label );
		if ( '' !== $help ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- help_tip() returns escaped WooCommerce help tip markup.
			echo ' ' . $this->help_tip( $help );
		}
		echo '</th><td><label><input name="' . esc_attr( $name ) . '" type="checkbox" value="1"';
		if ( $checked ) {
			echo ' checked="checked"';
		}
		echo '> ' . esc_html( $description ) . '</label></td></tr>';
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

	/**
	 * Return help copy for retention fields.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Retention key.
	 * @return string Help text.
	 */
	private function retention_help_text( string $key ): string {
		return match ( $key ) {
			'stats_days'   => __( 'How long aggregate, non-PII offer analytics are retained for dashboard reporting.', 'upsellbay-order-bump-for-woocommerce' ),
			'session_days' => __( 'How long temporary offer session state is retained for shopper interactions such as dismissals.', 'upsellbay-order-bump-for-woocommerce' ),
			default        => __( 'How long UpsellBay operational logs are retained for troubleshooting.', 'upsellbay-order-bump-for-woocommerce' ),
		};
	}
}
