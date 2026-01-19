<?php
/**
Plugin Name: Oracle Infinity WooCommerce Tracking
Description: Fires Oracle Infinity purchase, cart, checkout step, and abandonment events on WooCommerce.
Version: 1.1.0
Author: Your Company
*/
if (!defined('ABSPATH')) exit;

class Oracle_Infinity_WC_Tracking {
const VERSION = '1.1.0';
const SCRIPT_HANDLE = 'oracle-infinity-wc-js';

private $cfg = null;

public function __construct() {
add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
add_action('woocommerce_thankyou', array($this, 'fire_purchase'), 99, 1);
add_action('wp_footer', array($this, 'output_cart_event_scripts'));
add_action('wp_ajax_ora_get_cart_data', array($this, 'handle_ajax_get_cart_data'));
add_action('wp_ajax_nopriv_ora_get_cart_data', array($this, 'handle_ajax_get_cart_data'));
}

public function enqueue_scripts() {
if (is_admin()) return;

wp_enqueue_script(
self::SCRIPT_HANDLE,
plugins_url('assets/js/oracle-infinity-wc.js', __FILE__),
array(),
self::VERSION,
true
);

$is_cart = function_exists('is_cart') && is_cart();
$is_checkout = function_exists('is_checkout') && is_checkout();
$cart_data = null;

error_log('ORA enqueue - isCart: ' . ($is_cart ? 'true' : 'false') . ', isCheckout: ' . ($is_checkout ? 'true' : 'false'));
error_log('ORA enqueue - WC(): ' . (function_exists('WC') ? 'exists' : 'missing'));
error_log('ORA enqueue - WC()->cart: ' . (function_exists('WC') && WC()->cart ? 'exists' : 'null'));

if (function_exists('WC') && WC()->cart && ($is_cart || $is_checkout)) {
$cart = WC()->cart;
if (method_exists($cart, 'calculate_totals')) {
$cart->calculate_totals();
}

$items = array();
foreach ($cart->get_cart() as $item) {
$product = $item['data'];
$items[] = array(
'product_id' => $product->get_id(),
'sku' => $product->get_sku() ?: 'NO-SKU',
'name' => $product->get_name(),
'quantity' => $item['quantity'],
'price' => floatval($product->get_price())
);
}

$subtotal = floatval($cart->get_subtotal());
$tax = floatval($cart->get_total_tax());
$shipping = floatval($cart->get_shipping_total());
$discount = floatval($cart->get_discount_total());
$total = $subtotal + $tax + $shipping - $discount;

error_log('ORA enqueue - items: ' . count($items) . ', subtotal: ' . $subtotal . ', total: ' . $total);

$cart_data = array(
'items' => $items,
'totals' => array(
'value' => $total,
'subtotal' => $subtotal,
'tax' => $tax,
'shipping' => $shipping,
'discount' => $discount
)
);
} else {
error_log('ORA enqueue - Cart data NOT retrieved. isCart: ' . ($is_cart ? 'true' : 'false') . ', hasCart: ' . (function_exists('WC') && WC()->cart ? 'true' : 'false'));
}

$cfg = array(
'page' => array(
'isCart' => $is_cart,
'isCheckout' => $is_checkout
),
'cart' => $cart_data,
'currency' => get_woocommerce_currency(),
'storage' => array(
'pendingKey' => 'ora_cart_pending',
'lastFireCart' => 'ora_cart_last_fire',
'lastFireCheckout' => 'ora_checkout_last_fire',
'abandonmentFiredKey' => 'ora_cart_abandonment_fired'
)
);

error_log('ORA CFG passed to JS: ' . json_encode($cfg));

wp_localize_script(self::SCRIPT_HANDLE, 'ORA_WC_CFG', $cfg);
}

public function fire_purchase($order_id) {
if (!function_exists('wc_get_order')) return;
$order = wc_get_order($order_id);
if (!$order) return;

$items = array();
$skus = array();
$unit_prices = array();
$line_totals = array();
$quantities = array();

foreach ($order->get_items('line_item') as $item) {
$product = $item->get_product();
$qty = (int) $item->get_quantity();
$line_total = (float) $item->get_total();
$unit_price = $qty > 0 ? $line_total / $qty : 0;

$items[] = array(
'product_id' => $item->get_product_id(),
'name' => $item->get_name(),
'quantity' => $qty,
'price' => $unit_price
);

$skus[] = $product ? $product->get_sku() : 'NO-SKU';
$unit_prices[] = number_format($unit_price, 2, '.', '');
$line_totals[] = number_format($line_total, 2, '.', '');
$quantities[] = $qty;
}

// Format date/time for Oracle
$order_date = $order->get_date_created();
$date_str = $order_date ? $order_date->format('m/d/Y') : date('m/d/Y');
$time_str = $order_date ? $order_date->format('H:i:s') : date('H:i:s');

$data = array(
'event.type' => 'purchase',
'ecommerce.order_id' => (string)$order->get_order_number(),
'ecommerce.currency' => (string)$order->get_currency(),
'ecommerce.revenue' => (float)$order->get_total(),
'ecommerce.tax' => (float)$order->get_total_tax(),
'ecommerce.shipping' => (float)$order->get_shipping_total(),
'ecommerce.discount' => (float)$order->get_discount_total(),
'ecommerce.items' => $items,
'wt.tx_e' => 'p',
'wt.tx_id' => $date_str,
'wt.tx_it' => $time_str,
'wt.tx_i' => (string)$order->get_order_number(),
'wt.currency' => (string)$order->get_currency(),
'wt.cart_subtotal' => number_format($order->get_subtotal(), 2, '.', ''),
'wt.cart_total' => number_format($order->get_total(), 2, '.', ''),
'wt.pn_sku' => implode(';', $skus),
'wt.tx_s' => implode(';', $line_totals),
'wt.product_price' => implode(';', $unit_prices),
'wt.tx_u' => implode(';', $quantities),
'wt.cart_tax' => number_format($order->get_total_tax(), 2, '.', ''),
'wt.cart_shipping' => number_format($order->get_shipping_total(), 2, '.', ''),
'wt.cart_discount' => number_format($order->get_discount_total(), 2, '.', ''),
'wt.conv' => '1'
);

echo '<script id="ora-wc-purchase" type="application/json">' . wp_json_encode($data) . '</script>';
}

public function output_cart_event_scripts() {
// No additional scripts needed - all handled by assets/js/oracle-infinity-wc.js
}

public function handle_ajax_get_cart_data() {
try {
// Ensure WooCommerce is loaded
if (!function_exists('WC')) {
error_log('ORA AJAX Error: WC function not found');
wp_send_json_error(array('message' => 'WooCommerce not available'));
return;
}

// Get the cart instance
$cart = WC()->cart;

if (!$cart) {
error_log('ORA AJAX Error: Cart instance is null');
wp_send_json_error(array('message' => 'Cart instance not available'));
return;
}

// Force recalculation of cart totals
$cart->calculate_totals();

$items = array();
$units = array();
$subtotals = array();
$skus = array();
$product_prices = array();

$cart_items = $cart->get_cart();
error_log('ORA AJAX - Cart items count: ' . count($cart_items));

foreach ($cart_items as $item_key => $item) {
$product = $item['data'];
if (!$product) {
error_log('ORA AJAX - Product data missing for item: ' . $item_key);
continue;
}

$qty = isset($item['quantity']) ? intval($item['quantity']) : 0;
$price = floatval($product->get_price());
$line_total = $price * $qty;

$items[] = array(
'product_id' => $product->get_id(),
'sku' => $product->get_sku() ?: 'NO-SKU',
'name' => $product->get_name(),
'quantity' => $qty,
'price' => $price
);

$units[] = (int)$qty;
$subtotals[] = number_format($line_total, 2, '.', '');
$skus[] = $product->get_sku() ?: 'NO-SKU';
$product_prices[] = number_format($price, 2, '.', '');

error_log('ORA AJAX - Item: ' . $product->get_name() . ', Qty: ' . $qty . ', Price: ' . $price);
}

$subtotal = floatval($cart->get_subtotal());
$tax = floatval($cart->get_total_tax());
$shipping = floatval($cart->get_shipping_total());
$discount = floatval($cart->get_discount_total());
$cart_total = $subtotal + $tax + $shipping - $discount;

error_log('ORA AJAX - Subtotal: ' . $subtotal . ', Tax: ' . $tax . ', Shipping: ' . $shipping . ', Discount: ' . $discount . ', Total: ' . $cart_total);

$event_data = array(
'wt.tx_e' => 'a',
'wt.tx_u' => count($units) > 0 ? implode(';', $units) : '',
'wt.tx_s' => count($subtotals) > 0 ? implode(';', $subtotals) : '',
'wt.product_price' => count($product_prices) > 0 ? implode(';', $product_prices) : '',
'wt.pn_sku' => count($skus) > 0 ? implode(';', $skus) : '',
'wt.cart_subtotal' => number_format($subtotal, 2, '.', ''),
'wt.cart_total' => number_format($cart_total, 2, '.', ''),
'wt.cart_tax' => number_format($tax, 2, '.', ''),
'wt.cart_shipping' => number_format($shipping, 2, '.', ''),
'wt.cart_discount' => number_format($discount, 2, '.', ''),
'wt.currency' => get_woocommerce_currency()
);

error_log('ORA Event Data: ' . json_encode($event_data));

wp_send_json_success(array('event' => $event_data));
}
}

new Oracle_Infinity_WC_Tracking();