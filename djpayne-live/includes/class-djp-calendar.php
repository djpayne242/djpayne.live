<?php
if (!defined('ABSPATH')) exit;

/**
 * Public availability calendar — [djp_calendar].
 * Guests only see dates and time slots, never names, events or prices:
 *  red    = booked (a deposit or full payment) or a day you blocked
 *  yellow = held by an invoice that isn't paid yet
 *  green  = open
 */
class DJP_Calendar {
	public static function init() {
		add_shortcode('djp_calendar', [__CLASS__, 'shortcode']);
		add_action('init', function () {
			wp_register_style('djp-calendar', DJP_URL . 'assets/calendar.css', [], DJP_VERSION);
			wp_register_script('djp-calendar', DJP_URL . 'assets/calendar.js', [], DJP_VERSION, true);
		});
		add_action('rest_api_init', function () {
			register_rest_route('djp/v1', '/calendar', ['methods' => 'GET', 'callback' => [__CLASS__, 'rest'], 'permission_callback' => '__return_true',
				'args' => ['month' => ['type' => 'string', 'required' => false]]]);
		});
		// any booking change → fresh calendar
		foreach (['djp_booking_created', 'djp_payment_added'] as $h) add_action($h, [__CLASS__, 'flush']);
		add_action('updated_post_meta', function ($mid, $pid, $key) { if (in_array($key, ['_djp_status', '_djp_date', '_djp'], true)) self::flush(); }, 10, 3);
		add_action('trashed_post', [__CLASS__, 'flush']);
		add_action('update_option_djp_blocked_dates', [__CLASS__, 'flush']);
	}
	public static function flush() { delete_transient('djp_cal_v1'); }

	private static function t12($t) { return $t ? date_i18n('g:i A', strtotime('2000-01-01 ' . $t)) : ''; }

	/** All future slots by date (cached 10 min). Only times and a state — nothing private. */
	public static function data() {
		$c = get_transient('djp_cal_v1');
		if (is_array($c)) return $c;
		$today = wp_date('Y-m-d');
		$ids = get_posts(['post_type' => DJP_Bookings::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'publish',
			'meta_query' => [['key' => '_djp_date', 'value' => $today, 'compare' => '>='], ['key' => '_djp_status', 'value' => ['unpaid', 'deposit', 'paid'], 'compare' => 'IN'], ['key' => '_djp_issuer', 'compare' => 'NOT EXISTS']]]);
		$days = [];
		foreach ($ids as $id) {
			$b = DJP_Bookings::get($id);
			if (!$b || $b['status'] === 'cancelled' || empty($b['event']['date']) || !empty($b['issuer'])) continue;
			$d = $b['event']['date'];
			$ed = DJP_Bookings::end_date($b['event']);
			$days[$d][] = ['from' => self::t12($b['event']['start'] ?? ''), 'to' => self::t12($b['event']['end'] ?? '') . ($ed && $ed !== $d ? ' (' . date_i18n('D, M j', strtotime($ed . ' 12:00')) . ')' : ''), 's' => $b['status'] === 'unpaid' ? 'pending' : 'booked', 'k' => $b['event']['start'] ?? ''];
		}
		foreach ($days as &$list) { usort($list, function ($a, $b) { return strcmp($a['k'], $b['k']); }); foreach ($list as &$x) unset($x['k']); unset($x); }
		unset($list);
		$blocked = array_values(array_filter(array_map('trim', explode("\n", (string) get_option('djp_blocked_dates', ''))), function ($d) use ($today) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && $d >= $today; }));
		$out = ['days' => $days, 'blocked' => $blocked, 'full' => DJP_Bookings::full_dates()];
		set_transient('djp_cal_v1', $out, 10 * MINUTE_IN_SECONDS);
		return $out;
	}

	public static function rest(WP_REST_Request $r) {
		$m = preg_match('/^\d{4}-\d{2}$/', (string) $r['month']) ? $r['month'] : wp_date('Y-m');
		$d = self::data();
		$days = [];
		foreach ($d['days'] as $date => $slots) if (strpos($date, $m) === 0) $days[$date] = $slots;
		$res = rest_ensure_response(['month' => $m, 'days' => (object) $days, 'blocked' => array_values(array_filter($d['blocked'], function ($x) use ($m) { return strpos($x, $m) === 0; })), 'full' => array_values(array_filter($d['full'], function ($x) use ($m) { return strpos($x, $m) === 0; }))]);
		$res->header('Cache-Control', 'public, max-age=120');
		return $res;
	}

	public static function shortcode($atts = []) {
		$a = shortcode_atts(['months' => 12, 'book' => 1], $atts);
		wp_enqueue_style('djp-calendar');
		wp_enqueue_script('djp-calendar');
		$s = DJP_REST::public_settings();
		$first = self::data();
		$m = wp_date('Y-m');
		$cfg = [
			'rest' => esc_url_raw(rest_url('djp/v1/calendar')), 'today' => wp_date('Y-m-d'), 'minDate' => $s['min_date'], 'months' => max(1, min(24, (int) $a['months'])),
			'book' => $a['book'] ? (function_exists('djl_book_url') ? djl_book_url() : home_url('/book/')) : '', 'perDay' => max(1, (int) DJP_Settings::get('per_day')),
			'phone' => DJP_Settings::get('business_phone'),
			'first' => ['month' => $m, 'days' => (object) array_filter($first['days'], function ($k) use ($m) { return strpos($k, $m) === 0; }, ARRAY_FILTER_USE_KEY), 'blocked' => $first['blocked'], 'full' => $first['full']],
		];
		return '<div class="djp-cal" data-cfg="' . esc_attr(wp_json_encode($cfg)) . '"><div class="djp-cal-load">Loading availability…</div>'
			. '<noscript><p>Call ' . esc_html($cfg['phone']) . ' to check a date.</p></noscript></div>';
	}
}
