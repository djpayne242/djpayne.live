<?php
if (!defined('ABSPATH')) exit;

/**
 * Front-end admin at /dj-admin/ (admins only): products & packages, categories/subcategories,
 * booking form settings, FAQ. Talks to REST routes under djp/v1/admin/*.
 */
class DJP_FrontAdmin {
	const SLUG = 'dj-admin';

	public static function init() {
		add_action('init', [__CLASS__, 'rewrite']);
		add_filter('query_vars', function ($v) { $v[] = 'djp_fadmin'; return $v; });
		add_action('template_redirect', [__CLASS__, 'route'], 0);
		add_action('rest_api_init', [__CLASS__, 'routes']);
		add_action('admin_bar_menu', function ($bar) {
			if (current_user_can('manage_options')) $bar->add_node(['id' => 'djp-fadmin', 'title' => '🎛 DJ Admin', 'href' => self::url()]);
		}, 90);
		add_action('admin_menu', function () {
			global $submenu;
			if (current_user_can('manage_options')) $submenu['djp-bookings'][] = ['Front-end admin ↗', 'manage_options', self::url()];
		}, 99);
	}

	public static function url() { return home_url('/' . self::SLUG . '/'); }

	public static function rewrite() {
		add_rewrite_rule('^' . self::SLUG . '/?$', 'index.php?djp_fadmin=1', 'top');
	}

	public static function route() {
		if (!get_query_var('djp_fadmin')) return;
		nocache_headers();
		header('X-Robots-Tag: noindex, nofollow');
		if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
		do_action('litespeed_control_set_nocache', 'DJ admin');
		if (!is_user_logged_in()) { wp_safe_redirect(wp_login_url(self::url())); exit; }
		if (!djp_is_staff()) { wp_safe_redirect(djp_account_url()); exit; } // customers have their own dashboard
		$boot = [
			'rest' => esc_url_raw(rest_url('djp/v1/admin/')),
			'nonce' => wp_create_nonce('wp_rest'),
			'site' => home_url('/'),
			'logo' => DJP_IMG . 'logo-dark-bg.png',
			'logoLight' => DJP_IMG . 'logo-light-bg.png',
			'links' => [
				'bookings' => admin_url('admin.php?page=djp-bookings'),
				'payments' => admin_url('admin.php?page=wc-settings&tab=checkout'),
				'design' => admin_url('admin.php?page=djl-design'),
				'book' => home_url('/book/'),
				'faq' => home_url('/faq/'),
				'services' => home_url('/services/'),
				'logout' => wp_logout_url(home_url('/')),
			],
			'user' => wp_get_current_user()->display_name,
			'owner' => djp_is_owner(),
			'menu' => get_user_meta(get_current_user_id(), 'djp_fa_menu', true) === 'top' ? 'top' : 'left',
			'wp' => djp_is_owner() ? admin_url() : '',
		];
		$boot['links']['account'] = djp_account_url();
		include DJP_DIR . 'templates/front-admin.php';
		exit;
	}

	/* ===================== REST ===================== */
	public static function routes() {
		$perm = function () { return current_user_can('manage_options'); };
		$staff = function () { return djp_is_staff(); };
		$sr = function ($path, $methods, $cb) use ($staff) { register_rest_route('djp/v1', '/admin/' . $path, ['methods' => $methods, 'callback' => [__CLASS__, $cb], 'permission_callback' => $staff]); };
		// Admins and DJs
		$sr('state', 'GET', 'state');
		$sr('bookings', 'GET', 'bookings');
		$sr('booking/(?P<id>\d+)/payment', 'POST', 'booking_payment');
		$sr('booking/(?P<id>\d+)/status', 'POST', 'booking_status');
		$sr('customers', 'GET', 'customers');
		$sr('customer/(?P<id>\d+)/reset', 'POST', 'customer_reset');
		$sr('prefs', 'POST', 'prefs');
		$sr('booking/(?P<id>\d+)/sent', 'POST', 'booking_sent');
		$r = function ($path, $methods, $cb) use ($perm) { register_rest_route('djp/v1', '/admin/' . $path, ['methods' => $methods, 'callback' => [__CLASS__, $cb], 'permission_callback' => $perm]); };
		// Admins only
		$r('team', 'GET', 'team');
		$r('team', 'POST', 'team_add');
		$r('team/(?P<id>\d+)', 'DELETE', 'team_remove');
		$r('item', 'POST', 'save_item');
		$r('item/(?P<id>\d+)', 'DELETE', 'delete_item');
		$r('item/(?P<id>\d+)/duplicate', 'POST', 'duplicate_item');
		$r('items/order', 'POST', 'order_items');
		$r('category', 'POST', 'save_category');
		$r('category/(?P<id>\d+)', 'DELETE', 'delete_category');
		$r('categories/order', 'POST', 'order_categories');
		$r('settings', 'POST', 'save_settings');
		$r('faq', 'POST', 'save_faq');
		$r('upload', 'POST', 'upload');
		// Invoices (create / edit / email) — right here in DJ Admin
		$r('invoice/preview', 'POST', 'invoice_preview');
		$r('invoice', 'POST', 'invoice_save');
		$r('invoice/(?P<id>\d+)', 'POST', 'invoice_save');
		$r('booking/(?P<id>\d+)/email', 'POST', 'booking_email');
		$r('booking/(?P<id>\d+)/delete', 'POST', 'booking_delete');
		// Settings → website widgets (theme sections)
		$r('site', 'GET', 'site');
		$r('site-general', 'POST', 'site_general');
		$r('site/(?P<sec>[a-z_]+)', 'POST', 'site_save');
		$r('site/(?P<sec>[a-z_]+)/reset', 'POST', 'site_reset');
		// SSL & security, SEO
		$r('security', 'GET', 'security');
		$r('security', 'POST', 'security_save');
		$r('security/recheck', 'POST', 'security_recheck');
		$r('security/block', 'POST', 'security_block');
		$r('security/clear-log', 'POST', 'security_clear');
		$r('seo', 'GET', 'seo');
		$r('seo', 'POST', 'seo_save');
		$r('messages', 'GET', 'messages');
		$r('messages', 'POST', 'messages_save');
		$r('messages/test', 'POST', 'messages_test');
	}

	/* ---------- Emails & texts ---------- */
	public static function messages() { return DJP_Messages::state(); }
	public static function messages_save(WP_REST_Request $req) { DJP_Messages::save((array) $req->get_param('settings')); return DJP_Messages::state(); }
	public static function messages_test(WP_REST_Request $req) {
		$r = DJP_Messages::test(sanitize_email((string) $req->get_param('to')));
		if (is_wp_error($r)) return self::err($r->get_error_message(), 500);
		return $r;
	}
	/** Admin deletes an invoice (no payment, or paid in full). */
	public static function booking_delete(WP_REST_Request $req) {
		$b = DJP_Bookings::get((int) $req['id']);
		if (!$b || DJP_Issuers::blocked($b)) return self::err('Not found.', 404);
		if (!DJP_Bookings::can_delete($b)) return self::err(DJP_Bookings::delete_block_reason($b), 403);
		DJP_Bookings::log($b['id'], 'Invoice deleted by ' . wp_get_current_user()->display_name);
		wp_trash_post($b['id']);
		do_action('litespeed_purge_all');
		return ['ok' => true, 'message' => 'Invoice ' . $b['number'] . ' deleted.'];
	}

	/** Note in the booking history that the invoice went out by text / WhatsApp / share / download. */
	public static function booking_sent(WP_REST_Request $req) {
		$b = DJP_Bookings::get((int) $req['id']);
		if (!$b || DJP_Issuers::blocked($b)) return self::err('Not found.', 404);
		$via = ['sms' => 'text message', 'wa' => 'WhatsApp', 'share' => 'share', 'pdf' => 'PDF download', 'remind_sms' => 'text reminder', 'remind_wa' => 'WhatsApp reminder'][sanitize_key((string) $req->get_param('via'))] ?? '';
		if ($via) DJP_Bookings::log($b['id'], 'Invoice sent by ' . $via . ' (by ' . wp_get_current_user()->display_name . ')');
		return ['ok' => true];
	}

	/* ---------- SSL & security ---------- */
	public static function security() { return DJP_Security::state(); }
	public static function security_save(WP_REST_Request $req) {
		$want = (array) $req->get_param('settings');
		$saved = DJP_Security::save($want);
		$out = DJP_Security::state();
		if (!empty($want['force_https']) && empty($saved['force_https'])) $out['notice'] = 'HTTPS-only was not turned on because the site can\'t be reached over HTTPS yet — get the certificate working first.';
		return $out;
	}
	public static function security_recheck() { DJP_Security::cert(true); return DJP_Security::state(); }
	public static function security_block(WP_REST_Request $req) {
		$ip = DJP_Security::clean_ip((string) $req->get_param('ip'));
		if (!$ip) return self::err('That is not a valid IP address.');
		if ($ip === DJP_Security::ip()) return self::err('That is your own IP address — blocking it would lock you out.');
		$list = DJP_Security::blocked_ips();
		if ($req->get_param('unblock')) $list = array_values(array_diff($list, [$ip])); elseif (!in_array($ip, $list, true)) $list[] = $ip;
		DJP_Security::save(['blocked_ips' => implode("\n", $list)]);
		return DJP_Security::state();
	}
	public static function security_clear() { delete_option(DJP_Security::LOG); return DJP_Security::state(); }

	/* ---------- SEO ---------- */
	public static function seo() { return DJP_SEO::state(); }
	public static function seo_save(WP_REST_Request $req) {
		DJP_SEO::save((array) $req->get_param('settings'), (array) $req->get_param('pages'));
		return DJP_SEO::state();
	}

	/* ---------- preferences (menu position) ---------- */
	public static function prefs(WP_REST_Request $req) {
		$m = $req->get_param('menu');
		if ($m !== null) update_user_meta(get_current_user_id(), 'djp_fa_menu', $m === 'top' ? 'top' : 'left');
		return ['ok' => true, 'menu' => get_user_meta(get_current_user_id(), 'djp_fa_menu', true) ?: 'left'];
	}

	/* ---------- website widgets (needs the DJ Payne Live theme 1.9+) ---------- */
	private static function theme_ready() { return function_exists('djl_admin_schema'); }
	public static function site() {
		if (!self::theme_ready()) return ['available' => false, 'message' => 'Website widgets need the DJ Payne Live theme 1.9 or newer. Update the theme in Dashboard → Updates.'];
		return djl_admin_schema();
	}
	public static function site_general(WP_REST_Request $req) {
		if (!self::theme_ready()) return self::err('Update the DJ Payne Live theme first.');
		djl_admin_save_general((array) $req->get_param('values'));
		return ['ok' => true, 'site' => djl_admin_schema()];
	}
	public static function site_save(WP_REST_Request $req) {
		if (!self::theme_ready()) return self::err('Update the DJ Payne Live theme first.');
		$res = djl_admin_save(sanitize_key($req['sec']), (array) $req->get_param('values'), $req->get_param('adv'), sanitize_key((string) $req->get_param('page')));
		if (is_wp_error($res)) return self::err($res->get_error_message());
		return ['ok' => true, 'site' => djl_admin_schema()];
	}
	public static function site_reset(WP_REST_Request $req) {
		if (!self::theme_ready()) return self::err('Update the DJ Payne Live theme first.');
		$res = djl_admin_reset(sanitize_key($req['sec']), sanitize_key((string) $req->get_param('page')));
		if (is_wp_error($res)) return self::err($res->get_error_message());
		return ['ok' => true, 'site' => djl_admin_schema()];
	}

	/* ---------- invoices ---------- */
	private static function inv_input(WP_REST_Request $req) {
		$p = (array) $req->get_json_params();
		$t = function ($a, $k) { return sanitize_text_field((string) ($a[$k] ?? '')); };
		$c = (array) ($p['client'] ?? []); $ev = (array) ($p['event'] ?? []); $o = (array) ($p['opts'] ?? []);
		$client = ['first' => $t($c, 'first'), 'last' => $t($c, 'last'), 'email' => sanitize_email((string) ($c['email'] ?? '')), 'phone' => $t($c, 'phone')];
		$date = $t($ev, 'date'); $start = $t($ev, 'start'); $end = $t($ev, 'end'); $edate = $t($ev, 'end_date');
		$event = [
			'type' => $t($ev, 'type'), 'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : '',
			'start' => preg_match('/^\d{2}:\d{2}$/', $start) ? $start : '', 'end' => preg_match('/^\d{2}:\d{2}$/', $end) ? $end : '',
			'end_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $edate) ? $edate : '',
			'name' => mb_substr($t($ev, 'name'), 0, 120),
			'guests' => (int) ($ev['guests'] ?? 0) ?: '', 'venue' => $t($ev, 'venue'), 'address' => $t($ev, 'address'), 'city' => $t($ev, 'city'),
			'notes' => sanitize_textarea_field((string) ($ev['notes'] ?? '')),
		];
		$items = [];
		foreach ((array) ($p['items'] ?? []) as $it) {
			$id = (int) ($it['id'] ?? 0); if (!$id) continue;
			$row = ['id' => $id, 'qty' => max(1, (int) ($it['qty'] ?? 1))];
			if (isset($it['hours']) && $it['hours'] !== '' && $it['hours'] !== null) $row['hours'] = (float) $it['hours'];
			// Admins can set their own price for this invoice (blank = price list)
			if (djp_is_owner()) foreach (['price', 'xrate'] as $pk) if (isset($it[$pk]) && $it[$pk] !== '' && $it[$pk] !== null && is_numeric($it[$pk])) $row[$pk] = max(0, round((float) $it[$pk], 2));
			$items[] = $row;
		}
		$custom = [];
		foreach ((array) ($o['custom'] ?? []) as $cl) {
			$label = sanitize_text_field((string) ($cl['label'] ?? ''));
			if ($label !== '' && (float) ($cl['price'] ?? 0) != 0) $custom[] = ['label' => $label, 'qty' => max(0.5, (float) ($cl['qty'] ?? 1)), 'price' => (float) $cl['price']];
		}
		$opts = ['newclient' => !empty($o['newclient']), 'discount_amount' => max(0, (float) ($o['discount_amount'] ?? 0)), 'discount_label' => sanitize_text_field((string) ($o['discount_label'] ?? 'Discount')) ?: 'Discount',
			'tax' => !empty($o['tax']), 'deposit_pct' => max(1, min(100, (float) ($o['deposit_pct'] ?? 100))), 'custom' => $custom];
		return [$client, $event, $items, $opts];
	}

	/** Live total while the invoice is being built. */
	public static function invoice_preview(WP_REST_Request $req) {
		[$client, $event, $items, $opts] = self::inv_input($req);
		$event['end_date'] = $event['date'] ? DJP_Bookings::end_date($event) : '';
		return ['quote' => DJP_Pricing::quote($items, DJP_Pricing::span($event['date'], $event['start'], $event['end_date'], $event['end']), $opts), 'hours' => DJP_Pricing::span($event['date'], $event['start'], $event['end_date'], $event['end'])];
	}

	/** Create (no id) or update an invoice. next: view | email | pay */
	public static function invoice_save(WP_REST_Request $req) {
		[$client, $event, $items, $opts] = self::inv_input($req);
		$id = (int) ($req['id'] ?? 0);
		$issuer = sanitize_key((string) ($req->get_json_params()['issuer'] ?? ''));
		if ($issuer && !DJP_Issuers::get($issuer)) return self::err('That "Invoice from" profile no longer exists — pick another.');
		// Bank accounts on this invoice: untick saved ones, add other banks (optionally saved for next time)
		$bp = (array) ($req->get_json_params()['bank'] ?? []);
		$bankOv = null;
		if ($bp) {
			$hide = array_values(array_filter(array_map(function ($x) { return sanitize_text_field((string) $x); }, (array) ($bp['hide'] ?? []))));
			$extra = DJP_Bank::rows($bp['extra'] ?? []);
			foreach ($extra as $x) if ($x['number'] === '' || $x['bank'] === '') return self::err('Each extra bank needs at least the bank name and account number.');
			$keep = !empty($bp['save']) && $extra;
			if ($keep) {
				$iss0 = $id ? (DJP_Bookings::get($id)['issuer'] ?? '') : $issuer;
				if ($iss0 && ($ip = DJP_Issuers::get($iss0))) {
					$all = DJP_Issuers::all(); $have = array_column($ip['accounts'], 'number');
					foreach ($extra as $x) if (!in_array($x['number'], $have, true)) $all[$iss0]['accounts'][] = $x;
					update_option(DJP_Issuers::OPT, $all, false);
				} else {
					$bk = DJP_Bank::get(); $have = array_column($bk['accounts'], 'number');
					foreach ($extra as $x) if (!in_array($x['number'], $have, true)) $bk['accounts'][] = $x;
					DJP_Bank::save($bk);
				}
				$extra = [];
			}
			$bankOv = ($hide || $extra) ? ['hide' => $hide, 'extra' => $extra] : null;
		}
		$next = sanitize_key((string) ($req->get_param('next') ?: 'view'));
		if ($client['first'] === '') return self::err('Please enter the client\'s first name.');
		if (!is_email($client['email'])) return self::err('Please enter the client\'s email address.');
		if ($event['end_date'] && $event['date'] && $event['end_date'] < $event['date']) return self::err('The end date can\'t be before the start date.');
		$event['end_date'] = $event['date'] ? DJP_Bookings::end_date($event) : '';
		if ($event['date'] && $event['start'] && $event['end'] && !DJP_Pricing::span($event['date'], $event['start'], $event['end_date'], $event['end'])) return self::err('The event has to end after it starts — check the end date and end time.');
		$hours = DJP_Pricing::span($event['date'], $event['start'], $event['end_date'], $event['end']);
		// Time clash with your other bookings? Ask first — you can accept it as a double booking.
		$isOther = $issuer || ($id && !empty(DJP_Bookings::get($id)['issuer']));
		$clash = (!$isOther && $event['date'] && $event['start'] && $event['end']) ? DJP_Bookings::conflicts($event, $id) : [];
		$wasClash = $id ? array_column(DJP_Bookings::conflicts(DJP_Bookings::get($id)['event'] ?? [], $id), 'id') : [];
		if ($clash && array_diff(array_column($clash, 'id'), $wasClash) && empty($req->get_json_params()['allow_double'])) {
			return new WP_Error('djp_conflict', 'This time overlaps another booking.', ['status' => 409, 'conflicts' => $clash]);
		}
		if (!DJP_Pricing::quote($items, $hours, $opts)['lines']) return self::err('Add at least one package, service, add-on or custom line.');
		if ($id) {
			$b = DJP_Bookings::get($id);
			if (!$b) return self::err('Invoice not found.', 404);
			$b['client'] = $client; $b['event'] = array_merge($b['event'], $event);
			if ($bp) { if ($bankOv) $b['bank'] = $bankOv; else unset($b['bank']); }
			DJP_Bookings::save($id, $b);
			DJP_Bookings::reprice($id, $items, $hours, $opts);
			$msg = 'Invoice ' . $b['number'] . ' saved';
		} else {
			$id = DJP_Bookings::create(['client' => $client, 'event' => $event, 'items' => $items, 'opts' => $opts, 'source' => 'admin', 'send_now' => false, 'issuer' => $issuer, 'bank' => $bankOv]);
			if (is_wp_error($id)) return self::err($id->get_error_message());
			$msg = 'Invoice ' . DJP_Bookings::get($id)['number'] . ' created';
		}
		$b = DJP_Bookings::get($id);
		if ($clash) {
			$newIds = array_diff(array_column($clash, 'id'), $wasClash);
			if ($newIds) {
				DJP_Bookings::log($id, '⚠ Accepted as a double booking (overlaps ' . implode(', ', array_column($clash, 'number')) . ') by ' . wp_get_current_user()->display_name);
				foreach ($clash as $x) if (in_array($x['id'], $newIds, true)) DJP_Bookings::log($x['id'], '⚠ Double booked with ' . $b['number']);
				DJP_Emails::vip_double($id, $clash);
				$msg .= ' — ⚠ double booking: VIP alert emailed to you';
			}
			$b = DJP_Bookings::get($id);
		}
		$out = ['booking' => self::booking_out($b)];
		if ($next === 'email') $msg .= DJP_Emails::send_invoice($id) ? ' and emailed to ' . $client['email'] : ' — but the email could not be sent';
		if ($next === 'pay') {
			$url = DJP_Woo::pay_url($b, $b['quote']['deposit'] < $b['quote']['total'] ? 'deposit' : 'full');
			if (is_wp_error($url)) $msg .= '. ' . $url->get_error_message(); else $out['pay'] = $url;
		}
		$out['message'] = $msg;
		return $out;
	}

	public static function booking_email(WP_REST_Request $req) {
		$b = DJP_Bookings::get((int) $req['id']);
		if (!$b) return self::err('Invoice not found.', 404);
		if (!DJP_Emails::send_invoice($b['id'])) return self::err('The email could not be sent. Check the site\'s email (SMTP) settings.', 500);
		return ['message' => 'Invoice emailed to ' . $b['client']['email'], 'booking' => self::booking_out(DJP_Bookings::get($b['id']))];
	}

	public static function state() {
		$s = DJP_Settings::all();
		$sym = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '$';
		// quick numbers for the dashboard strip
		$today = wp_date('Y-m-d'); $up = 0; $owed = 0; $waiting = 0; $rcpt = 0;
		foreach (get_posts(['post_type' => DJP_Bookings::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any']) as $id) {
			$b = DJP_Bookings::get($id);
			if (!$b || $b['status'] === 'cancelled' || DJP_Issuers::blocked($b)) continue;
			if (!empty($b['issuer'])) { $rcpt += DJP_Bank::pending($b); continue; } // their money, not yours — kept out of your numbers
			if (($b['event']['date'] ?? '') >= $today && $b['status'] !== 'unpaid') $up++;
			if ($b['status'] === 'unpaid') $waiting++;
			$rcpt += DJP_Bank::pending($b);
			$owed += $b['balance'];
		}
		$out = [
			'items' => DJP_Catalog::items(null, true),
			'categories' => DJP_Categories::tree(),
			'settings' => $s,
			'blocked' => array_values(array_filter(array_map('trim', explode("\n", (string) get_option('djp_blocked_dates', ''))))),
			'faq' => DJP_FAQ::all(),
			'currency' => $sym,
			'stats' => ['upcoming' => $up, 'owed' => round($owed, 2), 'waiting' => $waiting, 'receipts' => $rcpt],
			'bank' => DJP_Bank::get(), 'bankFields' => DJP_Bank::fields(),
			'issuers' => djp_is_owner() ? DJP_Issuers::list_out() : [], 'issuerFields' => DJP_Issuers::fields(), 'ownPrefix' => DJP_Settings::get('invoice_prefix') ?: 'DJP',
			'payReady' => DJP_Woo::has_gateway(),
			'owner' => djp_is_owner(),
			'eventTypes' => DJP_Settings::event_types(),
		];
		if (!djp_is_owner()) unset($out['settings'], $out['blocked'], $out['faq']); // DJs: bookings & customers only
		return $out;
	}

	/* ---------- bookings (admins + DJs) ---------- */
	public static function booking_public($b) { return self::booking_out($b); }
	private static function booking_out($b) {
		$uid = (int) get_post_meta($b['id'], '_djp_user', true);
		return [
			'id' => $b['id'], 'number' => $b['number'], 'status' => $b['status'], 'status_label' => DJP_Bookings::status_label($b['status']),
			'created' => (int) $b['created'], 'source' => $b['source'] ?? 'online',
			'client' => $b['client'], 'user' => $uid,
			'event' => $b['event'],
			'lines' => array_map(function ($l) { return ['label' => $l['label'], 'desc' => $l['desc'], 'total' => $l['total']]; }, $b['quote']['lines']),
			'discounts' => $b['quote']['discounts'] ?? [], 'tax' => $b['quote']['tax'] ?? 0, 'tax_label' => $b['quote']['tax_label'] ?? '',
			'total' => $b['quote']['total'], 'deposit' => $b['quote']['deposit'], 'paid' => $b['paid'], 'balance' => $b['balance'],
			'payments' => array_values((array) $b['payments']),
			'receipts' => array_map(function ($r) use ($b) { return ['id' => $r['id'], 'name' => $r['name'], 'mime' => $r['mime'], 'size' => (int) $r['size'], 'amount' => (float) $r['amount'], 'bank' => $r['bank'], 'note' => $r['note'], 't' => (int) $r['t'], 'status' => $r['status'], 'reason' => $r['reason'] ?? '', 'by' => $r['by'] ?? '', 'checked' => (int) ($r['checked'] ?? 0), 'url' => add_query_arg('_wpnonce', wp_create_nonce('wp_rest'), rest_url('djp/v1/admin/receipt/' . $b['id'] . '/' . $r['id']))]; }, DJP_Bank::receipts($b)),
			'rcptNew' => DJP_Bank::pending($b),
			'log' => array_slice(array_reverse((array) $b['log']), 0, 8),
			'invoice' => DJP_Bookings::invoice_url($b),
			'requests' => array_values(array_reverse((array) ($b['requests'] ?? []))),
			'reqOpen' => (bool) array_filter((array) ($b['requests'] ?? []), function ($q) { return $q['status'] === 'open'; }),
			'songs' => (array) ($b['songs'] ?? []),
			'items' => array_values((array) ($b['items'] ?? [])), 'opts' => (array) ($b['opts'] ?? []),
			'edit' => djp_is_owner(),
			'bank' => $b['bank'] ?? null,
			'double' => empty($b['issuer']) && $b['status'] !== 'cancelled' ? array_map(function ($x) { return ['id' => $x['id'], 'number' => $x['number'], 'name' => $x['name'], 'when' => $x['when']]; }, DJP_Bookings::conflicts($b['event'], $b['id'])) : [],
			'issuer' => !empty($b['issuer']) ? ['id' => $b['issuer'], 'name' => DJP_Issuers::brand($b)['name'], 'card' => DJP_Issuers::brand($b)['card']] : null,
			'canDelete' => DJP_Bookings::can_delete($b), 'hiddenByCustomer' => (bool) get_post_meta($b['id'], '_djp_cust_hidden', true),
			'share' => ['sms' => DJP_Messages::text('sms_invoice', $b), 'remind' => DJP_Messages::text('sms_reminder', $b), 'wa' => DJP_Messages::wa_number($b['client']['phone'] ?? ''), 'tel' => preg_replace('/[^\d+]/', '', (string) ($b['client']['phone'] ?? '')), 'pdf' => add_query_arg('print', '1', DJP_Bookings::invoice_url($b))],
		];
	}

	public static function bookings() {
		$out = [];
		foreach (get_posts(['post_type' => DJP_Bookings::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any']) as $id) {
			$b = DJP_Bookings::get($id);
			if ($b && !DJP_Issuers::blocked($b)) $out[] = self::booking_out($b);
		}
		usort($out, function ($a, $b) { return strcmp($a['event']['date'] ?? '', $b['event']['date'] ?? ''); });
		return ['bookings' => $out, 'today' => wp_date('Y-m-d')];
	}

	public static function booking_payment(WP_REST_Request $req) {
		$id = (int) $req['id']; $b = DJP_Bookings::get($id);
		if (!$b || DJP_Issuers::blocked($b)) return self::err('Booking not found.', 404);
		$p = $req->get_json_params();
		$amount = round((float) ($p['amount'] ?? 0), 2);
		$method = sanitize_text_field($p['method'] ?? 'Cash');
		$note = sanitize_text_field($p['note'] ?? '');
		$ref = sanitize_text_field($p['ref'] ?? '');
		$acct = sanitize_text_field($p['account'] ?? '');
		$rid = sanitize_text_field($p['receipt'] ?? '');
		$when = sanitize_text_field($p['date'] ?? '');
		if ($amount <= 0) return self::err('Enter the amount received.');
		if ($amount > $b['balance'] + 0.009) return self::err('That is more than the balance due (' . djp_money($b['balance']) . ').');
		if ($method === 'Other' && $note === '') return self::err('Say what kind of payment this was (for example "Mobile money").');
		if ($rid && !array_filter(DJP_Bank::receipts($b), function ($r) use ($rid) { return $r['id'] === $rid; })) return self::err('That receipt was not found.');
		$who = wp_get_current_user()->display_name;
		$label = $method . ($acct ? ' (' . $acct . ')' : '') . ($ref ? ' · ' . ($method === 'Cheque' ? 'cheque #' : 'ref ') . $ref : '') . ($note ? ' — ' . $note : '');
		DJP_Bookings::add_payment($id, $amount, $label, 'staff-' . time() . '-' . wp_rand(100, 999));
		if ($when && preg_match('/^\d{4}-\d{2}-\d{2}$/', $when) && $when !== wp_date('Y-m-d') && $when <= wp_date('Y-m-d')) {
			$d = DJP_Bookings::get($id); $k = count($d['payments']) - 1;
			$d['payments'][$k]['t'] = (new DateTimeImmutable($when . ' 12:00:00', wp_timezone()))->getTimestamp();
			DJP_Bookings::save($id, $d);
		}
		if ($rid) DJP_Bank::set_status($id, $rid, 'approved', ['paid' => $amount]);
		DJP_Bookings::log($id, 'Payment recorded by ' . $who . ($rid ? ' (from the customer\'s receipt)' : ''));
		return ['ok' => true, 'booking' => self::booking_out(DJP_Bookings::get($id))];
	}

	public static function booking_status(WP_REST_Request $req) {
		$id = (int) $req['id']; $b = DJP_Bookings::get($id);
		if (!$b || DJP_Issuers::blocked($b)) return self::err('Booking not found.', 404);
		$to = sanitize_key($req->get_json_params()['status'] ?? '');
		if ($to === 'cancelled') DJP_Bookings::set_status($id, 'cancelled');
		elseif ($to === 'restore') DJP_Bookings::set_status($id, $b['paid'] <= 0 ? 'unpaid' : ($b['paid'] + 0.009 >= $b['quote']['total'] ? 'paid' : 'deposit'));
		else return self::err('Unknown status.');
		DJP_Bookings::log($id, ($to === 'cancelled' ? 'Cancelled' : 'Restored') . ' by ' . wp_get_current_user()->display_name);
		return ['ok' => true, 'booking' => self::booking_out(DJP_Bookings::get($id))];
	}

	/* ---------- customers (admins + DJs) ---------- */
	public static function customers() {
		$people = []; // key: user:ID or email:addr
		$staffIds = [];
		foreach (get_users(['fields' => 'all']) as $u) {
			if (djp_is_staff($u)) { $staffIds[$u->ID] = true; continue; }
			$people['u' . $u->ID] = ['key' => 'u' . $u->ID, 'user' => $u->ID, 'first' => $u->first_name, 'last' => $u->last_name, 'name' => trim($u->first_name . ' ' . $u->last_name) ?: $u->display_name, 'email' => $u->user_email, 'phone' => DJP_Accounts::phone($u->ID), 'since' => strtotime($u->user_registered), 'bookings' => [], 'total' => 0, 'paid' => 0, 'balance' => 0, 'last' => ''];
		}
		$byEmail = [];
		foreach ($people as $k => $p) $byEmail[strtolower($p['email'])] = $k;
		foreach (get_posts(['post_type' => DJP_Bookings::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any']) as $id) {
			$b = DJP_Bookings::get($id); if (!$b || DJP_Issuers::blocked($b)) continue;
			$uid = (int) get_post_meta($id, '_djp_user', true);
			$em = strtolower($b['client']['email'] ?? '');
			if ($uid && isset($people['u' . $uid])) $k = 'u' . $uid;
			elseif ($uid && isset($staffIds[$uid])) continue;
			elseif ($em && isset($byEmail[$em])) $k = $byEmail[$em];
			else {
				$k = 'e' . md5($em ?: (string) $id);
				if (!isset($people[$k])) { $people[$k] = ['key' => $k, 'user' => 0, 'first' => $b['client']['first'] ?? '', 'last' => $b['client']['last'] ?? '', 'name' => trim(($b['client']['first'] ?? '') . ' ' . ($b['client']['last'] ?? '')), 'email' => $b['client']['email'] ?? '', 'phone' => $b['client']['phone'] ?? '', 'since' => (int) $b['created'], 'bookings' => [], 'total' => 0, 'paid' => 0, 'balance' => 0, 'last' => '']; if ($em) $byEmail[$em] = $k; }
			}
			$P = &$people[$k];
			if ($P['phone'] === '' && !empty($b['client']['phone'])) $P['phone'] = $b['client']['phone'];
			$P['bookings'][] = ['id' => $id, 'number' => $b['number'], 'date' => $b['event']['date'] ?? '', 'type' => $b['event']['type'] ?? '', 'status' => $b['status'], 'status_label' => DJP_Bookings::status_label($b['status']), 'total' => $b['quote']['total'], 'paid' => $b['paid'], 'balance' => $b['balance'], 'invoice' => DJP_Bookings::invoice_url($b)];
			if ($b['status'] !== 'cancelled') { $P['total'] += $b['quote']['total']; $P['paid'] += $b['paid']; $P['balance'] += $b['balance']; }
			if (($b['event']['date'] ?? '') > $P['last']) $P['last'] = $b['event']['date'];
			unset($P);
		}
		$list = array_values($people);
		foreach ($list as &$p) { usort($p['bookings'], function ($a, $b) { return strcmp($b['date'], $a['date']); }); $p['total'] = round($p['total'], 2); $p['paid'] = round($p['paid'], 2); $p['balance'] = round($p['balance'], 2); }
		unset($p);
		usort($list, function ($a, $b) { return strcmp($b['last'] ?: '0', $a['last'] ?: '0') ?: ($b['since'] <=> $a['since']); });
		return ['customers' => $list];
	}

	public static function customer_reset(WP_REST_Request $req) {
		$u = get_userdata((int) $req['id']);
		if (!$u || djp_is_staff($u)) return self::err('Customer not found.', 404);
		$res = retrieve_password($u->user_login);
		if (is_wp_error($res)) return self::err($res->get_error_message());
		return ['ok' => true, 'message' => 'Password reset email sent to ' . $u->user_email];
	}

	/* ---------- team (admins only) ---------- */
	private static function member($u) {
		return ['id' => $u->ID, 'name' => $u->display_name, 'first' => $u->first_name, 'last' => $u->last_name, 'email' => $u->user_email, 'role' => djp_is_owner($u) ? 'Admin' : (get_user_meta($u->ID, 'djp_staff_type', true) === 'host' ? 'Host' : 'DJ'), 'type' => get_user_meta($u->ID, 'djp_staff_type', true) === 'host' ? 'host' : 'dj', 'me' => $u->ID === get_current_user_id(), 'since' => strtotime($u->user_registered)];
	}
	public static function team() {
		$out = [];
		foreach (get_users(['role__in' => ['administrator', DJP_Accounts::ROLE]]) as $u) $out[] = self::member($u);
		return ['team' => $out];
	}
	public static function team_add(WP_REST_Request $req) {
		$p = $req->get_json_params();
		$first = sanitize_text_field($p['first'] ?? ''); $last = sanitize_text_field($p['last'] ?? ''); $email = sanitize_email($p['email'] ?? '');
		$type = ($p['type'] ?? '') === 'host' ? 'host' : 'dj'; $who = $type === 'host' ? 'MC / host' : 'DJ';
		if ($first === '') return self::err('Enter the ' . $who . '\'s first name.');
		if (!is_email($email)) return self::err('Enter a valid email.');
		$u = get_user_by('email', $email);
		if ($u) {
			if (djp_is_owner($u)) return self::err('That person is already an admin.');
			$u->set_role(DJP_Accounts::ROLE);
			update_user_meta($u->ID, 'djp_staff_type', $type);
			$msg = $u->display_name . ' was added as a ' . $who . ' and can now use DJ Admin (they log in with their existing password).';
		} else {
			$base = sanitize_user(strtolower($first . ($last ? '.' . $last : '')), true) ?: $type;
			$login = $base; $n = 1; while (username_exists($login)) $login = $base . (++$n);
			$id = wp_insert_user(['user_login' => $login, 'user_email' => $email, 'user_pass' => wp_generate_password(20), 'first_name' => $first, 'last_name' => $last, 'display_name' => trim($first . ' ' . $last), 'role' => DJP_Accounts::ROLE]);
			if (is_wp_error($id)) return self::err($id->get_error_message());
			wp_new_user_notification($id, null, 'user'); // email with a link to set their password
			update_user_meta($id, 'djp_staff_type', $type);
			$u = get_userdata($id);
			$msg = ucfirst($who) . ' added — ' . $email . ' was emailed a link to set a password.';
		}
		return ['ok' => true, 'message' => $msg, 'member' => self::member($u)];
	}
	public static function team_remove(WP_REST_Request $req) {
		$u = get_userdata((int) $req['id']);
		if (!$u) return self::err('Not found.', 404);
		if (djp_is_owner($u)) return self::err('Admins can\'t be removed here — use WordPress → Users.');
		$u->set_role(DJP_Accounts::customer_role());
		delete_user_meta($u->ID, 'djp_staff_type');
		return ['ok' => true];
	}

	private static function err($msg, $status = 400) { return new WP_Error('djp_admin', $msg, ['status' => $status]); }

	public static function save_item(WP_REST_Request $req) {
		$p = $req->get_json_params();
		$id = (int) ($p['id'] ?? 0);
		$title = sanitize_text_field($p['title'] ?? '');
		if ($title === '') return self::err('Give the item a name.');
		$kind = in_array($p['kind'] ?? '', ['package', 'service', 'addon'], true) ? $p['kind'] : 'service';
		$unit = ($p['unit'] ?? '') === 'hour' && $kind !== 'package' ? 'hour' : 'event';
		$price = round((float) ($p['price'] ?? 0), 2);
		if ($price < 0) return self::err('Price cannot be negative.');
		if ($id && get_post_type($id) !== DJP_Catalog::PT) return self::err('Item not found.', 404);
		$post = [
			'post_type' => DJP_Catalog::PT, 'post_title' => $title,
			'post_content' => sanitize_textarea_field($p['description'] ?? ''),
			'post_status' => !empty($p['active']) ? 'publish' : 'draft',
		];
		if ($id) { $post['ID'] = $id; $res = wp_update_post($post, true); }
		else {
			$max = 0; foreach (DJP_Catalog::items(null, true) as $it) $max = max($max, $it['order']);
			$post['menu_order'] = $max + 10;
			$res = wp_insert_post($post, true);
		}
		if (is_wp_error($res)) return self::err($res->get_error_message());
		$id = (int) $res;
		$features = $p['features'] ?? [];
		if (is_string($features)) $features = explode("\n", $features);
		$meta = [
			'kind' => $kind, 'unit' => $unit, 'price' => $price,
			'min_hours' => max(0, (float) ($p['min_hours'] ?? 0)), 'included_hours' => max(0, (float) ($p['included_hours'] ?? 0)),
			'extra_hour' => max(0, round((float) ($p['extra_hour'] ?? 0), 2)), 'max_qty' => max(1, min(50, (int) ($p['max_qty'] ?? 1))),
			'price_note' => sanitize_text_field($p['price_note'] ?? ''), 'badge' => sanitize_text_field($p['badge'] ?? ''),
			'featured' => !empty($p['featured']) ? 1 : 0, 'short' => sanitize_text_field($p['short'] ?? ''),
			'features' => implode("\n", array_filter(array_map('sanitize_text_field', array_map('trim', (array) $features)))),
		];
		foreach ($meta as $k => $v) update_post_meta($id, '_djp_' . $k, $v);
		$cat = (int) ($p['cat_id'] ?? 0);
		wp_set_object_terms($id, $cat && term_exists($cat, DJP_Categories::TAX) ? [$cat] : [], DJP_Categories::TAX);
		if (array_key_exists('image_id', $p)) {
			$img = (int) $p['image_id'];
			if ($img && wp_attachment_is_image($img)) set_post_thumbnail($id, $img); else delete_post_thumbnail($id);
		}
		do_action('litespeed_purge_all');
		foreach (DJP_Catalog::items(null, true) as $it) if ($it['id'] === $id) return ['ok' => true, 'item' => $it];
		return ['ok' => true];
	}

	public static function delete_item(WP_REST_Request $req) {
		$id = (int) $req['id'];
		if (get_post_type($id) !== DJP_Catalog::PT) return self::err('Item not found.', 404);
		wp_trash_post($id);
		do_action('litespeed_purge_all');
		return ['ok' => true];
	}

	public static function duplicate_item(WP_REST_Request $req) {
		$id = (int) $req['id'];
		$src = get_post($id);
		if (!$src || $src->post_type !== DJP_Catalog::PT) return self::err('Item not found.', 404);
		$new = wp_insert_post(['post_type' => DJP_Catalog::PT, 'post_status' => 'draft', 'post_title' => $src->post_title . ' (copy)', 'post_content' => $src->post_content, 'menu_order' => $src->menu_order + 1]);
		if (is_wp_error($new)) return self::err($new->get_error_message());
		foreach (array_keys(DJP_Catalog::fields()) as $k) update_post_meta($new, '_djp_' . $k, get_post_meta($id, '_djp_' . $k, true));
		update_post_meta($new, '_djp_featured', 0);
		wp_set_object_terms($new, wp_get_object_terms($id, DJP_Categories::TAX, ['fields' => 'ids']), DJP_Categories::TAX);
		if ($t = get_post_thumbnail_id($id)) set_post_thumbnail($new, $t);
		foreach (DJP_Catalog::items(null, true) as $it) if ($it['id'] === (int) $new) return ['ok' => true, 'item' => $it];
		return ['ok' => true];
	}

	public static function order_items(WP_REST_Request $req) {
		$ids = array_map('intval', (array) ($req->get_json_params()['ids'] ?? []));
		foreach ($ids as $i => $id) if (get_post_type($id) === DJP_Catalog::PT) wp_update_post(['ID' => $id, 'menu_order' => ($i + 1) * 10]);
		do_action('litespeed_purge_all');
		return ['ok' => true];
	}

	public static function save_category(WP_REST_Request $req) {
		$p = $req->get_json_params();
		$r = DJP_Categories::save((int) ($p['id'] ?? 0), $p['name'] ?? '', (int) ($p['parent'] ?? 0));
		if (is_wp_error($r)) return self::err($r->get_error_message());
		do_action('litespeed_purge_all');
		return ['ok' => true, 'id' => $r, 'categories' => DJP_Categories::tree()];
	}

	public static function delete_category(WP_REST_Request $req) {
		DJP_Categories::delete((int) $req['id']);
		do_action('litespeed_purge_all');
		return ['ok' => true, 'categories' => DJP_Categories::tree(), 'items' => DJP_Catalog::items(null, true)];
	}

	public static function order_categories(WP_REST_Request $req) {
		DJP_Categories::reorder($req->get_json_params()['ids'] ?? []);
		do_action('litespeed_purge_all');
		return ['ok' => true, 'categories' => DJP_Categories::tree()];
	}

	public static function save_settings(WP_REST_Request $req) {
		$p = $req->get_json_params();
		$in = array_merge(DJP_Settings::all(), (array) ($p['settings'] ?? []));
		if (isset($in['business_email']) && $in['business_email'] !== '' && !is_email($in['business_email'])) return self::err('Business email is not valid.');
		if (isset($in['notify_email']) && $in['notify_email'] !== '' && !is_email($in['notify_email'])) return self::err('Booking alert email is not valid.');
		if (!empty($in['deposit_on']) && ((float) $in['deposit_pct'] < 1 || (float) $in['deposit_pct'] > 99)) return self::err('Deposit % must be between 1 and 99.');
		if (!DJP_Settings::event_types_from($in['event_types'] ?? '')) return self::err('Add at least one event type.');
		DJP_Settings::save($in);
		if (isset($p['blocked'])) {
			$dates = array_values(array_unique(array_filter(array_map('sanitize_text_field', (array) $p['blocked']), function ($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d); })));
			sort($dates);
			update_option('djp_blocked_dates', implode("\n", $dates));
		}
		do_action('litespeed_purge_all');
		return ['ok' => true, 'settings' => DJP_Settings::all(), 'blocked' => array_values(array_filter(explode("\n", (string) get_option('djp_blocked_dates', ''))))];
	}

	public static function save_faq(WP_REST_Request $req) {
		$r = DJP_FAQ::save($req->get_json_params()['items'] ?? []);
		if (is_wp_error($r)) return self::err($r->get_error_message());
		do_action('litespeed_purge_all');
		return ['ok' => true, 'faq' => $r];
	}

	public static function upload(WP_REST_Request $req) {
		if (!current_user_can('upload_files')) return self::err('You cannot upload files.', 403);
		$files = $req->get_file_params();
		if (empty($files['file']['tmp_name'])) return self::err('No photo received.');
		$type = wp_check_filetype_and_ext($files['file']['tmp_name'], $files['file']['name']);
		if (!in_array($type['type'] ?? '', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) return self::err('Please upload a JPG, PNG, WEBP or GIF photo.');
		if ($files['file']['size'] > 15 * MB_IN_BYTES) return self::err('That photo is over 15 MB — please use a smaller one.');
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_handle_sideload(['name' => $files['file']['name'], 'tmp_name' => $files['file']['tmp_name']], 0);
		if (is_wp_error($id)) return self::err($id->get_error_message());
		$src = wp_get_attachment_image_src($id, 'large');
		return ['ok' => true, 'id' => (int) $id, 'url' => $src ? $src[0] : wp_get_attachment_url($id)];
	}
}
