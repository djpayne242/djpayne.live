<?php
if (!defined('ABSPATH')) exit;

/** Plugin settings (DJ Payne → Settings). */
class DJP_Settings {
	const OPT = 'djp_settings';

	public static function defaults() {
		return [
			'business_name'   => 'Dj Payne Live',
			'business_email'  => 'info@djpayne.live',
			'business_phone'  => '(242) 820-4246',
			'business_addr'   => "Prince Charles Drive\nNassau, The Bahamas",
			'notify_email'    => get_option('admin_email'),
			'deposit_on'      => 1,
			'deposit_pct'     => 50,
			'newclient_on'    => 1,
			'newclient_pct'   => 25,
			'tax_on'          => 0,
			'tax_label'       => 'VAT',
			'tax_pct'         => 10,
			'per_day'         => 2,
			'min_notice_days' => 2,
			'due_days'        => 7,
			'invoice_prefix'  => 'DJP',
			'terms'           => "A deposit secures your date; the balance is due before the event. Deposits are non-refundable within 14 days of the event. Overtime on the night is billed at the hourly rate.",
			'thanks'          => "Thank you for booking with Dj Payne Live — we can't wait to make your event unforgettable.",
			'f_guests'        => 1,
			'f_venue'         => 1,
			'f_address_req'   => 0,
			'f_notes'         => 1,
			'form_intro'      => '',
			'require_account' => 1,
			'cd_addons'       => 1,
			'cd_changes'      => 1,
			'cd_cancel'       => 1,
			'cd_songs'        => 1,
			'cd_payments'     => 1,
			'cd_lock_days'    => 7,
			'event_types'     => "Wedding\nBirthday\nAnniversary\nCorporate Event\nClub Night\nConcert\nBoat Cruise\nPool Party\nBaby Shower\nWedding Shower\nEngagement\nCook Out\nFundraiser\nFloat Parade\nSports Event\nOther",
		];
	}

	public static function all() {
		$saved = get_option(self::OPT, []);
		return wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
	}

	public static function get($key) {
		$all = self::all();
		return $all[$key] ?? null;
	}

	public static function event_types() {
		return self::event_types_from(self::get('event_types'));
	}

	public static function event_types_from($text) {
		return array_values(array_filter(array_map('trim', explode("\n", (string) $text))));
	}

	/** On/off settings (missing = off when saving). */
	public static function is_switch($k) {
		return in_array($k, ['deposit_on', 'newclient_on', 'tax_on'], true) || strpos($k, 'f_') === 0;
	}

	public static function save($in) {
		$d = self::defaults();
		$out = [];
		foreach ($d as $k => $def) {
			if (is_int($def)) $out[$k] = isset($in[$k]) ? max(0, (int) $in[$k]) : (self::is_switch($k) ? 0 : $def);
			elseif (in_array($k, ['business_addr', 'terms', 'thanks', 'event_types', 'form_intro'], true)) $out[$k] = sanitize_textarea_field(wp_unslash($in[$k] ?? $def));
			elseif (in_array($k, ['business_email', 'notify_email'], true)) $out[$k] = sanitize_email(wp_unslash($in[$k] ?? $def));
			else $out[$k] = sanitize_text_field(wp_unslash($in[$k] ?? $def));
		}
		foreach (['deposit_pct', 'newclient_pct', 'tax_pct'] as $k) {
			$out[$k] = min(100, (float) ($in[$k] ?? $d[$k]));
		}
		update_option(self::OPT, $out);
	}
}
