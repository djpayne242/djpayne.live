<?php
if (!defined('ABSPATH')) exit;

/** Invoice / receipt emails to the client and booking alerts to the DJ. */
class DJP_Emails {
	/** Sender name while sending an email for someone else's invoice. */
	public static $as = '';

	public static function init_hooks() {
		add_action('djp_booking_created', [__CLASS__, 'on_created'], 20, 2);
		add_action('djp_payment_added', [__CLASS__, 'on_payment'], 20, 4);
	}

	public static function on_created($id, $data) {
		if (($data['source'] ?? '') === 'admin' && empty($data['send_now'])) return; // staff send manually
		self::send_invoice($id);
		self::notify_dj($id, 'New booking request');
	}

	public static function on_payment($id, $amount, $method, $was) {
		$b = DJP_Bookings::get($id);
		if (!$b) return;
		$other = DJP_Issuers::is_other($b);
		$v = DJP_Messages::vars($b, ['amount' => djp_money($amount), 'paid_line' => $b['status'] === 'paid' ? ($other ? 'Your invoice is now paid in full.' : 'Your invoice is now paid in full and your date is locked in.') : ($other ? 'Remaining balance: ' : 'Your date is secured. Remaining balance: ') . djp_money($b['balance']) . '.']);
		self::mail($b['client']['email'], DJP_Messages::fill(DJP_Messages::tpl('pay_subject', $b), $v), self::wrap($b, DJP_Messages::html(DJP_Messages::tpl('pay_body', $b), $v), DJP_Messages::fill(DJP_Messages::tpl('pay_btn', $b), $v)), $b);
		self::notify_dj($id, sprintf('Payment %s (%s)', djp_money($amount), $method));
	}

	public static function send_invoice($id) {
		$b = DJP_Bookings::get($id);
		if (!$b) return false;
		$v = DJP_Messages::vars($b);
		$ok = self::mail($b['client']['email'], DJP_Messages::fill(DJP_Messages::tpl('inv_subject', $b), $v), self::wrap($b, DJP_Messages::html(DJP_Messages::tpl('inv_body', $b), $v), DJP_Messages::fill(DJP_Messages::tpl('inv_btn', $b), $v)), $b);
		DJP_Bookings::log($id, $ok ? 'Invoice emailed to ' . $b['client']['email'] : 'Invoice email could not be sent');
		return $ok;
	}

	/** ⚠️ VIP alert to you when you accept a double booking. */
	public static function vip_double($id, $conflicts) {
		$b = DJP_Bookings::get($id);
		$s = DJP_Settings::all();
		$to = $s['notify_email'] ?: $s['business_email'];
		if (!$b || !is_email($to)) return false;
		$e = $b['event'];
		$row = function ($label, $x) {
			return '<tr><td style="padding:12px 14px;border:1px solid #f1c4c6;background:#fff">'
				. '<div style="font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#e31b23;font-weight:700">' . esc_html($label) . '</div>'
				. '<div style="font-size:16px;font-weight:700;margin-top:3px">' . esc_html($x['name']) . ' · ' . esc_html($x['number']) . '</div>'
				. ($x['event_name'] ? '<div style="font-weight:600">' . esc_html($x['event_name']) . '</div>' : '')
				. '<div>' . esc_html(trim($x['type'] . ' · ' . $x['when'], ' ·')) . '</div>'
				. ($x['venue'] ? '<div style="color:#555">' . esc_html($x['venue']) . '</div>' : '')
				. '<div style="color:#555">' . esc_html(trim($x['phone'] . ' · ' . $x['status'], ' ·')) . '</div></td></tr>';
		};
		$new = ['name' => trim($b['client']['first'] . ' ' . $b['client']['last']), 'number' => $b['number'], 'event_name' => $e['name'] ?? '', 'type' => $e['type'] ?? '', 'when' => DJP_Bookings::when($e), 'venue' => trim(implode(', ', array_filter([$e['venue'] ?? '', $e['city'] ?? ''])), ', '), 'phone' => $b['client']['phone'] ?? '', 'status' => DJP_Bookings::status_label($b['status'])];
		$rows = $row('New booking — accepted as a double booking', $new);
		foreach ($conflicts as $x) $rows .= $row('Overlaps with', $x);
		$link = class_exists('DJP_FrontAdmin') ? DJP_FrontAdmin::url() . '#bookings' : admin_url();
		$date = !empty($e['date']) ? date_i18n('D, M j, Y', strtotime($e['date'] . ' 12:00')) : '';
		$html = '<div style="background:#0d0d0f;padding:28px 12px;font-family:Helvetica,Arial,sans-serif"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden">'
			. '<tr><td style="background:linear-gradient(135deg,#e31b23,#7a0f14);background-color:#c4161d;padding:24px 28px;color:#fff">'
			. '<div style="font-size:12px;letter-spacing:4px;text-transform:uppercase;font-weight:700;color:#ffd700">★ VIP · Special attention required</div>'
			. '<div style="font-size:26px;font-weight:800;margin-top:6px">⚠️ Double booking — ' . esc_html($date) . '</div>'
			. '<div style="margin-top:6px;font-size:14px;opacity:.9">You accepted a booking whose time overlaps ' . count($conflicts) . ' other booking' . (count($conflicts) > 1 ? 's' : '') . '. Make sure you have cover — a second DJ, a host, or adjusted times.</div></td></tr>'
			. '<tr><td style="padding:22px 24px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;line-height:1.5;color:#222">' . $rows . '</table>'
			. '<p style="text-align:center;margin:24px 0 6px"><a href="' . esc_url($link) . '" style="background:#e31b23;color:#fff;text-decoration:none;padding:14px 28px;border-radius:999px;font-weight:700;display:inline-block">Open in DJ Admin</a></p></td></tr>'
			. '<tr><td style="padding:14px 24px;background:#faf8f4;color:#777;font-size:12px">' . esc_html($s['business_name']) . ' · internal alert — not sent to customers</td></tr></table></div>';
		$ok = self::mail($to, '⚠️ VIP — DOUBLE BOOKING on ' . $date . ' — special attention required (' . $b['number'] . ')', $html);
		DJP_Bookings::log($id, $ok ? 'VIP double-booking alert emailed to ' . $to : 'VIP double-booking alert could not be emailed');
		return $ok;
	}

	public static function notify_dj($id, $what) {
		$b = DJP_Bookings::get($id);
		$to = DJP_Settings::get('notify_email');
		if (!$b || !$to) return;
		$e = $b['event'];
		$intro = sprintf('<strong>%s</strong><br>%s %s · %s · %s<br>%s · %s · %s guests<br>%s',
			esc_html($what), esc_html($b['client']['first']), esc_html($b['client']['last']), esc_html($b['client']['email']), esc_html($b['client']['phone']),
			esc_html($e['type'] ?? ''), esc_html(DJP_Bookings::when($e)), '', esc_html($e['guests'] ?? '—'),
			esc_html(trim(($e['venue'] ?? '') . ' ' . ($e['address'] ?? '') . ' ' . ($e['city'] ?? ''))));
		$link = class_exists('DJP_FrontAdmin') ? DJP_FrontAdmin::url() . '#bookings' : admin_url('admin.php?page=djp-bookings&view=' . $id);
		self::mail($to, DJP_Messages::fill(DJP_Messages::get('alert_subject'), DJP_Messages::vars($b, ['what' => $what])), self::wrap($b, $intro, 'Open in DJ Admin', $link));
	}

	/** $for = the booking when this email goes to a customer — replies and sender name then follow who the invoice is from. */
	public static function mail($to, $subject, $html, $for = null) {
		if (!is_email($to)) return false;
		$br = DJP_Issuers::brand($for);
		$headers = ['Content-Type: text/html; charset=UTF-8'];
		if (is_email($br['email'])) $headers[] = 'Reply-To: ' . str_replace(['"', "\r", "\n"], '', $br['name']) . ' <' . $br['email'] . '>';
		self::$as = $br['own'] ? '' : $br['name'];
		$ok = wp_mail($to, $subject, $html, $headers);
		self::$as = '';
		return $ok;
	}

	/** "Pay by bank transfer" box for emails with a balance due. */
	public static function bank_html($b) {
		if (!class_exists('DJP_Bank') || ($b['status'] ?? '') === 'cancelled' || ($b['balance'] ?? 0) <= 0) return '';
		$bk = DJP_Issuers::brand($b);
		if (!$bk['accounts']) return '';
		$h = '<div style="margin-top:22px;padding:16px 18px;border:1px solid #eee;border-radius:10px;background:#faf8f4;font-size:13px;line-height:1.5"><div style="font-weight:700;font-size:14px;margin-bottom:6px">Pay by bank transfer</div>';
		foreach ($bk['accounts'] as $a) {
			$h .= '<div style="padding:8px 0;border-top:1px solid #eee"><b>' . esc_html($a['bank']) . '</b>' . ($a['branch'] ? ' · ' . esc_html($a['branch']) : '') . '<br>Account name: ' . esc_html($a['holder']) . '<br>Account #: <b>' . esc_html($a['number']) . '</b>' . ($a['transit'] ? ' · Branch #: ' . esc_html($a['transit']) : '') . ($a['type'] ? ' (' . esc_html($a['type']) . ')' : '') . ($a['swift'] ? '<br>SWIFT/BIC: ' . esc_html($a['swift']) : '') . '</div>';
		}
		if (!empty($bk['warn'])) $h .= '<div style="margin:8px 0 4px;padding:10px;border:2px solid #e31b23;border-radius:8px;color:#e31b23;font-weight:800;font-size:15px;text-align:center;letter-spacing:.03em">' . esc_html($bk['warn']) . '</div>';
		if ($bk['note']) $h .= '<div style="padding-top:8px;border-top:1px solid #eee;color:#555">' . esc_html(str_replace('{number}', $b['number'], $bk['note'])) . '</div>';
		return $h . '</div>';
	}

	public static function wrap($b, $intro, $btn, $link = null) {
		$br = DJP_Issuers::brand($b);
		$s = ['business_name' => $br['name'], 'business_phone' => $br['phone'], 'business_email' => $br['email']];
		$link = $link ?: DJP_Bookings::invoice_url($b);
		// Customer emails (no custom link): point account holders to their dashboard.
		$acct = ($br['own'] && func_num_args() < 4 && function_exists('djp_account_url') && get_user_by('email', $b['client']['email'] ?? '')) ? '<p style="text-align:center;margin:6px 0 0;font-size:13px;color:#777">See all your bookings, invoices and payments anytime in <a href="' . esc_url(djp_account_url()) . '" style="color:#e31b23">your account</a>.</p>' : '';
		$rows = '';
		foreach ($b['quote']['lines'] as $l) {
			$rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid #eee">' . esc_html($l['label']) . ($l['desc'] ? '<br><span style="color:#888;font-size:12px">' . esc_html($l['desc']) . '</span>' : '') . '</td><td style="padding:8px 0;border-bottom:1px solid #eee;text-align:right">' . esc_html(djp_money($l['total'])) . '</td></tr>';
		}
		foreach ($b['quote']['discounts'] as $dc) $rows .= '<tr><td style="padding:6px 0;color:#2f7d4f">' . esc_html($dc['label']) . '</td><td style="text-align:right;color:#2f7d4f">-' . esc_html(djp_money($dc['amount'])) . '</td></tr>';
		if ($b['quote']['tax'] > 0) $rows .= '<tr><td style="padding:6px 0">' . esc_html($b['quote']['tax_label']) . '</td><td style="text-align:right">' . esc_html(djp_money($b['quote']['tax'])) . '</td></tr>';
		$rows .= '<tr><td style="padding:10px 0;font-weight:700">Total</td><td style="text-align:right;font-weight:700">' . esc_html(djp_money($b['quote']['total'])) . '</td></tr>';
		if ($b['paid'] > 0) $rows .= '<tr><td style="padding:4px 0">Paid</td><td style="text-align:right">-' . esc_html(djp_money($b['paid'])) . '</td></tr><tr><td style="padding:4px 0;font-weight:700">Balance due</td><td style="text-align:right;font-weight:700">' . esc_html(djp_money($b['balance'])) . '</td></tr>';
		return '<div style="background:#0d0d0f;padding:32px 12px;font-family:Helvetica,Arial,sans-serif"><table role="presentation" style="max-width:560px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden" width="100%" cellpadding="0" cellspacing="0">'
			. '<tr><td style="background:#111;padding:26px 30px;color:#ff3b41;font-size:13px;letter-spacing:3px;text-transform:uppercase">' . esc_html($s['business_name']) . '<div style="color:#fff;font-size:22px;letter-spacing:0;text-transform:none;margin-top:6px;font-family:Georgia,serif">Invoice ' . esc_html($b['number']) . '</div>' . (!empty($b['event']['name']) ? '<div style="color:#ddd;font-size:15px;letter-spacing:0;text-transform:none;margin-top:4px">' . esc_html($b['event']['name']) . '</div>' : '') . '</td></tr>'
			. '<tr><td style="padding:28px 30px;color:#222;font-size:15px;line-height:1.55">' . $intro
			. '<table width="100%" style="margin-top:22px;font-size:14px;border-collapse:collapse">' . $rows . '</table>'
			. ((func_num_args() < 4 || strpos((string) $link, '/invoice/') !== false) ? self::bank_html($b) : '')
			. '<p style="text-align:center;margin:28px 0 8px"><a href="' . esc_url($link) . '" style="background:#e31b23;color:#fff;text-decoration:none;padding:14px 28px;border-radius:999px;font-weight:700;display:inline-block">' . esc_html($btn) . '</a></p>' . $acct
			. '</td></tr><tr><td style="padding:18px 30px;background:#faf8f4;color:#777;font-size:12px">' . esc_html($s['business_name']) . ' · ' . esc_html($s['business_phone']) . ' · ' . esc_html($s['business_email']) . '</td></tr></table></div>';
	}
}
DJP_Emails::init_hooks();
