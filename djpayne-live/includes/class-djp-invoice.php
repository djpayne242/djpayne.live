<?php
if (!defined('ABSPATH')) exit;

/** Public invoice page at /invoice/{key}/ — view, print/save PDF, pay deposit or full by card. */
class DJP_Invoice {

	public static function init() {
		add_action('init', [__CLASS__, 'rewrite']);
		add_filter('query_vars', function ($v) { $v[] = 'djp_invoice'; return $v; });
		add_action('template_redirect', [__CLASS__, 'route'], 1);
		add_action('init', [__CLASS__, 'maybe_flush'], 99);
	}

	public static function rewrite() {
		add_rewrite_rule('^invoice/([A-Za-z0-9]{16,40})/?$', 'index.php?djp_invoice=$matches[1]', 'top');
	}

	public static function maybe_flush() {
		if (get_option('djp_rewrite_v') !== DJP_VERSION) { flush_rewrite_rules(false); update_option('djp_rewrite_v', DJP_VERSION); }
	}

	public static function route() {
		$key = get_query_var('djp_invoice');
		if (!$key) return;
		$b = DJP_Bookings::by_key($key);
		if (!$b) { status_header(404); nocache_headers(); wp_die('This invoice link is not valid. Please contact us for a new link.', 'Invoice not found', ['response' => 404]); }
		nocache_headers();
		header('X-Robots-Tag: noindex, nofollow');
		if (class_exists('DJP_Accounts')) DJP_Accounts::claim($b);
		if (!empty($b['issuer'])) header('Referrer-Policy: no-referrer');

		if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['djp_receipt'])) {
			if (!wp_verify_nonce($_POST['_djpn'] ?? '', 'djp_rcpt_' . $b['key'])) $error = 'This page was open too long — please try the upload again.';
			else {
				$res = DJP_Bank::upload($b, $_FILES['receipt'] ?? null, wp_unslash($_POST['amount'] ?? ''), wp_unslash($_POST['bank'] ?? ''), wp_unslash($_POST['note'] ?? ''));
				if (is_wp_error($res)) $error = $res->get_error_message();
				else { wp_redirect(add_query_arg('receipt', '1', DJP_Bookings::invoice_url($b)) . '#bank'); exit; }
			}
			$b = DJP_Bookings::get($b['id']);
		}
		if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['djp_pay'])) {
			$mode = sanitize_key($_POST['djp_pay']);
			$url = DJP_Woo::pay_url($b, $mode === 'deposit' ? 'deposit' : 'full');
			if (is_wp_error($url)) { $error = $url->get_error_message(); }
			else { wp_redirect($url); exit; }
		}
		// Safety net: a gateway returned here before its webhook/IPN fired.
		if (!empty($_GET['paid']) && DJP_Woo::active()) {
			$o = wc_get_order((int) $_GET['paid']);
			if ($o && (int) $o->get_meta('_djp_booking') === $b['id'] && $o->is_paid()) { DJP_Woo::paid($o->get_id()); $b = DJP_Bookings::get($b['id']); }
		}
		$s = DJP_Settings::all();
		$logo = function_exists('get_theme_file_path') && '';
		$logo = apply_filters('djp_invoice_logo', $logo);
		$error = $error ?? '';
		include DJP_DIR . 'templates/invoice.php';
		exit;
	}
}
