(function () {
'use strict';

// Get config from wp_localize_script
var CFG = window.ORA_WC_CFG || {};

function whenORA(done) {
var maxWait = 15000;
var elapsed = 0;
(function wait() {
if (window.ORA && typeof ORA.view === 'function') {
done();
} else if (elapsed >= maxWait) {
done();
} else {
elapsed += 100;
setTimeout(wait, 100);
}
})();
}

function buildCartViewData(cart, currency) {
var items = (cart && cart.items) ? cart.items : [];
var totals = (cart && cart.totals) ? cart.totals : {};

var units = [];
var subtotals = [];
var skus = [];
var product_prices = [];

for (var i = 0; i < items.length; i++) {
units.push(String(items[i].quantity || 0));
var line_total = (items[i].price || 0) * (items[i].quantity || 0);
subtotals.push(String(Number(line_total).toFixed(2)));
product_prices.push(String(Number(items[i].price || 0).toFixed(2)));
skus.push(String(items[i].sku || 'NO-SKU'));
}

return {
'wt.tx_e': 'v',
'wt.tx_u': units.join(';'),
'wt.tx_s': subtotals.join(';'),
'wt.product_price': product_prices.join(';'),
'wt.pn_sku': skus.join(';'),
'wt.cart_subtotal': String(Number(totals.subtotal || 0).toFixed(2)),
'wt.cart_total': String(Number(totals.value || 0).toFixed(2)),
'wt.cart_tax': String(Number(totals.tax || 0).toFixed(2)),
'wt.cart_shipping': String(Number(totals.shipping || 0).toFixed(2)),
'wt.cart_discount': String(Number(totals.discount || 0).toFixed(2)),
'wt.currency': String(currency || '')
};
}

function fireView(data) {
whenORA(function () {
try {
if (window.ORA && typeof ORA.view === 'function') {
ORA.view({ data: data });
}
} catch(e) {
console.error('ORA.view error:', e);
}
});
}

// Fire purchase event if on thank you page
(function handlePurchase() {
var pEl = document.getElementById('ora-wc-purchase');
if (!pEl || !pEl.textContent) return;

var payload;
try { payload = JSON.parse(pEl.textContent); } catch (e) { return; }
if (!payload || payload['event.type'] !== 'purchase') return;

var oraPayload = {
'wt.tx_e': payload['wt.tx_e'] || 'p',
'wt.tx_id': payload['wt.tx_id'] || '',
'wt.tx_it': payload['wt.tx_it'] || '',
'wt.tx_i': payload['wt.tx_i'] || '',
'wt.currency': payload['wt.currency'] || '',
'wt.cart_subtotal': payload['wt.cart_subtotal'] || '0.00',
'wt.cart_total': payload['wt.cart_total'] || '0.00',
'wt.pn_sku': payload['wt.pn_sku'] || '',
'wt.tx_s': payload['wt.tx_s'] || '',
'wt.product_price': payload['wt.product_price'] || '',
'wt.tx_u': payload['wt.tx_u'] || '',
'wt.cart_tax': payload['wt.cart_tax'] || '0.00',
'wt.cart_shipping': payload['wt.cart_shipping'] || '0.00',
'wt.cart_discount': payload['wt.cart_discount'] || '0.00',
'wt.conv': payload['wt.conv'] || '1'
};

whenORA(function () {
try {
ORA.view({ data: oraPayload });
} catch (e) {
console.error('ORA.view purchase error', e);
}
});
})();

// Fire cart view on cart/checkout page load
var isCart = CFG.page && CFG.page.isCart;
var isCheckout = CFG.page && CFG.page.isCheckout;

console.log('Page type - isCart:', isCart, 'isCheckout:', isCheckout);
console.log('CFG.cart:', CFG.cart);

if ((isCart || isCheckout) && CFG.cart) {
var data = buildCartViewData(CFG.cart, CFG.currency);
console.log('Firing initial cart view:', data);
fireView(data);
}

// Helper to fetch updated cart via AJAX
function fetchAndFireUpdatedCart() {
console.log('Fetching updated cart data...');
fetch(window.location.origin + '/wp-admin/admin-ajax.php?action=ora_get_cart_data')
.then(function(response) { return response.json(); })
.then(function(data) {
console.log('Updated cart response:', data);
if (data && data.success && data.data && data.data.event) {
console.log('Firing updated cart view:', data.data.event);
whenORA(function() {
try {
ORA.view({ data: data.data.event });
} catch(e) {
console.error('ORA.view update error', e);
}
});
}
})
.catch(function(e) { console.error('Cart fetch error', e); });
}

// Listen for cart updates on cart page
if (isCart && typeof window.jQuery !== 'undefined') {
console.log('Cart page detected - events will fire on page load only');
// Disabled: Event listeners were causing items to be removed from cart
// TODO: Implement a safer way to detect cart updates without modifying DOM
}

})();