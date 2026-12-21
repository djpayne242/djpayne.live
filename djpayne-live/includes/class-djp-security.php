<?php
if (!defined('ABSPATH')) exit;

/**
 * SSL & security: HTTPS everywhere, browser security headers, login lockouts, a light firewall,
 * spam filters for the site's forms, a security log and a security check — all set in DJ Admin → Settings → SSL & security.
 */
class DJP_Security {
	const OPT = 'djp_security';
	const LOG = 'djp_sec_log';

	public static function defaults() {
		return [
			'force_https' => 1, 'hsts' => 1, 'mixed_fix' => 1, 'headers' => 1,
			'hide_version' => 1, 'block_enum' => 1, 'no_xmlrpc' => 1, 'no_file_edit' => 1,
			'login_limit' => 1, 'login_max' => 10, 'lockout_min' => 15, 'generic_errors' => 1, 'lock_email' => 0,
			'firewall' => 1, 'bad_bots' => 1, 'blocked_ips' => '',
			'spam' => 1, 'spam_links' => 2, 'spam_min_secs' => 3, 'spam_words' => "viagra\ncasino\ncrypto investment\nseo services\nbacklinks\nloan offer",
			'no_comments' => 1, 'ssl_alert' => 1,
		];
	}
	public static function all() { return array_merge(self::defaults(), (array) get_option(self::OPT, [])); }
	public static function get($k) { $a = self::all(); return $a[$k] ?? null; }

	public static function save($in) {
		$d = self::defaults(); $cur = self::all(); $out = [];
		foreach ($d as $k => $def) {
			$v = array_key_exists($k, (array) $in) ? $in[$k] : $cur[$k];
			if (in_array($k, ['login_max', 'lockout_min', 'spam_links', 'spam_min_secs'], true)) $v = max(0, min(1440, (int) $v));
			elseif ($k === 'blocked_ips') $v = implode("\n", array_values(array_unique(array_filter(array_map([__CLASS__, 'clean_ip'], preg_split('/[\s,]+/', (string) $v))))));
			elseif ($k === 'spam_words') $v = sanitize_textarea_field(wp_unslash((string) $v));
			else $v = empty($v) || $v === '0' ? 0 : 1;
			$out[$k] = $v;
		}
		if ($out['login_max'] < 3) $out['login_max'] = 3;
		if ($out['lockout_min'] < 1) $out['lockout_min'] = 1;
		// Never turn on HTTPS-only while the site can't be reached over HTTPS.
		if ($out['force_https'] && !self::https_ok()) { $out['force_https'] = 0; $out['hsts'] = 0; }
		update_option(self::OPT, $out);
		do_action('litespeed_purge_all');
		return $out;
	}

	/* ===================== boot ===================== */
	public static function init() {
		$s = self::all();
		add_action('init', [__CLASS__, 'gate'], 0);
		if (!defined('DISALLOW_FILE_EDIT') && $s['no_file_edit']) define('DISALLOW_FILE_EDIT', true);
		add_action('send_headers', [__CLASS__, 'headers']);
		add_action('template_redirect', [__CLASS__, 'buffer'], -1000);
		if ($s['hide_version']) {
			remove_action('wp_head', 'wp_generator');
			add_filter('the_generator', '__return_empty_string');
			if (function_exists('header_remove')) @header_remove('X-Powered-By');
		}
		if ($s['block_enum']) {
			add_filter('rest_endpoints', function ($e) {
				if (is_user_logged_in()) return $e;
				foreach (array_keys($e) as $r) if (strpos($r, '/wp/v2/users') === 0) unset($e[$r]);
				return $e;
			});
			add_filter('wp_sitemaps_add_provider', function ($p, $name) { return $name === 'users' ? false : $p; }, 10, 2);
			add_filter('oembed_response_data', function ($d) { unset($d['author_name'], $d['author_url']); return $d; });
		}
		if ($s['no_xmlrpc']) {
			add_filter('xmlrpc_enabled', '__return_false');
			add_filter('xmlrpc_methods', '__return_empty_array');
			add_filter('wp_headers', function ($h) { unset($h['X-Pingback']); return $h; });
			add_filter('pings_open', '__return_false');
		}
		if ($s['no_comments']) {
			add_filter('comments_open', '__return_false', 20);
			add_filter('pings_open', '__return_false', 20);
			add_filter('comments_array', '__return_empty_array', 20);
		}
		if ($s['login_limit']) {
			add_filter('authenticate', [__CLASS__, 'auth_gate'], 30, 3);
			add_action('wp_login_failed', [__CLASS__, 'wp_login_failed']);
		}
		if ($s['generic_errors']) add_filter('login_errors', function ($e) { return self::login_blocked() ? $e : '<strong>Error:</strong> the username or password is not right.'; });
		add_action('djp_sec_daily', [__CLASS__, 'daily']);
		if (!wp_next_scheduled('djp_sec_daily')) wp_schedule_event(time() + 300, 'daily', 'djp_sec_daily');
	}

	/* ===================== helpers ===================== */
	public static function clean_ip($ip) {
		$ip = trim((string) $ip);
		return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
	}
	public static function ip() {
		// Only the real connection address — headers like CF-Connecting-IP can be faked by anyone.
		return self::clean_ip($_SERVER['REMOTE_ADDR'] ?? '');
	}
	public static function log($type, $detail = '', $ip = null) {
		$l = (array) get_option(self::LOG, []);
		array_unshift($l, ['t' => time(), 'type' => $type, 'ip' => $ip ?? self::ip(), 'd' => mb_substr(wp_strip_all_tags((string) $detail), 0, 200)]);
		update_option(self::LOG, array_slice($l, 0, 200), false);
	}
	public static function blocked_ips() { return array_filter(array_map('trim', explode("\n", (string) self::get('blocked_ips')))); }
	public static function deny($why, $code = 403) {
		self::log('blocked', $why);
		status_header($code); nocache_headers();
		header('Content-Type: text/html; charset=utf-8');
		echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>Request blocked</title><div style="font:16px/1.5 system-ui;max-width:520px;margin:15vh auto;padding:0 20px;color:#222"><h1 style="font-size:22px">This request was blocked</h1><p>For your security this request was stopped. If you think this is a mistake, please call us on ' . esc_html(class_exists('DJP_Settings') ? DJP_Settings::get('business_phone') : '') . '.</p></div>';
		exit;
	}

	/* ===================== firewall (runs on every request) ===================== */
	public static function gate() {
		if (defined('WP_CLI') && WP_CLI) return;
		$s = self::all();
		$ip = self::ip();
		if ($ip && in_array($ip, self::blocked_ips(), true) && !current_user_can('manage_options')) self::deny('Blocked IP address');
		// XML-RPC
		if ($s['no_xmlrpc'] && defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) self::deny('XML-RPC request');
		// user enumeration (?author=1)
		if ($s['block_enum'] && !is_admin() && !is_user_logged_in() && isset($_GET['author']) && preg_match('/\d/', (string) $_GET['author'])) { self::log('blocked', 'Username scan (?author=)'); wp_safe_redirect(home_url('/'), 301); exit; }
		if (is_user_logged_in() && current_user_can('edit_posts')) return; // staff are never blocked by the patterns below
		if ($s['bad_bots']) {
			$ua = strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
			foreach (['sqlmap', 'nikto', 'wpscan', 'masscan', 'zgrab', 'nmap', 'acunetix', 'netsparker', 'havij', 'dirbuster', 'nuclei', 'python-requests/2.6', 'jorgee', 'fimap'] as $b) if ($ua !== '' && strpos($ua, $b) !== false) self::deny('Hacking tool: ' . $b);
		}
		if ($s['firewall']) {
			$uri = rawurldecode((string) ($_SERVER['REQUEST_URI'] ?? ''));
			$q = strtolower(rawurldecode(rawurldecode((string) ($_SERVER['QUERY_STRING'] ?? ''))));
			$bad = [
				'/\.\.\/|\.\.\\\\/' => 'Folder escape (../)',
				'/<\s*script|javascript:|onerror\s*=|onload\s*=/' => 'Script injection',
				'/union(\s|\+|\/\*.*\*\/)+(all\s+)?select|information_schema|sleep\s*\(\s*\d|benchmark\s*\(|load_file\s*\(|into\s+outfile/' => 'SQL injection',
				'/base64_decode\s*\(|eval\s*\(|gzinflate\s*\(|shell_exec|passthru|system\s*\(|proc_open|\$_(get|post|request|cookie)\[/' => 'Code injection',
				'/(\/etc\/passwd|\/proc\/self|php:\/\/input|php:\/\/filter|data:\/\/text|expect:\/\/|phar:\/\/)/' => 'File access attempt',
				'/(wp-config\.php|\.env|\.git\/|\.htaccess|\.sql|\.bak)(\?|$|&)/' => 'Secret file probe',
			];
			foreach ($bad as $re => $why) if (preg_match($re, $q)) self::deny($why);
			$path = strtolower(parse_url($uri, PHP_URL_PATH) ?: '');
			foreach (['/wp-config.php', '/.env', '/.git/', '/wp-config.bak', '/wp-config.php.bak', '/.htaccess', '/phpinfo.php', '/xmlrpc.php'] as $p) {
				if ($p === '/xmlrpc.php' && !$s['no_xmlrpc']) continue;
				if (substr($path, -strlen($p)) === $p || strpos($path, '/.git/') !== false) self::deny('Secret file probe');
			}
		}
	}

	/* ===================== HTTPS, headers, page clean-up ===================== */
	public static function headers() {
		$s = self::all();
		if ($s['hide_version'] && function_exists('header_remove')) @header_remove('X-Powered-By');
		if ($s['force_https'] && !is_ssl() && !(defined('WP_CLI') && WP_CLI) && self::https_ok() && !headers_sent()) {
			$host = parse_url(home_url(), PHP_URL_HOST);
			wp_redirect('https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), 301);
			exit;
		}
		if (headers_sent()) return;
		if ($s['hsts'] && is_ssl()) header('Strict-Transport-Security: max-age=31536000');
		if ($s['headers']) {
			header('X-Content-Type-Options: nosniff');
			header('X-Frame-Options: SAMEORIGIN');
			header('Referrer-Policy: strict-origin-when-cross-origin');
			header('Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()');
			if ($s['force_https'] && is_ssl()) header('Content-Security-Policy: upgrade-insecure-requests');
		}
	}
	/** Front-end pages: fix http:// links to this site and drop "generator" version tags. */
	public static function buffer() {
		$s = self::all();
		if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_feed()) return;
		if (!(($s['mixed_fix'] && is_ssl()) || $s['hide_version'])) return;
		ob_start(function ($html) use ($s) {
			if (!is_string($html) || stripos($html, '<html') === false) return $html;
			if ($s['mixed_fix'] && is_ssl()) {
				$host = parse_url(home_url(), PHP_URL_HOST);
				$html = str_replace(['http://' . $host, 'http:\/\/' . $host], ['https://' . $host, 'https:\/\/' . $host], $html);
			}
			if ($s['hide_version']) $html = preg_replace('/<meta name=["\']generator["\'][^>]*>\s*/i', '', $html);
			return $html;
		});
	}

	/** Is this site reachable over HTTPS with a valid certificate? */
	public static function https_ok() {
		if (is_ssl()) return true;
		$c = self::cert();
		return !empty($c['valid']);
	}
	/** Certificate of the live domain (cached 12 h). */
	public static function cert($force = false) {
		$host = parse_url(home_url(), PHP_URL_HOST);
		$key = 'djp_cert_' . md5($host);
		if (!$force && is_array($c = get_transient($key))) return $c;
		$out = ['host' => $host, 'checked' => time(), 'valid' => false, 'issuer' => '', 'expires' => 0, 'days' => null, 'error' => ''];
		if (in_array($host, ['localhost', '127.0.0.1'], true) || !function_exists('stream_socket_client') || !function_exists('openssl_x509_parse')) {
			$out['error'] = 'This is a test copy of the site without a domain name, so there is no certificate to check.';
		} else {
			$ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
			$fp = @stream_socket_client('ssl://' . $host . ':443', $no, $err, 10, STREAM_CLIENT_CONNECT, $ctx);
			if ($fp) {
				$p = stream_context_get_params($fp);
				$x = !empty($p['options']['ssl']['peer_certificate']) ? openssl_x509_parse($p['options']['ssl']['peer_certificate']) : null;
				fclose($fp);
				if ($x) {
					$out['valid'] = true;
					$out['issuer'] = trim(($x['issuer']['O'] ?? '') . ' ' . ($x['issuer']['CN'] ?? ''));
					$out['expires'] = (int) $x['validTo_time_t'];
					$out['days'] = (int) floor(($out['expires'] - time()) / DAY_IN_SECONDS);
					$out['valid'] = $out['days'] >= 0;
				}
			} else {
				$out['error'] = $err ?: 'Could not connect to https://' . $host;
			}
		}
		set_transient($key, $out, $out['valid'] ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS);
		return $out;
	}
	public static function daily() {
		$s = self::all();
		$c = self::cert(true);
		if ($s['ssl_alert'] && $c['valid'] && $c['days'] !== null && $c['days'] <= 14 && get_transient('djp_cert_mailed') !== $c['expires']) {
			$to = class_exists('DJP_Settings') ? DJP_Settings::get('notify_email') : get_option('admin_email');
			wp_mail($to, 'Your website SSL certificate expires in ' . $c['days'] . ' days', "The security certificate for {$c['host']} expires on " . wp_date('F j, Y', $c['expires']) . ".\n\nIt normally renews by itself. If it doesn't, open your hosting control panel → SSL/TLS (Let's Encrypt or AutoSSL) and click Renew / Issue.\n\n— Your website");
			set_transient('djp_cert_mailed', $c['expires'], 20 * DAY_IN_SECONDS);
		}
		if (!$c['valid'] && !is_ssl() && self::get('force_https') && !empty($c['error']) && strpos($c['error'], 'test copy') === false) self::log('ssl', 'Certificate check failed: ' . $c['error'], '');
	}

	/* ===================== logins ===================== */
	private static function lk($ip = null) { return 'djp_login_' . md5($ip ?? self::ip()); }
	public static function login_blocked() {
		if (!self::get('login_limit')) return false;
		return (int) get_transient(self::lk()) >= (int) self::get('login_max');
	}
	public static function login_failed($who = '') {
		$k = self::lk(); $n = (int) get_transient($k) + 1;
		set_transient($k, $n, (int) self::get('lockout_min') * MINUTE_IN_SECONDS);
		if ($n === (int) self::get('login_max')) {
			self::log('lockout', 'Locked out for ' . (int) self::get('lockout_min') . ' min after ' . $n . ' wrong passwords' . ($who ? ' (tried "' . $who . '")' : ''));
			if (self::get('lock_email')) {
				$to = class_exists('DJP_Settings') ? DJP_Settings::get('notify_email') : get_option('admin_email');
				wp_mail($to, 'Login lockout on your website', 'Someone at IP ' . self::ip() . ' entered a wrong password ' . $n . ' times' . ($who ? ' for "' . $who . '"' : '') . ' and was locked out for ' . (int) self::get('lockout_min') . " minutes.\n\nIf this wasn't you, nothing else is needed. You can block the IP in DJ Admin → Settings → SSL & security.");
			}
		} elseif ($n < (int) self::get('login_max')) {
			self::log('login', 'Wrong password' . ($who ? ' for "' . $who . '"' : ''));
		}
	}
	public static function auth_gate($user, $username, $password) {
		if ($username === '' && $password === '') return $user;
		if (self::login_blocked()) return new WP_Error('djp_locked', 'Too many wrong passwords. Please wait ' . (int) self::get('lockout_min') . ' minutes and try again.');
		return $user;
	}
	public static function wp_login_failed($username) {
		if (defined('REST_REQUEST') && REST_REQUEST) return; // the account login counts its own failures
		self::login_failed($username);
	}

	/* ===================== spam filter (forms) ===================== */
	/** Returns '' when fine, or the reason it looks like spam. $started = unix time the form was shown (0 = unknown). */
	public static function spam_reason($text, $email = '', $started = 0) {
		$s = self::all();
		if (!$s['spam']) return '';
		$t = strtolower((string) $text);
		if ($s['spam_links'] >= 0 && preg_match_all('#https?://|www\.#i', $t) > (int) $s['spam_links']) return 'Too many links';
		foreach (array_filter(array_map('trim', explode("\n", strtolower((string) $s['spam_words'])))) as $w) if ($w !== '' && strpos($t, $w) !== false) return 'Blocked word: ' . $w;
		if (preg_match('/\[url=|<a\s+href/i', (string) $text)) return 'Link code in message';
		if ($started && (int) $s['spam_min_secs'] > 0 && (time() - (int) $started) < (int) $s['spam_min_secs']) return 'Sent too fast (robot)';
		if ($email && preg_match('/@(mailinator|guerrillamail|10minutemail|yopmail|trashmail|tempmail)\./i', $email)) return 'Throwaway email address';
		return '';
	}
	public static function spam($context, $text, $email = '', $started = 0) {
		$r = self::spam_reason($text, $email, $started);
		if ($r) self::log('spam', ucfirst($context) . ': ' . $r . ($email ? ' (' . $email . ')' : ''));
		return $r !== '';
	}

	/* ===================== security check ===================== */
	public static function check() {
		$s = self::all();
		$items = [];
		$add = function ($ok, $title, $detail, $fix = '', $level = 'warn') use (&$items) { $items[] = ['ok' => (bool) $ok, 'title' => $title, 'detail' => $detail, 'fix' => $fix, 'level' => $ok ? 'ok' : $level]; };
		$https = strpos(home_url(), 'https://') === 0;
		$add($https, 'Site address uses HTTPS', $https ? home_url() : 'Your site address starts with http://', 'In WordPress → Settings → General, change both addresses to https:// (only once your certificate works).', 'bad');
		$c = self::cert();
		if (!empty($c['error'])) $add(false, 'SSL certificate', $c['error'], '', 'info');
		else $add($c['valid'] && $c['days'] > 14, 'SSL certificate valid', $c['valid'] ? $c['issuer'] . ' · expires ' . wp_date('M j, Y', $c['expires']) . ' (' . $c['days'] . ' days)' : 'No valid certificate', 'Hosting control panel → SSL/TLS → issue or renew the free Let\'s Encrypt certificate.', $c['valid'] ? 'warn' : 'bad');
		$add($s['force_https'] && self::https_ok(), 'Always use HTTPS', !self::https_ok() ? 'Waiting for a working certificate.' : ($s['force_https'] ? 'Visitors are always sent to the secure address.' : 'Off'), 'Turn on "Always use HTTPS" below.');
		$add($s['headers'], 'Browser security rules', $s['headers'] ? 'Stops click-jacking and file-type tricks.' : 'Off', 'Turn on "Browser security headers".');
		$add($s['login_limit'], 'Login lockout', $s['login_limit'] ? 'Locks out after ' . (int) $s['login_max'] . ' wrong passwords for ' . (int) $s['lockout_min'] . ' min.' : 'Off — password guessing is not limited', 'Turn on "Lock out after too many wrong passwords".', 'bad');
		$add($s['firewall'], 'Firewall', $s['firewall'] ? 'Blocks common hacking requests.' : 'Off', 'Turn on "Firewall".');
		$add($s['block_enum'], 'Usernames hidden', $s['block_enum'] ? 'Login names can\'t be listed from outside.' : 'Anyone can list your login usernames.', 'Turn on "Hide usernames".');
		$add($s['no_xmlrpc'], 'XML-RPC switched off', $s['no_xmlrpc'] ? 'An old remote-login door is closed.' : 'Open — often used for password guessing.', 'Turn on "Switch off XML-RPC".');
		$add(defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT, 'Code editor switched off', 'Nobody can edit plugin or theme code from the dashboard.', 'Turn on "Switch off the code editor".');
		$admin = get_user_by('login', 'admin');
		$add(!$admin, 'No user called "admin"', $admin ? 'There is a login named "admin" — the first name hackers try.' : 'Good.', 'Create a new administrator with a different username, log in as it and delete "admin" (give its content to the new user).', 'bad');
		$admins = count(get_users(['role' => 'administrator', 'fields' => 'ID']));
		$add($admins <= 3, 'Administrators', $admins . ' administrator account' . ($admins === 1 ? '' : 's') . '.', 'Remove administrator accounts that aren\'t needed.', 'info');
		$add(!(defined('WP_DEBUG_DISPLAY') && WP_DEBUG_DISPLAY && defined('WP_DEBUG') && WP_DEBUG), 'Error messages hidden', 'PHP errors aren\'t shown to visitors.', 'In wp-config.php set WP_DEBUG_DISPLAY to false.');
		$add(version_compare(PHP_VERSION, '8.1', '>='), 'PHP version', 'PHP ' . PHP_VERSION, 'Ask your host to switch to PHP 8.2 or newer.');
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$core = get_core_updates();
		$coreUp = is_array($core) && !empty($core[0]) && ($core[0]->response ?? '') === 'upgrade';
		$add(!$coreUp, 'WordPress up to date', $coreUp ? 'WordPress ' . ($core[0]->current ?? '') . ' is available.' : 'WordPress ' . get_bloginfo('version'), 'Dashboard → Updates → Update now.');
		$pu = get_site_transient('update_plugins');
		$n = is_object($pu) && !empty($pu->response) ? count($pu->response) : 0;
		$add($n === 0, 'Plugins up to date', $n ? $n . ' plugin update' . ($n === 1 ? '' : 's') . ' waiting.' : 'All plugins are up to date.', 'Dashboard → Updates → update plugins.');
		$tu = get_site_transient('update_themes');
		$n = is_object($tu) && !empty($tu->response) ? count($tu->response) : 0;
		$add($n === 0, 'Themes up to date', $n ? $n . ' theme update' . ($n === 1 ? '' : 's') . ' waiting.' : 'All themes are up to date.', 'Dashboard → Updates → update themes.');
		$add((bool) $s['spam'], 'Spam filter on forms', $s['spam'] ? 'Booking, contact and sign-up forms are checked.' : 'Off', 'Turn on "Spam filter".');
		$okN = count(array_filter($items, function ($i) { return $i['ok']; }));
		$scored = count(array_filter($items, function ($i) { return $i['level'] !== 'info' || $i['ok']; }));
		return ['items' => $items, 'score' => $scored ? (int) round(100 * $okN / max(1, count($items))) : 100];
	}

	public static function state() {
		return ['settings' => self::all(), 'cert' => self::cert(), 'https' => is_ssl(), 'home' => home_url(), 'check' => self::check(), 'log' => array_slice((array) get_option(self::LOG, []), 0, 100), 'ip' => self::ip()];
	}
}
