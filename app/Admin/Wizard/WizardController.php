<?php
/**
 * First-run wizard controller.
 *
 * @package UpsellBay\Admin\Wizard
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin\Wizard;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use Throwable;
use WPAnchorBay\UpsellBay\Core\Settings;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferDefaults;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferService;
use WPAnchorBay\UpsellBay\Core\Request;

/**
 * Creates the first draft offer and stores onboarding completion.
 *
 * @since 1.0.0
 */
final class WizardController {
	/**
	 * Offer service.
	 *
	 * @var OfferService
	 */
	private OfferService $service;

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Offer defaults.
	 *
	 * @var OfferDefaults
	 */
	private OfferDefaults $defaults;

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
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param OfferService       $service      Offer service.
	 * @param Settings           $settings     Settings service.
	 * @param OfferDefaults|null $defaults     Offer defaults.
	 * @param callable|null      $can_manage   Capability callback.
	 * @param callable|null      $verify_nonce Nonce callback.
	 */
	public function __construct(
		OfferService $service,
		Settings $settings,
		?OfferDefaults $defaults = null,
		?callable $can_manage = null,
		?callable $verify_nonce = null
	) {
		$this->service      = $service;
		$this->settings     = $settings;
		$this->defaults     = $defaults ?? new OfferDefaults();
		$this->can_manage   = $can_manage ?? static fn (): bool => function_exists( 'current_user_can' )
			// phpcs:ignore WordPress.WP.Capabilities.Unknown
			&& current_user_can( 'manage_woocommerce' );
		$this->verify_nonce = $verify_nonce ?? static fn ( string $nonce ): bool => function_exists( 'wp_verify_nonce' ) && (bool) wp_verify_nonce(
			$nonce,
			'upsellbay_wizard'
		);
	}

	/**
	 * Complete onboarding by creating a draft offer and enabling preview mode.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $request Request data.
	 * @return array{success: bool, message: string, offer_id?: int}
	 */
	public function complete( array $request ): array {
		if ( ! ( $this->can_manage )() ) {
			return [
				'success' => false,
				'message' => __(
					'You do not have permission to run the UpsellBay wizard.',
					'upsellbay-order-bump-for-woocommerce'
				),
			];
		}

		if ( ! ( $this->verify_nonce )( Request::nonce( $request ) ) ) {
			return [
				'success' => false,
				'message' => __(
					'Wizard save could not be verified. Please try again.',
					'upsellbay-order-bump-for-woocommerce'
				),
			];
		}

		$placement = $this->sanitize_key( (string) ( $request['placement'] ?? OfferSchema::TYPE_CHECKOUT_BUMP ) );
		if ( ! in_array( $placement, ( new OfferSchema() )->offer_types(), true ) ) {
			// Free renders only the checkout bump; never persist an offer type this install cannot display.
			$placement = OfferSchema::TYPE_CHECKOUT_BUMP;
		}
		$meta = $this->defaults->for_type( $placement );
		$meta = array_replace(
			$meta,
			[
				'_ub_offer_product_id' => max( 0, (int) ( $request['offer_product_id'] ?? 0 ) ),
				'_ub_headline'         => $this->sanitize_text(
					(string) ( $request['headline'] ?? $meta['_ub_headline'] )
				),
				'_ub_discount_type'    => $this->sanitize_key(
					(string) ( $request['discount_type'] ?? $meta['_ub_discount_type'] )
				),
				'_ub_discount_value'   => (string) ( $request['discount_value'] ?? $meta['_ub_discount_value'] ),
				'_ub_rules'            => $this->rule_from_request( $request ),
			]
		);

		try {
			$offer_id = $this->service->create(
				[
					'title' => __( 'Checkout bump offer', 'upsellbay-order-bump-for-woocommerce' ),
					'meta'  => $meta,
				]
			);
		} catch ( Throwable $throwable ) {
			return [
				'success' => false,
				'message' => sprintf(
					/* translators: %s: exception message. */
					__( 'Failed to save offer via wizard: %s', 'upsellbay-order-bump-for-woocommerce' ),
					$throwable->getMessage()
				),
			];
		}

		$settings                     = $this->settings->all();
		$settings['wizard_completed'] = true;
		if ( isset( $request['enable_test_mode'] ) && '' !== (string) $request['enable_test_mode'] ) {
			$settings['test_mode'] = true;
		}
		$this->settings->update( $settings );

		return [
			'success'  => true,
			'message'  => __( 'The offer draft created.', 'upsellbay-order-bump-for-woocommerce' ),
			'offer_id' => $offer_id,
		];
	}

	/**
	 * Render wizard shell.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		echo '<div class="wrap woocommerce upsellbay-admin">';
		$this->render_content();
		echo '</div>';
	}

	/**
	 * Render setup tab content.
	 *
	 * @since 1.0.0
	 */
	public function render_content(): void {
		$result = null;

		// Only offer placements this install can actually render. This plugin
		// renders the checkout bump; extensions register more via the offer_types filter.
		$upsellbay_schema     = new OfferSchema();
		$upsellbay_placements = array_intersect_key(
			$upsellbay_schema->placements(),
			array_flip( $upsellbay_schema->offer_types() )
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['nonce'] ) ) {
			$result = $this->complete(
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				Request::sanitize( wp_unslash( $_POST ), [ '_ub_body' ], [ '_ub_rules', '_ub_placement_config' ] )
			);
		}

		$template = dirname( __DIR__, 3 ) . '/templates/admin/wizard.php';
		if ( file_exists( $template ) ) {
			include $template;
			return;
		}
	}

	/**
	 * Whether the first-run wizard has already been completed.
	 *
	 * @since 1.0.0
	 */
	public function is_completed(): bool {
		return true === (bool) $this->settings->all()['wizard_completed'];
	}

	/**
	 * Build one optional targeting rule from wizard fields.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $request Request data.
	 * @return array<int, array<string, mixed>>
	 */
	private function rule_from_request( array $request ): array {
		$rules_json = (string) ( $request['_ub_rules'] ?? '' );
		$parsed     = json_decode( $rules_json, true );

		if ( ! is_array( $parsed ) ) {
			$type = $this->sanitize_key( (string) ( $request['rule_type'] ?? '' ) );
			if ( '' !== $type ) {
				return [
					[
						'type'     => $type,
						'operator' => $this->sanitize_key( (string) ( $request['rule_operator'] ?? 'gte' ) ),
						'value'    => $this->sanitize_text( (string) ( $request['rule_value'] ?? '' ) ),
					],
				];
			}
			return [];
		}

		$sanitized = [];
		foreach ( $parsed as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['type'] ) ) {
				continue;
			}

			$value = $rule['value'] ?? '';
			if ( is_array( $value ) ) {
				$sanitized_value = [];
				foreach ( $value as $v ) {
					$sanitized_value[] = $this->sanitize_text( (string) $v );
				}
				$value = $sanitized_value;
			} else {
				$value = $this->sanitize_text( (string) $value );
			}

			$sanitized[] = [
				'type'     => $this->sanitize_key( (string) $rule['type'] ),
				'operator' => $this->sanitize_key( (string) ( $rule['operator'] ?? '' ) ),
				'value'    => $value,
			];
		}

		return $sanitized;
	}

	/**
	 * Sanitize a key.
	 *
	 * @param string $value Raw value.
	 */
	private function sanitize_key( string $value ): string {
		return function_exists( 'sanitize_key' )
			? sanitize_key( $value )
			: strtolower( preg_replace( '/[^a-z0-9_\-]/', '', $value ) ?? '' );
	}

	/**
	 * Sanitize text.
	 *
	 * @param string $value Raw value.
	 */
	private function sanitize_text( string $value ): string {
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $value );
		}

		return trim( preg_replace( '/<[^>]*>/', '', $value ) ?? '' );
	}
}
