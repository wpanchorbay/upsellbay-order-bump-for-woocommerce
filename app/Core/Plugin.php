<?php
/**
 * Plugin bootstrap coordinator.
 *
 * @package UpsellBay\Core
 */

declare( strict_types=1 );

namespace WPAnchorBay\UpsellBay\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use WPAnchorBay\UpsellBay\Admin\AdminAssets;
use WPAnchorBay\UpsellBay\Admin\AdminPage;
use WPAnchorBay\UpsellBay\Admin\DealPromo;
use WPAnchorBay\UpsellBay\Admin\AdminPageRegistrar;
use WPAnchorBay\UpsellBay\Admin\CompatibilityNotice;
use WPAnchorBay\UpsellBay\Admin\PluginActionLinks;
use WPAnchorBay\UpsellBay\Admin\Dashboard\DashboardPage;
use WPAnchorBay\UpsellBay\Admin\Help\HelpPage;
use WPAnchorBay\UpsellBay\Admin\Navigation\TabFactory;
use WPAnchorBay\UpsellBay\Admin\Navigation\TabRegistry;
use WPAnchorBay\UpsellBay\Admin\Navigation\TabRouter;
use WPAnchorBay\UpsellBay\Admin\Offers\OfferEditPage;
use WPAnchorBay\UpsellBay\Admin\Offers\OfferListTable;
use WPAnchorBay\UpsellBay\Admin\Offers\OffersPage;
use WPAnchorBay\UpsellBay\Admin\OverviewSummary;
use WPAnchorBay\UpsellBay\Admin\PreviewLinks;
use WPAnchorBay\UpsellBay\Admin\Settings\SettingsPage;
use WPAnchorBay\UpsellBay\Admin\Wizard\WizardController;
use WPAnchorBay\UpsellBay\Api\ProductsController;
use WPAnchorBay\UpsellBay\Api\Routes\OfferPreviewRoute;
use WPAnchorBay\UpsellBay\Api\Routes\ProductsRoute;
use WPAnchorBay\UpsellBay\Api\Routes\PublicOfferRoutes;
use WPAnchorBay\UpsellBay\Data\CartSession;
use WPAnchorBay\UpsellBay\Data\OfferRepository;
use WPAnchorBay\UpsellBay\Domain\Attribution\AttributionReader;
use WPAnchorBay\UpsellBay\Domain\Attribution\AttributionWriter;
use WPAnchorBay\UpsellBay\Domain\Cart\CartMutator;
use WPAnchorBay\UpsellBay\Domain\Cart\CartValidator;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountApplier;
use WPAnchorBay\UpsellBay\Domain\Discounts\DiscountCalculator;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferDefaults;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferEligibility;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferPrioritizer;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferSchema;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferService;
use WPAnchorBay\UpsellBay\Domain\Offers\OfferValidator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleEvaluator;
use WPAnchorBay\UpsellBay\Domain\Rules\RuleParser;
use WPAnchorBay\UpsellBay\Domain\Storefront\ClassicCheckoutBump;
use WPAnchorBay\UpsellBay\Domain\Storefront\PlacementRenderer;
use WPAnchorBay\UpsellBay\Domain\Storefront\StorefrontController;
use WPAnchorBay\UpsellBay\Integrations\WooCommerce\BlockCheckoutIntegration;
use WPAnchorBay\UpsellBay\Integrations\WooCommerce\StoreApiExtender;
use WPAnchorBay\UpsellBay\Utils\RateLimiter;
use WPAnchorBay\UpsellBay\Utils\TokenHelper;

/**
 * Owns service registration, hook topology, and startup order.
 *
 * This plugin registers the shared core infrastructure. Extensions
 * attach through the hooks fired here and in the domain services.
 *
 * @since 1.0.0
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @since 1.0.0
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Service container.
	 *
	 * @since 1.0.0
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Whether hooks have been registered.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Container|null $container Optional container.
	 */
	private function __construct( ?Container $container = null ) {
		$this->container = $container ?? new Container();
		$this->register_services();
	}

	/**
	 * Return singleton instance.
	 *
	 * @since 1.0.0
	 *
	 * @param Container|null $container Optional container for first call.
	 */
	public static function instance( ?Container $container = null ): self {
		if ( null === self::$instance ) {
			self::$instance = new self( $container );
		}

		return self::$instance;
	}

	/**
	 * Return the service container.
	 *
	 * @since 1.0.0
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Initialize hooks once.
	 *
	 * @since 1.0.0
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}

		$this->initialized = true;
		$this->register_hooks();

		Hooks::action( 'loaded', $this );
	}

	/**
	 * Register foundation services.
	 *
	 * @since 1.0.0
	 */
	private function register_services(): void {
		$this->container->set( Settings::class, static fn (): Settings => new Settings() );
		$this->container->set(
			Installer::class,
			static fn ( Container $c ): Installer => new Installer( $c->get( Settings::class ) )
		);
		$this->container->set( OfferSchema::class, static fn (): OfferSchema => new OfferSchema() );
		$this->container->set( OfferDefaults::class, static fn (): OfferDefaults => new OfferDefaults() );
		$this->container->set(
			OfferValidator::class,
			static fn ( Container $c ): OfferValidator => new OfferValidator( $c->get( OfferSchema::class ) )
		);
		$this->container->set(
			OfferRepository::class,
			static fn ( Container $c ): OfferRepository => new OfferRepository( $c->get( OfferValidator::class ) )
		);
		$this->container->set(
			OfferService::class,
			static fn ( Container $c ): OfferService => new OfferService(
				$c->get( OfferRepository::class ),
				$c->get( OfferValidator::class )
			)
		);
		$this->container->set( RuleParser::class, static fn (): RuleParser => new RuleParser() );
		$this->container->set(
			RuleEvaluator::class,
			static fn ( Container $c ): RuleEvaluator => new RuleEvaluator( $c->get( RuleParser::class ) )
		);
		$this->container->set(
			DiscountCalculator::class,
			static fn (): DiscountCalculator => new DiscountCalculator()
		);
		$this->container->set( DiscountApplier::class, static fn (): DiscountApplier => new DiscountApplier() );
		$this->container->set(
			CartSession::class,
			static fn ( Container $c ): CartSession => new CartSession( null, null, $c->get( TokenHelper::class ) )
		);
		$this->container->set(
			OfferEligibility::class,
			static fn ( Container $c ): OfferEligibility => new OfferEligibility(
				[ $c->get( Settings::class ), 'placement_available' ]
			)
		);
		$this->container->set(
			CartValidator::class,
			static fn ( Container $c ): CartValidator => new CartValidator(
				$c->get( RuleEvaluator::class ),
				$c->get( DiscountCalculator::class ),
				null,
				$c->get( OfferEligibility::class )
			)
		);
		$this->container->set(
			CartMutator::class,
			static fn ( Container $c ): CartMutator => new CartMutator(
				$c->get( CartSession::class ),
				$c->get( CartValidator::class ),
				$c->get( DiscountCalculator::class )
			)
		);
		$this->container->set(
			OfferPrioritizer::class,
			static fn ( Container $c ): OfferPrioritizer => new OfferPrioritizer(
				$c->get( RuleEvaluator::class ),
				null,
				null,
				$c->get( OfferEligibility::class )
			)
		);
		$this->container->set(
			PlacementRenderer::class,
			static fn ( Container $c ): PlacementRenderer => new PlacementRenderer(
				$c->get( OfferPrioritizer::class ),
				[
					'checkout_bump' => new ClassicCheckoutBump( $c->get( DiscountCalculator::class ) ),
				],
				$c->get( OfferRepository::class )
			)
		);
		$this->container->set( AttributionWriter::class, static fn (): AttributionWriter => new AttributionWriter() );
		$this->container->set( AttributionReader::class, static fn (): AttributionReader => new AttributionReader() );
		$this->container->set(
			StorefrontController::class,
			static fn ( Container $c ): StorefrontController => new StorefrontController(
				$c->get( OfferRepository::class ),
				$c->get( PlacementRenderer::class ),
				$c->get( CartSession::class ),
				$c->get( Settings::class )
			)
		);
		$this->container->set(
			StoreApiExtender::class,
			static fn ( Container $c ): StoreApiExtender => new StoreApiExtender(
				$c->get( OfferRepository::class ),
				$c->get( OfferPrioritizer::class ),
				$c->get( CartSession::class ),
				$c->get( Settings::class ),
				$c->get( DiscountCalculator::class )
			)
		);
		$this->container->set(
			BlockCheckoutIntegration::class,
			static fn ( Container $c ): BlockCheckoutIntegration => new BlockCheckoutIntegration(
				$c->get( Settings::class ),
				$c->get( CartSession::class )
			)
		);
		$this->container->set(
			PublicOfferRoutes::class,
			static fn ( Container $c ): PublicOfferRoutes => new PublicOfferRoutes(
				static fn ( int $offer_id ): ?array => $c->get( OfferService::class )->get( $offer_id ),
				$c->get( CartMutator::class ),
				$c->get( CartSession::class ),
				static fn ( string $endpoint, string $client_key ): bool => $c->get( RateLimiter::class )->hit(
					$endpoint,
					$client_key
				),
				$c->get( Settings::class )
			)
		);
		$this->container->set(
			OfferPreviewRoute::class,
			static fn ( Container $c ): OfferPreviewRoute => new OfferPreviewRoute( $c->get( OfferService::class ) )
		);
		$this->container->set(
			ProductsController::class,
			static fn (): ProductsController => new ProductsController()
		);
		$this->container->set(
			ProductsRoute::class,
			static fn ( Container $c ): ProductsRoute => new ProductsRoute( $c->get( ProductsController::class ) )
		);
		$this->container->set( TokenHelper::class, static fn (): TokenHelper => new TokenHelper() );
		$this->container->set( RateLimiter::class, static fn (): RateLimiter => new RateLimiter() );
		$this->container->set(
			OfferListTable::class,
			static fn ( Container $c ): OfferListTable => new OfferListTable( $c->get( OfferRepository::class ) )
		);
		$this->container->set(
			OffersPage::class,
			static fn ( Container $c ): OffersPage => new OffersPage( $c->get( OfferListTable::class ) )
		);
		$this->container->set(
			OfferEditPage::class,
			static fn ( Container $c ): OfferEditPage => new OfferEditPage(
				$c->get( OfferService::class ),
				$c->get( OfferValidator::class ),
				null,
				null,
				$c->get( OfferDefaults::class ),
				null,
				$c->get( OfferRepository::class )
			)
		);
		$this->container->set(
			WizardController::class,
			static fn ( Container $c ): WizardController => new WizardController(
				$c->get( OfferService::class ),
				$c->get( Settings::class ),
				$c->get( OfferDefaults::class )
			)
		);
		$this->container->set( PreviewLinks::class, static fn (): PreviewLinks => new PreviewLinks() );
		$this->container->set(
			SettingsPage::class,
			static fn ( Container $c ): SettingsPage => new SettingsPage( $c->get( Settings::class ) )
		);
		$this->container->set( HelpPage::class, static fn (): HelpPage => new HelpPage() );
		$this->container->set(
			OverviewSummary::class,
			static fn ( Container $c ): OverviewSummary => new OverviewSummary(
				$c->get( OfferRepository::class ),
				$c->get( Settings::class )
			)
		);
		$this->container->set(
			DashboardPage::class,
			static fn ( Container $c ): DashboardPage => new DashboardPage( $c->get( OverviewSummary::class ) )
		);
		$this->container->set(
			TabFactory::class,
			static fn ( Container $c ): TabFactory => new TabFactory(
				$c->get( DashboardPage::class ),
				$c->get( OffersPage::class ),
				$c->get( OfferEditPage::class ),
				$c->get( SettingsPage::class ),
				$c->get( WizardController::class ),
				$c->get( HelpPage::class )
			)
		);
		$this->container->set(
			TabRegistry::class,
			static fn ( Container $c ): TabRegistry => $c->get( TabFactory::class )->registry()
		);
		$this->container->set(
			TabRouter::class,
			static fn ( Container $c ): TabRouter => new TabRouter( $c->get( TabRegistry::class ) )
		);
		$this->container->set(
			AdminPage::class,
			static fn ( Container $c ): AdminPage => new AdminPage(
				$c->get( TabRegistry::class ),
				$c->get( TabRouter::class ),
				null,
				$c->get( DealPromo::class )
			)
		);
		$this->container->set( DealPromo::class, static fn (): DealPromo => new DealPromo() );
		$this->container->set(
			CompatibilityNotice::class,
			static fn (): CompatibilityNotice => new CompatibilityNotice()
		);
		$this->container->set( PluginActionLinks::class, static fn (): PluginActionLinks => new PluginActionLinks() );
		$this->container->set( AdminAssets::class, static fn (): AdminAssets => new AdminAssets() );
		$this->container->set(
			AdminPageRegistrar::class,
			static fn ( Container $c ): AdminPageRegistrar => new AdminPageRegistrar(
				null,
				[
					Constants::ADMIN_MENU_SLUG => [ $c->get( AdminPage::class ), 'render' ],
				]
			)
		);
	}

	/**
	 * Register WordPress and WooCommerce hooks.
	 *
	 * @since 1.0.0
	 */
	private function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'init', [ $this->container->get( Installer::class ), 'register_offer_post_type' ] );
		add_action( 'init', [ $this, 'maybe_upgrade' ], 20 );
		add_action( 'admin_notices', [ $this, 'render_dependency_notices' ] );
		add_action( 'admin_menu', [ $this, 'register_admin_pages' ] );

		add_action( 'admin_post_upsellbay_delete_offer', [ $this, 'handle_delete_offer' ] );

		$this->container->get( AdminAssets::class )->register_hooks();
		$this->container->get( CompatibilityNotice::class )->register_hooks();
		$this->container->get( PluginActionLinks::class )->register_hooks();
		$this->container->get( DealPromo::class )->register_hooks();
		$this->container->get( StorefrontController::class )->register_hooks();
		$this->container->get( StoreApiExtender::class )->register_hooks();
		$this->container->get( BlockCheckoutIntegration::class )->register_hooks();

		// Count accepts and dismissals from the public offer-interaction hooks so the
		// offers list, editor stats, and dashboard reflect real shopper interactions.
		$offer_repository = $this->container->get( OfferRepository::class );
		add_action(
			Constants::hook_name( 'offer_accepted' ),
			static function ( $offer_id ) use ( $offer_repository ): void {
				$offer_repository->increment_counter( (int) $offer_id, 'accepts' );
			}
		);
		add_action(
			Constants::hook_name( 'offer_dismissed' ),
			static function ( $offer_id ) use ( $offer_repository ): void {
				$offer_repository->increment_counter( (int) $offer_id, 'dismissals' );
			}
		);
		// Block Checkout reports its views through the offer-view route rather
		// than server-side rendering, which never runs on a block store.
		add_action(
			Constants::hook_name( 'offer_viewed' ),
			static function ( $offer_id ) use ( $offer_repository ): void {
				$offer_repository->increment_counter( (int) $offer_id, 'views' );
			}
		);

		// Answer the public de-dup question for add-ons that render a placement
		// through their own controller instead of the host's placement seam.
		add_filter(
			Constants::hook_name( 'placement_already_rendered' ),
			static function ( $rendered, $placement = '' ) {
				return true === $rendered || PlacementRenderer::has_rendered( (string) $placement );
			},
			10,
			2
		);

		add_action( 'rest_api_init', [ $this->container->get( PublicOfferRoutes::class ), 'register_routes' ] );
		add_action( 'rest_api_init', [ $this->container->get( OfferPreviewRoute::class ), 'register_routes' ] );
		add_action( 'rest_api_init', [ $this->container->get( ProductsRoute::class ), 'register' ] );

		/**
		 * Fires during rest_api_init, after the host's own routes register.
		 *
		 * Allows an add-on to register its own REST route classes.
		 *
		 * @since 1.0.0
		 */
		add_action( 'rest_api_init', static fn () => Hooks::action( 'rest_routes' ) );

		add_action( 'woocommerce_before_calculate_totals', [ $this, 'apply_offer_discounts' ] );
		add_action(
			'woocommerce_checkout_create_order_line_item',
			[ $this, 'write_offer_line_item_attribution' ],
			10,
			4
		);

		add_filter( 'woocommerce_hidden_order_itemmeta', [ $this, 'hide_attribution_item_meta' ] );

		// A placed order ends the once-per-order accept count, so the next order counts again.
		add_action( 'woocommerce_checkout_order_processed', [ $this, 'reset_accept_claims' ] );
		add_action( 'woocommerce_store_api_checkout_order_processed', [ $this, 'reset_accept_claims' ] );

		// Extension seam: add-ons can hook into this to register additional services.
		Hooks::action( 'register_services', $this->container );
	}

	/**
	 * Register admin pages after WordPress admin APIs and translations are ready.
	 *
	 * @since 1.0.0
	 */
	public function register_admin_pages(): void {
		$this->container->get( AdminPageRegistrar::class )->register_pages();
	}

	/**
	 * Keep the attribution meta off the admin order screen.
	 *
	 * The admin order view lists every item meta key, underscore or not, unless
	 * it is named here.
	 *
	 * @since 1.0.2
	 *
	 * @param mixed $hidden Meta keys WooCommerce already hides.
	 * @return array<int, string>
	 */
	public function hide_attribution_item_meta( $hidden ): array {
		return array_values(
			array_unique(
				array_merge(
					is_array( $hidden ) ? $hidden : [],
					[
						Constants::ATTRIBUTION_OFFER_ID,
						Constants::ATTRIBUTION_OFFER_TYPE,
						Constants::ATTRIBUTION_OFFER_PLACEMENT,
						Constants::ATTRIBUTION_DISCOUNT_TYPE,
						Constants::ATTRIBUTION_DISCOUNT_AMOUNT,
						Constants::ATTRIBUTION_SOURCE_CONTEXT,
						Constants::ATTRIBUTION_SOURCE_ORDER_ID,
						Constants::ATTRIBUTION_SOURCE_OFFER_ID,
						Constants::ATTRIBUTION_FOLLOW_ON_ORDER,
					]
				)
			)
		);
	}

	/**
	 * Let the next order count its accepts again.
	 *
	 * @since 1.0.4
	 */
	public function reset_accept_claims(): void {
		( new CartSession() )->reset_accept_claims();
	}

	/**
	 * Apply session-scoped offer prices during cart total calculation.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $cart WooCommerce cart object.
	 */
	public function apply_offer_discounts( $cart ): void {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}

		$items = $cart->get_cart();
		if ( ! is_array( $items ) || [] === $items ) {
			return;
		}

		$applier = $this->container->get( DiscountApplier::class );

		foreach ( $items as $cart_item ) {
			if ( ! is_array( $cart_item ) ) {
				continue;
			}

			// Only lines this plugin added carry an offer ID. A stored offer
			// price without one cannot be re-checked, so it is never honoured.
			$offer_id = (int) ( $cart_item[ Constants::ATTRIBUTION_OFFER_ID ] ?? 0 );
			if ( $offer_id <= 0 ) {
				continue;
			}

			$offer = $this->container->get( OfferService::class )->get( $offer_id );

			// A deleted, unpublished, paused, out-of-schedule or switched-off
			// offer loses its price on the next totals run, so a merchant can
			// pull a mispriced offer out of carts that already hold it. A
			// checkout bump also loses it once its trigger product leaves the
			// cart; the offer's own line is left out of that trigger context so
			// the bump cannot satisfy its own trigger.
			$context = $this->cart_rule_context( $this->lines_without_offer( $items, $offer_id ) );
			$reasons = $this->container->get( OfferEligibility::class )->accepted_offer_reasons( $offer, $context );
			if ( [] !== $reasons ) {
				continue;
			}

			if ( null === $offer || ! $this->cart_rules_still_match( $offer, $context ) ) {
				// The offer's cart conditions no longer hold, so the stored
				// offer price is no longer justified. Leave the line at its
				// normal price rather than honouring a stale discount.
				continue;
			}

			$applier->apply_to_cart_item( $cart_item );
		}
	}

	/**
	 * Rule types whose outcome can change when the cart changes.
	 *
	 * Only these are revalidated while an accepted bump sits in the cart. Rules
	 * about the shopper or the product's stock cannot be invalidated by a cart
	 * edit, and re-checking them here would strip a legitimate discount.
	 *
	 * @var array<int, string>
	 */
	private const CART_DEPENDENT_RULE_TYPES = [
		'cart_product',
		'cart_category',
		'cart_tag',
		'cart_subtotal',
		'exclude_if_product_in_cart',
	];

	/**
	 * Build the cart-derived rule context used to revalidate accepted bumps.
	 *
	 * Mirrors the cart portion of the accept-time context so a bump is never
	 * stripped of the discount it was just granted. The subtotal is summed from
	 * the given lines because WC_Cart::calculate_totals() resets the cart totals
	 * before woocommerce_before_calculate_totals fires, so get_subtotal() reads 0
	 * there.
	 *
	 * @since 1.0.2 Subtotal is computed from the cart lines.
	 *
	 * @param array<string, mixed> $items Cart items.
	 * @return array<string, mixed>
	 */
	private function cart_rule_context( array $items ): array {
		$context = [
			'cart_product_ids'  => [],
			'cart_category_ids' => [],
			'cart_tag_ids'      => [],
			'cart_subtotal'     => $this->lines_subtotal( $items ),
		];

		foreach ( $items as $cart_item ) {
			if ( ! is_array( $cart_item ) ) {
				continue;
			}

			$product_id = (int) ( $cart_item['product_id'] ?? 0 );
			if ( $product_id <= 0 ) {
				continue;
			}

			$context['cart_product_ids'][] = $product_id;
			$context['cart_category_ids']  = array_merge(
				$context['cart_category_ids'],
				$this->product_term_ids( $product_id, 'product_cat' )
			);
			$context['cart_tag_ids']       = array_merge(
				$context['cart_tag_ids'],
				$this->product_term_ids( $product_id, 'product_tag' )
			);
		}

		return $context;
	}

	/**
	 * Sum line price x quantity for the given cart lines.
	 *
	 * A line whose price cannot be read counts as 0, which can only lower the
	 * subtotal, so a `>=` threshold fails closed.
	 *
	 * @since 1.0.2
	 *
	 * @param array<string, mixed> $items Cart items.
	 */
	private function lines_subtotal( array $items ): string {
		$total = 0.0;

		foreach ( $items as $cart_item ) {
			if ( ! is_array( $cart_item ) ) {
				continue;
			}

			$product = $cart_item['data'] ?? null;
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_price' ) ) {
				continue;
			}

			$price = $product->get_price();
			if ( ! is_numeric( $price ) ) {
				continue;
			}

			$total += (float) $price * max( 0, (int) ( $cart_item['quantity'] ?? 0 ) );
		}

		return (string) round( $total, 6 );
	}

	/**
	 * Shopper-derived rule context available at totals time.
	 *
	 * @since 1.0.2
	 *
	 * @return array<string, mixed>
	 */
	private function shopper_rule_context(): array {
		$context = [];

		if ( function_exists( 'wp_get_current_user' ) ) {
			$user                  = wp_get_current_user();
			$context['user_roles'] = $user->roles;
		}

		if ( function_exists( 'get_current_user_id' ) ) {
			$customer_id = get_current_user_id();
			if ( $customer_id > 0 ) {
				$context['customer_order_count']    = function_exists( 'wc_get_customer_order_count' )
					? wc_get_customer_order_count( $customer_id )
					: 0;
				$context['customer_lifetime_spend'] = function_exists( 'wc_get_customer_total_spent' )
					? wc_get_customer_total_spent( $customer_id )
					: '0';
			}
		}

		return $context;
	}

	/**
	 * Return the cart lines that do not belong to the given offer.
	 *
	 * @param array<string, mixed> $items    Cart items.
	 * @param int                  $offer_id Offer ID.
	 * @return array<string, mixed>
	 */
	private function lines_without_offer( array $items, int $offer_id ): array {
		return array_filter(
			$items,
			static fn ( $cart_item ): bool => ! is_array( $cart_item )
				|| (int) ( $cart_item[ Constants::ATTRIBUTION_OFFER_ID ] ?? 0 ) !== $offer_id
		);
	}

	/**
	 * Return whether an accepted offer's rules still hold at totals time.
	 *
	 * Under `all`, only the cart-dependent rules are re-checked: shopper and
	 * page rules cannot be invalidated by a cart edit and some (viewed product)
	 * have no context here. Under `any`, one rule can carry the offer alone, so
	 * the full rule set is re-evaluated with the render path's evaluator and
	 * match mode, against the cart without the offer's own line.
	 *
	 * @since 1.0.2 Re-evaluates the full rule set under `any`.
	 *
	 * @param array<string, mixed> $offer   Loaded offer.
	 * @param array<string, mixed> $context Cart rule context, without the offer's own line.
	 */
	private function cart_rules_still_match( array $offer, array $context ): bool {
		$meta  = is_array( $offer['meta'] ?? null ) ? $offer['meta'] : [];
		$rules = is_array( $meta['_ub_rules'] ?? null ) ? $meta['_ub_rules'] : [];

		if ( 'any' === (string) ( $meta['_ub_rules_match'] ?? 'all' ) ) {
			if ( [] === $rules ) {
				return true;
			}

			return $this->container->get( RuleEvaluator::class )->matches(
				$rules,
				'any',
				array_merge( $this->shopper_rule_context(), $context )
			);
		}

		$cart_rules = array_values(
			array_filter(
				$rules,
				static fn ( $rule ): bool => is_array( $rule ) && in_array(
					(string) ( $rule['type'] ?? '' ),
					self::CART_DEPENDENT_RULE_TYPES,
					true
				)
			)
		);

		if ( [] === $cart_rules ) {
			return true;
		}

		return $this->container->get( RuleEvaluator::class )->matches( $cart_rules, 'all', $context );
	}

	/**
	 * Return product term IDs when taxonomy helpers are available.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $taxonomy   Taxonomy name.
	 * @return array<int, int>
	 */
	private function product_term_ids( int $product_id, string $taxonomy ): array {
		if ( $product_id <= 0 || ! function_exists( 'wp_get_post_terms' ) ) {
			return [];
		}

		$terms = wp_get_post_terms( $product_id, $taxonomy, [ 'fields' => 'ids' ] );
		if ( ! is_array( $terms ) ) {
			return [];
		}

		return array_values( array_filter( array_map( 'intval', $terms ) ) );
	}

	/**
	 * Persist accepted offer attribution onto checkout order items.
	 *
	 * @since 1.0.0
	 *
	 * @param object               $item          WooCommerce order item.
	 * @param string               $cart_item_key Cart item key.
	 * @param array<string, mixed> $values        Cart item values.
	 * @param object|null          $order         WooCommerce order.
	 */
	public function write_offer_line_item_attribution( object $item, string $cart_item_key, array $values, ?object $order = null ): void {
		unset( $cart_item_key, $order );

		$offer_id = (int) ( $values[ Constants::ATTRIBUTION_OFFER_ID ] ?? 0 );
		if ( $offer_id <= 0 ) {
			return;
		}

		$offer     = $this->container->get( OfferService::class )->get( $offer_id );
		$placement = (string) (
			$values[ Constants::ATTRIBUTION_OFFER_PLACEMENT ] ?? $values[ Constants::ATTRIBUTION_OFFER_TYPE ] ?? ''
		);
		$discount  = (string) ( $values[ Constants::ATTRIBUTION_DISCOUNT_AMOUNT ] ?? '0.000000' );
		$context   = (string) (
			$values[ Constants::ATTRIBUTION_SOURCE_CONTEXT ] ?? $values['_ub_source_context'] ?? $placement
		);

		if ( null === $offer ) {
			$offer = [
				'id'   => $offer_id,
				'meta' => [
					'_ub_offer_type'    => (string) ( $values[ Constants::ATTRIBUTION_OFFER_TYPE ] ?? $placement ),
					'_ub_discount_type' => (string) ( $values[ Constants::ATTRIBUTION_DISCOUNT_TYPE ] ?? 'none' ),
				],
			];
		}

		$this->container->get( AttributionWriter::class )->write_order_item(
			$item,
			$offer,
			$placement,
			$discount,
			$context
		);
	}

	/**
	 * Declare WooCommerce feature compatibility at the documented lifecycle point.
	 *
	 * @since 1.0.0
	 */
	public function declare_wc_feature_compatibility(): void {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) || '' === Constants::plugin_file() ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			Constants::plugin_file(),
			true
		);

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'cart_checkout_blocks',
			Constants::plugin_file(),
			true
		);
	}

	/**
	 * Run self-healing migrations when dependencies are available.
	 *
	 * @since 1.0.0
	 */
	public function maybe_upgrade(): void {
		if ( ! Platform::is_woocommerce_active() ) {
			return;
		}

		$this->container->get( Installer::class )->maybe_upgrade();
	}

	/**
	 * Render actionable dependency notices.
	 *
	 * @since 1.0.0
	 */
	public function render_dependency_notices(): void {
		if ( ! function_exists( 'esc_html' ) || ! function_exists( 'wp_get_environment_type' ) ) {
			return;
		}

		// Only users who could act on a dependency problem should see it.
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$wp_version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
		$result     = Platform::check( PHP_VERSION, $wp_version, Platform::is_woocommerce_active() );

		if ( $result['ok'] ) {
			return;
		}

		foreach ( $result['errors'] as $message ) {
			echo '<div class="notice notice-error upsellbay-notice"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/**
	 * Handle deleting an offer from the admin-post action.
	 *
	 * @since 1.0.0
	 */
	public function handle_delete_offer(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			wp_die(
				esc_html__( 'You do not have permission to manage offers.', 'upsellbay-order-bump-for-woocommerce' )
			);
		}

		check_admin_referer( 'upsellbay_delete_offer' );

		$offer_id = isset( $_GET['offer_id'] ) ? absint( wp_unslash( $_GET['offer_id'] ) ) : 0;
		if ( $offer_id > 0 && current_user_can( 'delete_post', $offer_id ) ) {
			$this->container->get( OfferService::class )->delete( $offer_id );
		}

		$redirect_url = admin_url( 'admin.php?page=upsellbay&tab=offers' );
		$redirect_url = add_query_arg(
			'wc_message',
			rawurlencode( __( 'Offer deleted.', 'upsellbay-order-bump-for-woocommerce' ) ),
			$redirect_url
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}
}
