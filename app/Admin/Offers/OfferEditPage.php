<?php
/**
 * Offer editor admin page.
 *
 * @package UpsellBay\Admin\Offers
 */

declare(strict_types=1);

namespace WPAnchorBay\UpsellBay\Admin\Offers;

defined( 'ABSPATH' ) || exit;

use WPAnchorBay\UpsellBay\Core\Hooks;
use WPAnchorBay\UpsellBay\Data\OfferRepository;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferService;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferDefaults;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferValidator;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleDefinitions;
use WPAnchorBay\UpsellBay\Utils\PriceLabel;
use Throwable;
use WPAnchorBay\UpsellBay\Core\Request;

/**
 * Handles offer editor forms and native admin notices.
 *
 * @since 1.0.0
 */
final class OfferEditPage {
	/**
	 * Offer service.
	 *
	 * @since 1.0.0
	 *
	 * @var OfferService
	 */
	private OfferService $service;

	/**
	 * Offer validator.
	 *
	 * @since 1.0.0
	 *
	 * @var OfferValidator
	 */
	private OfferValidator $validator;

	/**
	 * Offer repository.
	 *
	 * @since 1.0.0
	 *
	 * @var OfferRepository
	 */
	private OfferRepository $repository;

	/**
	 * Offer defaults.
	 *
	 * @since 1.0.0
	 *
	 * @var OfferDefaults
	 */
	private OfferDefaults $defaults;

	/**
	 * Offers section navigation.
	 *
	 * @since 1.0.0
	 *
	 * @var OfferSectionNavigation
	 */
	private OfferSectionNavigation $section_navigation;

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
	 * Meta for the offer currently being rendered.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, mixed>
	 */
	private array $current_meta = [];

	/**
	 * Discount calculator.
	 *
	 * @since 1.0.0
	 *
	 * @var DiscountCalculator
	 */
	private DiscountCalculator $discount_calculator;

	/**
	 * Rule definitions.
	 *
	 * @since 1.0.0
	 *
	 * @var RuleDefinitions
	 */
	private RuleDefinitions $rule_definitions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param OfferService                $service            Offer service.
	 * @param OfferValidator              $validator          Offer validator.
	 * @param callable|null               $can_manage         Capability callback.
	 * @param callable|null               $verify_nonce       Nonce callback.
	 * @param OfferDefaults|null          $defaults           Offer defaults.
	 * @param OfferSectionNavigation|null $section_navigation Offers section navigation.
	 * @param OfferRepository|null        $repository         Offer repository.
	 */
	public function __construct(
		OfferService $service,
		OfferValidator $validator,
		?callable $can_manage = null,
		?callable $verify_nonce = null,
		?OfferDefaults $defaults = null,
		?OfferSectionNavigation $section_navigation = null,
		?OfferRepository $repository = null
	) {
		$this->service             = $service;
		$this->validator           = $validator;
		$this->repository          = $repository ?? new OfferRepository( $validator );
		$this->defaults            = $defaults ?? new OfferDefaults();
		$this->section_navigation  = $section_navigation ?? new OfferSectionNavigation();
		$this->discount_calculator = new DiscountCalculator();
		$this->rule_definitions    = new RuleDefinitions();
		$this->can_manage          = $can_manage ?? static fn (): bool => function_exists( 'current_user_can' )
			// phpcs:ignore WordPress.WP.Capabilities.Unknown
			&& current_user_can( 'manage_woocommerce' );
		$this->verify_nonce        = $verify_nonce ?? static fn ( string $nonce ): bool => function_exists(
			'wp_verify_nonce'
		)
			&& (bool) wp_verify_nonce(
				$nonce,
				'upsellbay_save_offer'
			);
	}

	/**
	 * Save submitted offer data.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $request Request data.
	 * @return array{success: bool, message: string, offer_id?: int}
	 */
	public function save( array $request ): array {
		if ( ! ( $this->can_manage )() ) {
			return [
				'success' => false,
				'message' => __(
					'You do not have permission to manage UpsellBay offers.',
					'upsellbay-order-bump-for-woocommerce'
				),
			];
		}

		if ( ! ( $this->verify_nonce )( Request::nonce( $request ) ) ) {
			return [
				'success' => false,
				'message' => __(
					'Offer save could not be verified. Please try again.',
					'upsellbay-order-bump-for-woocommerce'
				),
			];
		}

		$title = $this->sanitize_text( (string) ( $request['title'] ?? '' ) );

		if ( '' === $title ) {
			return [
				'success' => false,
				'message' => __( 'Offer name is required.', 'upsellbay-order-bump-for-woocommerce' ),
			];
		}

		$meta = $this->submitted_meta( $request );

		/**
		 * Filter offer meta before validation and persistence.
		 *
		 * Allows an add-on to inject its own advanced rule/placement fields.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $meta    Submitted offer meta.
		 * @param array<string, mixed> $request Raw request data.
		 */
		$meta = Hooks::filter( 'before_save_bump', $meta, $request );

		$valid = $this->validator->validate( $meta );

		if ( ! $valid->is_valid() ) {
			return [
				'success' => false,
				'message' => implode( ' ', $valid->errors() ),
			];
		}

		try {
			$offer_id = isset( $request['offer_id'] ) ? (int) $request['offer_id'] : 0;
			if ( $offer_id > 0 ) {
				$this->service->update(
					$offer_id,
					[
						'title' => $title,
						'meta'  => $valid->data(),
					]
				);
			} else {
				$offer_id = $this->service->create(
					[
						'title' => $title,
						'meta'  => $valid->data(),
					]
				);
			}
		} catch ( Throwable $throwable ) {
			return [
				'success' => false,
				'message' => sprintf(
					/* translators: %s: exception message. */
					__( 'Failed to save offer: %s', 'upsellbay-order-bump-for-woocommerce' ),
					$throwable->getMessage()
				),
			];
		}

		/**
		 * Fires after an offer has been persisted.
		 *
		 * Allows an add-on to persist its own extra meta and run
		 * post-save diagnostics (conflict detection, visibility checks).
		 *
		 * @since 1.0.0
		 *
		 * @param int                  $offer_id Saved offer ID.
		 * @param array<string, mixed> $meta     Persisted, validated offer meta.
		 */
		Hooks::action( 'after_save_bump', $offer_id, $valid->data() );

		$message = __( 'Offer saved.', 'upsellbay-order-bump-for-woocommerce' );

		return [
			'success'  => true,
			'message'  => $message,
			'offer_id' => $offer_id,
		];
	}

	/**
	 * Normalize rule rows submitted by the editor.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rules Raw rules.
	 * @return array<int, array<string, mixed>>
	 */
	public function normalize_rules( array $rules ): array {
		$normalized = [];

		foreach ( $rules as $rule ) {
			$type       = $this->normalize_rule_type( (string) ( $rule['type'] ?? '' ) );
			$definition = $this->rule_definitions->get( $type );
			if ( null === $definition ) {
				continue;
			}

			$operator = $this->rule_definitions->resolve_operator(
				$type,
				(string) ( $rule['operator'] ?? $this->rule_definitions->default_operator( $type ) )
			);
			if ( null === $operator ) {
				$operator = $this->rule_definitions->default_operator( $type );
			}

			$normalized[] = [
				'type'     => $type,
				'operator' => $operator,
				'value'    => $this->normalize_rule_value( $definition, $rule['value'] ?? null ),
			];
		}

		return $normalized;
	}

	/**
	 * Return progressive editor sections.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{label: string, collapsed: bool, fields: array<int, string>}>
	 */
	public function sections(): array {
		return [
			'basics'    => [
				'label'     => __( 'Required basics', 'upsellbay-order-bump-for-woocommerce' ),
				'collapsed' => false,
				'fields'    => [
					'title',
					'_ub_status',
					'_ub_offer_type',
					'_ub_offer_goal',
					'_ub_offer_product_id',
					'_ub_reason_label',
					'_ub_section_heading',
					'_ub_headline',
					'_ub_body',
					'_ub_button_text',
				],
			],
			'targeting' => [
				'label'     => __( 'Targeting rules', 'upsellbay-order-bump-for-woocommerce' ),
				'collapsed' => false,
				'fields'    => [ '_ub_rules_match', '_ub_rules' ],
			],
			'discount'  => [
				'label'     => __( 'Discount', 'upsellbay-order-bump-for-woocommerce' ),
				'collapsed' => false,
				'fields'    => [ '_ub_discount_type', '_ub_discount_value' ],
			],
			'placement' => [
				'label'     => __( 'Display settings', 'upsellbay-order-bump-for-woocommerce' ),
				'collapsed' => false,
				'fields'    => [ '_ub_show_image', '_ub_hide_if_in_cart', '_ub_placement_config' ],
			],
			'schedule'  => [
				'label'     => __( 'Schedule and priority', 'upsellbay-order-bump-for-woocommerce' ),
				'collapsed' => false,
				'fields'    => [ '_ub_start_at', '_ub_end_at', '_ub_priority' ],
			],
			'advanced'  => [
				'label'     => __( 'Advanced metadata', 'upsellbay-order-bump-for-woocommerce' ),
				'collapsed' => false,
				'fields'    => [
					'_ub_stats_summary',
					'_ub_trigger_product_ids',
					'_ub_trigger_category_ids',
					'_ub_conflict_override',
				],
			],
		];
	}

	/**
	 * Return WooCommerce-native help-tip copy keyed by field group.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public function help_tips(): array {
		return [
			'product_selection'      => __(
				'Choose the product shoppers can add from this offer. Product and stock are validated again before cart changes.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'rules'                  => __(
				'Rules narrow when an offer appears. Leave them empty for a simple first offer.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'discount'               => __(
				// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- A translatable string must stay one literal.
				'Discounts are calculated server-side from the selected product price. The updated price preview below the discount fields refreshes as you edit.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'display_limits'         => __(
				'Priority controls which eligible offer wins when a placement has a display limit.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'test_mode'              => __(
				'Test mode lets admins preview offers before shoppers can see them.',
				'upsellbay-order-bump-for-woocommerce'
			),
			'compatibility_warnings' => __(
				'Compatibility notices flag checkout plugins that may alter the placement area.',
				'upsellbay-order-bump-for-woocommerce'
			),
		];
	}

	/**
	 * Return accessibility metadata for the editor controls.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, string>>
	 */
	public function accessibility(): array {
		return [
			'offer_product_id' => [
				'label_for'        => 'upsellbay-offer-product-id',
				'aria_describedby' => 'upsellbay-offer-product-help',
			],
			'rules_table'      => [
				'role'       => 'group',
				'aria_label' => __( 'Offer targeting rules', 'upsellbay-order-bump-for-woocommerce' ),
			],
			'advanced_toggle'  => [
				'role'          => 'button',
				'aria_expanded' => 'false',
			],
		];
	}

	/**
	 * Render editor shell.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		echo '<div class="wrap woocommerce upsellbay-admin upsellbay-offer-editor">';
		$this->render_content();
		echo '</div>';
	}

	/**
	 * Render editor tab content.
	 *
	 * @since 1.0.0
	 */
	public function render_content(): void {
		$offer_id = $this->current_offer_id();
		$offer    = null;

		if ( $offer_id > 0 ) {
			$offer = $this->service->get( $offer_id );
		}

		// The requested ID did not resolve to one of our offers (a typo, or an ID
		// belonging to another post type). Fall back to a clean "new offer" form:
		// keeping the ID would emit it as a hidden field and the save would then
		// overwrite whatever post that ID actually points at.
		if ( null === $offer ) {
			$offer_id = 0;
		}

		$this->section_navigation->render( null !== $offer ? '' : 'add_offer' );
		$this->render_notices();

		$meta               = null !== $offer ? $offer['meta'] : $this->new_offer_meta();
		$title              = null !== $offer ? $offer['title'] : '';
		$this->current_meta = $meta;

		if ( null !== $offer ) {
			$context    = [];
			$offer_type = $meta['_ub_offer_type'] ?? '';

			if ( function_exists( 'wc_get_checkout_url' ) ) {
				$context['checkout_url'] = wc_get_checkout_url();
			}
			if ( function_exists( 'wc_get_cart_url' ) ) {
				$context['cart_url'] = wc_get_cart_url();
			}
			if ( function_exists( 'WC' ) && WC()->cart ) {
				$context['cart_product_ids'] = array_map(
					static fn ( array $cart_item ): int => (int) ( $cart_item['product_id'] ?? 0 ),
					WC()->cart->get_cart()
				);
			}
			if ( 'thankyou_offer' === $offer_type && function_exists( 'wc_get_orders' ) ) {
				$latest_orders = wc_get_orders(
					[
						'limit'   => 1,
						'orderby' => 'date',
						'order'   => 'DESC',
						'status'  => [ 'wc-processing', 'wc-completed', 'wc-on-hold' ],
					]
				);
				if (
					is_array( $latest_orders )
					&& [] !== $latest_orders
					&& is_callable( [ $latest_orders[0], 'get_checkout_order_received_url' ] )
				) {
					$context['order_received_url'] = $latest_orders[0]->get_checkout_order_received_url();
				}
			}

			$preview_builder = new \WPAnchorBay\UpsellBay\Admin\PreviewLinks();
			$preview         = $preview_builder->for_offer( $offer, $context );

			$preview_info = '';
			if ( 'product_upsell' === $offer_type ) {
				$preview_info = __(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- A translatable string must stay one literal.
					'To ensure reliable previews, this links to the first targeted product in your rules. If you only target categories instead of specific products, the automated preview link will be unavailable.',
					'upsellbay-order-bump-for-woocommerce'
				);
			} elseif ( 'thankyou_offer' === $offer_type ) {
				$preview_info = __(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- A translatable string must stay one literal.
					'Previews use your most recent WooCommerce order. If you haven\'t placed an order yet, you may need to complete a test checkout first.',
					'upsellbay-order-bump-for-woocommerce'
				);
			} elseif ( 'cart_crosssell' === $offer_type ) {
				$preview_info = __(
					'Links directly to your cart page. Add an item to your cart to see the offer preview.',
					'upsellbay-order-bump-for-woocommerce'
				);
			} elseif ( 'checkout_bump' === $offer_type ) {
				$preview_info = __(
					'Links directly to your checkout page. You must have an item in your cart to view checkout.',
					'upsellbay-order-bump-for-woocommerce'
				);
			}

			echo '<div id="upsellbay-offer-header" style="display: flex; justify-content: space-between; '
				. 'align-items: flex-start; margin-bottom: 8px;">';
			echo '<div>';
			echo '<h2 class="wp-heading-inline" style="margin-bottom: 4px;">'
				. esc_html(
					/* translators: %d: offer ID */
					sprintf( __( 'UpsellBay Offer: ID - %d', 'upsellbay-order-bump-for-woocommerce' ), $offer_id )
				)
				. '</h2>';
			echo '<p class="description" style="margin-top: 0;">'
				. esc_html__( 'You can modify and save data', 'upsellbay-order-bump-for-woocommerce' ) . '</p>';
			echo '</div>';
			echo '<div style="display: flex; align-items: center; gap: 4px;">';
			if ( '' !== $preview_info && function_exists( 'wc_help_tip' ) ) {
				echo wp_kses_post( wc_help_tip( $preview_info ) );
			}
			if ( $preview['available'] ) {
				printf(
					'<a href="%1$s" target="_blank" class="button button-secondary" title="%2$s">%3$s '
					. '<span class="dashicons dashicons-external" style="line-height: inherit; font-size: 14px; margin-left: 2px;"></span></a>',
					esc_url( $preview['url'] ),
					esc_attr( $preview['message'] ),
					esc_html__( 'View Live', 'upsellbay-order-bump-for-woocommerce' )
				);
			} else {
				printf(
					'<button type="button" class="button button-secondary disabled" title="%1$s" disabled>%2$s '
					. '<span class="dashicons dashicons-external" style="line-height: inherit; font-size: 14px; margin-left: 2px;"></span></button>',
					esc_attr( $preview['message'] ),
					esc_html__( 'View Live', 'upsellbay-order-bump-for-woocommerce' )
				);
			}
			echo '</div>';
			echo '</div>';

		} else {
			echo '<h2 id="upsellbay-offer-header" class="wp-heading-inline">'
				. esc_html__( 'Add UpsellBay Offer', 'upsellbay-order-bump-for-woocommerce' ) . '</h2>';
		}
		echo '<hr class="wp-header-end">';
		echo '<form method="post" id="upsellbay-offer-editor-form">';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( 'upsellbay_save_offer', 'nonce' );
		}

		if ( $offer_id > 0 ) {
			echo '<input type="hidden" name="offer_id" value="' . esc_attr( (string) $offer_id ) . '">';
		}

		foreach ( $this->sections() as $section_id => $section ) {
			$classes = 'postbox upsellbay-offer-editor__section';
			if ( $section['collapsed'] ) {
				$classes .= ' closed';
			}
			echo '<div class="' . esc_attr( $classes ) . '" id="upsellbay-section-' . esc_attr( $section_id ) . '">';
			echo '<h2><span>' . esc_html( $section['label'] ) . '</span></h2>';
			echo '<div class="inside"><table class="form-table" role="presentation"><tbody>';
			foreach ( $section['fields'] as $field ) {
				$value = 'title' === $field ? $title : ( $meta[ $field ] ?? '' );
				$this->render_field_row( $field, $value );
			}
			echo '</tbody></table></div></div>';
		}

		/**
		 * Fires after the native offer editor sections render.
		 *
		 * Allows an add-on to render its own advanced rule and
		 * extra placement-config sections.
		 *
		 * @since 1.0.0
		 *
		 * @param int                  $offer_id   Offer ID, or 0 for a new offer.
		 * @param array<string, mixed> $meta       Current offer meta.
		 * @param string               $offer_type Current offer type.
		 */
		Hooks::action( 'offer_edit_extra_sections', $offer_id, $meta, (string) ( $meta['_ub_offer_type'] ?? '' ) );

		echo '<div id="upsellbay-offer-summary" class="notice notice-info inline" '
			. 'style="margin-bottom: 15px; display: none; border-left-color: #007cba;"></div>';
		echo '<p class="submit" style="display: flex; gap: 8px; align-items: center;">';
		echo '<button type="submit" class="button button-primary">'
			. esc_html__( 'Save offer', 'upsellbay-order-bump-for-woocommerce' ) . '</button>';
		echo '<a class="button" href="' . esc_url( 'admin.php?page=upsellbay&tab=offers' ) . '">'
			. esc_html__( 'Back to offers', 'upsellbay-order-bump-for-woocommerce' ) . '</a>';

		if ( $offer_id > 0 ) {
			$delete_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=upsellbay_delete_offer&offer_id=' . $offer_id ),
				'upsellbay_delete_offer'
			);
			echo '<a href="' . esc_url( $delete_url )
				. '" class="button button-link-delete upsellbay-button-danger upsellbay-modal-trigger" '
				. 'style="margin-left: auto; color: #b32d2e;" data-modal-title="'
				. esc_attr__( 'Delete Offer', 'upsellbay-order-bump-for-woocommerce' ) . '" data-modal-message="'
				. esc_attr__(
					'Are you sure you want to permanently delete this offer? This cannot be undone.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '" data-modal-confirm="' . esc_attr__( 'Delete', 'upsellbay-order-bump-for-woocommerce' )
				. '" data-modal-cancel="' . esc_attr__( 'Cancel', 'upsellbay-order-bump-for-woocommerce' ) . '">'
				. esc_html__( 'Delete offer', 'upsellbay-order-bump-for-woocommerce' ) . '</a>';
		}

		echo '</p>';
		echo '</form>';
		$this->current_meta = [];
	}

	/**
	 * Render all page notices between the section menu and the offer header.
	 *
	 * Outputs redirect success/error messages in a single region so every
	 * notice appears consistently between #upsellbay-offers-section-menu
	 * and #upsellbay-offer-header.
	 *
	 * @since 1.0.0
	 */
	private function render_notices(): void {
		$has_redirect_notices = false;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['ub_message'] ) || isset( $_GET['ub_error'] ) || isset( $_GET['wc_message'] ) || isset( $_GET['wc_error'] ) ) {
			$has_redirect_notices = true;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $has_redirect_notices ) {
			return;
		}

		echo '<div class="upsellbay-page-notices">';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['ub_message'] ) ) {
			$message = sanitize_text_field( wp_unslash( $_GET['ub_message'] ) );
			echo '<div class="notice notice-success upsellbay-page-notice"><p>' . esc_html( $message ) . '</p></div>';
		}

		if ( isset( $_GET['wc_message'] ) ) {
			$message = sanitize_text_field( wp_unslash( $_GET['wc_message'] ) );
			echo '<div class="notice notice-success upsellbay-page-notice"><p>' . esc_html( $message ) . '</p></div>';
		}

		if ( isset( $_GET['ub_error'] ) ) {
			$error = sanitize_text_field( wp_unslash( $_GET['ub_error'] ) );
			echo '<div class="notice notice-error upsellbay-page-notice"><p>' . esc_html( $error ) . '</p></div>';
		}

		if ( isset( $_GET['wc_error'] ) ) {
			$error = sanitize_text_field( wp_unslash( $_GET['wc_error'] ) );
			echo '<div class="notice notice-error upsellbay-page-notice"><p>' . esc_html( $error ) . '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '</div>';
	}

	/**
	 * Resolve the current offer ID from the request.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	private function current_offer_id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['offer_id'] ) ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			return function_exists( 'absint' )
				? absint( $_GET['offer_id'] )
				: (int) $_GET['offer_id'];
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['id'] ) ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			return function_exists( 'absint' )
				? absint( $_GET['id'] )
				: (int) $_GET['id'];
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		return 0;
	}

	/**
	 * Render an editor field row.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field Field key.
	 * @param mixed  $value Field value.
	 */
	private function render_field_row( string $field, $value = '' ): void {
		$labels    = [
			'title'                    => __( 'Offer name', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_status'               => __( 'Status', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_offer_type'           => __( 'Offer type', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_offer_product_id'     => __( 'Offer product', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_headline'             => __( 'Headline', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_body'                 => __( 'Body text', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_button_text'          => __( 'Button text', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_rules_match'          => __( 'Rule matching', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_rules'                => __( 'Rules', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_discount_type'        => __( 'Discount type', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_discount_value'       => __( 'Discount value', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_show_image'           => __( 'Show product image', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_hide_if_in_cart'      => __( 'Hide if in cart', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_placement_config'     => __( 'Display position', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_start_at'             => __( 'Start date', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_end_at'               => __( 'End date', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_priority'             => __( 'Priority', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_stats_summary'        => __( 'Performance', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_trigger_product_ids'  => __( 'Trigger product IDs', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_trigger_category_ids' => __( 'Trigger category IDs', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_offer_goal'           => __( 'Offer goal', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_reason_label'         => __( 'Reason label', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_section_heading'      => __( 'Section heading', 'upsellbay-order-bump-for-woocommerce' ),
			'_ub_conflict_override'    => __( 'Conflict override', 'upsellbay-order-bump-for-woocommerce' ),
		];
		$label     = $labels[ $field ] ?? $field;
		$label_for = '_ub_placement_config' === $field
			? 'upsellbay-_ub_placement_config-position'
			: 'upsellbay-' . $field;

		$is_required_field = in_array(
			$field,
			[ 'title', '_ub_status', '_ub_offer_type', '_ub_offer_product_id', '_ub_headline', '_ub_button_text' ],
			true
		);
		echo '<tr><th scope="row"><label for="' . esc_attr( $label_for ) . '">' . esc_html( $label );
		if ( $is_required_field ) {
			echo ' <span class="required" style="color: #d63638;" title="'
				. esc_attr__( 'Required', 'upsellbay-order-bump-for-woocommerce' ) . '">*</span>';
		}
		echo '</label></th><td>';

		if ( '_ub_stats_summary' === $field ) {
			$this->render_stats_summary();
		} elseif ( '_ub_offer_type' === $field ) {
			$descriptions = $this->offer_type_descriptions();

			echo '<select id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" required aria-required="true">';
			echo '<option value="">' . esc_html__( 'Select an offer type', 'upsellbay-order-bump-for-woocommerce' )
				. '</option>';
			foreach ( $this->offer_type_options() as $option_val => $option_label ) {
				echo '<option value="' . esc_attr( $option_val ) . '" ' . selected( $value, $option_val, false ) . '>'
					. esc_html( $option_label ) . '</option>';
			}
			echo '</select>';
			echo '<p id="upsellbay-offer-type-description" class="description" data-upsellbay-offer-type-description data-descriptions="'
				. esc_attr( wp_json_encode( $descriptions ) ) . '"'
				. ( isset( $descriptions[ (string) $value ] ) ? '' : ' hidden' ) . '>';
			if ( isset( $descriptions[ (string) $value ] ) ) {
				echo esc_html( $descriptions[ (string) $value ] );
			}
			echo '</p>';
		} elseif ( '_ub_rules_match' === $field ) {
			echo '<select id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field ) . '">';
			echo '<option value="all" ' . selected( $value, 'all', false ) . '>'
				. esc_html__( 'All rules', 'upsellbay-order-bump-for-woocommerce' ) . '</option>';
			echo '<option value="any" ' . selected( $value, 'any', false ) . '>'
				. esc_html__( 'Any rule', 'upsellbay-order-bump-for-woocommerce' ) . '</option>';
			echo '</select>';
		} elseif ( '_ub_status' === $field ) {
			echo '<select id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field ) . '">';
			foreach (
				[
					'draft'  => __( 'Draft', 'upsellbay-order-bump-for-woocommerce' ),
					'active' => __( 'Active', 'upsellbay-order-bump-for-woocommerce' ),
					'paused' => __( 'Paused', 'upsellbay-order-bump-for-woocommerce' ),
				] as $option_val => $option_label
			) {
				echo '<option value="' . esc_attr( $option_val ) . '" ' . selected( $value, $option_val, false ) . '>'
					. esc_html( $option_label ) . '</option>';
			}
			echo '</select>';
			echo '<p class="description">'
				. esc_html__(
					'Draft offers are only visible in the admin. Active offers are shown to shoppers. Paused offers are temporarily hidden.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';
		} elseif ( '_ub_offer_goal' === $field ) {
			echo '<select id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field ) . '">';
			foreach (
				[
					'add_on' => __( 'Add-on (Complementary item)', 'upsellbay-order-bump-for-woocommerce' ),
				] as $option_val => $option_label
			) {
				echo '<option value="' . esc_attr( $option_val ) . '" ' . selected( $value, $option_val, false ) . '>'
					. esc_html( $option_label ) . '</option>';
			}
			echo '</select>';
			echo '<p class="description">'
				. esc_html__(
					'A short label describing this offer\'s purpose.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';
		} elseif ( '_ub_discount_type' === $field ) {
			echo '<select id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field ) . '">';
			echo '<option value="none" ' . selected( $value, 'none', false ) . '>'
				. esc_html__( 'No discount', 'upsellbay-order-bump-for-woocommerce' ) . '</option>';
			echo '<option value="percent" ' . selected( $value, 'percent', false ) . '>'
				. esc_html__( 'Percentage', 'upsellbay-order-bump-for-woocommerce' ) . '</option>';
			echo '<option value="fixed_amount" ' . selected( $value, 'fixed_amount', false ) . '>'
				. esc_html__( 'Fixed amount off', 'upsellbay-order-bump-for-woocommerce' ) . '</option>';
			echo '<option value="fixed_price" ' . selected( $value, 'fixed_price', false ) . '>'
				. esc_html__( 'Fixed offer price', 'upsellbay-order-bump-for-woocommerce' ) . '</option>';
			echo '</select>';
			echo '<p class="description">'
				. esc_html__(
					'Choose the discount method first. The updated price preview below will refresh automatically.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';
		} elseif ( '_ub_body' === $field ) {
			echo '<textarea id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" class="large-text" rows="3" maxlength="240">' . esc_textarea( (string) $value ) . '</textarea>';
			echo '<p class="description">'
				. esc_html__(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- A translatable string must stay one literal.
					'Optional short description shown below the headline. Max 240 characters. Supports limited HTML: links, line breaks, bold, italic.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';
		} elseif ( '_ub_section_heading' === $field ) {
			echo '<input id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" type="text" class="regular-text" value="' . esc_attr( (string) $value ) . '" maxlength="80">';
			echo '<p class="description">'
				. esc_html__(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- A translatable string must stay one literal.
					'Controls the heading shown above the offer at checkout, in both block and classic checkout. Leave blank to use the default Recommended for you.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';
		} elseif ( '_ub_show_image' === $field ) {
			echo '<label><input id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" type="checkbox" value="1" ' . checked( $value, true, false ) . '> '
				. esc_html__(
					'Show the WooCommerce product image when available.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</label>';
		} elseif ( '_ub_hide_if_in_cart' === $field ) {
			echo '<label><input id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" type="checkbox" value="1" ' . checked( $value, true, false ) . '> '
				. esc_html__(
					'Hide this offer if the offered product is already in the cart.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</label>';
			echo '<p class="description">'
				. esc_html__(
					'Uncheck this if you want customers to be able to add multiple quantities of the offered product.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';
		} elseif ( '_ub_conflict_override' === $field ) {
			echo '<label><input id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" type="checkbox" value="1" ' . checked( $value, true, false ) . '> '
				. esc_html__( 'Override conflict prevention (advanced)', 'upsellbay-order-bump-for-woocommerce' )
				. '</label>';
			echo '<p class="description">'
				. esc_html__(
					// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- A translatable string must stay one literal.
					'Dismisses the placement-crowding and funnel-overlap warnings shown when saving this offer. This does not change which offer is shown when several are eligible at once — that is always decided by priority. Use with caution.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';

			$reason_value = $this->current_meta['_ub_conflict_override_reason'] ?? '';
			$is_checked   = (bool) $value;

			echo '<div id="upsellbay-conflict-override-reason-wrapper" style="margin-top: 8px;'
				. ( $is_checked ? '' : ' display: none;' ) . '">';
			echo '<label for="upsellbay-_ub_conflict_override_reason" class="screen-reader-text">'
				. esc_html__( 'Conflict override reason', 'upsellbay-order-bump-for-woocommerce' ) . '</label>';
			echo '<input type="text" id="upsellbay-_ub_conflict_override_reason" name="_ub_conflict_override_reason" '
				. 'class="regular-text" placeholder="'
				. esc_attr__( 'Write a reason (required)', 'upsellbay-order-bump-for-woocommerce' ) . '" value="'
				. esc_attr( (string) $reason_value ) . '"' . ( $is_checked ? ' required' : '' ) . '>';
			echo ' <span class="required" style="color: #d63638;" title="'
				. esc_attr__( 'Required', 'upsellbay-order-bump-for-woocommerce' ) . '">*</span>';
			echo '</div>';
		} elseif ( '_ub_offer_product_id' === $field ) {
			$selection_price = '';
			$selection_min   = '';
			$selection_max   = '';
			if ( 0 !== (int) $value && function_exists( 'wc_get_product' ) ) {
				$selection_product = wc_get_product( (int) $value );
				if ( $selection_product && method_exists( $selection_product, 'get_price' ) ) {
					$price_context   = $this->product_price_context( $selection_product );
					$selection_price = (string) $price_context['regular_min'];
					$selection_min   = (string) $price_context['regular_min'];
					$selection_max   = (string) $price_context['regular_max'];
				}
			}

			echo '<div class="upsellbay-product-selector" data-upsellbay-product-selector>';
			echo '<div class="upsellbay-product-selector__input-wrapper" '
				. ( 0 !== (int) $value ? 'style="display:none;"' : '' ) . '>';
			echo '<input id="upsellbay-' . esc_attr( $field )
				. '-search" type="text" class="regular-text" placeholder="'
				. esc_attr__( 'Search for a product...', 'upsellbay-order-bump-for-woocommerce' )
				. '" autocomplete="off">';
			echo '<button type="button" class="upsellbay-product-selector__clear" style="display: none;" title="'
				. esc_attr__( 'Clear search', 'upsellbay-order-bump-for-woocommerce' ) . '">&times;</button>';
			echo '</div>';
			echo '<input type="hidden" id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" value="' . esc_attr( (string) $value ) . '">';
			echo '<input type="hidden" id="upsellbay-' . esc_attr( $field )
				. '-price" name="_ub_offer_product_price" value="' . esc_attr( $selection_price )
				. '" data-upsellbay-product-price-input>';
			echo '<input type="hidden" id="upsellbay-' . esc_attr( $field )
				. '-price-min" name="_ub_offer_product_price_min" value="' . esc_attr( $selection_min )
				. '" data-upsellbay-product-price-min-input>';
			echo '<input type="hidden" id="upsellbay-' . esc_attr( $field )
				. '-price-max" name="_ub_offer_product_price_max" value="' . esc_attr( $selection_max )
				. '" data-upsellbay-product-price-max-input>';
			echo '<div class="upsellbay-product-selector__results" data-upsellbay-results></div>';
			echo '<div class="upsellbay-product-selector__selection' . ( 0 !== (int) $value ? ' is-active' : '' )
				. '" data-upsellbay-selection'
				. (
					'' !== $selection_price
						? ' data-upsellbay-product-price="' . esc_attr( $selection_price ) . '"'
						: ''
				)
				. '>';
			if ( 0 !== (int) $value && function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $value );
				if ( $product ) {
					echo '<div class="upsellbay-product-selector__result-image">';
					$image = wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' );
					if ( $image ) {
						echo '<img src="' . esc_url( $image ) . '" alt="">';
					}
					echo '</div>';
					echo '<div class="upsellbay-product-selector__result-info">';
					echo '<span class="upsellbay-product-selector__result-name">' . esc_html( $product->get_name() )
						. '</span>';
					echo '<span class="upsellbay-product-selector__result-meta">'
						. wp_kses_post( $product->get_price_html() ) . '</span>';
					echo '</div>';
					echo '<span class="upsellbay-product-selector__selection-remove">&times;</span>';
				}
			}
			echo '</div>';
			echo '</div>';
		} elseif ( '_ub_priority' === $field ) {
			echo '<input id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" type="number" class="small-text" min="0" step="1" value="' . esc_attr( (string) (int) $value )
				. '">';
			echo '<p class="description">'
				. esc_html__(
					'Lower numbers appear first when multiple offers are eligible for the same placement.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';
		} elseif ( str_contains( $field, '_ids' ) ) {
			$val_str = is_array( $value ) ? implode( ',', $value ) : $value;
			echo '<input id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" type="text" class="regular-text" value="' . esc_attr( (string) $val_str ) . '">';
			if ( '_ub_trigger_product_ids' === $field ) {
				echo '<p class="description">'
					. esc_html__(
						'Comma-separated product IDs. When set, this offer only appears if one of these products is in the cart or being viewed.',
						'upsellbay-order-bump-for-woocommerce'
					)
					. '</p>';
			} elseif ( '_ub_trigger_category_ids' === $field ) {
				echo '<p class="description">'
					. esc_html__(
						// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- A translatable string must stay one literal.
						'Comma-separated category IDs. When set, this offer only appears if a product from one of these categories is in the cart or being viewed.',
						'upsellbay-order-bump-for-woocommerce'
					)
					. '</p>';
			}
		} elseif ( '_ub_rules' === $field || '_ub_placement_config' === $field ) {
			$val_str = is_array( $value ) ? wp_json_encode( $value ) : $value;
			if ( '_ub_placement_config' === $field ) {
				$this->render_placement_config_field( is_array( $value ) ? $value : [], (string) $val_str );
			} else {
				$preloaded = is_array( $value ) ? $this->get_preloaded_rule_entities( $value ) : [];
				echo '<textarea id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
					. '" style="display:none;" data-upsellbay-json-field="' . esc_attr( $field ) . '">'
					. esc_textarea( (string) $val_str ) . '</textarea>';
				echo '<div id="upsellbay-builder-' . esc_attr( $field )
					. '" class="upsellbay-visual-builder" data-preloaded-entities="'
					. esc_attr( wp_json_encode( $preloaded ) ) . '"></div>';
			}
		} elseif ( '_ub_start_at' === $field || '_ub_end_at' === $field ) {
			echo '<input id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" type="datetime-local" class="regular-text" value="'
				. esc_attr( $this->datetime_local_value( (string) $value ) ) . '">';
			$schedule_hint = esc_html__(
				'Uses the timezone set in your WordPress general settings.',
				'upsellbay-order-bump-for-woocommerce'
			);
			echo '<p class="description">' . $schedule_hint . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			$display_value = (string) $value;
			if ( '_ub_discount_value' === $field && is_numeric( $display_value ) && str_contains( $display_value, '.' ) ) {
				$display_value = rtrim( rtrim( $display_value, '0' ), '.' );
				if ( '' === $display_value ) {
					$display_value = '0';
				}
			}

			$is_required = in_array( $field, [ 'title', '_ub_headline', '_ub_button_text' ], true );
			echo '<input id="upsellbay-' . esc_attr( $field ) . '" name="' . esc_attr( $field )
				. '" type="text" class="regular-text" value="' . esc_attr( $display_value ) . '"'
				. ( $is_required ? ' required' : '' ) . '>';
			if ( '_ub_discount_value' === $field ) {
				$this->render_discount_preview();
			}
		}

		echo '</td></tr>';
	}

	/**
	 * Format a stored schedule value for a datetime-local input.
	 *
	 * Schedules are stored as `Y-m-d H:i:s`. An `<input type="datetime-local">`
	 * only accepts `Y-m-d\TH:i`; a browser discards any other value, so the
	 * field rendered blank on every re-edit and the next save wrote the empty
	 * value back, silently clearing the schedule.
	 *
	 * @since 1.0.1
	 *
	 * @param string $value Stored schedule value.
	 */
	private function datetime_local_value( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}

		return substr( str_replace( ' ', 'T', $value ), 0, 16 );
	}

	/**
	 * Render the live updated price preview for the discount section.
	 *
	 * @since 1.0.0
	 */
	private function render_discount_preview(): void {
		$preview = $this->discount_preview();

		echo '<div class="upsellbay-discount-preview upsellbay-discount-preview--' . esc_attr( $preview['state'] )
			. '" data-upsellbay-discount-preview aria-live="polite">';
		echo '<span class="upsellbay-discount-preview__label">'
			. esc_html__( 'Updated price', 'upsellbay-order-bump-for-woocommerce' ) . '</span>';
		echo '<span class="upsellbay-discount-preview__value" data-upsellbay-discount-preview-value>'
			. wp_kses_post( $preview['value_html'] ) . '</span>';
		echo '<span class="description upsellbay-discount-preview__note" data-upsellbay-discount-preview-note>'
			. esc_html( $preview['note'] ) . '</span>';
		echo '</div>';
	}

	/**
	 * Resolve the live discount preview for the current editor state.
	 *
	 * @since 1.0.0
	 *
	 * @return array{state: string, value_html: string, note: string}
	 */
	private function discount_preview(): array {
		$product_id = (int) ( $this->current_meta['_ub_offer_product_id'] ?? 0 );
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return [
				'state'      => 'empty',
				'value_html' => __(
					'Select a product to preview the updated price.',
					'upsellbay-order-bump-for-woocommerce'
				),
				'note'       => __(
					'The discount preview uses the selected product price.',
					'upsellbay-order-bump-for-woocommerce'
				),
			];
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! method_exists( $product, 'get_price' ) ) {
			return [
				'state'      => 'empty',
				'value_html' => __(
					'Select a product to preview the updated price.',
					'upsellbay-order-bump-for-woocommerce'
				),
				'note'       => __(
					'The discount preview uses the selected product price.',
					'upsellbay-order-bump-for-woocommerce'
				),
			];
		}

		$price_context  = $this->product_price_context( $product );
		$original_price = (float) $price_context['regular_min'];

		if ( $original_price < 0 ) {
			return [
				'state'      => 'empty',
				'value_html' => __(
					'This product does not expose a numeric price yet.',
					'upsellbay-order-bump-for-woocommerce'
				),
				'note'       => __(
					'Pick a priced product to preview the discount outcome.',
					'upsellbay-order-bump-for-woocommerce'
				),
			];
		}

		$discount = $this->discount_calculator->calculate( (string) $original_price, $this->current_meta );
		if ( null === $discount ) {
			return [
				'state'      => 'warning',
				'value_html' => __(
					'Unable to calculate the updated price for this configuration.',
					'upsellbay-order-bump-for-woocommerce'
				),
				'note'       => __(
					'Double-check the selected discount values and try again.',
					'upsellbay-order-bump-for-woocommerce'
				),
			];
		}

		$discount_type = (string) ( $this->current_meta['_ub_discount_type'] ?? 'none' );
		$original_html = $this->format_currency_value( (float) $discount['original_price'] );
		$offer_html    = $this->format_currency_value( (float) $discount['offer_price'] );

		if ( true === (bool) $price_context['is_range'] ) {
			$range_min_discount = $this->discount_calculator->calculate(
				(float) $price_context['regular_min'],
				$this->current_meta
			);
			$range_max_discount = $this->discount_calculator->calculate(
				(float) $price_context['regular_max'],
				$this->current_meta
			);

			if ( null !== $range_min_discount && null !== $range_max_discount ) {
				$original_html = $this->format_currency_value( (float) $price_context['regular_min'] ) . ' - '
					. $this->format_currency_value( (float) $price_context['regular_max'] );
				$offer_html    = $this->format_currency_value( (float) $range_min_discount['offer_price'] ) . ' - '
					. $this->format_currency_value( (float) $range_max_discount['offer_price'] );

				if ( 'none' === $discount_type ) {
					return [
						'state'      => 'regular',
						'value_html' => '<strong>' . esc_html( $offer_html ) . '</strong>',
						'note'       => __(
							'Variable products show the lowest and highest variation prices until a variation is selected on the storefront.',
							'upsellbay-order-bump-for-woocommerce'
						),
					];
				}

				return [
					'state'      => 'discounted',
					'value_html' => '<del>' . esc_html( $original_html ) . '</del> <strong>' . esc_html( $offer_html )
						. '</strong>',
					'note'       => __(
						'Variable products show the lowest and highest variation prices until a variation is selected on the storefront.',
						'upsellbay-order-bump-for-woocommerce'
					),
				];
			}
		}

		if ( $discount['offer_price'] === $discount['original_price'] ) {
			return [
				'state'      => 'regular',
				'value_html' => '<strong>' . esc_html( $offer_html ) . '</strong>',
				'note'       => __(
					'No discount is applied, so the current product price is shown here.',
					'upsellbay-order-bump-for-woocommerce'
				),
			];
		}

		return [
			'state'      => 'discounted',
			'value_html' => '<del>' . esc_html( $original_html ) . '</del> <strong>' . esc_html( $offer_html )
				. '</strong>',
			'note'       => $price_context['is_range']
				? __(
					'Variable products show the lowest and highest variation prices until a variation is selected on the storefront.',
					'upsellbay-order-bump-for-woocommerce'
				)
				: __(
					'This is the price shoppers will see after the selected discount is applied.',
					'upsellbay-order-bump-for-woocommerce'
				),
		];
	}

	/**
	 * Format a value as a WooCommerce currency string.
	 *
	 * @since 1.0.0
	 *
	 * @param float $value Price value.
	 * @return string
	 */
	private function format_currency_value( float $value ): string {
		$symbol             = function_exists( 'get_woocommerce_currency_symbol' )
			? get_woocommerce_currency_symbol()
			: '$';
		$position           = function_exists( 'get_option' )
			? (string) get_option( 'woocommerce_currency_pos', 'left' )
			: 'left';
		$decimals           = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
		$decimal_separator  = function_exists( 'get_option' )
			? (string) get_option( 'woocommerce_price_decimal_sep', '.' )
			: '.';
		$thousand_separator = function_exists( 'get_option' )
			? (string) get_option( 'woocommerce_price_thousand_sep', ',' )
			: ',';
		$formatted          = number_format( $value, $decimals, $decimal_separator, $thousand_separator );

		return match ( $position ) {
			'left_space'   => $symbol . ' ' . $formatted,
			'right_space'  => $formatted . ' ' . $symbol,
			'right'        => $formatted . $symbol,
			default        => $symbol . $formatted,
		};
	}

	/**
	 * Build a normalized price context for a WooCommerce product.
	 *
	 * @since 1.0.0
	 *
	 * @param object $product Product object.
	 * @return array{min: float, max: float, regular_min: float, regular_max: float, is_range: bool}
	 */
	private function product_price_context( object $product ): array {
		$min         = method_exists( $product, 'get_price' ) ? (float) $product->get_price() : -1.0;
		$max         = $min;
		$regular_min = $min;
		$regular_max = $min;

		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) && method_exists( $product, 'get_variation_prices' ) ) {
			$variation_prices = $product->get_variation_prices( false );
			if ( isset( $variation_prices['price'] ) && is_array( $variation_prices['price'] ) && [] !== $variation_prices['price'] ) {
				$filtered = array_filter(
					$variation_prices['price'],
					static fn ( $price ): bool => is_numeric( $price )
				);

				if ( [] !== $filtered ) {
					$min = (float) min( $filtered );
					$max = (float) max( $filtered );
				}
			}
			if (
				isset( $variation_prices['regular_price'] )
				&& is_array( $variation_prices['regular_price'] )
				&& [] !== $variation_prices['regular_price']
			) {
				$filtered_regular = array_filter(
					$variation_prices['regular_price'],
					static fn ( $price ): bool => is_numeric( $price )
				);

				if ( [] !== $filtered_regular ) {
					$regular_min = (float) min( $filtered_regular );
					$regular_max = (float) max( $filtered_regular );
				}
			}
			if ( $regular_min === $min && $regular_max === $min && $max > $min ) {
				$regular_min = $min;
				$regular_max = $max;
			}
		} elseif ( method_exists( $product, 'get_regular_price' ) ) {
			$regular_price = (string) $product->get_regular_price();
			if ( '' !== $regular_price && is_numeric( $regular_price ) ) {
				$regular_min = (float) $regular_price;
				$regular_max = (float) $regular_price;
			}
		}

		return [
			'min'         => $min,
			'max'         => $max,
			'regular_min' => $regular_min,
			'regular_max' => $regular_max,
			'is_range'    => $regular_max > $regular_min,
		];
	}

	/**
	 * Render placement config controls with advanced JSON fallback.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $value   Placement config value.
	 * @param string               $json    Encoded placement config.
	 */
	private function render_placement_config_field( array $value, string $json ): void {
		$schema    = new OfferSchema();
		$positions = $schema->placement_config_positions();
		$position  = (string) ( $value['position'] ?? 'before_submit' );

		echo '<select id="upsellbay-_ub_placement_config-position" class="regular-text" '
			. 'data-upsellbay-placement-position data-target="upsellbay-_ub_placement_config">';
		if ( '' !== $position && ! isset( $positions[ $position ] ) ) {
			echo '<option value="' . esc_attr( $position ) . '" selected="selected">'
				. esc_html__( 'Custom saved position', 'upsellbay-order-bump-for-woocommerce' ) . '</option>';
		}
		foreach ( $positions as $option_val => $option_label ) {
			echo '<option value="' . esc_attr( $option_val ) . '" ' . selected( $position, $option_val, false ) . '>'
				. esc_html( $option_label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">'
			. esc_html__(
				// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- A translatable string must stay one literal.
				'Choose from the predefined display positions. This updates the saved placement config without changing WooCommerce hook registration.',
				'upsellbay-order-bump-for-woocommerce'
			)
			. '</p>';
		echo '<details class="upsellbay-placement-config-advanced">';
		echo '<summary>' . esc_html__( 'Advanced JSON', 'upsellbay-order-bump-for-woocommerce' ) . '</summary>';
		echo '<textarea id="upsellbay-_ub_placement_config" name="_ub_placement_config" class="large-text code" rows="4" '
			. 'data-upsellbay-json-field="_ub_placement_config">'
			. esc_textarea( $json ) . '</textarea>';
		echo '<p class="description">'
			. esc_html__(
				'Advanced users can add extra placement config keys here. The position selector preserves unknown keys when possible.',
				'upsellbay-order-bump-for-woocommerce'
			)
			. '</p>';
		echo '</details>';
	}

	/**
	 * Extract submitted offer meta.
	 *
	 * @param array<string, mixed> $request Request data.
	 * @return array<string, mixed>
	 */
	private function submitted_meta( array $request ): array {
		$offer_type = $this->sanitize_key( (string) ( $request['_ub_offer_type'] ?? '' ) );
		$defaults   = $this->defaults->for_type( $offer_type );
		$show_image = array_key_exists( '_ub_show_image', $request )
			&& false !== $request['_ub_show_image']
			&& '' !== (string) $request['_ub_show_image'];

		$hide_if_in_cart = array_key_exists( '_ub_hide_if_in_cart', $request )
			&& false !== $request['_ub_hide_if_in_cart']
			&& '' !== (string) $request['_ub_hide_if_in_cart'];

		$parse_ids = function ( $val ): array {
			if ( is_array( $val ) ) {
				return array_map( [ $this, 'positive_int' ], $val );
			}
			if ( is_string( $val ) && '' !== trim( $val ) ) {
				return array_map( [ $this, 'positive_int' ], explode( ',', $val ) );
			}
			return [];
		};

		$parse_json = function ( $val, $fallback ) {
			if ( is_array( $val ) ) {
				return $val;
			}
			if ( is_string( $val ) && '' !== trim( $val ) ) {
				// $request is already unslashed at the save() boundary (TabFactory), so do not unslash again here.
				$decoded = json_decode( (string) $val, true );
				if ( is_array( $decoded ) ) {
					return $decoded;
				}
			}
			return $fallback;
		};

		return array_replace(
			$defaults,
			[
				'_ub_offer_type'               => $offer_type,
				'_ub_status'                   => $this->sanitize_key(
					(string) ( $request['_ub_status'] ?? $defaults['_ub_status'] )
				),
				'_ub_offer_product_id'         => (int) ( $request['_ub_offer_product_id'] ?? 0 ),
				'_ub_trigger_product_ids'      => $parse_ids( $request['_ub_trigger_product_ids'] ?? null ),
				'_ub_trigger_category_ids'     => $parse_ids( $request['_ub_trigger_category_ids'] ?? null ),
				'_ub_discount_type'            => $this->sanitize_key(
					(string) ( $request['_ub_discount_type'] ?? $defaults['_ub_discount_type'] )
				),
				'_ub_discount_value'           => (string) (
					$request['_ub_discount_value'] ?? $defaults['_ub_discount_value']
				),
				'_ub_offer_goal'               => $this->sanitize_key(
					(string) ( $request['_ub_offer_goal'] ?? $defaults['_ub_offer_goal'] )
				),
				'_ub_reason_label'             => $this->sanitize_text(
					(string) ( $request['_ub_reason_label'] ?? $defaults['_ub_reason_label'] )
				),
				'_ub_section_heading'          => $this->sanitize_text(
					(string) ( $request['_ub_section_heading'] ?? $defaults['_ub_section_heading'] )
				),
				'_ub_headline'                 => $this->sanitize_text(
					(string) ( $request['_ub_headline'] ?? $defaults['_ub_headline'] )
				),
				'_ub_body'                     => $this->sanitize_html(
					(string) ( $request['_ub_body'] ?? $defaults['_ub_body'] )
				),
				'_ub_button_text'              => $this->sanitize_text(
					(string) ( $request['_ub_button_text'] ?? $defaults['_ub_button_text'] )
				),
				'_ub_conflict_override'        => array_key_exists( '_ub_conflict_override', $request )
					&& false !== $request['_ub_conflict_override']
					&& '' !== (string) $request['_ub_conflict_override'],
				'_ub_conflict_override_reason' => $this->sanitize_text(
					(string) ( $request['_ub_conflict_override_reason'] ?? $defaults['_ub_conflict_override_reason'] )
				),
				'_ub_rules'                    => $this->normalize_rules(
					$parse_json( $request['_ub_rules'] ?? null, [] )
				),
				'_ub_rules_match'              => $this->sanitize_key(
					(string) ( $request['_ub_rules_match'] ?? 'all' )
				),
				'_ub_placement_config'         => $this->sanitize_config_values(
					$parse_json( $request['_ub_placement_config'] ?? null, $defaults['_ub_placement_config'] )
				),
				'_ub_show_image'               => $show_image,
				'_ub_hide_if_in_cart'          => $hide_if_in_cart,
				'_ub_start_at'                 => $this->sanitize_text( (string) ( $request['_ub_start_at'] ?? '' ) ),
				'_ub_end_at'                   => $this->sanitize_text( (string) ( $request['_ub_end_at'] ?? '' ) ),
				'_ub_priority'                 => (int) ( $request['_ub_priority'] ?? 0 ),
			]
		);
	}

	/**
	 * Recursively sanitize a decoded placement-config structure.
	 *
	 * The editor invites arbitrary JSON here, so nested arrays are expected.
	 * Mapping sanitize_text() over the top level would hand an array to a
	 * string parameter and, under strict_types, raise an uncaught TypeError
	 * that surfaces as a white screen instead of a validation message.
	 *
	 * @param mixed $value Decoded value.
	 * @return mixed
	 */
	private function sanitize_config_values( $value ) {
		if ( is_array( $value ) ) {
			$sanitized = [];
			foreach ( $value as $key => $item ) {
				$sanitized[ $this->sanitize_key( (string) $key ) ] = $this->sanitize_config_values( $item );
			}

			return $sanitized;
		}

		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		if ( null === $value ) {
			return '';
		}

		return $this->sanitize_text( (string) $value );
	}

	/**
	 * Sanitize text input.
	 *
	 * @param string $value Raw value.
	 */
	private function sanitize_text( string $value ): string {
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $value );
		}

		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return trim( wp_strip_all_tags( $value ) );
		}

		return trim( preg_replace( '/<[^>]*>/', '', $value ) ?? '' );
	}

	/**
	 * Sanitize a key input.
	 *
	 * @param string $value Raw value.
	 */
	private function sanitize_key( string $value ): string {
		return function_exists( 'sanitize_key' )
			? sanitize_key( $value )
			: strtolower( preg_replace( '/[^a-z0-9_\-]/', '', $value ) ?? '' );
	}

	/**
	 * Return the offer type options shown in the editor.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private function offer_type_options(): array {
		$schema = new OfferSchema();

		// Labels come from the filterable placement map, so an extension that
		// registers a type also provides its label; the shared editor lists only
		// the types this install can actually create (OfferSchema::offer_types()).
		return array_intersect_key( $schema->placements(), array_flip( $schema->offer_types() ) );
	}

	/**
	 * Return concise contextual descriptions for each offer type.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private function offer_type_descriptions(): array {
		$descriptions = [
			OfferSchema::TYPE_CHECKOUT_BUMP => __(
				// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- A translatable string must stay one literal.
				'A checkout bump is a last-step add-on shown on checkout before Place order. Shoppers can add it without leaving checkout. It appears when the offer is active, its rules match the current cart or checkout context, and the offered product is available.',
				'upsellbay-order-bump-for-woocommerce'
			),
		];

		/**
		 * Filter the contextual descriptions shown per offer type in the editor.
		 *
		 * Extensions that register additional offer types add their descriptions
		 * here so the shared editor can explain each type it lists.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, string> $descriptions Offer-type description map.
		 */
		return Hooks::filter( 'offer_type_descriptions', $descriptions );
	}

	/**
	 * Return neutral defaults for a brand-new offer form.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	private function new_offer_meta(): array {
		$schema   = new OfferSchema();
		$defaults = $this->defaults->for_type( OfferSchema::TYPE_CHECKOUT_BUMP );

		return array_replace(
			$schema->defaults(),
			$defaults,
			[
				'_ub_offer_type'       => '',
				'_ub_status'           => 'draft',
				'_ub_discount_type'    => 'none',
				'_ub_discount_value'   => '0.000000',
				'_ub_show_image'       => true,
				'_ub_priority'         => 10,
				'_ub_placement_config' => [],
			]
		);
	}

	/**
	 * Normalize legacy editor rule type aliases to runtime parser keys.
	 *
	 * @param string $value Raw rule type.
	 */
	private function normalize_rule_type( string $value ): string {
		return $this->rule_definitions->normalize_type( $this->sanitize_key( $value ) );
	}

	/**
	 * Normalize a submitted rule value for the rule definition.
	 *
	 * @param array<string, mixed> $definition Rule definition.
	 * @param mixed                $value      Raw value.
	 * @return mixed
	 */
	private function normalize_rule_value( array $definition, $value ) {
		$value_type = (string) ( $definition['value_type'] ?? '' );
		if ( RuleDefinitions::VALUE_NUMBER === $value_type ) {
			return $this->sanitize_text( (string) $value );
		}

		if ( RuleDefinitions::VALUE_STOCK_STATUS === $value_type ) {
			return $this->sanitize_key( (string) $value );
		}

		$values = is_array( $value ) ? $value : ( '' !== (string) $value ? explode( ',', (string) $value ) : [] );

		if ( RuleDefinitions::VALUE_ROLES === $value_type ) {
			return array_values(
				array_filter(
					array_map(
						fn ( $item ): string => $this->sanitize_key( (string) $item ),
						$values
					),
					static fn ( string $item ): bool => '' !== $item
				)
			);
		}

		return array_values(
			array_filter(
				array_map( [ $this, 'positive_int' ], $values ),
				static fn ( int $item ): bool => $item > 0
			)
		);
	}

	/**
	 * Sanitize limited HTML input.
	 *
	 * @param string $value Raw value.
	 */
	private function sanitize_html( string $value ): string {
		return function_exists( 'wp_kses_post' )
			? wp_kses_post( $value )
			: preg_replace( '#<script(.*?)>(.*?)</script>#is', '', $value ) ?? '';
	}

	/**
	 * Normalize a positive integer.
	 *
	 * @param mixed $value Raw value.
	 */
	private function positive_int( $value ): int {
		return max( 0, (int) $value );
	}

	/**
	 * Render read-only performance stats summary for an existing offer.
	 *
	 * @since 1.0.0
	 */
	private function render_stats_summary(): void {
		$offer_id = $this->current_offer_id();

		if ( $offer_id <= 0 ) {
			echo '<p class="description">'
				. esc_html__(
					'Performance stats will appear here after the offer is saved and starts receiving traffic.',
					'upsellbay-order-bump-for-woocommerce'
				)
				. '</p>';
			return;
		}

		$stats = $this->fetch_offer_stats( $offer_id );

		$accept_rate = $stats['views'] > 0
			? number_format( ( $stats['accepts'] / $stats['views'] ) * 100, 1 ) . '%'
			: '—';

		echo '<table class="widefat striped" style="max-width: 480px;">';
		echo '<tbody>';

		$rows = [
			[ __( 'Views', 'upsellbay-order-bump-for-woocommerce' ), number_format_i18n( $stats['views'] ) ],
			[ __( 'Accepts', 'upsellbay-order-bump-for-woocommerce' ), number_format_i18n( $stats['accepts'] ) ],
			[ __( 'Dismissals', 'upsellbay-order-bump-for-woocommerce' ), number_format_i18n( $stats['dismissals'] ) ],
			[ __( 'Accept rate', 'upsellbay-order-bump-for-woocommerce' ), $accept_rate ],
		];

		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<td><strong>' . esc_html( $row[0] ) . '</strong></td>';
			echo '<td>' . esc_html( $row[1] ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';

		/**
		 * Fires after the native per-offer stats table.
		 *
		 * Allows an add-on to add revenue/discount/order attribution rows.
		 *
		 * @since 1.0.0
		 *
		 * @param int $offer_id Offer ID.
		 */
		Hooks::action( 'offer_stats_summary_after', $offer_id );
	}

	/**
	 * Preload entity names (categories, tags, roles) for rules to avoid JS displaying IDs.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rules Current rules.
	 * @return array<string, string> Key-value map of entity ID/slug to human-readable name.
	 */
	private function get_preloaded_rule_entities( array $rules ): array {
		$entities     = [];
		$category_ids = [];
		$tag_ids      = [];
		$role_keys    = [];
		$product_ids  = [];

		foreach ( $rules as $rule ) {
			$type = (string) ( $rule['type'] ?? '' );
			if ( '' === $type ) {
				continue;
			}

			$definition = $this->rule_definitions->get( $type );
			if ( null === $definition ) {
				continue;
			}

			$value_type = (string) ( $definition['value_type'] ?? '' );
			if ( ! in_array( $value_type, [ 'categories', 'tags', 'roles', 'products' ], true ) ) {
				continue;
			}

			$rule_value = $rule['value'] ?? [];
			if ( ! is_array( $rule_value ) ) {
				$rule_value = [ $rule_value ];
			}

			if ( 'categories' === $value_type ) {
				$category_ids = array_merge( $category_ids, $rule_value );
			} elseif ( 'tags' === $value_type ) {
				$tag_ids = array_merge( $tag_ids, $rule_value );
			} elseif ( 'roles' === $value_type ) {
				$role_keys = array_merge( $role_keys, $rule_value );
			} elseif ( 'products' === $value_type ) {
				$product_ids = array_merge( $product_ids, $rule_value );
			}
		}

		if ( [] !== $product_ids && function_exists( 'wc_get_products' ) ) {
			$products = wc_get_products(
				[
					'include' => array_filter( array_map( 'intval', array_unique( $product_ids ) ) ),
					'limit'   => -1,
				]
			);
			foreach ( $products as $product ) {
				$text   = $product->get_name();
				$extras = [ 'ID: ' . $product->get_id() ];

				// Plain price from the numeric value: get_price_html() adds screen-reader text.
				$price_label = PriceLabel::for_product( $product );
				if ( '' !== $price_label ) {
					$extras[] = $price_label;
				}

				$text .= ' (' . implode( ' - ', $extras ) . ')';

				$entities[ (string) $product->get_id() ] = $text;
			}
		}

		if ( [] !== $category_ids && function_exists( 'get_terms' ) ) {
			$terms = get_terms(
				[
					'taxonomy'   => 'product_cat',
					'include'    => array_filter( array_map( 'intval', array_unique( $category_ids ) ) ),
					'hide_empty' => false,
				]
			);
			if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$entities[ (string) $term->term_id ] = $term->name;
				}
			}
		}

		if ( [] !== $tag_ids && function_exists( 'get_terms' ) ) {
			$terms = get_terms(
				[
					'taxonomy'   => 'product_tag',
					'include'    => array_filter( array_map( 'intval', array_unique( $tag_ids ) ) ),
					'hide_empty' => false,
				]
			);
			if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$entities[ (string) $term->term_id ] = $term->name;
				}
			}
		}

		if ( [] !== $role_keys && function_exists( 'get_editable_roles' ) ) {
			$roles = get_editable_roles();
			if ( ( ! isset( $roles ) || ! is_array( $roles ) || [] === $roles ) && function_exists( 'wp_roles' ) ) {
				$roles = wp_roles()->roles;
			}
			if ( is_array( $roles ) ) {
				foreach ( array_unique( $role_keys ) as $role_key ) {
					if ( isset( $roles[ $role_key ] ) ) {
						$entities[ (string) $role_key ] = $roles[ $role_key ]['name'] ?? $role_key;
					}
				}
			}
		}

		return $entities;
	}

	/**
	 * Fetch all-time aggregate stats for one offer from the stats table.
	 *
	 * @since 1.0.0
	 *
	 * @param int $offer_id Offer ID.
	 * @return array{views: int, accepts: int, dismissals: int}
	 */
	private function fetch_offer_stats( int $offer_id ): array {
		return [
			'views'      => $this->repository->get_counter( $offer_id, 'views' ),
			'accepts'    => $this->repository->get_counter( $offer_id, 'accepts' ),
			'dismissals' => $this->repository->get_counter( $offer_id, 'dismissals' ),
		];
	}
}
