<?php
if (!defined('ABSPATH')) exit;

/**
 * Editable customer emails and text / WhatsApp messages (DJ Admin → Settings → Emails & texts),
 * the "send from" name and address, and a test email.
 */
class DJP_Messages {
	const OPT = 'djp_msgs';

	public static function defaults() {
		return [
			'from_name' => '', 'from_email' => '',
			'inv_subject' => 'Your invoice {number} from {business}',
			'inv_body' => "Hi {first},\n\nThank you for choosing {business}! Your invoice {number} for {total} is ready.\n\n{pay_line}\n\nAny questions? Call or WhatsApp us on {phone}.",
			'inv_btn' => 'View & pay invoice',
			'pay_subject' => 'Payment received — {number}',
			'pay_body' => "Hi {first},\n\nWe received your payment of {amount}. {paid_line}\n\nThank you — we can't wait to celebrate with you!",
			'pay_btn' => 'View receipt',
			'alert_subject' => '[{number}] {what} — {total}',
			'sms_invoice' => "Hi {first}, it's {business} 🎧 Your invoice {number} for {total} is ready. {pay_short} View & pay here: {link}",
			'sms_reminder' => "Hi {first}, a friendly reminder from {business}: your balance of {balance} for your {event} on {date} is due. Pay securely here: {link}",
		];
	}
	public static function all() { $o = array_merge(self::defaults(), (array) get_option(self::OPT, [])); foreach (self::defaults() as $k => $d) if (trim((string) $o[$k]) === '' && !in_array($k, ['from_name', 'from_email'], true)) $o[$k] = $d; return $o; }
	public static function get($k) { $a = self::all(); return $a[$k] ?? ''; }

	public static function init() {
		add_filter('wp_mail_from', function ($f) { $e = self::get('from_email'); return is_email($e) ? $e : $f; }, 20);
		add_filter('wp_mail_from_name', function ($n) { if (DJP_Emails::$as !== '') return DJP_Emails::$as; $v = self::get('from_name'); return $v !== '' ? $v : (class_exists('DJP_Settings') ? DJP_Settings::get('business_name') : $n); }, 20);
		add_action('wp_mail_failed', function ($e) { update_option('djp_mail_error', ['t' => time(), 'm' => $e->get_error_message()], false); });
	}

	public static function save($in) {
		$out = [];
		foreach (self::defaults() as $k => $d) {
			$v = array_key_exists($k, (array) $in) ? (string) $in[$k] : self::get($k);
			if ($k === 'from_email') $v = sanitize_email($v);
			elseif (in_array($k, ['inv_body', 'pay_body', 'sms_invoice', 'sms_reminder'], true)) $v = sanitize_textarea_field(wp_unslash($v));
			else $v = sanitize_text_field(wp_unslash($v));
			$out[$k] = $v;
		}
		update_option(self::OPT, $out);
		return self::all();
	}

	/** Placeholder values for one booking. */
	public static function vars($b, $extra = []) {
		$br = DJP_Issuers::brand($b);
		$e = $b['event'] ?? [];
		$q = $b['quote'];
		$dep = $q['deposit'] < $q['total'] && ($b['paid'] ?? 0) <= 0;
		$date = !empty($e['date']) ? wp_date('l, F j, Y', strtotime($e['date'] . ' 12:00')) : '';
		$v = [
			'first' => $b['client']['first'] ?? '', 'last' => $b['client']['last'] ?? '', 'name' => trim(($b['client']['first'] ?? '') . ' ' . ($b['client']['last'] ?? '')),
			'number' => $b['number'], 'total' => djp_money($q['total']), 'deposit' => djp_money($q['deposit']), 'balance' => djp_money($b['balance']), 'paid' => djp_money($b['paid'] ?? 0),
			'event' => $e['type'] ?? 'event', 'event_name' => $e['name'] ?? '', 'when' => DJP_Bookings::when($e), 'date' => $date, 'venue' => $e['venue'] ?? '',
			'link' => DJP_Bookings::invoice_url($b), 'business' => $br['name'], 'phone' => $br['phone'], 'email' => $br['email'], 'contact' => $br['phone'] ?: $br['email'],
			'pay_line' => !$br['card'] ? ($dep ? 'A ' . djp_money($q['deposit']) . ' deposit secures your booking — bank transfer details are on your invoice, or pay in full.' : (($b['balance'] ?? 0) > 0 ? 'Bank transfer details are on your invoice.' : 'This invoice is paid in full — thank you!')) : ($dep ? 'Pay a ' . djp_money($q['deposit']) . ' deposit by card to lock in your date, or pay in full.' : (($b['balance'] ?? 0) > 0 ? 'You can pay securely by card using the button below.' : 'This invoice is paid in full — thank you!')),
			'pay_short' => $dep ? 'A ' . djp_money($q['deposit']) . ' deposit secures your ' . ($br['own'] ? 'date.' : 'booking.') : '',
		];
		return array_merge($v, $extra);
	}
	public static function fill($tpl, $vars) {
		return trim(preg_replace('/[ \t]+/', ' ', strtr((string) $tpl, array_combine(array_map(function ($k) { return '{' . $k . '}'; }, array_keys($vars)), array_map('strval', array_values($vars))))));
	}
	/** Email body: plain text → safe HTML (line breaks kept, links clickable). */
	public static function html($tpl, $vars) {
		$h = nl2br(esc_html(self::fill($tpl, $vars)));
		return make_clickable($h);
	}
	public static function text($key, $b, $extra = []) { return self::fill(self::tpl($key, $b), self::vars($b, $extra)); }
	/** Templates for invoices made for others: neutral wording, nothing about you. */
	public static function tpl($key, $b) {
		if (!DJP_Issuers::is_other($b)) return self::get($key);
		$n = [
			'inv_subject' => 'Invoice {number} from {business}',
			'inv_body' => "Hi {first},\n\nYour invoice {number} from {business} for {total} is ready.\n\n{pay_line}\n\nAny questions? Contact {business} at {contact}.",
			'inv_btn' => 'View invoice',
			'pay_subject' => 'Payment received — {number}',
			'pay_body' => "Hi {first},\n\nWe received your payment of {amount}. {paid_line}\n\nThank you!",
			'pay_btn' => 'View receipt',
			'sms_invoice' => "Hi {first}, it's {business}. Your invoice {number} for {total} is ready. {pay_short} View it here: {link}",
			'sms_reminder' => "Hi {first}, a friendly reminder from {business}: your balance of {balance} on invoice {number} is due. View it here: {link}",
		];
		return $n[$key] ?? self::get($key);
	}

	/** Digits for WhatsApp (adds country code 1 for 10-digit Bahamas / North American numbers). */
	public static function wa_number($phone) {
		$d = preg_replace('/\D/', '', (string) $phone);
		if (strlen($d) === 7) $d = '1242' . $d;
		elseif (strlen($d) === 10) $d = '1' . $d;
		return $d;
	}

	public static function test($to) {
		if (!is_email($to)) return new WP_Error('djp_mail', 'Enter a valid email address.');
		delete_option('djp_mail_error');
		$s = DJP_Settings::all();
		$ok = DJP_Emails::mail($to, 'Test email from ' . $s['business_name'], '<div style="font-family:Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;padding:24px"><h2 style="margin:0 0 10px">It works! 🎉</h2><p>This test email was sent from your website ' . esc_html(home_url()) . ' at ' . esc_html(wp_date('g:i a, M j')) . '.</p><p>Invoices, receipts and booking alerts will arrive the same way.</p></div>');
		if ($ok) return ['ok' => true, 'message' => 'Test email sent to ' . $to . ' — check your inbox (and the spam folder).'];
		$err = get_option('djp_mail_error');
		return new WP_Error('djp_mail', 'Your website could not send email' . (!empty($err['m']) ? ' (' . $err['m'] . ')' : '') . '. Install a free SMTP plugin such as "FluentSMTP" or "WP Mail SMTP" and connect your email account (Gmail, Outlook or your host\'s mailbox).');
	}
	public static function state() {
		$err = get_option('djp_mail_error');
		return ['settings' => self::all(), 'defaults' => self::defaults(), 'site_from' => 'wordpress@' . preg_replace('/^www\./', '', (string) parse_url(home_url(), PHP_URL_HOST)), 'business' => DJP_Settings::get('business_name'),
			'smtp' => self::smtp_plugin(), 'last_error' => is_array($err) ? $err : null, 'me' => wp_get_current_user()->user_email, 'notify' => DJP_Settings::get('notify_email')];
	}
	public static function smtp_plugin() {
		foreach (['fluent-smtp/fluent-smtp.php' => 'FluentSMTP', 'wp-mail-smtp/wp_mail_smtp.php' => 'WP Mail SMTP', 'post-smtp/postman-smtp.php' => 'Post SMTP', 'easy-wp-smtp/easy-wp-smtp.php' => 'Easy WP SMTP', 'litespeed-cache/litespeed-cache.php' => ''] as $f => $n) {
			if ($n && in_array($f, (array) get_option('active_plugins', []), true)) return $n;
		}
		return '';
	}
}
