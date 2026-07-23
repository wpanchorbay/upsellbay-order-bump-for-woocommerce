/**
 * UpsellBay
 * Block Checkout integration.
 *
 * @package UpsellBay\Frontend
 */

import { registerCheckoutBumps } from './checkout-bump';

document.addEventListener('DOMContentLoaded', () => {
    registerCheckoutBumps();
});
