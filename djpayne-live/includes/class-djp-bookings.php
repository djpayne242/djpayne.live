<?php
if (!defined('ABSPATH')) exit;

/**
 * Bookings = invoices. Stored as private posts (djp_booking) with one data array in meta _djp.
 * status: unpaid | deposit (part paid) | paid | cancelled
 */
class DJP_Bookings {
	const PT = 'djp_booking';

	public static function init() {
		add_action('init', [__CLASS__, 'register']);
	}

	public static function register() {
		register_post_type(self::PT, ['public' => false, 'show_ui' => false, 'label' => 'Bookings', 'supports' => ['title']]);
	}

	/** ["Y-m-d H:i", "Y-m-d H:i"] for an event (whole day when it has no times), or null without a date. */
	public static function interval($e) {
		$d = $e['date'] ?? '';
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return null;
		$hm = function ($t) { return preg_match('/^(\d{1,2}):(\d{2})$/', (string) $t, $m) ? sprintf('%02d:%s', $m[1], $m[2]) : ''; };
		$st = $hm($e['start'] ?? ''); $en = $hm($e['end'] ?? '');
		if ($st === '' || $en === '') return [$d . ' 00:00', gmdate('Y-m-d', strtotime(self::end_date($e) . ' 12:00 UTC') + DAY_IN_SECONDS) . ' 00:00'];
		return [$d . ' ' . $st, self::end_date($e) . ' ' . $en];
	}
	private static $busy = null;
	/** Your active bookings from a few days ago on (not cancelled, not invoices made for others). */
	public static function busy($fresh = false) {
		if (self::$busy !== null && !$fresh) return self::$busy;
		$from = wp_date('Y-m-d', time() - 4 * DAY_IN_SECONDS);
		$ids = get_posts(['post_type' => self::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'publish',
			'meta_query' => [['key' => '_djp_date', 'value' => $from, 'compare' => '>='], ['key' => '_djp_status', 'value' => ['unpaid', 'deposit', 'paid'], 'compare' => 'IN'], ['key' => '_djp_issuer', 'compare' => 'NOT EXISTS']]]);
		$out = [];
		foreach ($ids as $id) {
			$b = self::get($id);
			if (!$b || $b['status'] === 'cancelled' || !empty($b['issuer'])) continue;
			$iv = self::interval($b['event']);
			if ($iv) $out[] = ['id' => (int) $id, 's' => $iv[0], 'e' => $iv[1]];
		}
		return self::$busy = $out;
	}
	/** Bookings whose time overlaps this event (end exactly at the next start is fine). */
	public static function conflicts($e, $exclude = 0) {
		$iv = self::interval($e);
		if (!$iv) return [];
		$out = [];
		foreach (self::busy() as $x) {
			if ($x['id'] === (int) $exclude) continue;
			if ($iv[0] < $x['e'] && $x['s'] < $iv[1]) {
				$b = self::get($x['id']);
				$out[] = ['id' => $x['id'], 'number' => $b['number'], 'name' => trim(($b['client']['first'] ?? '') . ' ' . ($b['client']['last'] ?? '')), 'phone' => $b['client']['phone'] ?? '', 'when' => self::when($b['event']), 'type' => $b['event']['type'] ?? '', 'event_name' => $b['event']['name'] ?? '', 'venue' => trim(implode(', ', array_filter([$b['event']['venue'] ?? '', $b['event']['city'] ?? ''])), ', '), 'status' => self::status_label($b['status'])];
			}
		}
		return $out;
	}

	/** End date of an event: saved one, else the start date (or the next day when the end time is earlier than the start). */
	public static function end_date($e) {
		$d = $e['date'] ?? '';
		if (!empty($e['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $e['end_date'])) return $e['end_date'];
		if (!$d) return '';
		if (!empty($e['start']) && !empty($e['end']) && strcmp(str_pad($e['end'], 5, '0', STR_PAD_LEFT), str_pad($e['start'], 5, '0', STR_PAD_LEFT)) <= 0) return gmdate('Y-m-d', strtotime($d . ' 12:00 UTC') + DAY_IN_SECONDS);
		return $d;
	}
	/** "Sat, Aug 14, 2027 · 11:00 PM – 2:00 AM (ends Sun, Aug 15)" */
	public static function when($e, $long = false) {
		$t = function ($x) { return $x ? date_i18n('g:i A', strtotime('2000-01-01 ' . $x)) : ''; };
		$d = $e['date'] ?? ''; $ed = self::end_date($e);
		$out = $d ? date_i18n($long ? 'l, F j, Y' : 'D, M j, Y', strtotime($d . ' 12:00')) : '';
		if (!empty($e['start'])) {
			$out .= ($out ? ' · ' : '') . $t($e['start']) . (!empty($e['end']) ? ' – ' . $t($e['end']) : '');
			if ($d && $ed && $ed !== $d) $out .= ' (ends ' . date_i18n(substr($ed, 0, 4) !== substr($d, 0, 4) ? 'D, M j, Y' : 'D, M j', strtotime($ed . ' 12:00')) . ')';
		} elseif ($d && $ed && $ed !== $d) $out .= ' – ' . date_i18n($long ? 'l, F j, Y' : 'D, M j, Y', strtotime($ed . ' 12:00'));
		return $out;
	}

	public static function next_number($prefix = '') {
		$own = !$prefix;
		$prefix = $prefix ?: (DJP_Settings::get('invoice_prefix') ?: 'DJP');
		$year = wp_date('Y');
		$key = $own ? 'djp_seq_' . $year : 'djp_seq_' . strtolower($prefix) . '_' . $year;
		$n = (int) get_option($key, 0) + 1;
		update_option($key, $n, false);
		return sprintf('%s-%s-%04d', $prefix, $year, $n);
	}

	/** Create a booking + invoice. $d: client[], event[], items[], opts[], source */
	public static function create($d) {
		$d['event']['end_date'] = self::end_date($d['event']);
		$hours = DJP_Pricing::span($d['event']['date'] ?? '', $d['event']['start'] ?? '', $d['event']['end_date'], $d['event']['end'] ?? '');
		if (!empty($d['event']['hours'])) $hours = (float) $d['event']['hours'];
		$quote = DJP_Pricing::quote($d['items'] ?? [], $hours, $d['opts'] ?? []);
		if (empty($quote['lines'])) return new WP_Error('djp_empty', 'Please choose at least one package, service or add-on.');
		$iss = !empty($d['issuer']) && class_exists('DJP_Issuers') ? DJP_Issuers::get($d['issuer']) : null;
		$number = self::next_number($iss ? $iss['prefix'] : '');
		$data = [
			'number' => $number,
			'key' => wp_generate_password(24, false, false),
			'created' => time(),
			'source' => $d['source'] ?? 'online',
			'send_now' => !empty($d['send_now']),
			'status' => 'unpaid',
			'client' => $d['client'],
			'event' => array_merge($d['event'], ['hours' => $hours]),
			'items' => array_values($d['items'] ?? []),
			'opts' => $d['opts'] ?? [],
			'quote' => $quote,
			'paid' => 0,
			'payments' => [],
			'due' => $d['due'] ?? (!empty($d['event']['date']) ? min(strtotime($d['event']['date']), time() + DAY_IN_SECONDS * (int) DJP_Settings::get('due_days')) : time() + DAY_IN_SECONDS * (int) DJP_Settings::get('due_days')),
			'notes_admin' => $d['notes_admin'] ?? '',
			'log' => [['t' => time(), 'm' => ($d['source'] ?? 'online') === 'admin' ? ($iss ? 'Invoice created by staff for ' . $iss['name'] : 'Invoice created by staff') : 'Booked online']],
		];
		if ($iss) { $data['issuer'] = $d['issuer']; $data['issuer_snap'] = $iss; }
		if (!empty($d['bank']) && is_array($d['bank'])) $data['bank'] = $d['bank'];
		$id = wp_insert_post([
			'post_type' => self::PT, 'post_status' => 'publish',
			'post_title' => $number . ' — ' . trim(($d['client']['first'] ?? '') . ' ' . ($d['client']['last'] ?? '')),
		], true);
		if (is_wp_error($id)) return $id;
		update_post_meta($id, '_djp', $data);
		update_post_meta($id, '_djp_key', $data['key']);
		update_post_meta($id, '_djp_date', $d['event']['date'] ?? '');
		update_post_meta($id, '_djp_status', 'unpaid');
		update_post_meta($id, '_djp_email', strtolower($d['client']['email'] ?? ''));
		if ($iss) update_post_meta($id, '_djp_issuer', $d['issuer']);
		do_action('djp_booking_created', $id, $data);
		return $id;
	}

	public static function get($id) {
		$d = get_post_meta($id, '_djp', true);
		if (!is_array($d)) return null;
		$d['id'] = (int) $id;
		$d['balance'] = round(max(0, $d['quote']['total'] - $d['paid']), 2);
		return $d;
	}

	public static function by_key($key) {
		if (!is_string($key) || strlen($key) < 16) return null;
		$ids = get_posts(['post_type' => self::PT, 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_djp_key', 'meta_value' => $key, 'post_status' => 'any']);
		return $ids ? self::get($ids[0]) : null;
	}

	public static function save($id, $d) {
		unset($d['id'], $d['balance']);
		update_post_meta($id, '_djp', $d);
		update_post_meta($id, '_djp_status', $d['status']);
		update_post_meta($id, '_djp_date', $d['event']['date'] ?? '');
	}

	public static function log($id, $msg) {
		$d = self::get($id);
		if (!$d) return;
		$d['log'][] = ['t' => time(), 'm' => $msg];
		self::save($id, $d);
	}

	/** Record a payment (card via WooCommerce, cash, bank transfer…). Idempotent by $ref. */
	public static function add_payment($id, $amount, $method, $ref = '', $order_id = 0) {
		$d = self::get($id);
		if (!$d || $amount <= 0) return false;
		if ($ref) foreach ($d['payments'] as $p) if (($p['ref'] ?? '') === $ref) return false;
		$d['payments'][] = ['amount' => round((float) $amount, 2), 'method' => $method, 'ref' => $ref, 'order_id' => (int) $order_id, 't' => time()];
		$d['paid'] = round(array_sum(array_column($d['payments'], 'amount')), 2);
		$was = $d['status'];
		if ($d['status'] !== 'cancelled') $d['status'] = $d['paid'] + 0.009 >= $d['quote']['total'] ? 'paid' : 'deposit';
		$d['log'][] = ['t' => time(), 'm' => sprintf('Payment received: %s (%s)', djp_money($amount), $method)];
		self::save($id, $d);
		do_action('djp_payment_added', $id, $amount, $method, $was);
		return true;
	}

	public static function set_status($id, $status) {
		$d = self::get($id);
		if (!$d) return;
		$d['status'] = $status;
		$d['log'][] = ['t' => time(), 'm' => 'Status set to ' . $status];
		self::save($id, $d);
	}

	/** Re-price an existing invoice (admin edit). */
	public static function reprice($id, $items, $hours, $opts) {
		$d = self::get($id);
		if (!$d) return;
		$d['items'] = $items;
		$d['opts'] = $opts;
		$d['event']['hours'] = $hours;
		$d['quote'] = DJP_Pricing::quote($items, $hours, $opts);
		if ($d['status'] !== 'cancelled') $d['status'] = $d['paid'] <= 0 ? 'unpaid' : ($d['paid'] + 0.009 >= $d['quote']['total'] ? 'paid' : 'deposit');
		$d['log'][] = ['t' => time(), 'm' => 'Invoice updated'];
		self::save($id, $d);
	}

	/** Dates that are full (confirmed bookings with a payment reach the per-day limit). */
	public static function full_dates() {
		$per = max(1, (int) DJP_Settings::get('per_day'));
		$ids = get_posts(['post_type' => self::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any',
			'meta_query' => [['key' => '_djp_status', 'value' => ['deposit', 'paid'], 'compare' => 'IN'], ['key' => '_djp_date', 'value' => wp_date('Y-m-d'), 'compare' => '>='], ['key' => '_djp_issuer', 'compare' => 'NOT EXISTS']]]);
		$count = [];
		foreach ($ids as $id) { $dt = get_post_meta($id, '_djp_date', true); if ($dt) $count[$dt] = ($count[$dt] ?? 0) + 1; }
		$full = [];
		foreach ($count as $dt => $n) if ($n >= $per) $full[] = $dt;
		$blocked = array_filter(array_map('trim', explode("\n", (string) get_option('djp_blocked_dates', ''))));
		return array_values(array_unique(array_merge($full, $blocked)));
	}

	public static function status_label($s) {
		return ['unpaid' => 'Awaiting payment', 'deposit' => 'Deposit paid', 'paid' => 'Paid in full', 'cancelled' => 'Cancelled'][$s] ?? ucfirst($s);
	}

	/** An invoice can be deleted when nothing has been paid, or when it is paid in full — never while partly paid. */
	public static function can_delete($b) {
		$paid = (float) ($b['paid'] ?? 0);
		return $paid <= 0.004 || (float) $b['balance'] <= 0.004;
	}
	public static function delete_block_reason($b) {
		return self::can_delete($b) ? '' : 'This invoice has a payment of ' . djp_money($b['paid']) . ' — it can be deleted once it is paid in full.';
	}

	public static function invoice_url($d) {
		return home_url('/invoice/' . $d['key'] . '/');
	}
}
