<?php
if (!defined('ABSPATH')) exit;

/**
 * "Invoice from" profiles — admins can invoice on behalf of other people or businesses.
 * An invoice made from a profile shows only that profile's name, logo, contact details,
 * bank accounts and terms. It is hidden from DJs/hosts, never linked to customer accounts,
 * never shown on the public booking calendar and never blocks your own dates.
 */
class DJP_Issuers {
	const OPT = 'djp_issuers';

	public static function init() {
		add_action('rest_api_init', function () {
			$own = function () { return current_user_can('manage_options'); };
			register_rest_route('djp/v1', '/admin/issuer', ['methods' => 'POST', 'callback' => [__CLASS__, 'r_save'], 'permission_callback' => $own]);
			register_rest_route('djp/v1', '/admin/issuer/(?P<id>[a-z0-9]{8})', ['methods' => 'DELETE', 'callback' => [__CLASS__, 'r_delete'], 'permission_callback' => $own]);
		});
	}

	public static function fields() {
		return ['name' => 'Business or person name *', 'prefix' => 'Invoice number prefix', 'logo' => 'Logo', 'addr' => 'Address', 'phone' => 'Phone', 'email' => 'Email', 'website' => 'Website', 'note' => 'Bank instructions ({number} = invoice number)', 'terms' => 'Terms', 'thanks' => 'Thank-you note (shown when paid)', 'warn' => 'Warning in bold red (e.g. ABSOLUTELY NO CHEQUES)'];
	}

	public static function all() { $o = get_option(self::OPT, []); return is_array($o) ? $o : []; }
	public static function get($id) { $a = self::all(); return ($id && isset($a[$id])) ? $a[$id] : null; }
	public static function counts() {
		$n = [];
		foreach (get_posts(['post_type' => DJP_Bookings::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any', 'meta_key' => '_djp_issuer']) as $id) { $k = get_post_meta($id, '_djp_issuer', true); $n[$k] = ($n[$k] ?? 0) + 1; }
		return $n;
	}
	public static function list_out() {
		$c = self::counts(); $out = [];
		foreach (self::all() as $id => $p) $out[] = array_merge($p, ['id' => $id, 'used' => (int) ($c[$id] ?? 0)]);
		usort($out, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
		return $out;
	}

	public static function prefix_from($name) {
		$w = preg_split('/[^A-Za-z0-9]+/', remove_accents((string) $name), -1, PREG_SPLIT_NO_EMPTY);
		$p = '';
		foreach ($w as $x) $p .= strtoupper($x[0]);
		if (strlen($p) < 2) $p = strtoupper(substr(implode('', $w), 0, 3));
		return substr($p ?: 'INV', 0, 6);
	}

	public static function clean($in, $old = []) {
		$t = function ($k) use ($in) { return sanitize_text_field(wp_unslash((string) ($in[$k] ?? ''))); };
		$p = [
			'name' => $t('name'), 'prefix' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $t('prefix'))), 'logo' => esc_url_raw(wp_unslash((string) ($in['logo'] ?? ''))),
			'addr' => sanitize_textarea_field(wp_unslash((string) ($in['addr'] ?? ''))), 'phone' => $t('phone'), 'email' => sanitize_email((string) ($in['email'] ?? '')), 'website' => esc_url_raw(wp_unslash((string) ($in['website'] ?? ''))),
			'note' => sanitize_textarea_field(wp_unslash((string) ($in['note'] ?? ''))), 'terms' => sanitize_textarea_field(wp_unslash((string) ($in['terms'] ?? ''))), 'thanks' => sanitize_textarea_field(wp_unslash((string) ($in['thanks'] ?? ''))),
			'warn' => sanitize_text_field(wp_unslash((string) ($in['warn'] ?? ''))),
			'card' => empty($in['card']) ? 0 : 1, 'accounts' => [],
		];
		$p['prefix'] = substr($p['prefix'] ?: self::prefix_from($p['name']), 0, 8);
		foreach (array_slice((array) ($in['accounts'] ?? []), 0, 6) as $a) {
			$row = [];
			foreach (array_keys(DJP_Bank::fields()) as $k) $row[$k] = sanitize_text_field(wp_unslash((string) ($a[$k] ?? '')));
			if ($row['bank'] !== '' || $row['number'] !== '') $p['accounts'][] = $row;
		}
		return $p;
	}

	/** Everything an invoice/email shows about who it's from. */
	/** Who an invoice is from — then this invoice's own bank choices (hidden accounts / extra banks). */
	public static function brand($b) {
		$out = self::brand_base($b);
		$ov = is_array($b) ? ($b['bank'] ?? null) : null;
		if (is_array($ov)) {
			$hide = array_map('strval', (array) ($ov['hide'] ?? []));
			$out['accounts'] = array_values(array_filter($out['accounts'], function ($a) use ($hide) { return !in_array((string) ($a['number'] ?? ''), $hide, true); }));
			foreach ((array) ($ov['extra'] ?? []) as $x) $out['accounts'][] = $x;
		}
		return $out;
	}
	public static function brand_base($b) {
		$iid = is_array($b) ? ($b['issuer'] ?? '') : '';
		if ($iid) {
			$p = self::get($iid) ?: ($b['issuer_snap'] ?? null);
			if (is_array($p)) {
				return ['own' => false, 'id' => $iid, 'name' => $p['name'], 'addr' => $p['addr'] ?? '', 'phone' => $p['phone'] ?? '', 'email' => $p['email'] ?? '', 'logo' => $p['logo'] ?? '', 'website' => $p['website'] ?? '',
					'terms' => $p['terms'] ?? '', 'thanks' => ($p['thanks'] ?? '') !== '' ? $p['thanks'] : 'Thank you — this invoice is paid in full.', 'accounts' => (array) ($p['accounts'] ?? []), 'note' => $p['note'] ?? '', 'warn' => $p['warn'] ?? '', 'card' => !empty($p['card'])];
			}
		}
		$s = DJP_Settings::all();
		$bk = class_exists('DJP_Bank') ? DJP_Bank::get() : ['accounts' => [], 'note' => '', 'warn' => ''];
		return ['own' => true, 'id' => '', 'name' => $s['business_name'], 'addr' => $s['business_addr'], 'phone' => $s['business_phone'], 'email' => $s['business_email'], 'logo' => apply_filters('djp_invoice_logo', ''), 'website' => home_url('/'),
			'terms' => $s['terms'], 'thanks' => $s['thanks'], 'accounts' => $bk['accounts'], 'note' => $bk['note'], 'warn' => $bk['warn'] ?? '', 'card' => true];
	}
	public static function is_other($b) { return is_array($b) && !empty($b['issuer']); }
	/** DJs / hosts never see or touch invoices made for others. */
	public static function blocked($b) { return self::is_other($b) && !djp_is_owner(); }

	/* ---------- REST (admins only) ---------- */
	public static function r_save(WP_REST_Request $req) {
		$in = (array) $req->get_json_params();
		$all = self::all();
		$id = preg_match('/^[a-z0-9]{8}$/', (string) ($in['id'] ?? '')) && isset($all[$in['id']]) ? $in['id'] : '';
		$p = self::clean($in, $id ? $all[$id] : []);
		if ($p['name'] === '') return new WP_Error('x', 'Enter the business or person name.', ['status' => 400]);
		if (!empty($in['email']) && !is_email($p['email'])) return new WP_Error('x', 'That email address is not valid.', ['status' => 400]);
		$own = strtoupper((string) (DJP_Settings::get('invoice_prefix') ?: 'DJP'));
		if ($p['prefix'] === $own) return new WP_Error('x', 'Use a different invoice prefix from your own (' . $own . ').', ['status' => 400]);
		if (!$id) { do { $id = strtolower(wp_generate_password(8, false, false)); } while (isset($all[$id]) || !preg_match('/^[a-z0-9]{8}$/', $id)); }
		$all[$id] = $p;
		update_option(self::OPT, $all, false);
		return ['ok' => true, 'id' => $id, 'issuers' => self::list_out()];
	}

	public static function r_delete(WP_REST_Request $req) {
		$all = self::all();
		if (!isset($all[$req['id']])) return new WP_Error('x', 'Profile not found.', ['status' => 404]);
		unset($all[$req['id']]);
		update_option(self::OPT, $all, false);
		return ['ok' => true, 'issuers' => self::list_out()];
	}
}
