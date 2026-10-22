import { registerPlugin, getPlugin } from '@wordpress/plugins';
const { ExperimentalOrderMeta } = window.wc.blocksCheckout;
import { useState, useEffect, useRef } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import { __ } from '@wordpress/i18n';

// invalidateResolutionForStoreSelector() queues an async, unawaited
// background refetch of the whole cart. Its resolution can land while the
// shopper is still filling in the checkout form, and Woo Blocks then
// re-syncs the form's contact/address fields from that response, silently
// wiping out whatever the shopper had already typed (confirmed by direct
// observation: email, name, and address fields cleared mid-fill with no
// visible cause). receiveCartContents() applies a fetched cart snapshot
// synchronously and explicitly excludes customer address data from what it
// overwrites, so the offer's price/cart-item state still refreshes without
// touching in-progress form input.
const refreshBlockCart = async () => {
	if ( ! ( window.wp && window.wp.data && window.wp.data.dispatch ) ) {
		return;
	}

	try {
		const cartData = await apiFetch( { path: '/wc/store/v1/cart' } );
		const cartDispatcher = window.wp.data.dispatch( 'wc/store/cart' );
		if ( cartDispatcher && typeof cartDispatcher.receiveCartContents === 'function' ) {
			cartDispatcher.receiveCartContents( cartData );
		}
	} catch ( error ) {
		// A failed background refresh shouldn't block the accept/remove flow.
	}
};

// Block Checkout renders from the Store API cart response, which is also
// fetched on the cart page and re-fetched on every cart mutation, so the server
// cannot tell a real impression from a background refresh. The block reports
// what it actually put on screen instead.
const reportView = async ( offerId ) => {
	const config = window.upsellbayOBStorefront || {};
	if ( ! config.token ) {
		return;
	}

	try {
		await apiFetch( {
			path: '/upsellbay/v1/offer-view',
			method: 'POST',
			data: {
				offer_id: offerId,
				placement: 'checkout_bump',
				token: config.token,
			},
		} );
	} catch ( error ) {
		// A view that fails to record must never disturb the checkout.
	}
};

const CheckoutBumpOffer = ( { offer } ) => {
	const [ isLoading, setIsLoading ] = useState( false );
	const [ isChecked, setIsChecked ] = useState( !! offer.in_cart );
	const viewReported = useRef( false );
	const checkboxRef = useRef( null );

	useEffect( () => {
		if ( viewReported.current ) {
			return;
		}

		viewReported.current = true;
		reportView( offer.id );
	}, [ offer.id ] );

	// The server's cart is the source of truth once a refresh lands.
	useEffect( () => {
		setIsChecked( !! offer.in_cart );
	}, [ offer.in_cart ] );

	const handleToggle = async ( event ) => {
		if ( isLoading ) {
			return;
		}

		const nextChecked = event.target.checked;
		setIsChecked( nextChecked );
		setIsLoading( true );

		let message;
		try {
			await apiFetch( {
				path: '/upsellbay/v1/bump-toggle',
				method: 'POST',
				data: {
					offer_id: offer.id,
					placement: 'checkout_bump',
					accepted: nextChecked,
					token: window.upsellbayOBStorefront?.token || '',
				},
			} );

			await refreshBlockCart();
			message = nextChecked
				? __( 'Offer added to your order.', 'upsellbay-order-bump-for-woocommerce' )
				: __( 'Offer removed from your order.', 'upsellbay-order-bump-for-woocommerce' );
		} catch ( error ) {
			setIsChecked( ! nextChecked );
			message =
				error?.message ||
				__( 'Unable to update this offer. Please try again.', 'upsellbay-order-bump-for-woocommerce' );
		} finally {
			setIsLoading( false );
		}

		// The checkbox is never disabled while saving, because disabling a
		// focused control drops keyboard focus. If a re-render dropped it to
		// the page anyway, bring it back; focus the shopper moved elsewhere
		// stays where it is.
		const checkbox = checkboxRef.current;
		const active = checkbox ? checkbox.ownerDocument.activeElement : null;
		if ( checkbox && checkbox.isConnected && ( ! active || active === checkbox.ownerDocument.body ) ) {
			checkbox.focus( { preventScroll: true } );
		}
		speak( message );
	};

	let classes = 'upsellbay-offer upsellbay-offer--checkout_bump upsellbay-offer--checkout-compact';
	if ( offer.image_url ) {
		classes += ' upsellbay-offer--has-image';
	}
	if ( isLoading ) {
		classes += ' is-loading';
	}

	const descId = `upsellbay-bump-desc-${ offer.id }`;
	const nameId = `upsellbay-bump-name-${ offer.id }`;
	const priceId = `upsellbay-bump-price-${ offer.id }`;

	// The checkbox is named by the headline; the product, the price and the
	// body describe it.
	const describedBy = [
		offer.product_name ? nameId : '',
		offer.price_html ? priceId : '',
		offer.body ? descId : '',
	]
		.filter( Boolean )
		.join( ' ' );

	return (
		<div className={ classes } data-upsellbay-placement="checkout_bump" data-upsellbay-offer-id={ offer.id }>
			{ offer.image_url && (
				<div className="upsellbay-offer__image">
					{ /* The product name is visible text below, so the image is decorative. */ }
					<img src={ offer.image_url } alt="" />
				</div>
			) }
			<div className="upsellbay-offer__content">
				<div className="upsellbay-offer__header">
					<label className="upsellbay-offer__toggle">
						<input
							ref={ checkboxRef }
							type="checkbox"
							className="upsellbay-offer__checkbox"
							onChange={ handleToggle }
							aria-busy={ isLoading ? 'true' : undefined }
							checked={ isChecked }
							aria-describedby={ describedBy || undefined }
						/>
						<strong className="upsellbay-offer__headline">
							{ offer.headline }
							<span className="upsellbay-offer__badge">{ __( 'One-Time Offer', 'upsellbay-order-bump-for-woocommerce' ) }</span>
						</strong>
					</label>
					{ offer.price_html && (
						<div className="upsellbay-offer__price" id={ priceId } dangerouslySetInnerHTML={ { __html: offer.price_html } } />
					) }
				</div>
				{ offer.product_name && (
					<span className="upsellbay-offer__product-name" id={ nameId }>{ offer.product_name }</span>
				) }
				{ offer.body && (
					<div className="upsellbay-offer__body" id={ descId } dangerouslySetInnerHTML={ { __html: offer.body } } />
				) }
			</div>
		</div>
	);
};

const CheckoutBumpList = ( { extensions } ) => {
	const offers = extensions?.upsellbay?.checkout_bump || [];

	if ( ! offers || offers.length === 0 ) {
		return null;
	}

	return (
		<div className="upsellbay-block-offers upsellbay-block-offers--checkout">
			{ offers.map( ( offer ) => (
				<CheckoutBumpOffer key={ offer.id } offer={ offer } />
			) ) }
		</div>
	);
};

const PLUGIN_NAME = 'upsellbay-checkout-bumps';

export const registerCheckoutBumps = () => {
	// registerPlugin() throws, and logs a console error, when the name is taken.
	// The UpsellBay Pro add-on registers the same bump surface, so a second
	// registration is skipped instead of failing.
	if ( typeof getPlugin === 'function' && getPlugin( PLUGIN_NAME ) ) {
		return;
	}

	registerPlugin( PLUGIN_NAME, {
		render: ( { extensions } ) => (
			<ExperimentalOrderMeta>
				<CheckoutBumpList extensions={ extensions } />
			</ExperimentalOrderMeta>
		),
		scope: 'woocommerce-checkout',
	} );
};
