/**
 * UpsellBay classic checkout interactions.
 */

import { __ } from '@wordpress/i18n';

const config = window.upsellbayOBStorefront || {};

async function postOffer(endpoint, payload) {
	if (!config.restUrl || !config.token) {
		return null;
	}

	// The REST nonce is what keeps a logged-in shopper authenticated for this
	// request. Without it WordPress treats the cookie as anonymous, and the
	// endpoint resolves a different WooCommerce session than the one that
	// issued the offer token — which failed as "Invalid session token".
	const headers = { 'Content-Type': 'application/json' };
	if (config.nonce) {
		headers['X-WP-Nonce'] = config.nonce;
	}

	const response = await window.fetch(`${config.restUrl}/${endpoint}`, {
		method: 'POST',
		credentials: 'same-origin',
		headers,
		body: JSON.stringify({
			...payload,
			token: config.token,
		}),
	});

	const body = await response.json();
	return {
		ok: response.ok && body?.success !== false,
		status: response.status,
		body,
	};
}

function showNotice(message) {
	if (!message) {
		return;
	}

	const notice = document.createElement('div');
	notice.className = 'woocommerce-error upsellbay-offer-notice';
	notice.textContent = message;

	const target = document.querySelector('.woocommerce-notices-wrapper') || document.body;
	target.prepend(notice);
}

document.addEventListener('click', async (event) => {
	const dismiss = event.target.closest('[data-upsellbay-dismiss]');
	if (dismiss) {
		const card = dismiss.closest('.upsellbay-offer');
		if (!card) return;

		dismiss.disabled = true;
		const result = await postOffer('dismiss', {
			offer_id: Number(card.dataset.upsellbayOfferId || 0),
			placement: card.dataset.upsellbayPlacement || 'checkout_bump',
		});

		if (result?.ok) {
			card.remove();
			if (window.jQuery) {
				window.jQuery(document.body).trigger('update_checkout');
			}
		} else {
			dismiss.disabled = false;
		}
	}
});

document.addEventListener('change', async (event) => {
	const checkbox = event.target.closest('.upsellbay-offer__checkbox');
	if (!checkbox) {
		return;
	}

	const card = checkbox.closest('.upsellbay-offer');
	if (!card) {
		return;
	}

	checkbox.disabled = true;
	const result = await postOffer('bump-toggle', {
		offer_id: Number(card.dataset.upsellbayOfferId || 0),
		placement: card.dataset.upsellbayPlacement || 'checkout_bump',
		accepted: checkbox.checked,
	});
	checkbox.disabled = false;

	if (!result?.ok) {
		checkbox.checked = !checkbox.checked;
		showNotice(result?.body?.message || __('Unable to update this offer. Please try again.', 'upsellbay-order-bump-for-woocommerce'));
		return;
	}

	if (window.jQuery) {
		window.jQuery(document.body).trigger('update_checkout');
	}
});
