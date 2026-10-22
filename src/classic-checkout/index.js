/**
 * UpsellBay classic checkout interactions.
 */

import { speak } from '@wordpress/a11y';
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

function findCheckbox(offerId) {
	return document.querySelector(
		`.upsellbay-offer[data-upsellbay-offer-id="${String(offerId)}"] .upsellbay-offer__checkbox`
	);
}

// The card sits inside the payment section, which WooCommerce replaces as a
// whole on every `updated_checkout`. That throws away the focused checkbox, and
// the order table above it gains or loses the bump's row while the browser's
// scroll anchor (inside the replaced section) is gone, so the page jumps. Once
// the refresh lands, put the new card back where the old one was on screen
// and give its checkbox focus again.
//
// WooCommerce fires no event when the refresh request fails (it has no error
// handler), so the wait is abandoned on `checkout_error` or after a timeout.
// Otherwise a later, unrelated refresh would scroll by this stale offset and
// announce this old message.
const REFRESH_WAIT_MS = 15000;

function restoreAfterRefresh(offerId, cardTop, message) {
	const $ = window.jQuery;
	if (!$) {
		speak(message);
		return;
	}

	const $body = $(document.body);
	let timer = 0;

	const stopWaiting = () => {
		window.clearTimeout(timer);
		$body.off('updated_checkout', onRefreshed);
		$body.off('checkout_error', stopWaiting);
	};

	function onRefreshed() {
		stopWaiting();
		const checkbox = findCheckbox(offerId);
		if (checkbox) {
			const card = checkbox.closest('.upsellbay-offer');
			const shift = card.getBoundingClientRect().top - cardTop;
			if (Math.abs(shift) >= 1) {
				window.scrollBy(0, shift);
			}
			// Only take focus back from the page itself; a field the shopper
			// moved to while the refresh ran keeps it.
			const active = document.activeElement;
			if (!active || active === document.body) {
				checkbox.focus({ preventScroll: true });
			}
		}
		speak(message);
	}

	$body.on('updated_checkout', onRefreshed);
	$body.on('checkout_error', stopWaiting);
	timer = window.setTimeout(stopWaiting, REFRESH_WAIT_MS);
	$body.trigger('update_checkout');
}

const pending = new Set();

document.addEventListener('change', async (event) => {
	const checkbox = event.target.closest('.upsellbay-offer__checkbox');
	if (!checkbox) {
		return;
	}

	const card = checkbox.closest('.upsellbay-offer');
	if (!card) {
		return;
	}

	const offerId = Number(card.dataset.upsellbayOfferId || 0);
	const accepted = checkbox.checked;

	// A second toggle while one is in flight is undone, not queued. The
	// checkbox is marked busy instead of disabled: disabling a focused control
	// drops keyboard focus to the page.
	if (pending.has(offerId)) {
		checkbox.checked = !accepted;
		return;
	}

	pending.add(offerId);
	checkbox.setAttribute('aria-busy', 'true');
	const cardTop = card.getBoundingClientRect().top;

	let result = null;
	try {
		result = await postOffer('bump-toggle', {
			offer_id: offerId,
			placement: card.dataset.upsellbayPlacement || 'checkout_bump',
			accepted,
		});
	} catch (error) {
		result = null;
	}

	pending.delete(offerId);
	checkbox.removeAttribute('aria-busy');

	if (!result?.ok) {
		checkbox.checked = !accepted;
		const message = result?.body?.message || __('Unable to update this offer. Please try again.', 'upsellbay-order-bump-for-woocommerce');
		showNotice(message);
		speak(message);
		return;
	}

	restoreAfterRefresh(
		offerId,
		cardTop,
		accepted
			? __('Offer added to your order.', 'upsellbay-order-bump-for-woocommerce')
			: __('Offer removed from your order.', 'upsellbay-order-bump-for-woocommerce')
	);
});
