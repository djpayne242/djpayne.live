<?php
if (!defined('ABSPATH')) exit;

/**
 * Bank transfer payments:
 *  - your bank accounts, shown on every invoice (edit in DJ Admin → Settings → Main settings)
 *  - customers upload a transfer receipt (JPG, PNG, WebP, HEIC or PDF) on their invoice
 *  - receipts are stored privately (never public links) and checked in DJ Admin, where "Pay" records the payment
 */
class DJP_Bank {
	const OPT = 'djp_bank';
	const MAX_MB = 10;
	const WARN = 'ABSOLUTELY NO CHEQUES';
	const TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic', 'heif' => 'image/heif', 'pdf' => 'application/pdf'];

	public static function init() {
		add_action('rest_api_init', [__CLASS__, 'routes']);
	}

	/* ---------- bank accounts ---------- */
	public static function defaults() {
		return [
			'note' => 'Please use your invoice number {number} as the transfer reference, then upload a copy of your receipt below.',
			'accounts' => [], // entered in DJ Admin → Settings → Bank transfer details (kept out of the code on purpose)
			'warn' => self::WARN,
		];
	}
	public static function fields() {
		return ['holder' => 'Account name', 'bank' => 'Bank', 'branch' => 'Branch', 'number' => 'Account number', 'transit' => 'Branch number', 'type' => 'Account type', 'swift' => 'SWIFT / BIC code'];
	}
	public static function get() {
		$o = get_option(self::OPT, null);
		if (!is_array($o)) return self::defaults();
		return array_merge(['note' => '', 'accounts' => [], 'warn' => self::WARN], $o);
	}
	/** Clean bank rows (drops empty ones). */
	public static function rows($list, $max = 6) {
		$acc = [];
		foreach (array_slice((array) $list, 0, $max) as $a) {
			$row = [];
			foreach (array_keys(self::fields()) as $k) $row[$k] = sanitize_text_field(wp_unslash((string) ($a[$k] ?? '')));
			if ($row['bank'] !== '' || $row['number'] !== '') $acc[] = $row;
		}
		return $acc;
	}
	public static function save($in) {
		$acc = self::rows($in['accounts'] ?? []);
		$out = ['note' => sanitize_textarea_field(wp_unslash($in['note'] ?? '')), 'accounts' => $acc, 'warn' => sanitize_text_field(wp_unslash((string) ($in['warn'] ?? self::WARN)))];
		update_option(self::OPT, $out, false);
		return $out;
	}
	public static function label($a) { return trim($a['bank'] . ($a['holder'] ? ' — ' . $a['holder'] : '')); }

	/* ---------- receipts (stored privately) ---------- */
	public static function dir() {
		$u = wp_upload_dir(null, false);
		$d = trailingslashit($u['basedir']) . 'djp-receipts';
		if (!is_dir($d)) wp_mkdir_p($d);
		if (!file_exists($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "# DJ Payne Live — payment receipts are private\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
		if (!file_exists($d . '/index.php')) @file_put_contents($d . '/index.php', "<?php // Silence.\n");
		return $d;
	}
	public static function receipts($b) { return array_values((array) ($b['receipts'] ?? [])); }
	public static function pending($b) { return count(array_filter(self::receipts($b), function ($r) { return ($r['status'] ?? '') === 'new'; })); }

	/** Customer upload (from the invoice page). Returns receipt array or WP_Error. */
	public static function upload($b, $file, $amount, $bank, $note) {
		if (!$b || $b['status'] === 'cancelled') return new WP_Error('x', 'This invoice can no longer take payments.');
		if ($b['balance'] <= 0) return new WP_Error('x', 'This invoice is already paid in full — thank you!');
		if (count(self::receipts($b)) >= 15) return new WP_Error('x', 'Too many receipts on this invoice — please call us.');
		$ip = $_SERVER['REMOTE_ADDR'] ?? '';
		$rk = 'djp_rcpt_' . md5($ip);
		$n = (int) get_transient($rk);
		if ($n >= 12) return new WP_Error('x', 'Too many uploads — please try again in an hour or call us.');
		if (empty($file) || !isset($file['tmp_name']) || (int) ($file['error'] ?? 1) !== UPLOAD_ERR_OK) {
			$err = (int) ($file['error'] ?? 4);
			return new WP_Error('x', in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'That file is too big — the limit is ' . self::MAX_MB . ' MB.' : 'Choose a photo or PDF of your receipt.');
		}
		if (!is_uploaded_file($file['tmp_name']) && !defined('DJP_TESTING')) return new WP_Error('x', 'Upload failed — please try again.');
		$size = (int) filesize($file['tmp_name']);
		if ($size <= 0 || $size > self::MAX_MB * MB_IN_BYTES) return new WP_Error('x', 'That file is too big — the limit is ' . self::MAX_MB . ' MB.');
		$ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
		if (!isset(self::TYPES[$ext])) return new WP_Error('x', 'Please upload a JPG, PNG or PDF (photos from your phone are fine).');
		$head = (string) file_get_contents($file['tmp_name'], false, null, 0, 16);
		$real = '';
		if (strncmp($head, "\xFF\xD8\xFF", 3) === 0) $real = 'jpg';
		elseif (strncmp($head, "\x89PNG", 4) === 0) $real = 'png';
		elseif (strncmp($head, '%PDF', 4) === 0) $real = 'pdf';
		elseif (substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP') $real = 'webp';
		elseif (substr($head, 4, 4) === 'ftyp' && preg_match('/^(heic|heix|hevc|hevx|mif1|msf1|heif)/', substr($head, 8, 4))) $real = 'heic';
		if (!$real) return new WP_Error('x', 'That file doesn\'t look like a photo or PDF. Please upload a JPG, PNG or PDF.');
		$rid = wp_generate_password(20, false, false);
		$name = strtolower($rid) . '.' . $real;
		$dest = self::dir() . '/' . $name;
		$ok = defined('DJP_TESTING') ? @copy($file['tmp_name'], $dest) : @move_uploaded_file($file['tmp_name'], $dest);
		if (!$ok) return new WP_Error('x', 'Upload failed — please try again.');
		@chmod($dest, 0640);
		set_transient($rk, $n + 1, HOUR_IN_SECONDS);
		$banks = DJP_Issuers::brand($b)['accounts'];
		$bi = is_numeric($bank) && isset($banks[(int) $bank]) ? self::label($banks[(int) $bank]) : '';
		$r = ['id' => $rid, 'file' => $name, 'name' => sanitize_file_name((string) $file['name']), 'mime' => self::TYPES[$real === 'jpg' ? 'jpg' : $real], 'size' => $size,
			'amount' => max(0, round((float) preg_replace('/[^0-9.]/', '', (string) $amount), 2)), 'bank' => $bi, 'note' => mb_substr(sanitize_text_field((string) $note), 0, 200), 't' => time(), 'status' => 'new'];
		$d = DJP_Bookings::get($b['id']);
		$d['receipts'][] = $r;
		$d['log'][] = ['t' => time(), 'm' => 'Customer uploaded a payment receipt' . ($r['amount'] > 0 ? ' (' . djp_money($r['amount']) . ')' : '')];
		DJP_Bookings::save($b['id'], $d);
		if (class_exists('DJP_Emails')) DJP_Emails::notify_dj($b['id'], 'Payment receipt uploaded' . ($r['amount'] > 0 ? ' — ' . djp_money($r['amount']) : '') . ' — check it in DJ Admin');
		do_action('djp_receipt_uploaded', $b['id'], $r);
		return $r;
	}

	public static function set_status($bid, $rid, $status, $extra = []) {
		$d = DJP_Bookings::get($bid);
		if (!$d) return false;
		foreach ((array) ($d['receipts'] ?? []) as $i => $r) {
			if ($r['id'] !== $rid) continue;
			$d['receipts'][$i] = array_merge($r, ['status' => $status, 'checked' => time(), 'by' => wp_get_current_user()->display_name], $extra);
			unset($d['id'], $d['balance']);
			update_post_meta($bid, '_djp', $d);
			return $d['receipts'][$i];
		}
		return false;
	}

	/* ---------- REST ---------- */
	public static function routes() {
		$staff = function () { return djp_is_staff(); };
		$owner = function () { return current_user_can('manage_options'); };
		register_rest_route('djp/v1', '/admin/receipt/(?P<bid>\d+)/(?P<rid>[A-Za-z0-9]{20})', ['methods' => 'GET', 'callback' => [__CLASS__, 'r_file'], 'permission_callback' => $staff]);
		register_rest_route('djp/v1', '/admin/booking/(?P<id>\d+)/receipt', ['methods' => 'POST', 'callback' => [__CLASS__, 'r_decide'], 'permission_callback' => $staff]);
		register_rest_route('djp/v1', '/admin/bank', ['methods' => 'POST', 'callback' => [__CLASS__, 'r_save'], 'permission_callback' => $owner]);
	}

	/** Staff view the file (inline). */
	public static function r_file(WP_REST_Request $req) {
		$b = DJP_Bookings::get((int) $req['bid']);
		if (!$b || DJP_Issuers::blocked($b)) return new WP_Error('nf', 'Not found', ['status' => 404]);
		foreach (self::receipts($b) as $r) {
			if ($r['id'] !== $req['rid']) continue;
			$path = self::dir() . '/' . basename($r['file']);
			if (!is_file($path)) break;
			nocache_headers();
			header('Content-Type: ' . $r['mime']);
			header('Content-Length: ' . filesize($path));
			header('X-Content-Type-Options: nosniff');
			header('Content-Disposition: ' . (empty($req['dl']) ? 'inline' : 'attachment') . '; filename="' . $b['number'] . '-receipt.' . pathinfo($r['file'], PATHINFO_EXTENSION) . '"');
			readfile($path);
			exit;
		}
		return new WP_Error('nf', 'Receipt not found', ['status' => 404]);
	}

	/** Reject a receipt (approving happens when you record the payment with "Pay"). */
	public static function r_decide(WP_REST_Request $req) {
		$id = (int) $req['id'];
		if (DJP_Issuers::blocked(DJP_Bookings::get($id))) return new WP_Error('nf', 'Not found', ['status' => 404]);
		$p = $req->get_json_params();
		$rid = sanitize_text_field($p['rid'] ?? '');
		$reason = sanitize_textarea_field($p['reason'] ?? '');
		if (($p['decision'] ?? '') !== 'reject') return new WP_Error('x', 'Unknown action.', ['status' => 400]);
		$r = self::set_status($id, $rid, 'rejected', ['reason' => $reason]);
		if (!$r) return new WP_Error('x', 'Receipt not found.', ['status' => 404]);
		DJP_Bookings::log($id, 'Receipt not accepted by ' . wp_get_current_user()->display_name . ($reason ? ': ' . $reason : ''));
		$b = DJP_Bookings::get($id);
		if (!empty($p['email']) && class_exists('DJP_Emails') && is_email($b['client']['email'] ?? '')) {
			$intro = '<p>Hi ' . esc_html($b['client']['first']) . ',</p><p>We couldn\'t match the payment receipt you uploaded for invoice <b>' . esc_html($b['number']) . '</b> to a payment in our account' . ($reason ? ':</p><p><i>' . nl2br(esc_html($reason)) . '</i></p><p>' : '. ') . 'Please check it and upload it again, or contact ' . esc_html(DJP_Issuers::brand($b)['name']) . ' at ' . esc_html(DJP_Issuers::brand($b)['phone'] ?: DJP_Issuers::brand($b)['email']) . '.</p>';
			DJP_Emails::mail($b['client']['email'], 'About your payment receipt — ' . $b['number'], DJP_Emails::wrap($b, $intro, 'View invoice', DJP_Bookings::invoice_url($b) . '#bank'), $b);
		}
		return ['ok' => true, 'booking' => DJP_FrontAdmin::booking_public($b)];
	}

	public static function r_save(WP_REST_Request $req) {
		$out = self::save($req->get_json_params());
		do_action('litespeed_purge_all');
		return ['ok' => true, 'bank' => $out];
	}
}
