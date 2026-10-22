<?php
/**
 * First-run wizard shell.
 *
 * @package UpsellBay\Templates\Admin
 */

defined( 'ABSPATH' ) || exit;

$upsellbay_help_tip = static function ( string $text ): string {
	if ( function_exists( 'wc_help_tip' ) ) {
		return wc_help_tip( $text, false );
	}

	return '<span class="description">' . esc_html( $text ) . '</span>';
};

// Placements this install can render, provided by WizardController. Fall back to the checkout bump defensively.
$upsellbay_placements = (
	isset( $upsellbay_placements ) && is_array( $upsellbay_placements ) && [] !== $upsellbay_placements
)
	? $upsellbay_placements
	: [ 'checkout_bump' => __( 'Checkout bump', 'upsellbay-order-bump-for-woocommerce' ) ];
?>
<div class="upsellbay-wizard">
	<?php if ( isset( $result ) && is_array( $result ) ) : ?>
		<?php if ( ! empty( $result['success'] ) ) : ?>
			<div class="notice notice-success inline is-dismissible" style="margin-bottom: 20px;">
				<p>
					<?php echo esc_html( $result['message'] ); ?>
					<?php if ( ! empty( $result['offer_id'] ) ) : ?>
						<?php
						$upsellbay_edit_url = admin_url(
							'admin.php?page=upsellbay&tab=offers&action=edit&offer_id=' . (int) $result['offer_id']
						);
						?>
						<a
							href="<?php echo esc_url( $upsellbay_edit_url ); ?>"
							style="margin-left: 10px;"
							class="button button-small"
						><?php esc_html_e( 'View / Edit Offer', 'upsellbay-order-bump-for-woocommerce' ); ?></a>
					<?php endif; ?>
				</p>
			</div>
		<?php else : ?>
			<div class="notice notice-error inline is-dismissible" style="margin-bottom: 20px;">
				<p><?php echo esc_html( $result['message'] ?? __( 'An error occurred.', 'upsellbay-order-bump-for-woocommerce' ) ); ?></p>
			</div>
		<?php endif; ?>
	<?php endif; ?>

	<form method="post" class="upsellbay-wizard__form">
		<?php wp_nonce_field( 'upsellbay_wizard', 'nonce' ); ?>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="upsellbay-wizard-placement"><?php esc_html_e( 'Placement', 'upsellbay-order-bump-for-woocommerce' ); ?></label>
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $upsellbay_help_tip returns escaped markup.
						echo $upsellbay_help_tip(
							__(
								'Start with the offer location you want to test first. You can change placement settings later in the offer editor.',
								'upsellbay-order-bump-for-woocommerce'
							)
						);
						?>
					</th>
					<td>
						<select id="upsellbay-wizard-placement" name="placement">
							<?php foreach ( $upsellbay_placements as $upsellbay_placement_key => $upsellbay_placement_label ) : ?>
								<option value="<?php echo esc_attr( (string) $upsellbay_placement_key ); ?>">
								<?php echo esc_html( (string) $upsellbay_placement_label ); ?>
							</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="upsellbay-wizard-product-search">
							<?php esc_html_e( 'Offer product', 'upsellbay-order-bump-for-woocommerce' ); ?>
						</label>
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $upsellbay_help_tip returns escaped markup.
						echo $upsellbay_help_tip(
							__(
								'Choose the product shoppers can add from the first offer. The draft is not shown to shoppers until published.',
								'upsellbay-order-bump-for-woocommerce'
							)
						);
						?>
					</th>
					<td>
						<div class="upsellbay-product-selector" data-upsellbay-product-selector>
							<div class="upsellbay-product-selector__input-wrapper">
								<input
									id="upsellbay-wizard-product-search"
									type="text"
									class="regular-text"
									placeholder="<?php esc_attr_e( 'Search for a product...', 'upsellbay-order-bump-for-woocommerce' ); ?>"
									autocomplete="off"
								>
								<button
									type="button"
									class="upsellbay-product-selector__clear"
									style="display: none;"
									title="<?php esc_attr_e( 'Clear search', 'upsellbay-order-bump-for-woocommerce' ); ?>"
								>&times;</button>
							</div>
							<input type="hidden" id="upsellbay-wizard-product" name="offer_product_id" required>
							<div class="upsellbay-product-selector__results" data-upsellbay-results></div>
							<div class="upsellbay-product-selector__selection" data-upsellbay-selection></div>
						</div>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="upsellbay-wizard-headline"><?php esc_html_e( 'Headline', 'upsellbay-order-bump-for-woocommerce' ); ?></label>
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $upsellbay_help_tip returns escaped markup.
						echo $upsellbay_help_tip(
							__(
								'Keep this short and specific. It appears next to the offer product in the selected placement.',
								'upsellbay-order-bump-for-woocommerce'
							)
						);
						?>
					</th>
					<td><input id="upsellbay-wizard-headline" name="headline" type="text" class="regular-text"></td>
				</tr>
				<tr>
					<th scope="row">
						<label for="upsellbay-wizard-discount-type"><?php esc_html_e( 'Discount', 'upsellbay-order-bump-for-woocommerce' ); ?></label>
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $upsellbay_help_tip returns escaped markup.
						echo $upsellbay_help_tip(
							__(
								'Optionally offer a discount to encourage shoppers to accept.',
								'upsellbay-order-bump-for-woocommerce'
							)
						);
						?>
					</th>
					<td>
						<select id="upsellbay-wizard-discount-type" name="discount_type" style="vertical-align: top;">
							<option value="none"><?php esc_html_e( 'No discount', 'upsellbay-order-bump-for-woocommerce' ); ?></option>
							<option value="percent"><?php esc_html_e( 'Percentage (%)', 'upsellbay-order-bump-for-woocommerce' ); ?></option>
							<option value="fixed_amount"><?php esc_html_e( 'Fixed amount', 'upsellbay-order-bump-for-woocommerce' ); ?></option>
							<option value="fixed_price"><?php esc_html_e( 'Fixed price', 'upsellbay-order-bump-for-woocommerce' ); ?></option>
						</select>
						<input
							type="text"
							name="discount_value"
							class="regular-text"
							placeholder="0"
							style="width: 100px; vertical-align: top;"
							aria-label="<?php esc_attr_e( 'Discount value', 'upsellbay-order-bump-for-woocommerce' ); ?>"
						>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="upsellbay-_ub_rules"><?php esc_html_e( 'Targeting rule', 'upsellbay-order-bump-for-woocommerce' ); ?></label>
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $upsellbay_help_tip returns escaped markup.
						echo $upsellbay_help_tip(
							__(
								'Optionally restrict when this offer appears. You can add more rules later.',
								'upsellbay-order-bump-for-woocommerce'
							)
						);
						?>
					</th>
					<td>
						<textarea id="upsellbay-_ub_rules" name="_ub_rules" class="large-text code" rows="5" style="display: none;">[]</textarea>
						<div id="upsellbay-builder-_ub_rules" class="upsellbay-builder"></div>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<?php esc_html_e( 'Preview first', 'upsellbay-order-bump-for-woocommerce' ); ?>
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $upsellbay_help_tip returns escaped markup.
						echo $upsellbay_help_tip(
							__(
								'Test mode is admin-only and helps verify the offer before live shoppers can see it.',
								'upsellbay-order-bump-for-woocommerce'
							)
						);
						?>
					</th>
					<td>
						<label>
							<input name="enable_test_mode" type="checkbox" value="1" checked>
							<?php
							esc_html_e(
								'Enable test mode so only admins can preview the offer before publishing.',
								'upsellbay-order-bump-for-woocommerce'
							);
							?>
						</label>
					</td>
				</tr>
			</tbody>
		</table>
		<?php submit_button( __( 'Create draft offer', 'upsellbay-order-bump-for-woocommerce' ) ); ?>
	</form>
</div>
