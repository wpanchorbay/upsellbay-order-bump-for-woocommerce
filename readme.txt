=== UpsellBay - Order Bump for WooCommerce ===
Contributors: wpanchorbay, forhadkhan
Tags: order bump, woocommerce upsell, upsells, aov, checkout upsell
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 9.0
WC tested up to: 11.3
Requires Plugins: woocommerce
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create targeted order bumps for WooCommerce with flexible discounts, rules, test mode, and Classic and Block Checkout support.

== Description ==

Add relevant order bumps to your existing WooCommerce checkout with UpsellBay.

UpsellBay helps store owners present optional add-on products at checkout without replacing the checkout page, changing the payment flow, or adding a separate funnel builder.

Create the offer in WordPress, choose its product and discount, define who should see it, and publish when ready. Eligible offers appear before the Place order button in Classic Checkout and inside the order summary in Block Checkout.

= Why Store Owners Use UpsellBay =

* Keep the Existing Checkout - Add order bumps to the WooCommerce checkout your store already uses.
* Offer Relevant Products - Choose a simple product or an individual product variation with native WooCommerce product search.
* Control the Price - Use no discount, percentage off, fixed amount off, or a fixed offer price.
* Target the Right Cart - Combine cart, product, customer, and stock conditions with All rules or Any rule matching.
* Preview Safely - Use test mode so store managers can review offers before shoppers see them.
* Measure Results - Review per-offer views and accepts, plus lifetime counters on the dashboard.

**[Product Page](https://wpanchorbay.com/plugins/upsellbay/) | [Official Documentation](https://docs.wpanchorbay.com/upsellbay/) | [Support](https://wpanchorbay.com/support/)**

= Key Features =

* Classic Checkout Support - Display a compact checkbox offer before the Place order button.
* Block Checkout Support - Display the same offer inside the WooCommerce order summary.
* Flexible Discounts - Choose no discount, percentage off, fixed amount off, or a fixed offer price.
* Server-Side Pricing - Recalculate the accepted offer from the saved configuration before changing the cart item price.
* Product Support - Offer simple products and individual product variations.
* Product Image Control - Show or hide the offered product image.
* Cart Visibility Control - Hide an offer when its product is already in the cart.
* Rule Matching - Require all targeting rules or allow any matching rule.
* Ten Targeting Rules - Target by cart product, category, tag, subtotal, viewed product, user role, order count, lifetime spend, stock status, or an excluded cart product.
* Scheduling - Set optional start and end dates for each offer.
* Priority - Control which eligible offers are evaluated first.
* Offer Limits - Show from one to five active checkout offers at the same time.
* Offer States - Save offers as draft, active, or paused.
* Test Mode - Limit offer previews to users who can manage WooCommerce.
* Performance Counters - Track views and accepts for each offer.
* Order Attribution - Save accepted offer metadata on WooCommerce order line items through WooCommerce CRUD APIs.
* HPOS Compatibility - Declare compatibility with WooCommerce High-Performance Order Storage.
* Data Control - Preserve plugin data by default or remove it during uninstall when cleanup is enabled.

= Targeting Rules =

Combine any of these conditions on an offer, and require all rules or any rule to match:

* Cart contains product
* Cart contains category
* Cart contains tag
* Cart subtotal is
* Currently viewing product
* User role is
* Customer order count is
* Customer lifetime spend is
* Offered product stock status is
* Exclude if cart contains product

= How UpsellBay Works =

1. Open WooCommerce > UpsellBay and create an offer.
2. Select the offer product, discount, content, schedule, and priority.
3. Add optional targeting rules and choose All rules or Any rule matching.
4. Enable test mode and review the offer on Classic or Block Checkout.
5. Activate the offer and review its performance counters in WordPress.

= UpsellBay Admin Experience =

* Dashboard - Check whether offers are enabled, whether test mode is active, and how the offer library is performing.
* Offers - Search, filter, create, edit, pause, and review checkout bump offers.
* Offer Editor - Configure product selection, content, targeting, discounts, display settings, scheduling, and priority.
* Settings - Enable the checkout placement, choose the maximum number of offers, and adjust the accent color.
* Setup Wizard - Create a first draft offer with guided product, discount, targeting, and preview choices.
* Help - Open documentation and support resources from the plugin admin.

== Use Cases ==

* Relevant Add-Ons - Offer accessories, care products, or refills that complement the current cart.
* Checkout Upgrades - Present a higher-value companion product at the final buying step.
* Cart-Based Offers - Show a bump only when a selected product, category, or tag is in the cart.
* Spend-Based Offers - Show an offer when the cart subtotal or customer lifetime spend reaches a chosen value.
* Customer Segments - Target offers by WordPress user role or previous WooCommerce order count.
* Scheduled Promotions - Run checkout offers during a defined campaign period.

== Installation ==

Requirements: WooCommerce must be installed and activated.

= From WordPress Dashboard =

1. Go to Plugins > Add New.
2. Search for "UpsellBay".
3. Click "Install Now", then click "Activate".
4. Open WooCommerce > UpsellBay.
5. Use the setup wizard or click "Add Offer" to create your first checkout bump.

= Manual Upload =

1. Download the UpsellBay plugin ZIP.
2. Go to Plugins > Add New > Upload Plugin.
3. Upload the ZIP and click "Install Now".
4. Click "Activate Plugin".
5. Open WooCommerce > UpsellBay and create your first offer.

= Getting Started =

Create a draft offer, select a supported product, add an optional discount and targeting rules, then enable test mode. Review the offer on both checkout types used by your store before changing its status to Active.

== Frequently Asked Questions ==

= Does UpsellBay require WooCommerce? =

Yes. UpsellBay is built for WooCommerce checkout pages and requires WooCommerce to be installed and active.

= What are the system requirements? =

UpsellBay requires WordPress 6.6 or newer, WooCommerce 9.0 or newer, and PHP 8.0 or newer.

= Does UpsellBay replace my checkout page? =

No. UpsellBay adds order bumps to the existing WooCommerce checkout and does not replace the checkout page or payment flow.

= Does it work with both Classic and Block Checkout? =

Yes. UpsellBay renders checkout bumps before the Place order button in Classic Checkout and inside the order summary in Block Checkout.

= Which products can I use in an offer? =

You can select simple products and individual product variations. Variable parent products, grouped products, bundles, composites, and other unsupported product types cannot be used directly.

= Can I discount subscription products? =

No. A subscription product can be offered at its normal price, but UpsellBay discounts are not applied to subscription products.

= Does UpsellBay create WooCommerce coupons? =

No. The accepted offer price is applied directly to the added cart item, so the plugin does not create coupon records.

= Can I control who sees an offer? =

Yes. UpsellBay includes ten targeting rules for cart contents, cart subtotal, viewed product, user role, previous orders, lifetime spend, product stock, and excluded cart products. You can require all rules or allow any rule to match.

= Can I preview an offer before shoppers see it? =

Yes. Enable test mode to limit previews to users who can manage WooCommerce while you verify the offer.

= Does UpsellBay support HPOS? =

Yes. UpsellBay uses WooCommerce CRUD APIs for order data and declares compatibility with High-Performance Order Storage.

= Will UpsellBay load assets across my whole site? =

No. Admin assets load only on UpsellBay screens. Storefront assets are limited to checkout when the placement is enabled, and Classic Checkout assets load only when an eligible offer renders.

= Does UpsellBay send store or shopper data to an external service? =

No. UpsellBay contains no telemetry and makes no outbound requests. Its offer, settings, counter, session, and attribution data stays in the WordPress and WooCommerce database.

= What happens when I deactivate or delete the plugin? =

Deactivation stops offers from rendering and preserves the saved data. Uninstall also preserves data by default. Data is removed only when "Delete data on uninstall" is enabled before deletion.

= Where can I get help? =

Visit the [UpsellBay documentation](https://docs.wpanchorbay.com/upsellbay/) or the [WPAnchorBay support portal](https://wpanchorbay.com/support/).

== Privacy and External Services ==

UpsellBay does not connect to third-party services and does not load remote scripts, tracking pixels, or telemetry. During a WPAnchorBay sale, the UpsellBay admin page shows a closable deal notice and a short sale link at the bottom of the page, both linking to wpanchorbay.com; nothing is requested from that site unless an administrator clicks a link. The plugin stores its configuration and operational data in the site's WordPress and WooCommerce database.

== Screenshots ==

1. Classic Checkout Order Bump - Show a relevant discounted add-on before the Place order button.
2. Block Checkout Order Bump - Present the same compact offer inside the WooCommerce order summary.
3. Create an Offer - Select the product, status, headline, and supporting copy in the offer editor.
4. Targeting Rules - Combine cart, customer, and product conditions using All rules or Any rule matching.
5. Discount and Display Controls - Configure the discount, product image, cart visibility, and placement settings.
6. Offers Overview - Review offer status, priority, views, and accepts in one table.
7. Performance Dashboard - Check offer availability and lifetime performance counters at a glance.
8. General Settings - Enable offers, use test mode, set the maximum active offers, and adjust checkout styling.
9. Setup Wizard - Create a first draft offer with guided product, discount, targeting, and preview choices.

== Source Code ==

UpsellBay is fully open source under GPL-2.0-or-later and contains no obfuscated code. The plugin's JavaScript is written in an un-minified, human-readable form and is **included in this package** under the `src/` directory:

* `src/admin/index.js` - admin screens (compiled to `assets/admin/js/upsellbay-admin.js`).
* `src/admin/offer-editor/index.js` - offer editor (compiled to `assets/admin/js/upsellbay-offer-editor.js`).
* `src/admin/analytics/index.js` - dashboard counters (compiled to `assets/admin/js/upsellbay-analytics.js`).
* `src/classic-checkout/index.js` - Classic Checkout bump (compiled to `assets/frontend/classic-checkout.js`).
* `src/block-checkout/index.js` - Block Checkout bump (compiled to `assets/frontend/block-checkout.js`).

The compiled files in `assets/` are generated from these sources with the official WordPress build tooling (@wordpress/scripts, which uses webpack). The build tooling and configuration are also included in this package as `package.json` and `webpack.config.js`.

To regenerate the compiled assets from source, run these commands in the plugin directory:

`npm install`
`npm run build`

== Changelog ==

= 1.0.4 =

* Improved - Tested with WordPress 7.2.
* Improved - Switching a checkout bump off and on again no longer counts as a new accept each time. A checkout bump now counts one accept per order, which is what the offers list, the dashboard and anything listening to the accepted hook receive. Earlier counts are not corrected.

= 1.0.3 =

* Improved - Tested with WooCommerce 11.3.

= 1.0.2 =

* Improved - Searching for a product in the offer editor sometimes showed results for an earlier search term. The list now always reflects the latest term typed.
* Improved - Saving an offer no longer triggers the browser's "Leave site?" prompt when you move to another page.
* Improved - Product names in the offer editor's rule value picker no longer include screen-reader price text such as "Original price was:" for products on sale. Variable products show their price range and grouped products their lowest price, following your store's tax display setting.
* Improved - The Block Checkout script and styles now load only on checkout pages instead of on every storefront page.
* Improved - Registering the checkout bumps plugin a second time on Block Checkout no longer throws a console error.
* Improved - Raising the quantity of an accepted order bump gave every unit the offer price. Only one unit is now discounted; the others are charged at the product's regular price.
* Improved - An offer that had expired, had not started yet, or whose trigger products were not in the cart could still be accepted through a direct request. Accepting now applies the same checks as displaying the offer.
* Improved - Pausing, deleting, or scheduling out an offer, switching offers off, or turning on test mode now removes its discount from carts that already hold it.
* Improved - Rate limiting on the public offer endpoints now also holds for visitors without a session cookie, and requests with no session token are refused before any rate-limit record is written.
* Improved - Rate limiting on the public offer endpoints can no longer be sidestepped with a made-up session cookie. Requests are limited per visitor address, and per session only when WooCommerce has verified the session cookie.
* Improved - Product names, SKUs, and image addresses in the offer editor's product search are now escaped before display.
* Fixed - Checkout bumps with a cart-subtotal rule no longer lose their discount when the cart total is recalculated.
* Fixed - Offers that match any rule now re-check their rules when the cart changes, so the discount is removed once nothing qualifies the offer.
* Improved - Deleting the plugin with data cleanup turned on now also removes its temporary rate-limit records.
* Improved - Ticking the order bump no longer makes it disappear. It stays on screen ticked, so customers can see it is applied and untick it; keyboard focus stays on the checkbox, screen readers announce the change, and Classic Checkout no longer jumps the page.
* Improved - The order bump shows the product name, and when the offer is cheaper, the regular price struck through and the amount saved, with prices labelled for screen readers.

= 1.0.1 =

* Improved - Accepting an order bump failed with "Invalid session token" for logged-in customers on Classic Checkout. The request now carries a REST nonce, so it is recognised as coming from the signed-in customer and reaches the same session that issued the offer token.
* Improved - Block Checkout recorded no offer views, so the offers list and dashboard showed zero views alongside a rising accept count. Block Checkout now reports each offer it displays.
* Improved - Offer start and end dates disappeared from the editor when reopening a saved offer, and the schedule was cleared on the next save.
* Improved - Offer schedules were evaluated in UTC instead of the store timezone, so promotions started and ended at the wrong local time on any store not set to UTC.
* Improved - View, accept, and dismissal counters could lose an increment when several shoppers hit the same offer at once. Counters are now incremented in the database.
* Added - An offer placement now renders at most once per request, so a second renderer on the same WooCommerce hook cannot show the same offer twice.
* Added - A settings defaults filter, so an extension can register its own placement keys without them being pruned when the merchant saves settings.
* Tested with WordPress 7.1 and WooCommerce 11.0.

= 1.0.0 =

* Initial release.

== Upgrade Notice ==

= 1.0.4 =

Confirms compatibility with WordPress 7.2 and fixes the accept count for checkout bumps that are switched off and on.

= 1.0.3 =

Confirms compatibility with WooCommerce 11.3.

= 1.0.2 =

Security and pricing fixes: an order bump discounts one unit only, and expired or paused offers can no longer be claimed or keep their discount. A ticked bump now stays visible so it can be unticked. Also fixes product search and the "Leave site?" prompt.

= 1.0.1 =

Fixes order bump accepts failing for logged-in customers on Classic Checkout, missing view counts on Block Checkout, and offer schedules using the wrong timezone.

= 1.0.0 =

Initial WordPress.org release.
