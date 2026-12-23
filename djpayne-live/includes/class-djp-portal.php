<?php
if (!defined('ABSPATH')) exit;

/**
 * Customer self-service on /account/: add-ons & extra hours, change requests, cancel requests, song requests.
 * Each ability can be switched off in DJ Admin → Booking form (settings cd_*); cd_lock_days closes
 * changes, add-ons and cancel requests that many days before the event.
 * Booking data: $d['requests'] = [[id,type,t,msg,fields,status,reply,by,rt]], $d['songs'] = [must,dont,moments,updated].
 */
class DJP_Portal {

	public static function init() {
		add_action('rest_api_init', [__CLASS__, 'routes']);
	}

	public static function perms() {
		$s = DJP_Settings::all();
		return [
			'addons' => !empty($s['cd_addons']), 'changes' => !empty($s['cd_changes']), 'cancel' => !empty($s['cd_cancel']),
			'songs' => !empty($s['cd_songs']), 'payments' => !empty($s['cd_payments']), 'lock_days' => max(0, (int) $s['cd_lock_days']),
		];
	}

	/** Days from today to the event (null when no date). */
	public static function days_left($b) {
		$d = $b['event']['date'] ?? '';
		if (!$d) return null;
		return (int) floor((strtotime($d . ' 00:00') - strtotime(wp_date('Y-m-d') . ' 00:00')) / DAY_IN_SECONDS);
	}
	/** Changes / add-ons / cancel are closed (too close, past, or cancelled). */
	public static function locked($b) {
		if ($b['status'] === 'cancelled') return true;
		$left = self::days_left($b);
		if ($left === null) return false;
		return $left < max(0, self::perms()['lock_days']) || $left < 0;
	}
	public static function songs_open($b) {
		$left = self::days_left($b);
		return $b['status'] !== 'cancelled' && ($left === null || $left >= 0);
	}
	public static function open_request($b, $type) {
		foreach ((array) ($b['requests'] ?? []) as $r) if ($r['type'] === $type && $r['status'] === 'open') return $r;
		return null;
	}

	/** Hours currently on each booked item (from the saved invoice lines). */
	private static function line_hours($b) {
		$h = [];
		foreach ($b['quote']['lines'] as $l) if (!empty($l['ref']) && isset($l['hours']) && !isset($h[$l['ref']])) $h[$l['ref']] = (float) $l['hours'];
		return $h;
	}

	/** Data the dashboard script needs for one booking. */
	public static function client_data($b) {
		$cat = [];
		foreach (DJP_Catalog::items() as $c) $cat[(int) $c['id']] = $c;
		$lh = self::line_hours($b);
		$items = []; $pkg = null;
		foreach ((array) $b['items'] as $it) {
			$id = (int) $it['id']; if (!isset($cat[$id])) continue;
			$c = $cat[$id];
			$row = ['id' => $id, 'qty' => (int) ($it['qty'] ?? 1), 'hours' => isset($it['hours']) ? (float) $it['hours'] : ($lh[$id] ?? null), 'kind' => $c['kind'], 'unit' => $c['unit'], 'title' => $c['title']];
			if ($c['kind'] === 'package') $pkg = $row + ['included' => (float) $c['included_hours'], 'extra_hour' => (float) $c['extra_hour'], 'extra_label' => djp_money($c['extra_hour'])];
			$items[] = $row;
		}
		$songs = (array) ($b['songs'] ?? []);
		return [
			'id' => $b['id'], 'number' => $b['number'], 'type' => $b['event']['type'] ?? 'Event', 'date' => $b['event']['date'] ?? '', 'start' => $b['event']['start'] ?? '', 'end' => $b['event']['end'] ?? '', 'end_date' => DJP_Bookings::end_date($b['event']), 'when' => DJP_Bookings::when($b['event']), 'name' => $b['event']['name'] ?? '',
			'status' => $b['status'], 'locked' => self::locked($b), 'songsOpen' => self::songs_open($b), 'daysLeft' => self::days_left($b),
			'items' => $items, 'pkg' => $pkg,
			'total' => djp_money($b['quote']['total']), 'balance' => djp_money($b['balance']),
			'songs' => ['must' => $songs['must'] ?? '', 'dont' => $songs['dont'] ?? '', 'moments' => $songs['moments'] ?? ''],
			'openChange' => (bool) self::open_request($b, 'change'), 'openCancel' => (bool) self::open_request($b, 'cancel'),
		];
	}

	/** Services and add-ons a customer can add. */
	public static function addable() {
		$out = [];
		foreach (DJP_Catalog::items() as $c) {
			if ($c['kind'] === 'package') continue;
			$out[] = ['id' => (int) $c['id'], 'title' => $c['title'], 'kind' => $c['kind'], 'unit' => $c['unit'], 'min_hours' => max(1, (float) $c['min_hours']), 'max_qty' => (int) $c['max_qty'], 'price' => DJP_Catalog::price_label($c), 'image' => $c['image'], 'short' => $c['short'], 'cat' => !empty($c['parent']) ? $c['parent'] : ($c['cat'] ?? '')];
		}
		return $out;
	}

	/* ===================== REST ===================== */
	public static function routes() {
		$cust = 'is_user_logged_in';
		foreach (['addons' => 'addons', 'request' => 'request', 'songs' => 'songs', 'delete' => 'delete'] as $path => $cb) {
			register_rest_route('djp/v1', '/account/booking/(?P<id>\d+)/' . $path, ['methods' => 'POST', 'callback' => [__CLASS__, $cb], 'permission_callback' => $cust]);
		}
		register_rest_route('djp/v1', '/admin/booking/(?P<id>\d+)/request', ['methods' => 'POST', 'callback' => [__CLASS__, 'decide'], 'permission_callback' => function () { return djp_is_staff(); }]);
		register_rest_route('djp/v1', '/admin/booking/(?P<id>\d+)/songs', ['methods' => 'POST', 'callback' => [__CLASS__, 'songs'], 'permission_callback' => function () { return djp_is_staff(); }]);
	}

	private static function err($m, $s = 422) { return new WP_Error('djp_portal', $m, ['status' => $s]); }

	/** The booking, if the logged-in customer owns it. */
	private static function mine(WP_REST_Request $r) {
		$id = (int) $r['id'];
		$b = DJP_Bookings::get($id);
		if (!$b || (int) get_post_meta($id, '_djp_user', true) !== get_current_user_id()) return self::err('Booking not found.', 404);
		return $b;
	}
	private static function lock_msg($b) {
		if ($b['status'] === 'cancelled') return 'This booking is cancelled.';
		$days = self::perms()['lock_days'];
		return 'Online changes close ' . ($days ? $days . ' day' . ($days === 1 ? '' : 's') . ' before' : 'on the day of') . ' your event — please call us at ' . DJP_Settings::get('business_phone') . '.';
	}

	/** Add services/add-ons or hours. preview=1 returns the new price without saving. */
	/** Customer deletes an invoice: no payment → cancelled + removed from their list; paid in full → removed from their list. */
	public static function delete(WP_REST_Request $r) {
		$b = self::mine($r); if (is_wp_error($b)) return $b;
		if (!DJP_Bookings::can_delete($b)) return self::err(DJP_Bookings::delete_block_reason($b), 403);
		$id = (int) $b['id'];
		if ((float) $b['paid'] <= 0.004) {
			if ($b['status'] !== 'cancelled') { DJP_Bookings::set_status($id, 'cancelled'); DJP_Emails::notify_dj($id, 'Customer cancelled & deleted an unpaid invoice'); }
			DJP_Bookings::log($id, 'Customer deleted this unpaid invoice from their account');
			$msg = 'Invoice ' . $b['number'] . ' was cancelled and deleted.';
		} else {
			DJP_Bookings::log($id, 'Customer removed this paid invoice from their account (kept in your records)');
			$msg = 'Invoice ' . $b['number'] . ' was removed from your list. Your receipt is still in your email.';
		}
		update_post_meta($id, '_djp_cust_hidden', 1);
		return ['ok' => true, 'message' => $msg];
	}

	public static function addons(WP_REST_Request $r) {
		$b = self::mine($r); if (is_wp_error($b)) return $b;
		if (!self::perms()['addons']) return self::err('Adding to bookings online is switched off — please call us.', 403);
		if (self::locked($b)) return self::err(self::lock_msg($b), 403);
		if ((float) $b['balance'] <= 0.004 && (float) $b['paid'] > 0) return self::err('This invoice is paid in full — please call us to add more to it.', 403);
		$p = $r->get_json_params();
		$cat = [];
		foreach (DJP_Catalog::items() as $c) $cat[(int) $c['id']] = $c;
		$lh = self::line_hours($b);
		$items = array_values((array) $b['items']);
		$idx = [];
		foreach ($items as $i => $it) { $idx[(int) $it['id']] = $i; if (!isset($it['hours']) && isset($lh[(int) $it['id']])) $items[$i]['hours'] = $lh[(int) $it['id']]; }
		$added = [];
		foreach ((array) ($p['add'] ?? []) as $a) {
			$id = (int) ($a['id'] ?? 0);
			if (!isset($cat[$id]) || $cat[$id]['kind'] === 'package') continue;
			$c = $cat[$id];
			$qty = max(1, min((int) ($a['qty'] ?? 1), $c['max_qty']));
			$hrs = $c['unit'] === 'hour' ? DJP_Pricing::clamp_hours($c, (float) ($a['hours'] ?? 0)) : null;
			if (isset($idx[$id])) {
				$cur = $items[$idx[$id]];
				if ($c['unit'] === 'hour') { if ($hrs > (float) ($cur['hours'] ?? 0)) { $items[$idx[$id]]['hours'] = $hrs; $added[] = $c['title'] . ' → ' . DJP_Pricing::num($hrs) . ' hrs'; } }
				elseif ($qty > (int) ($cur['qty'] ?? 1)) { $items[$idx[$id]]['qty'] = $qty; $added[] = $c['title'] . ' × ' . $qty; }
			} else {
				$row = ['id' => $id, 'qty' => $qty]; if ($hrs !== null) $row['hours'] = $hrs;
				$items[] = $row; $idx[$id] = count($items) - 1;
				$added[] = $c['title'] . ($hrs !== null ? ' (' . DJP_Pricing::num($hrs) . ' hrs)' : ($qty > 1 ? ' × ' . $qty : ''));
			}
		}
		$ph = isset($p['pkg_hours']) ? (int) $p['pkg_hours'] : 0;
		if ($ph > 0) foreach ($items as $i => $it) {
			$c = $cat[(int) $it['id']] ?? null;
			if ($c && $c['kind'] === 'package') {
				$cur = (float) ($it['hours'] ?? max($lh[(int) $it['id']] ?? 0, $c['included_hours']));
				$new = DJP_Pricing::clamp_hours($c, $ph);
				if ($new > $cur) { $items[$i]['hours'] = $new; $added[] = $c['title'] . ' → ' . DJP_Pricing::num($new) . ' hrs'; }
			}
		}
		$hours = (float) ($b['event']['hours'] ?? 0);
		$q = DJP_Pricing::quote($items, $hours, (array) $b['opts']);
		$more = round($q['total'] - $b['quote']['total'], 2);
		$out = ['total' => djp_money($q['total']), 'more' => djp_money(max(0, $more)), 'balance' => djp_money(max(0, $q['total'] - $b['paid'])), 'changes' => $added, 'moreRaw' => $more];
		if (!empty($p['preview'])) return $out;
		if (!$added || $more <= 0) return self::err('Choose something to add first.');
		DJP_Bookings::reprice($b['id'], $items, $hours, (array) $b['opts']);
		DJP_Bookings::log($b['id'], 'Customer added: ' . implode(', ', $added) . ' (+' . djp_money($more) . ')');
		$nb = DJP_Bookings::get($b['id']);
		DJP_Emails::send_invoice($b['id']);
		self::tell_dj($nb, 'Customer added to their booking', esc_html(implode(', ', $added)) . '<br>New total ' . esc_html(djp_money($nb['quote']['total'])) . ' · balance ' . esc_html(djp_money($nb['balance'])));
		return $out + ['ok' => true, 'message' => 'Added! Your invoice is updated — new balance ' . djp_money($nb['balance']) . '.'];
	}

	/** Change request or cancel request. */
	public static function request(WP_REST_Request $r) {
		$b = self::mine($r); if (is_wp_error($b)) return $b;
		$p = $r->get_json_params();
		$type = ($p['type'] ?? '') === 'cancel' ? 'cancel' : 'change';
		$perm = self::perms();
		if ($type === 'change' && !$perm['changes']) return self::err('Change requests are switched off — please call us.', 403);
		if ($type === 'cancel' && !$perm['cancel']) return self::err('Cancel requests are switched off — please call us.', 403);
		if (self::locked($b)) return self::err(self::lock_msg($b), 403);
		if (self::open_request($b, $type)) return self::err('You already sent a ' . ($type === 'cancel' ? 'cancel request' : 'change request') . ' for this booking — we\'ll reply soon.');
		$msg = sanitize_textarea_field(wp_unslash($p['msg'] ?? ''));
		$fields = [];
		if ($type === 'change') {
			foreach (['date', 'start', 'end'] as $k) {
				$v = sanitize_text_field($p[$k] ?? '');
				if ($v !== '' && $v !== ($b['event'][$k] ?? '')) $fields[$k] = $v;
			}
			if (isset($fields['date'])) {
				if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fields['date'])) return self::err('Choose a valid date.');
				if ($fields['date'] < DJP_REST::public_settings()['min_date']) return self::err('That date is too soon to book online — please call us.');
				if (in_array($fields['date'], DJP_Bookings::full_dates(), true)) return self::err('Sorry, that date is fully booked. Please choose another date.');
			}
			foreach (['start', 'end'] as $k) if (isset($fields[$k]) && !preg_match('/^\d{1,2}:\d{2}$/', $fields[$k])) return self::err('Choose a valid time.');
			if (!$fields && strlen(trim($msg)) < 3) return self::err('Tell us what you\'d like to change.');
		} elseif (strlen(trim($msg)) < 3) return self::err('Please tell us why you need to cancel.');
		$d = get_post_meta($b['id'], '_djp', true);
		$d['requests'] = (array) ($d['requests'] ?? []);
		$d['requests'][] = ['id' => wp_generate_password(8, false, false), 'type' => $type, 't' => time(), 'msg' => $msg, 'fields' => $fields, 'status' => 'open', 'reply' => '', 'by' => '', 'rt' => 0];
		$d['log'][] = ['t' => time(), 'm' => $type === 'cancel' ? 'Customer asked to cancel' : 'Customer asked for a change'];
		update_post_meta($b['id'], '_djp', $d);
		update_post_meta($b['id'], '_djp_req_open', 1);
		$nb = DJP_Bookings::get($b['id']);
		$lines = [];
		foreach ($fields as $k => $v) $lines[] = ucfirst($k) . ': ' . esc_html($b['event'][$k] ?? '—') . ' → <strong>' . esc_html($v) . '</strong>';
		if ($msg !== '') $lines[] = '“' . nl2br(esc_html($msg)) . '”';
		self::tell_dj($nb, $type === 'cancel' ? 'Cancel request' : 'Change request', implode('<br>', $lines));
		return ['ok' => true, 'message' => 'Request sent — we\'ll review it and reply by email.'];
	}

	/** Song requests (customer before the event day; staff anytime). */
	public static function songs(WP_REST_Request $r) {
		$staff = strpos($r->get_route(), '/admin/') !== false;
		if ($staff) { $b = DJP_Bookings::get((int) $r['id']); if (!$b || DJP_Issuers::blocked($b)) return self::err('Booking not found.', 404); }
		else {
			$b = self::mine($r); if (is_wp_error($b)) return $b;
			if (!self::perms()['songs']) return self::err('Song requests are switched off.', 403);
			if (!self::songs_open($b)) return self::err('Song requests are closed for this booking.', 403);
		}
		$p = $r->get_json_params();
		$cl = function ($k) use ($p) { return mb_substr(sanitize_textarea_field(wp_unslash($p[$k] ?? '')), 0, 3000); };
		$d = get_post_meta($b['id'], '_djp', true);
		$first = empty($d['songs']);
		$d['songs'] = ['must' => $cl('must'), 'dont' => $cl('dont'), 'moments' => $cl('moments'), 'updated' => time()];
		$d['log'][] = ['t' => time(), 'm' => $staff ? 'Song requests edited by staff' : 'Customer updated song requests'];
		update_post_meta($b['id'], '_djp', $d);
		if (!$staff && $first) self::tell_dj(DJP_Bookings::get($b['id']), 'Song requests added', 'Open the booking in DJ Admin to see the list.');
		return ['ok' => true, 'message' => 'Song requests saved.'];
	}

	/** Staff approve / decline a request. */
	public static function decide(WP_REST_Request $r) {
		$id = (int) $r['id'];
		$d = get_post_meta($id, '_djp', true);
		if (!is_array($d) || DJP_Issuers::blocked($d)) return self::err('Booking not found.', 404);
		$p = $r->get_json_params();
		$rid = sanitize_text_field($p['rid'] ?? '');
		$ok = ($p['decision'] ?? '') === 'approve';
		$reply = sanitize_textarea_field(wp_unslash($p['reply'] ?? ''));
		$who = wp_get_current_user()->display_name;
		$req = null;
		foreach ((array) ($d['requests'] ?? []) as $i => $q) if ($q['id'] === $rid) { $req = $q; $ri = $i; }
		if (!$req || $req['status'] !== 'open') return self::err('That request was already handled.');
		$d['requests'][$ri] = array_merge($req, ['status' => $ok ? 'approved' : 'declined', 'reply' => $reply, 'by' => $who, 'rt' => time()]);
		$d['log'][] = ['t' => time(), 'm' => ($req['type'] === 'cancel' ? 'Cancel request ' : 'Change request ') . ($ok ? 'approved' : 'declined') . ' by ' . $who];
		$open = false; foreach ($d['requests'] as $q) if ($q['status'] === 'open') $open = true;
		update_post_meta($id, '_djp', $d);
		update_post_meta($id, '_djp_req_open', $open ? 1 : 0);
		if ($ok && $req['type'] === 'change' && !empty($req['fields'])) {
			$b = DJP_Bookings::get($id);
			$ev = array_merge($b['event'], $req['fields']);
			$ev['end_date'] = ''; $ev['end_date'] = DJP_Bookings::end_date($ev);
			$hours = DJP_Pricing::span($ev['date'] ?? '', $ev['start'] ?? '', $ev['end_date'], $ev['end'] ?? '') ?: (float) ($b['event']['hours'] ?? 0);
			$ev['hours'] = $hours;
			$b2 = get_post_meta($id, '_djp', true);
			$b2['event'] = $ev;
			update_post_meta($id, '_djp', $b2);
			update_post_meta($id, '_djp_date', $ev['date'] ?? '');
			DJP_Bookings::reprice($id, (array) $b2['items'], $hours, (array) $b2['opts']);
		}
		if ($ok && $req['type'] === 'cancel') DJP_Bookings::set_status($id, 'cancelled');
		$nb = DJP_Bookings::get($id);
		$s = DJP_Settings::all();
		$what = $req['type'] === 'cancel' ? 'cancel request' : 'change request';
		$intro = sprintf('Hi %s,<br><br>Your %s for invoice <strong>%s</strong> was <strong>%s</strong>.', esc_html($nb['client']['first'] ?? ''), $what, esc_html($nb['number']), $ok ? 'approved' : 'declined');
		if ($ok && $req['type'] === 'change' && !empty($req['fields'])) $intro .= ' Your booking now shows the new details.';
		if ($ok && $req['type'] === 'cancel') $intro .= ' Your booking is cancelled.';
		if ($reply !== '') $intro .= '<br><br><em>' . nl2br(esc_html($reply)) . '</em>';
		DJP_Emails::mail($nb['client']['email'] ?? '', sprintf('%s · Your %s was %s', $s['business_name'], $what, $ok ? 'approved' : 'declined'), DJP_Emails::wrap($nb, $intro, 'Open my account', djp_account_url()));
		return ['ok' => true];
	}

	private static function tell_dj($b, $what, $html) {
		$to = DJP_Settings::get('notify_email');
		if (!$b || !$to) return;
		$intro = sprintf('<strong>%s</strong> — %s %s · %s on %s<br><br>%s', esc_html($what), esc_html($b['client']['first'] ?? ''), esc_html($b['client']['last'] ?? ''), esc_html($b['event']['type'] ?? ''), esc_html($b['event']['date'] ?? ''), $html);
		DJP_Emails::mail($to, sprintf('[%s] %s', $b['number'], $what), DJP_Emails::wrap($b, $intro, 'Open in DJ Admin', DJP_FrontAdmin::url() . '#bookings'));
	}
}
DJP_Portal::init();
