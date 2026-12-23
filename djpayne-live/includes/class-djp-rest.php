<?php
if (!defined('ABSPATH')) exit;

/** REST API: /wp-json/djp/v1/{catalog,availability,quote,book} */
class DJP_REST {

	public static function init() {
		add_action('rest_api_init', [__CLASS__, 'routes']);
	}

	public static function routes() {
		$pub = '__return_true';
		register_rest_route('djp/v1', '/catalog', ['methods' => 'GET', 'callback' => [__CLASS__, 'catalog'], 'permission_callback' => $pub]);
		register_rest_route('djp/v1', '/availability', ['methods' => 'GET', 'callback' => [__CLASS__, 'availability'], 'permission_callback' => $pub]);
		register_rest_route('djp/v1', '/quote', ['methods' => 'POST', 'callback' => [__CLASS__, 'quote'], 'permission_callback' => $pub]);
		register_rest_route('djp/v1', '/book', ['methods' => 'POST', 'callback' => [__CLASS__, 'book'], 'permission_callback' => $pub]);
	}

	public static function catalog() {
		return ['items' => DJP_Catalog::items(), 'settings' => self::public_settings()];
	}

	public static function public_settings() {
		$s = DJP_Settings::all();
		$sym = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '$';
		return [
			'currency' => $sym, 'deposit_pct' => $s['deposit_on'] ? (float) $s['deposit_pct'] : 100,
			'newclient_pct' => $s['newclient_on'] ? (float) $s['newclient_pct'] : 0,
			'tax_pct' => $s['tax_on'] ? (float) $s['tax_pct'] : 0, 'tax_label' => $s['tax_label'],
			'min_date' => wp_date('Y-m-d', time() + DAY_IN_SECONDS * (int) $s['min_notice_days']),
			'event_types' => DJP_Settings::event_types(), 'full' => DJP_Bookings::full_dates(),
			'busy' => array_map(function ($x) { return [$x['s'], $x['e']]; }, DJP_Bookings::busy()), // times only — no names
			'pay_ready' => DJP_Woo::active(),
		];
	}

	public static function availability() {
		return ['full' => DJP_Bookings::full_dates(), 'min_date' => self::public_settings()['min_date']];
	}

	public static function quote(WP_REST_Request $r) {
		$p = $r->get_json_params();
		$hours = DJP_Pricing::hours($p['start'] ?? '', $p['end'] ?? '') ?: (float) ($p['hours'] ?? 0);
		return DJP_Pricing::quote(self::items($p['items'] ?? []), $hours, ['newclient' => !empty($p['newclient'])]);
	}

	private static function items($raw) {
		$out = [];
		foreach ((array) $raw as $it) {
			$id = (int) ($it['id'] ?? 0);
			if ($id <= 0) continue;
			$row = ['id' => $id, 'qty' => max(1, (int) ($it['qty'] ?? 1))];
			if (isset($it['hours']) && is_numeric($it['hours'])) $row['hours'] = max(1, min(DJP_Pricing::MAX_HOURS, (int) round((float) $it['hours'])));
			$out[] = $row;
		}
		return array_slice($out, 0, 40);
	}

	public static function book(WP_REST_Request $r) {
		$p = $r->get_json_params();
		if (!empty($p['website'])) return new WP_Error('djp_spam', 'Unable to submit.', ['status' => 400]); // honeypot
		$ip = preg_replace('/[^0-9a-f:.]/i', '', $_SERVER['REMOTE_ADDR'] ?? '');
		$rk = 'djp_rl_' . md5($ip);
		$hits = (int) get_transient($rk);
		if ($hits >= 8) return new WP_Error('djp_rate', 'Too many requests — please call us to finish your booking.', ['status' => 429]);
		set_transient($rk, $hits + 1, 10 * MINUTE_IN_SECONDS);

		$t = function ($k, $src) { return sanitize_text_field(wp_unslash($src[$k] ?? '')); };
		$cl = (array) ($p['client'] ?? []);
		$ev = (array) ($p['event'] ?? []);
		$client = ['first' => $t('first', $cl), 'last' => $t('last', $cl), 'email' => sanitize_email($cl['email'] ?? ''), 'phone' => $t('phone', $cl)];
		// Accounts: logged-in customers book under their account email; others create an account here (when required, or when they choose a password).
		$uid = get_current_user_id();
		if ($uid) $client['email'] = wp_get_current_user()->user_email;
		$pass = $uid ? '' : (string) ($p['password'] ?? '');
		$needAccount = !$uid && (DJP_Settings::get('require_account') || $pass !== '');
		$event = [
			'type' => $t('type', $ev), 'date' => $t('date', $ev), 'start' => $t('start', $ev), 'end' => $t('end', $ev),
			'guests' => (int) ($ev['guests'] ?? 0) ?: '', 'venue' => $t('venue', $ev), 'address' => $t('address', $ev), 'city' => $t('city', $ev),
			'notes' => sanitize_textarea_field(wp_unslash($ev['notes'] ?? '')),
		];
		$errors = [];
		if ($client['first'] === '') $errors['first'] = 'First name is required.';
		if ($client['last'] === '') $errors['last'] = 'Last name is required.';
		if (!is_email($client['email'])) $errors['email'] = 'A valid email is required.';
		if (strlen(preg_replace('/\D/', '', $client['phone'])) < 7) $errors['phone'] = 'A valid phone number is required.';
		if ($needAccount && empty($errors['email']) && email_exists($client['email'])) {
			return new WP_Error('djp_account_exists', 'You already have an account with this email — log in to finish your booking.', ['status' => 422, 'fields' => ['email' => 'exists']]);
		}
		if ($needAccount && strlen($pass) < 8) $errors['password'] = 'Create a password with at least 8 characters for your account.';
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $event['date'])) $errors['date'] = 'Choose your event date.';
		else {
			$min = self::public_settings()['min_date'];
			if ($event['date'] < $min) $errors['date'] = 'Online bookings need at least ' . (int) DJP_Settings::get('min_notice_days') . ' days notice — please call us for last-minute events.';
			elseif (in_array($event['date'], DJP_Bookings::full_dates(), true)) $errors['date'] = 'Sorry, that date is fully booked. Please choose another date.';
		}
		if (!preg_match('/^\d{1,2}:\d{2}$/', $event['start']) || !preg_match('/^\d{1,2}:\d{2}$/', $event['end'])) $errors['start'] = 'Choose start and end times.';
		elseif (empty($errors['date']) && ($cf = DJP_Bookings::conflicts($event))) {
			$tm = function ($t) { return date_i18n('g:i A', strtotime('2000-01-01 ' . $t)); };
			$slots = [];
			foreach ($cf as $x) { $bb = DJP_Bookings::get($x['id']); $slots[] = $tm($bb['event']['start'] ?? '00:00') . ' – ' . $tm($bb['event']['end'] ?? '00:00'); }
			$errors['start'] = 'Sorry — we\'re already booked ' . implode(' and ', array_unique($slots)) . ' around that date, so this time overlaps. Please choose a time that doesn\'t overlap, or call ' . DJP_Settings::get('business_phone') . ' and we\'ll see what we can do.';
		}
		if ($event['type'] === '') $errors['type'] = 'Choose your event type.';
		if (DJP_Settings::get('f_venue') && DJP_Settings::get('f_address_req') && $event['address'] === '') $errors['address'] = 'Enter the event address.';
		$items = self::items($p['items'] ?? []);
		if (!$items) $errors['items'] = 'Choose at least one package, service or add-on.';
		if (!$errors && class_exists('DJP_Security') && DJP_Security::spam('booking', $client['first'] . ' ' . $client['last'] . "\n" . $event['venue'] . "\n" . $event['notes'], $client['email'])) {
			return new WP_Error('djp_spam', 'Sorry, your booking looks like spam to our filter. Please remove any links from the notes, or call us to book.', ['status' => 400]);
		}
		if ($errors) return new WP_Error('djp_invalid', reset($errors), ['status' => 422, 'fields' => $errors]);

		if ($needAccount) {
			$uid = DJP_Accounts::create_customer($client['first'], $client['last'], $client['email'], $client['phone'], $pass);
			if (is_wp_error($uid)) return new WP_Error($uid->get_error_code(), $uid->get_error_message(), ['status' => 422, 'fields' => ['password' => 1]]);
			DJP_Accounts::log_in($uid, true);
		}
		$id = DJP_Bookings::create(['client' => $client, 'event' => $event, 'items' => $items, 'opts' => ['newclient' => !empty($p['newclient'])], 'source' => 'online']);
		if (is_wp_error($id)) return new WP_Error($id->get_error_code(), $id->get_error_message(), ['status' => 422]);
		$b = DJP_Bookings::get($id);
		return ['ok' => true, 'number' => $b['number'], 'total' => $b['quote']['total'], 'deposit' => $b['quote']['deposit'], 'invoice' => DJP_Bookings::invoice_url($b), 'account' => is_user_logged_in() ? djp_account_url() : ''];
	}
}
