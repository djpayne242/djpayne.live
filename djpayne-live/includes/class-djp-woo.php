<?php
if (!defined('ABSPATH')) exit;

/**
 * Card payments through WooCommerce. Each payment (deposit, balance or full) becomes a WooCommerce
 * order with one fee line, paid on Woo's secure "Pay for order" page with whichever card gateway is
 * enabled (WooPayments, Stripe, PayPal, Authorize.net, etc.). When the order is paid, the amount is
 * recorded on the invoice automatically.
 */
class DJP_Woo {

	public static function init() {
		add_action('woocommerce_payment_complete', [__CLASS__, 'paid']);
		add_action('woocommerce_order_status_processing', [__CLASS__, 'paid']);
		add_action('woocommerce_order_status_completed', [__CLASS__, 'paid']);
		// The invoice key in the pay link already proves who the customer is.
		add_filter('woocommerce_order_email_verification_required', [__CLASS__, 'no_email_check'], 10, 3);
		add_filter('woocommerce_get_return_url', [__CLASS__, 'return_url'], 10, 2);
		add_filter('woocommerce_order_needs_payment', [__CLASS__, 'needs_payment'], 10, 2);
		add_filter('woocommerce_get_order_item_totals', [__CLASS__, 'totals'], 10, 2);
	}

	public static function active() {
		return class_exists('WooCommerce') && function_exists('wc_create_order');
	}

	public static function has_gateway() {
		if (!self::active() || !WC()->payment_gateways()) return false;
		return (bool) WC()->payment_gateways()->get_available_payment_gateways();
	}

	/** @return string|WP_Error pay URL */
	public static function pay_url($b, $mode) {
		if (!self::active()) return new WP_Error('djp_nowoo', 'Online card payments are not set up yet. Please call us to pay.');
		if (!DJP_Issuers::brand($b)['card']) return new WP_Error('djp_nocard', 'Card payments are not available for this invoice — please pay by bank transfer.');
		if ($b['status'] === 'cancelled') return new WP_Error('djp_cancel', 'This invoice was cancelled.');
		$balance = $b['balance'];
		if ($balance <= 0) return new WP_Error('djp_paid', 'This invoice is already paid in full.');
		if ($mode === 'deposit' && $b['paid'] <= 0 && $b['quote']['deposit'] < $balance) {
			$amount = $b['quote']['deposit'];
			$label = sprintf('Deposit (%s%%) — Invoice %s', DJP_Pricing::num($b['quote']['deposit_pct']), $b['number']);
		} else {
			$amount = $balance;
			$label = ($b['paid'] > 0 ? 'Balance' : 'Payment in full') . ' — Invoice ' . $b['number'];
			$mode = $b['paid'] > 0 ? 'balance' : 'full';
		}
		// Reuse an open order for the same amount.
		$pending = get_post_meta($b['id'], '_djp_open_orders', true);
		$pending = is_array($pending) ? $pending : [];
		if (!empty($pending[$mode])) {
			$o = wc_get_order($pending[$mode]);
			if ($o && $o->has_status(['pending', 'failed']) && abs((float) $o->get_total() - $amount) < 0.01) return $o->get_checkout_payment_url();
		}
		try {
			$order = wc_create_order(['status' => 'pending', 'created_via' => 'djp_invoice']);
			$fee = new WC_Order_Item_Fee();
			$fee->set_name($label);
			$fee->set_amount($amount);
			$fee->set_total($amount);
			$fee->set_tax_status('none');
			$order->add_item($fee);
			$c = $b['client'];
			$order->set_billing_first_name($c['first'] ?? '');
			$order->set_billing_last_name($c['last'] ?? '');
			$order->set_billing_email($c['email'] ?? '');
			$order->set_billing_phone($c['phone'] ?? '');
			$order->set_billing_address_1($b['event']['address'] ?? '');
			$order->set_billing_city($b['event']['city'] ?? '');
			$order->set_billing_country(get_option('woocommerce_default_country') ? substr(get_option('woocommerce_default_country'), 0, 2) : 'BS');
			$order->set_customer_note(sprintf('%s · %s on %s', $b['number'], $b['event']['type'] ?? 'Event', $b['event']['date'] ?? ''));
			$order->update_meta_data('_djp_booking', $b['id']);
			$order->update_meta_data('_djp_mode', $mode);
			$order->calculate_totals(false);
			$order->save();
			$order->add_order_note('Created from DJ Payne invoice ' . $b['number'] . ' (' . $mode . ').');
		} catch (Exception $e) {
			return new WP_Error('djp_order', 'Could not start the payment: ' . $e->getMessage());
		}
		$pending[$mode] = $order->get_id();
		update_post_meta($b['id'], '_djp_open_orders', $pending);
		DJP_Bookings::log($b['id'], sprintf('Card payment started: %s (order #%d)', djp_money($amount), $order->get_id()));
		return $order->get_checkout_payment_url();
	}

	public static function paid($order_id) {
		$o = wc_get_order($order_id);
		if (!$o) return;
		$bid = (int) $o->get_meta('_djp_booking');
		if (!$bid || $o->get_meta('_djp_recorded')) return;
		if (!$o->is_paid()) return;
		$o->update_meta_data('_djp_recorded', 1);
		$o->save();
		$method = trim('Card' . ($o->get_payment_method_title() ? ' · ' . $o->get_payment_method_title() : ''));
		DJP_Bookings::add_payment($bid, (float) $o->get_total(), $method, 'wc-' . $order_id, $order_id);
		// Nothing to ship — close the order.
		if ($o->has_status('processing')) $o->update_status('completed', 'DJ Payne invoice payment recorded.');
	}

	/** Invoice payments have no products, so hide the $0.00 subtotal row. */
	public static function totals($rows, $order) {
		if ($order && $order->get_meta('_djp_booking')) unset($rows['cart_subtotal']);
		return $rows;
	}

	public static function no_email_check($required, $order, $context = '') {
		if ($order && $order->get_meta('_djp_booking')) return false;
		return $required;
	}

	public static function needs_payment($needs, $order) {
		if ($order->get_meta('_djp_booking') && $order->has_status(['pending', 'failed']) && $order->get_total() > 0) return true;
		return $needs;
	}

	/** After paying, send the customer back to their invoice with a thank-you banner. */
	public static function return_url($url, $order) {
		if ($order && ($bid = (int) $order->get_meta('_djp_booking'))) {
			$b = DJP_Bookings::get($bid);
			if ($b) return add_query_arg('paid', $order->get_id(), DJP_Bookings::invoice_url($b));
		}
		return $url;
	}
}
