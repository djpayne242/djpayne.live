<?php
if (!defined('ABSPATH')) exit;

/** Admin: DJ Payne → Bookings & Invoices · New invoice · Packages & Services · Settings */
class DJP_Admin {
	const CAP = 'manage_options';

	public static function init() {
		add_action('admin_menu', [__CLASS__, 'menu']);
		add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
		foreach (['save_invoice', 'payment', 'status', 'email', 'settings', 'delete'] as $a) add_action('admin_post_djp_' . $a, [__CLASS__, 'do_' . $a]);
		add_action('admin_notices', [__CLASS__, 'notices']);
	}

	public static function menu() {
		add_menu_page('DJ Payne Bookings', 'DJ Bookings', self::CAP, 'djp-bookings', [__CLASS__, 'page_list'], 'dashicons-format-audio', 26);
		add_submenu_page('djp-bookings', 'Bookings & Invoices', 'Bookings & Invoices', self::CAP, 'djp-bookings', [__CLASS__, 'page_list']);
		add_submenu_page('djp-bookings', 'New invoice', 'New invoice', self::CAP, 'djp-new', [__CLASS__, 'page_edit']);
		add_submenu_page('djp-bookings', 'Settings', 'Settings', self::CAP, 'djp-settings', [__CLASS__, 'page_settings']);
	}

	public static function assets($hook) {
		if (strpos($hook, 'djp-') === false && strpos((string) ($_GET['post_type'] ?? ''), 'djp_') === false) return;
		wp_enqueue_style('djp-admin', DJP_URL . 'assets/admin.css', [], DJP_VERSION);
		wp_enqueue_script('djp-admin', DJP_URL . 'assets/admin.js', [], DJP_VERSION, true);
		$sym = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '$';
		wp_add_inline_script('djp-admin', 'window.DJP_ADMIN=' . wp_json_encode(['items' => DJP_Catalog::items(), 'settings' => DJP_REST::public_settings(), 'currency' => $sym]) . ';', 'before');
	}

	private static function url($args = []) { return add_query_arg($args, admin_url('admin.php?page=djp-bookings')); }
	private static function back($url, $msg) { wp_safe_redirect(add_query_arg('djp_msg', rawurlencode($msg), $url)); exit; }
	private static function guard($action) {
		if (!current_user_can(self::CAP)) wp_die('Not allowed');
		check_admin_referer($action);
	}

	public static function notices() {
		if (empty($_GET['djp_msg']) || strpos((string) ($_GET['page'] ?? ''), 'djp-') !== 0) return;
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(wp_unslash($_GET['djp_msg'])) . '</p></div>';
	}

	/* ===================== list ===================== */
	public static function page_list() {
		if (!empty($_GET['view'])) { self::page_view((int) $_GET['view']); return; }
		$status = sanitize_key($_GET['status'] ?? '');
		$when = sanitize_key($_GET['when'] ?? 'upcoming');
		$s = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));
		$mq = [];
		if ($status) $mq[] = ['key' => '_djp_status', 'value' => $status];
		if ($when === 'upcoming') $mq[] = ['key' => '_djp_date', 'value' => wp_date('Y-m-d'), 'compare' => '>='];
		if ($when === 'past') $mq[] = ['key' => '_djp_date', 'value' => wp_date('Y-m-d'), 'compare' => '<'];
		$args = ['post_type' => DJP_Bookings::PT, 'numberposts' => 300, 'post_status' => 'any', 'meta_query' => $mq];
		if ($when === 'upcoming') { $args['meta_key'] = '_djp_date'; $args['orderby'] = 'meta_value'; $args['order'] = 'ASC'; }
		if ($s) $args['s'] = $s;
		$ids = get_posts($args + ['fields' => 'ids']);
		if ($s && !$ids) $ids = get_posts(['post_type' => DJP_Bookings::PT, 'numberposts' => 300, 'fields' => 'ids', 'post_status' => 'any', 'meta_query' => [['key' => '_djp_email', 'value' => strtolower($s), 'compare' => 'LIKE']]]);

		// headline stats
		$all = get_posts(['post_type' => DJP_Bookings::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any']);
		$up = 0; $owed = 0; $month = 0; $mstart = strtotime(wp_date('Y-m-01'));
		foreach ($all as $id) {
			$b = DJP_Bookings::get($id); if (!$b || $b['status'] === 'cancelled') continue;
			if (($b['event']['date'] ?? '') >= wp_date('Y-m-d') && $b['status'] !== 'unpaid') $up++;
			$owed += $b['balance'];
			foreach ($b['payments'] as $p) if ($p['t'] >= $mstart) $month += $p['amount'];
		}
		echo '<div class="wrap djp-wrap"><div class="djp-hd"><h1>Bookings &amp; Invoices</h1><a class="button button-primary button-hero" href="' . esc_url(admin_url('admin.php?page=djp-new')) . '">+ New invoice</a></div>';
		if (!DJP_Woo::active()) echo '<div class="notice notice-warning"><p><strong>WooCommerce is not active.</strong> Customers can book and receive invoices, but card payment needs WooCommerce with a card gateway (WooPayments, Stripe, PayPal…).</p></div>';
		elseif (!DJP_Woo::has_gateway()) echo '<div class="notice notice-warning"><p><strong>No payment method is enabled in WooCommerce.</strong> Turn on a card gateway in <a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=checkout')) . '">WooCommerce → Settings → Payments</a> so customers can pay invoices by card.</p></div>';
		echo '<div class="djp-stats"><div><span>Confirmed upcoming events</span><b>' . (int) $up . '</b></div><div><span>Outstanding balance</span><b>' . esc_html(djp_money($owed)) . '</b></div><div><span>Collected this month</span><b>' . esc_html(djp_money($month)) . '</b></div></div>';
		echo '<form class="djp-filter" method="get"><input type="hidden" name="page" value="djp-bookings">';
		echo '<select name="when">'; foreach (['upcoming' => 'Upcoming events', 'past' => 'Past events', 'all' => 'All dates'] as $k => $l) echo '<option value="' . $k . '"' . selected($when, $k, false) . '>' . $l . '</option>'; echo '</select>';
		echo '<select name="status"><option value="">Any status</option>'; foreach (['unpaid', 'deposit', 'paid', 'cancelled'] as $k) echo '<option value="' . $k . '"' . selected($status, $k, false) . '>' . esc_html(DJP_Bookings::status_label($k)) . '</option>'; echo '</select>';
		echo '<input type="search" name="s" value="' . esc_attr($s) . '" placeholder="Invoice #, name or email"><button class="button">Filter</button></form>';
		echo '<table class="widefat striped djp-table"><thead><tr><th>Invoice</th><th>Client</th><th>Event</th><th>Date</th><th>Total</th><th>Balance</th><th>Status</th><th></th></tr></thead><tbody>';
		if (!$ids) echo '<tr><td colspan="8" class="djp-empty">No bookings here yet.</td></tr>';
		foreach ($ids as $id) {
			$b = DJP_Bookings::get($id); if (!$b) continue;
			$v = self::url(['view' => $id]);
			echo '<tr><td><a href="' . esc_url($v) . '"><strong>' . esc_html($b['number']) . '</strong></a>' . ($b['source'] === 'admin' ? ' <span class="djp-tag">staff</span>' : '') . '</td>';
			echo '<td>' . esc_html($b['client']['first'] . ' ' . $b['client']['last']) . '<br><small>' . esc_html($b['client']['phone']) . '</small></td>';
			echo '<td>' . esc_html($b['event']['type'] ?? '') . '<br><small>' . esc_html($b['event']['venue'] ?: ($b['event']['city'] ?? '')) . '</small></td>';
			echo '<td>' . esc_html(!empty($b['event']['date']) ? date_i18n('D, M j, Y', strtotime($b['event']['date'])) : '—') . '</td>';
			echo '<td>' . esc_html(djp_money($b['quote']['total'])) . '</td><td>' . esc_html(djp_money($b['balance'])) . '</td>';
			echo '<td><span class="djp-st st-' . esc_attr($b['status']) . '">' . esc_html(DJP_Bookings::status_label($b['status'])) . '</span></td>';
			echo '<td class="r"><a class="button" href="' . esc_url($v) . '">Open</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/* ===================== single ===================== */
	public static function page_view($id) {
		$b = DJP_Bookings::get($id);
		if (!$b) { echo '<div class="wrap"><p>Booking not found.</p></div>'; return; }
		$inv = DJP_Bookings::invoice_url($b);
		$e = $b['event']; $c = $b['client']; $q = $b['quote'];
		echo '<div class="wrap djp-wrap"><p><a href="' . esc_url(self::url()) . '">← All bookings</a></p>';
		echo '<div class="djp-hd"><h1>' . esc_html($b['number']) . ' <span class="djp-st st-' . esc_attr($b['status']) . '">' . esc_html(DJP_Bookings::status_label($b['status'])) . '</span></h1>';
		echo '<div class="djp-acts"><a class="button" target="_blank" href="' . esc_url($inv) . '">View invoice</a> <a class="button" href="' . esc_url(admin_url('admin.php?page=djp-new&edit=' . $id)) . '">Edit items</a></div></div>';

		echo '<div class="djp-cols"><div class="djp-col-main">';
		// link + quick actions
		echo '<div class="djp-box djp-link"><label>Invoice link — share by text, WhatsApp or email</label><div class="djp-copy"><input readonly value="' . esc_attr($inv) . '" onclick="this.select()"><button type="button" class="button" data-copy="' . esc_attr($inv) . '">Copy</button></div>';
		if ($b['balance'] > 0 && $b['status'] !== 'cancelled') {
			echo '<div class="djp-qa"><form method="post" action="' . esc_url($inv) . '" target="_blank">';
			if ($b['paid'] <= 0 && $q['deposit'] < $q['total']) echo '<button class="button button-primary" name="djp_pay" value="deposit">Take card payment · deposit ' . esc_html(djp_money($q['deposit'])) . '</button> ';
			echo '<button class="button' . ($b['paid'] > 0 || $q['deposit'] >= $q['total'] ? ' button-primary' : '') . '" name="djp_pay" value="full">Take card payment · ' . esc_html(djp_money($b['balance'])) . '</button></form>';
			echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . wp_nonce_field('djp_email_' . $id, '_wpnonce', true, false) . '<input type="hidden" name="action" value="djp_email"><input type="hidden" name="id" value="' . $id . '"><button class="button">Email invoice to ' . esc_html($c['email']) . '</button></form></div>';
			echo '<p class="description">“Take card payment” opens the secure WooCommerce payment page — hand the phone/tablet to your client or enter their card for them.</p>';
		}
		echo '</div>';
		// lines
		echo '<div class="djp-box"><h2>Items</h2><table class="widefat djp-lines"><thead><tr><th>Item</th><th>Qty</th><th>Rate</th><th class="r">Amount</th></tr></thead><tbody>';
		foreach ($q['lines'] as $l) echo '<tr><td><strong>' . esc_html($l['label']) . '</strong><br><small>' . esc_html($l['desc']) . '</small></td><td>' . esc_html(DJP_Pricing::num($l['qty'])) . '</td><td>' . esc_html(djp_money($l['unit'])) . '</td><td class="r">' . esc_html(djp_money($l['total'])) . '</td></tr>';
		echo '</tbody><tfoot><tr><td colspan="3">Subtotal</td><td class="r">' . esc_html(djp_money($q['subtotal'])) . '</td></tr>';
		foreach ($q['discounts'] as $d) echo '<tr><td colspan="3">' . esc_html($d['label']) . '</td><td class="r">-' . esc_html(djp_money($d['amount'])) . '</td></tr>';
		if ($q['tax'] > 0) echo '<tr><td colspan="3">' . esc_html($q['tax_label']) . '</td><td class="r">' . esc_html(djp_money($q['tax'])) . '</td></tr>';
		echo '<tr class="b"><td colspan="3">Total</td><td class="r">' . esc_html(djp_money($q['total'])) . '</td></tr><tr><td colspan="3">Paid</td><td class="r">' . esc_html(djp_money($b['paid'])) . '</td></tr><tr class="b"><td colspan="3">Balance</td><td class="r">' . esc_html(djp_money($b['balance'])) . '</td></tr></tfoot></table></div>';
		// payments
		echo '<div class="djp-box"><h2>Payments</h2>';
		if ($b['payments']) { echo '<table class="widefat"><tbody>'; foreach ($b['payments'] as $p) { echo '<tr><td>' . esc_html(date_i18n('M j, Y g:i a', $p['t'])) . '</td><td>' . esc_html($p['method']) . ($p['order_id'] ? ' · <a href="' . esc_url(admin_url('post.php?post=' . $p['order_id'] . '&action=edit')) . '">order #' . (int) $p['order_id'] . '</a>' : '') . '</td><td class="r"><strong>' . esc_html(djp_money($p['amount'])) . '</strong></td></tr>'; } echo '</tbody></table>'; }
		else echo '<p>No payments yet.</p>';
		if ($b['balance'] > 0) {
			echo '<form class="djp-inline" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . wp_nonce_field('djp_payment_' . $id, '_wpnonce', true, false) . '<input type="hidden" name="action" value="djp_payment"><input type="hidden" name="id" value="' . $id . '">';
			echo '<strong>Record an offline payment:</strong> <input type="number" step="0.01" min="0.01" name="amount" value="' . esc_attr($b['balance']) . '" style="width:120px"> <select name="method"><option>Cash</option><option>Bank transfer</option><option>Card (in person)</option><option>Cheque</option><option>Other</option></select> <button class="button">Add payment</button></form>';
		}
		echo '</div></div><div class="djp-col-side">';
		echo '<div class="djp-box"><h2>Client</h2><p><strong>' . esc_html($c['first'] . ' ' . $c['last']) . '</strong><br><a href="mailto:' . esc_attr($c['email']) . '">' . esc_html($c['email']) . '</a><br><a href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', $c['phone'])) . '">' . esc_html($c['phone']) . '</a></p></div>';
		echo '<div class="djp-box"><h2>Event</h2><p>' . (!empty($e['name']) ? '<strong style="font-size:15px">' . esc_html($e['name']) . '</strong><br>' : '') . '<strong>' . esc_html($e['type'] ?? '') . '</strong><br>' . esc_html(DJP_Bookings::when($e, true)) . ' (' . esc_html(DJP_Pricing::num($e['hours'] ?? 0)) . ' hrs)<br>' . esc_html(($e['guests'] ?? '') ? $e['guests'] . ' guests' : '') . '<br>' . esc_html(implode(', ', array_filter([$e['venue'] ?? '', $e['address'] ?? '', $e['city'] ?? '']))) . '</p>';
		if (!empty($e['notes'])) echo '<p class="djp-notes">' . nl2br(esc_html($e['notes'])) . '</p>';
		echo '</div>';
		echo '<div class="djp-box"><h2>Status</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . wp_nonce_field('djp_status_' . $id, '_wpnonce', true, false) . '<input type="hidden" name="action" value="djp_status"><input type="hidden" name="id" value="' . $id . '">';
		echo $b['status'] === 'cancelled' ? '<button class="button" name="to" value="restore">Restore booking</button>' : '<button class="button djp-danger" name="to" value="cancelled" onclick="return confirm(\'Cancel this booking? The date will be released.\')">Cancel booking</button>';
		echo '</form>';
		if (!$b['payments']) echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:8px">' . wp_nonce_field('djp_delete_' . $id, '_wpnonce', true, false) . '<input type="hidden" name="action" value="djp_delete"><input type="hidden" name="id" value="' . $id . '"><button class="button-link djp-danger" onclick="return confirm(\'Delete this invoice permanently?\')">Delete invoice</button></form>';
		echo '</div>';
		echo '<div class="djp-box"><h2>History</h2><ul class="djp-log">'; foreach (array_reverse($b['log']) as $l) echo '<li><small>' . esc_html(date_i18n('M j, g:i a', $l['t'])) . '</small> ' . esc_html($l['m']) . '</li>'; echo '</ul></div>';
		echo '</div></div></div>';
	}

	/* ===================== new / edit invoice ===================== */
	public static function page_edit() {
		$id = (int) ($_GET['edit'] ?? 0);
		$b = $id ? DJP_Bookings::get($id) : null;
		$c = $b['client'] ?? ['first' => '', 'last' => '', 'email' => '', 'phone' => ''];
		$e = $b['event'] ?? ['type' => '', 'date' => '', 'start' => '19:00', 'end' => '23:00', 'guests' => '', 'venue' => '', 'address' => '', 'city' => 'Nassau', 'notes' => ''];
		$o = $b['opts'] ?? [];
		$picked = [];
		foreach ($b['items'] ?? [] as $it) $picked[(int) $it['id']] = (int) $it['qty'];
		$s = DJP_Settings::all();
		echo '<div class="wrap djp-wrap"><div class="djp-hd"><h1>' . ($b ? 'Edit invoice ' . esc_html($b['number']) : 'New invoice') . '</h1></div>';
		if (!$b) echo '<p class="djp-lead">Build an invoice on the spot — pick items, and the total updates live. Then email it, share the link, or take the card payment right away.</p>';
		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="djp-edit" id="djp-edit">' . wp_nonce_field('djp_save_invoice', '_wpnonce', true, false);
		echo '<input type="hidden" name="action" value="djp_save_invoice"><input type="hidden" name="id" value="' . $id . '">';
		echo '<div class="djp-cols"><div class="djp-col-main">';
		$in = function ($name, $label, $val, $type = 'text', $attr = '') { echo '<label>' . esc_html($label) . '<input type="' . $type . '" name="' . $name . '" value="' . esc_attr($val) . '" ' . $attr . '></label>'; };
		echo '<div class="djp-box"><h2>Client</h2><div class="djp-f2">';
		$in('client[first]', 'First name', $c['first'], 'text', 'required'); $in('client[last]', 'Last name', $c['last'], 'text', 'required');
		$in('client[email]', 'Email', $c['email'], 'email', 'required'); $in('client[phone]', 'Phone', $c['phone'], 'tel');
		echo '</div></div><div class="djp-box"><h2>Event</h2><div class="djp-f2">';
		echo '<label>Event type<select name="event[type]">'; foreach (DJP_Settings::event_types() as $t) echo '<option' . selected($e['type'], $t, false) . '>' . esc_html($t) . '</option>'; echo '</select></label>';
		$in('event[name]', 'Event name (optional — heading on the invoice)', $e['name'] ?? '', 'text', 'maxlength="120"');
		$in('event[date]', 'Start date', $e['date'], 'date', 'required'); $in('event[start]', 'Start time', $e['start'], 'time', 'step="900"');
		$in('event[end_date]', 'End date', DJP_Bookings::end_date($e), 'date'); $in('event[end]', 'End time', $e['end'], 'time', 'step="900"');
		$in('event[guests]', 'Guests', $e['guests'], 'number', 'min="0"'); $in('event[venue]', 'Venue', $e['venue']);
		$in('event[address]', 'Address', $e['address']); $in('event[city]', 'City / Island', $e['city']);
		echo '<label class="w2">Notes (shown on invoice)<textarea name="event[notes]" rows="2">' . esc_textarea($e['notes']) . '</textarea></label></div></div>';
		echo '<div class="djp-box"><h2>Items</h2><div class="djp-picks">';
		foreach (['package' => 'Packages', 'service' => 'Services', 'addon' => 'Add-ons'] as $k => $lbl) {
			$list = DJP_Catalog::items($k); if (!$list) continue;
			echo '<h3>' . esc_html($lbl) . '</h3>';
			foreach ($list as $it) {
				$on = isset($picked[$it['id']]);
				echo '<label class="djp-pick"><input type="checkbox" name="items[' . (int) $it['id'] . '][on]" value="1"' . checked($on, true, false) . ($k === 'package' ? ' data-pkg="1"' : '') . ' data-id="' . (int) $it['id'] . '"> <span>' . esc_html($it['title']) . '</span><em>' . esc_html(DJP_Catalog::price_label($it)) . '</em>';
				if ($it['unit'] === 'event' && $k !== 'package') echo '<input type="number" min="1" max="' . (int) $it['max_qty'] . '" name="items[' . (int) $it['id'] . '][qty]" value="' . (int) ($picked[$it['id']] ?? 1) . '" class="small-text" data-qty="' . (int) $it['id'] . '">';
				echo '</label>';
			}
		}
		echo '</div><h3>Custom lines</h3><table class="widefat djp-custom"><thead><tr><th>Description</th><th style="width:80px">Qty</th><th style="width:120px">Price</th></tr></thead><tbody>';
		$cust = array_values($o['custom'] ?? []);
		for ($i = 0; $i < max(3, count($cust) + 1); $i++) {
			$cl = $cust[$i] ?? ['label' => '', 'qty' => 1, 'price' => ''];
			echo '<tr><td><input type="text" name="custom[' . $i . '][label]" value="' . esc_attr($cl['label']) . '" placeholder="e.g. Travel to Paradise Island" style="width:100%"></td><td><input type="number" step="0.5" min="0.5" name="custom[' . $i . '][qty]" value="' . esc_attr($cl['qty']) . '" style="width:100%"></td><td><input type="number" step="0.01" name="custom[' . $i . '][price]" value="' . esc_attr($cl['price']) . '" style="width:100%"></td></tr>';
		}
		echo '</tbody></table></div>';
		echo '</div><div class="djp-col-side"><div class="djp-box djp-sticky"><h2>Total</h2><div id="djp-live" class="djp-live"></div>';
		echo '<label class="djp-cb"><input type="checkbox" name="opts[newclient]" value="1"' . checked(!empty($o['newclient']), true, false) . '> New client discount (' . esc_html(DJP_Pricing::num($s['newclient_pct'])) . '%)</label>';
		echo '<label>Extra discount amount<input type="number" step="0.01" min="0" name="opts[discount_amount]" value="' . esc_attr($o['discount_amount'] ?? '') . '"></label>';
		echo '<label>Discount label<input type="text" name="opts[discount_label]" value="' . esc_attr($o['discount_label'] ?? 'Discount') . '"></label>';
		echo '<label class="djp-cb"><input type="checkbox" name="opts[tax]" value="1"' . checked(isset($o['tax']) ? (bool) $o['tax'] : (bool) $s['tax_on'], true, false) . '> Add ' . esc_html($s['tax_label']) . ' (' . esc_html(DJP_Pricing::num($s['tax_pct'])) . '%)</label>';
		echo '<label>Deposit % (100 = full payment only)<input type="number" min="1" max="100" name="opts[deposit_pct]" value="' . esc_attr($o['deposit_pct'] ?? ($s['deposit_on'] ? $s['deposit_pct'] : 100)) . '"></label>';
		echo '<div class="djp-btns">';
		if ($b) echo '<button class="button button-primary button-large" name="next" value="view">Save changes</button>';
		else {
			echo '<button class="button button-primary button-large" name="next" value="pay">Create &amp; take card payment</button>';
			echo '<button class="button button-large" name="next" value="email">Create &amp; email to client</button>';
			echo '<button class="button button-large" name="next" value="view">Create only</button>';
		}
		echo '</div></div></div></div></form></div>';
	}

	private static function collect() {
		$p = wp_unslash($_POST);
		$t = function ($a, $k) { return sanitize_text_field($a[$k] ?? ''); };
		$client = ['first' => $t($p['client'], 'first'), 'last' => $t($p['client'], 'last'), 'email' => sanitize_email($p['client']['email'] ?? ''), 'phone' => $t($p['client'], 'phone')];
		$ev = $p['event'] ?? [];
		$event = ['type' => $t($ev, 'type'), 'date' => $t($ev, 'date'), 'start' => $t($ev, 'start'), 'end' => $t($ev, 'end'), 'name' => mb_substr($t($ev, 'name'), 0, 120), 'end_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $t($ev, 'end_date')) ? $t($ev, 'end_date') : '', 'guests' => (int) ($ev['guests'] ?? 0) ?: '', 'venue' => $t($ev, 'venue'), 'address' => $t($ev, 'address'), 'city' => $t($ev, 'city'), 'notes' => sanitize_textarea_field($ev['notes'] ?? '')];
		$items = [];
		foreach ((array) ($p['items'] ?? []) as $iid => $it) if (!empty($it['on'])) $items[] = ['id' => (int) $iid, 'qty' => max(1, (int) ($it['qty'] ?? 1))];
		$o = $p['opts'] ?? [];
		$custom = [];
		foreach ((array) ($p['custom'] ?? []) as $cl) if (trim($cl['label'] ?? '') !== '' && (float) ($cl['price'] ?? 0) != 0) $custom[] = ['label' => sanitize_text_field($cl['label']), 'qty' => max(0.5, (float) $cl['qty']), 'price' => (float) $cl['price']];
		$opts = ['newclient' => !empty($o['newclient']), 'discount_amount' => max(0, (float) ($o['discount_amount'] ?? 0)), 'discount_label' => sanitize_text_field($o['discount_label'] ?? 'Discount') ?: 'Discount',
			'tax' => !empty($o['tax']), 'deposit_pct' => max(1, min(100, (float) ($o['deposit_pct'] ?? 100))), 'custom' => $custom];
		return [$client, $event, $items, $opts];
	}

	public static function do_save_invoice() {
		self::guard('djp_save_invoice');
		[$client, $event, $items, $opts] = self::collect();
		$id = (int) ($_POST['id'] ?? 0);
		$next = sanitize_key($_POST['next'] ?? 'view');
		if ($id) {
			$b = DJP_Bookings::get($id);
			if (!$b) wp_die('Not found');
			$b['client'] = $client; $b['event'] = array_merge($b['event'], $event);
			DJP_Bookings::save($id, $b);
			$event['end_date'] = DJP_Bookings::end_date($event);
			DJP_Bookings::reprice($id, $items, DJP_Pricing::span($event['date'], $event['start'], $event['end_date'], $event['end']), $opts);
			self::back(self::url(['view' => $id]), 'Invoice updated.');
		}
		if (!is_email($client['email'])) self::back(admin_url('admin.php?page=djp-new'), 'Please enter the client email.');
		$new = DJP_Bookings::create(['client' => $client, 'event' => $event, 'items' => $items, 'opts' => $opts, 'source' => 'admin', 'send_now' => false]);
		if (is_wp_error($new)) self::back(admin_url('admin.php?page=djp-new'), $new->get_error_message());
		$b = DJP_Bookings::get($new);
		if ($next === 'email') { DJP_Emails::send_invoice($new); self::back(self::url(['view' => $new]), 'Invoice ' . $b['number'] . ' created and emailed to ' . $client['email'] . '.'); }
		if ($next === 'pay') {
			$url = DJP_Woo::pay_url($b, $b['quote']['deposit'] < $b['quote']['total'] ? 'deposit' : 'full');
			if (!is_wp_error($url)) { wp_redirect($url); exit; }
			self::back(self::url(['view' => $new]), 'Invoice ' . $b['number'] . ' created. ' . $url->get_error_message());
		}
		self::back(self::url(['view' => $new]), 'Invoice ' . $b['number'] . ' created.');
	}

	public static function do_payment() {
		$id = (int) ($_POST['id'] ?? 0);
		self::guard('djp_payment_' . $id);
		$amt = (float) ($_POST['amount'] ?? 0);
		$m = sanitize_text_field(wp_unslash($_POST['method'] ?? 'Cash'));
		DJP_Bookings::add_payment($id, $amt, $m, 'manual-' . uniqid());
		self::back(self::url(['view' => $id]), 'Payment of ' . djp_money($amt) . ' recorded.');
	}

	public static function do_status() {
		$id = (int) ($_POST['id'] ?? 0);
		self::guard('djp_status_' . $id);
		$to = sanitize_key($_POST['to'] ?? '');
		if ($to === 'cancelled') DJP_Bookings::set_status($id, 'cancelled');
		if ($to === 'restore') { $b = DJP_Bookings::get($id); DJP_Bookings::set_status($id, $b['paid'] <= 0 ? 'unpaid' : ($b['balance'] <= 0 ? 'paid' : 'deposit')); }
		self::back(self::url(['view' => $id]), 'Booking updated.');
	}

	public static function do_email() {
		$id = (int) ($_POST['id'] ?? 0);
		self::guard('djp_email_' . $id);
		$ok = DJP_Emails::send_invoice($id);
		self::back(self::url(['view' => $id]), $ok ? 'Invoice emailed.' : 'The email could not be sent — check your site mail settings (an SMTP plugin is recommended).');
	}

	public static function do_delete() {
		$id = (int) ($_POST['id'] ?? 0);
		self::guard('djp_delete_' . $id);
		$b = DJP_Bookings::get($id);
		if ($b && !$b['payments']) wp_delete_post($id, true);
		self::back(self::url(), 'Invoice deleted.');
	}

	/* ===================== settings ===================== */
	public static function page_settings() {
		$s = DJP_Settings::all();
		echo '<div class="wrap djp-wrap"><div class="djp-hd"><h1>Booking settings</h1></div><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="djp-settings">' . wp_nonce_field('djp_settings', '_wpnonce', true, false) . '<input type="hidden" name="action" value="djp_settings">';
		$row = function ($k, $label, $type = 'text', $help = '', $attr = '') use ($s) {
			echo '<tr><th><label for="djp_' . $k . '">' . esc_html($label) . '</label></th><td>';
			if ($type === 'textarea') echo '<textarea id="djp_' . $k . '" name="s[' . $k . ']" rows="4" class="large-text">' . esc_textarea($s[$k]) . '</textarea>';
			elseif ($type === 'checkbox') echo '<label><input type="checkbox" id="djp_' . $k . '" name="s[' . $k . ']" value="1"' . checked($s[$k], 1, false) . '> ' . esc_html($help) . '</label>';
			else echo '<input type="' . $type . '" id="djp_' . $k . '" name="s[' . $k . ']" value="' . esc_attr($s[$k]) . '" class="regular-text" ' . $attr . '>';
			if ($help && $type !== 'checkbox') echo '<p class="description">' . esc_html($help) . '</p>';
			echo '</td></tr>';
		};
		echo '<h2>Business</h2><table class="form-table">';
		$row('business_name', 'Business name'); $row('business_email', 'Email', 'email'); $row('business_phone', 'Phone'); $row('business_addr', 'Address', 'textarea');
		$row('notify_email', 'Send booking alerts to', 'email'); $row('invoice_prefix', 'Invoice number prefix', 'text', 'Invoices are numbered PREFIX-YEAR-0001.');
		echo '</table><h2>Payments</h2><table class="form-table">';
		$row('deposit_on', 'Deposits', 'checkbox', 'Let clients secure a date with a deposit'); $row('deposit_pct', 'Deposit %', 'number', '', 'min="1" max="99" step="1"');
		$row('newclient_on', 'New-client discount', 'checkbox', 'Offer a first-booking discount on the booking form'); $row('newclient_pct', 'New-client discount %', 'number', '', 'min="0" max="100"');
		$row('tax_on', 'Tax', 'checkbox', 'Add tax to online bookings'); $row('tax_label', 'Tax name'); $row('tax_pct', 'Tax %', 'number', '', 'step="0.01" min="0" max="100"');
		$row('due_days', 'Invoice due after (days)', 'number', 'Due date is this many days after booking, or the event date if sooner.', 'min="0"');
		echo '</table><h2>Availability</h2><table class="form-table">';
		$row('per_day', 'Bookings per day', 'number', 'A date closes online once this many paid/deposit bookings exist for it.', 'min="1"');
		$row('min_notice_days', 'Minimum notice (days)', 'number', '', 'min="0"');
		echo '<tr><th><label for="djp_blocked">Blocked dates</label></th><td><textarea id="djp_blocked" name="blocked" rows="4" class="large-text code" placeholder="2026-12-31">' . esc_textarea(get_option('djp_blocked_dates', '')) . '</textarea><p class="description">One date per line (YYYY-MM-DD) — holidays or days you are already booked elsewhere.</p></td></tr>';
		echo '</table><h2>Booking form &amp; invoice text</h2><table class="form-table">';
		$row('event_types', 'Event types (one per line)', 'textarea'); $row('terms', 'Booking terms', 'textarea'); $row('thanks', 'Paid-in-full message', 'textarea');
		echo '</table>';
		submit_button('Save settings');
		echo '</form><p class="description">Use the shortcode <code>[djp_booking]</code> on any page to show the booking form, <code>[djp_packages]</code> for package cards and <code>[djp_services kind="service,addon"]</code> for service cards.</p></div>';
	}

	public static function do_settings() {
		self::guard('djp_settings');
		DJP_Settings::save($_POST['s'] ?? []);
		$dates = array_filter(array_map('trim', explode("\n", sanitize_textarea_field(wp_unslash($_POST['blocked'] ?? '')))), function ($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d); });
		update_option('djp_blocked_dates', implode("\n", $dates));
		self::back(admin_url('admin.php?page=djp-settings'), 'Settings saved.');
	}
}
