<?php
if (!defined('ABSPATH')) exit;

/**
 * ⚡ Speed — DJ Admin → Speed.
 *  - Built-in page cache for visitors (off automatically when LiteSpeed Cache is active)
 *  - Loads WooCommerce files only on shop/checkout pages, skips unused WordPress files
 *  - Serves WebP photos, lazy-loads images below the top of the page
 *  - Database clean-up and a live speed test
 */
class DJP_Speed {
	const OPT = 'djp_speed';
	const LSC = 'litespeed-cache/litespeed-cache.php';

	public static function defaults() {
		return ['cache' => 1, 'ttl' => 6, 'woo' => 1, 'blocks' => 1, 'migrate' => 1, 'emoji' => 1, 'webp' => 1, 'lazy' => 1, 'heartbeat' => 1, 'attribution' => 1, 'revisions' => 1];
	}
	public static function get() { $o = get_option(self::OPT, []); return array_merge(self::defaults(), is_array($o) ? $o : []); }
	public static function on($k) { return !empty(self::get()[$k]); }
	public static function lsc_active() { return defined('LSCWP_V') || (function_exists('is_plugin_active') ? is_plugin_active(self::LSC) : in_array(self::LSC, (array) get_option('active_plugins', []), true)); }
	public static function lsc_installed() { return file_exists(WP_PLUGIN_DIR . '/' . self::LSC); }
	public static function dir() { return WP_CONTENT_DIR . '/cache/djp-page'; }

	/* ===================== page cache: serve as early as possible ===================== */
	public static function cacheable_request() {
		if (PHP_SAPI === 'cli' || (defined('WP_CLI') && WP_CLI)) return false;
		$m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		if ($m !== 'GET' && $m !== 'HEAD') return false;
		if (defined('DOING_AJAX') || defined('DOING_CRON') || defined('REST_REQUEST') || defined('XMLRPC_REQUEST')) return false;
		$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
		$path = strtolower(parse_url($uri, PHP_URL_PATH) ?: '/');
		if (preg_match('#^/(wp-|account|my-account|cart|checkout|dj-admin|invoice/|feed|comments|xmlrpc|robots\.txt|sitemap|.*\.xml$|.*\.php)#', $path)) return false;
		if (preg_match('#/(feed|embed|amp)/?$#', $path)) return false;
		$q = $_GET;
		foreach (array_keys($q) as $k) if (preg_match('/^(utm_|fbclid|gclid|mc_|_ga|ref$)/', $k)) unset($q[$k]);
		if ($q) return false; // any other query string (search, previews, ?sent=…) → live page
		foreach (array_keys($_COOKIE) as $c) if (preg_match('/^(wordpress_logged_in|wordpress_sec|wp-postpass|comment_author|woocommerce_items_in_cart|woocommerce_cart_hash|wp_woocommerce_session|djp_)/', $c)) return false;
		return true;
	}
	public static function key() {
		$host = strtolower(preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'site')));
		$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
		$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 's' : '';
		return md5($https . '|' . $host . '|' . rawurldecode($path));
	}
	/** Runs on plugins_loaded, right after the firewall. */
	public static function serve() {
		$o = get_option(self::OPT, []);
		$o = array_merge(self::defaults(), is_array($o) ? $o : []);
		if (empty($o['cache']) || self::lsc_active() || !self::cacheable_request()) return;
		$f = self::dir() . '/' . self::key() . '.html';
		if (!is_file($f)) { header('X-DJP-Cache: MISS'); return; }
		$age = time() - (int) filemtime($f);
		if ($age > max(1, (int) $o['ttl']) * HOUR_IN_SECONDS) { header('X-DJP-Cache: EXPIRED'); return; }
		if (class_exists('DJP_Security')) DJP_Security::headers(); // HTTPS redirect + security headers still apply
		header('Content-Type: text/html; charset=UTF-8');
		header('X-DJP-Cache: HIT');
		header('Age: ' . $age);
		header('Cache-Control: public, max-age=0, must-revalidate');
		header('Vary: Accept-Encoding, Cookie');
		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') readfile($f);
		exit;
	}

	/* ===================== hooks ===================== */
	public static function init() {
		$o = self::get();
		// Cached pages go out as soon as plugins are loaded — after the security firewall has checked the visitor,
		// but before WooCommerce, Elementor and the theme start up.
		add_action('plugins_loaded', function () { if (!self::cacheable_request()) return; if (class_exists('DJP_Security')) DJP_Security::gate(); self::serve(); }, 1);
		add_action('rest_api_init', [__CLASS__, 'routes']);
		add_action('template_redirect', [__CLASS__, 'buffer'], -1001); // outer buffer: gets the page after the security clean-up, then saves it
		// purge whenever content changes (our own code calls litespeed_purge_all everywhere)
		foreach (['litespeed_purge_all', 'save_post', 'deleted_post', 'trashed_post', 'switch_theme', 'customize_save_after', 'wp_update_nav_menu', 'djp_booking_created', 'djp_payment_added', 'upgrader_process_complete', 'activated_plugin', 'deactivated_plugin', 'elementor/core/files/clear_cache', 'update_option_djp_blocked_dates', 'update_option_djp_settings', 'update_option_djp_bank'] as $h) add_action($h, [__CLASS__, 'purge_later'], 99, 0);
		add_action('shutdown', [__CLASS__, 'purge_now']);
		add_action('updated_option', function ($opt) { if (strpos($opt, 'theme_mods_') === 0 || strpos($opt, 'djl_') === 0) self::purge_later(); });
		add_action('updated_post_meta', function ($mid, $pid, $key) { if (in_array($key, ['_djp_status', '_djp_date', '_elementor_data'], true)) self::purge_later(); }, 10, 3);

		if (is_admin()) return;
		if (!empty($o['emoji'])) {
			remove_action('wp_head', 'print_emoji_detection_script', 7); remove_action('wp_print_styles', 'print_emoji_styles');
			remove_action('wp_head', 'wp_oembed_add_discovery_links'); remove_action('wp_head', 'rsd_link'); remove_action('wp_head', 'wlwmanifest_link'); remove_action('wp_head', 'wp_generator'); remove_action('wp_head', 'wp_shortlink_wp_head');
			add_filter('emoji_svg_url', '__return_false');
		}
		if (!empty($o['migrate'])) add_action('wp_default_scripts', function ($s) { if (!is_admin() && isset($s->registered['jquery']) && !self::editor()) $s->registered['jquery']->deps = array_diff($s->registered['jquery']->deps, ['jquery-migrate']); });
		add_action('wp_enqueue_scripts', [__CLASS__, 'trim_assets'], 9999);
		if (!empty($o['heartbeat'])) add_action('init', function () { if (!is_user_logged_in()) wp_deregister_script('heartbeat'); }, 1);
		if (!empty($o['revisions'])) add_filter('wp_revisions_to_keep', function ($n) { return $n < 0 || $n > 8 ? 8 : $n; });
	}
	private static $purge = false;
	public static function purge_later() { self::$purge = true; }
	public static function purge_now() { if (self::$purge) self::purge(); }
	public static function purge() {
		$d = self::dir();
		$n = 0;
		if (is_dir($d)) foreach ((array) glob($d . '/*.html') as $f) { if (@unlink($f)) $n++; }
		self::$purge = false;
		return $n;
	}
	public static function editor() {
		return is_customize_preview() || isset($_GET['elementor-preview']) || isset($_GET['preview']) || (isset($_GET['action']) && $_GET['action'] === 'elementor');
	}

	public static function trim_assets() {
		if (self::editor()) return;
		$o = self::get();
		$shop = function_exists('is_woocommerce') && (is_woocommerce() || is_cart() || is_checkout() || is_account_page());
		if (!empty($o['woo']) && function_exists('WC') && !$shop) {
			foreach (['woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-inline', 'wc-blocks-style', 'wc-blocks-vendors-style', 'wc-block-style', 'wc-blocks-packages-style'] as $h) { wp_dequeue_style($h); }
			foreach (['wc-cart-fragments', 'woocommerce', 'wc-add-to-cart', 'jquery-blockui', 'js-cookie', 'wc-js-cookie', 'sourcebuster-js', 'wc-order-attribution', 'wc-jquery-blockui'] as $h) { wp_dequeue_script($h); }
		}
		if (!empty($o['blocks'])) {
			$p = is_singular() ? get_post() : null;
			$uses = $p && has_blocks($p) && get_post_meta($p->ID, '_elementor_edit_mode', true) !== 'builder';
			if (!$uses && !is_home() && !is_archive() && !is_search()) foreach (['wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'global-styles'] as $h) wp_dequeue_style($h);
		}
		if (!empty($o['heartbeat']) && !is_user_logged_in()) wp_dequeue_script('heartbeat');
		if (!is_admin_bar_showing() && !empty($o['emoji'])) wp_dequeue_style('dashicons');
	}

	/* ===================== HTML: WebP, lazy images, save to cache ===================== */
	public static function buffer() {
		if (is_admin() || is_feed() || is_robots() || self::editor() || wp_doing_ajax()) return;
		$o = self::get();
		$store = !empty($o['cache']) && !self::lsc_active() && self::cacheable_request() && !is_user_logged_in() && !is_404() && !is_search() && !is_preview() && !post_password_required();
		if (!$store && empty($o['webp']) && empty($o['lazy'])) return;
		ob_start(function ($html) use ($o, $store) {
			if (stripos($html, '</html>') === false || stripos($html, '<html') === false) return $html;
			if (!empty($o['webp'])) $html = self::webp($html);
			if (!empty($o['lazy'])) $html = self::lazy($html);
			$code = http_response_code();
			if ($store && ($code === 200 || $code === false) && !defined('DONOTCACHEPAGE') && !djp_sets_cookie()) {
				$d = self::dir();
				if (!is_dir($d)) { wp_mkdir_p($d); @file_put_contents($d . '/index.php', "<?php // Silence.\n"); @file_put_contents(dirname($d) . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"); }
				$tmp = $d . '/' . self::key() . '.' . wp_generate_password(6, false, false) . '.tmp';
				if (@file_put_contents($tmp, $html . "\n<!-- DJ Payne Live page cache · saved " . gmdate('Y-m-d H:i:s') . " UTC -->")) @rename($tmp, $d . '/' . self::key() . '.html');
			}
			return $html;
		});
	}
	private static $exists = [];
	public static function webp($html) {
		$base = get_template_directory_uri() . '/assets/img/';
		$dir = get_template_directory() . '/assets/img/';
		$bq = preg_quote(preg_replace('#^https?:#', '', $base), '#');
		return preg_replace_callback('#(https?:)?' . $bq . '([a-z0-9_\-/]+)\.(jpe?g|png)#i', function ($m) use ($dir) {
			$rel = $m[2];
			if (!isset(self::$exists[$rel])) self::$exists[$rel] = is_file($dir . $rel . '.webp');
			return self::$exists[$rel] ? substr($m[0], 0, -strlen($m[3])) . 'webp' : $m[0];
		}, $html);
	}
	public static function lazy($html) {
		$i = 0;
		return preg_replace_callback('#<img\b[^>]*>#i', function ($m) use (&$i) {
			$tag = $m[0]; $i++;
			if ($i <= 2 || stripos($tag, 'loading=') !== false || stripos($tag, 'data-no-lazy') !== false) return $tag; // logo + first image load straight away
			return preg_replace('#<img\b#i', '<img loading="lazy" decoding="async"', $tag, 1);
		}, $html);
	}

	/* ===================== DJ Admin REST ===================== */
	public static function routes() {
		$own = function () { return current_user_can('manage_options'); };
		foreach ([['speed', 'GET', 'r_state'], ['speed', 'POST', 'r_save'], ['speed/purge', 'POST', 'r_purge'], ['speed/test', 'POST', 'r_test'], ['speed/clean', 'POST', 'r_clean'], ['speed/lscache', 'POST', 'r_lscache']] as $x)
			register_rest_route('djp/v1', '/admin/' . $x[0], ['methods' => $x[1], 'callback' => [__CLASS__, $x[2]], 'permission_callback' => $own]);
	}
	public static function db_counts() {
		global $wpdb;
		return [
			'revisions' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='revision'"),
			'autodrafts' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status='auto-draft'"),
			'trash' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status='trash' AND post_type NOT IN ('djp_booking')"),
			'spam' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash')"),
			'transients' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like('_transient_timeout_') . '%', time())),
		];
	}
	public static function r_state() {
		$d = self::dir();
		$files = is_dir($d) ? (array) glob($d . '/*.html') : [];
		$webp = 0; $imgs = 0;
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(get_template_directory() . '/assets/img', FilesystemIterator::SKIP_DOTS)) as $f) { if (preg_match('/\.(jpe?g|png)$/i', $f)) { $imgs++; if (is_file(preg_replace('/\.(jpe?g|png)$/i', '.webp', $f))) $webp++; } }
		return [
			'settings' => self::get(),
			'lsc' => ['installed' => self::lsc_installed(), 'active' => self::lsc_active(), 'canInstall' => current_user_can('install_plugins') && current_user_can('activate_plugins') && (!defined('DISALLOW_FILE_MODS') || !DISALLOW_FILE_MODS), 'settings' => admin_url('admin.php?page=litespeed-cache')],
			'cache' => ['pages' => count($files), 'kb' => round(array_sum(array_map('filesize', array_filter($files, 'is_file'))) / 1024), 'server' => stripos((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''), 'litespeed') !== false ? 'LiteSpeed' : (string) ($_SERVER['SERVER_SOFTWARE'] ?? '')],
			'webp' => ['done' => $webp, 'of' => $imgs],
			'db' => self::db_counts(),
			'php' => PHP_VERSION, 'wp' => get_bloginfo('version'),
			'pagespeed' => 'https://pagespeed.web.dev/analysis?url=' . rawurlencode(home_url('/')),
		];
	}
	public static function r_save(WP_REST_Request $req) {
		$in = (array) $req->get_json_params();
		$out = [];
		foreach (self::defaults() as $k => $v) $out[$k] = $k === 'ttl' ? max(1, min(24, (int) ($in[$k] ?? $v))) : (empty($in[$k]) ? 0 : 1);
		update_option(self::OPT, $out, false);
		if (function_exists('WC')) update_option('woocommerce_feature_order_attribution_enabled', $out['attribution'] ? 'no' : 'yes');
		self::purge();
		do_action('litespeed_purge_all');
		return ['ok' => true] + self::r_state();
	}
	public static function r_purge() {
		$n = self::purge();
		do_action('litespeed_purge_all');
		if (class_exists('\Elementor\Plugin')) \Elementor\Plugin::$instance->files_manager->clear_cache();
		return ['ok' => true, 'message' => 'Cache cleared' . ($n ? ' (' . $n . ' saved page' . ($n > 1 ? 's' : '') . ')' : '') . ' — pages rebuild on their next visit.'] + self::r_state();
	}
	/** Fetch the main pages like a visitor would (twice: first visit, then cached). */
	public static function r_test() {
		$pages = ['Home' => home_url('/'), 'Services' => home_url('/services/'), 'About' => home_url('/about/'), 'Book' => home_url('/book/'), 'Contact' => home_url('/contact/')];
		$rows = [];
		foreach ($pages as $name => $url) {
			$runs = [];
			for ($i = 0; $i < 2; $i++) {
				$t = microtime(true);
				$r = wp_remote_get($url, ['timeout' => 20, 'redirection' => 3, 'sslverify' => false, 'cookies' => [], 'headers' => ['Cache-Control' => 'no-cache', 'User-Agent' => 'Mozilla/5.0 DJP-SpeedTest']]);
				$ms = (int) round((microtime(true) - $t) * 1000);
				if (is_wp_error($r)) { $runs[] = ['err' => $r->get_error_message()]; break; }
				$h = wp_remote_retrieve_body($r);
				$runs[] = ['ms' => $ms, 'code' => wp_remote_retrieve_response_code($r), 'kb' => round(strlen($h) / 1024), 'cache' => wp_remote_retrieve_header($r, 'x-djp-cache') ?: (wp_remote_retrieve_header($r, 'x-litespeed-cache') ?: '—'),
					'css' => preg_match_all('#<link[^>]+rel=["\']stylesheet#i', $h), 'js' => preg_match_all('#<script[^>]+src=#i', $h), 'img' => preg_match_all('#<img\b#i', $h), 'webp' => preg_match_all('#\.webp\b#i', $h)];
			}
			$rows[] = ['page' => $name, 'url' => $url, 'runs' => $runs];
		}
		return ['ok' => true, 'rows' => $rows, 'at' => time()];
	}
	public static function r_clean() {
		global $wpdb;
		$before = self::db_counts();
		$keep = 5; $del = 0;
		foreach ($wpdb->get_col("SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type='revision'") as $parent) {
			$ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='revision' AND post_parent=%d ORDER BY post_date DESC", $parent));
			foreach (array_slice($ids, $keep) as $id) { if (wp_delete_post_revision((int) $id)) $del++; }
		}
		foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_status='auto-draft' AND post_date < DATE_SUB(NOW(), INTERVAL 2 DAY)") as $id) wp_delete_post((int) $id, true);
		foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_status='trash' AND post_type NOT IN ('djp_booking') AND post_modified < DATE_SUB(NOW(), INTERVAL 7 DAY)") as $id) wp_delete_post((int) $id, true);
		foreach ($wpdb->get_col("SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash')") as $id) wp_delete_comment((int) $id, true);
		delete_expired_transients(true);
		$after = self::db_counts();
		return ['ok' => true, 'message' => 'Database cleaned — removed ' . ($before['revisions'] - $after['revisions']) . ' old revisions, ' . ($before['autodrafts'] - $after['autodrafts']) . ' auto-drafts, ' . ($before['spam'] - $after['spam']) . ' spam comments and ' . max(0, $before['transients'] - $after['transients']) . ' expired temporary records. The latest ' . $keep . ' revisions of each page were kept.'] + self::r_state();
	}
	/** One click: install + switch on the free LiteSpeed Cache plugin (best on LiteSpeed servers). */
	public static function r_lscache() {
		if (!current_user_can('install_plugins') || !current_user_can('activate_plugins')) return new WP_Error('x', 'Your WordPress user can\'t install plugins.', ['status' => 403]);
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if (!self::lsc_installed()) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/misc.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			if (!WP_Filesystem()) return new WP_Error('x', 'WordPress can\'t write plugin files on this server. Install "LiteSpeed Cache" from Plugins → Add New instead.', ['status' => 500]);
			$up = new Plugin_Upgrader(new WP_Ajax_Upgrader_Skin());
			$r = $up->install('https://downloads.wordpress.org/plugin/litespeed-cache.latest-stable.zip');
			if (is_wp_error($r) || !$r) return new WP_Error('x', 'Couldn\'t install LiteSpeed Cache' . (is_wp_error($r) ? ': ' . $r->get_error_message() : '') . '. Install it from Plugins → Add New instead.', ['status' => 500]);
		}
		$a = activate_plugin(self::LSC);
		if (is_wp_error($a)) return new WP_Error('x', 'Installed, but couldn\'t switch it on: ' . $a->get_error_message(), ['status' => 500]);
		self::purge(); // its cache takes over from the built-in one
		return ['ok' => true, 'message' => 'LiteSpeed Cache is installed and on — it now caches your pages (the built-in cache steps aside).'] + self::r_state();
	}
}

/** True if this response is setting a cookie (e.g. a cart or login) — never cache those. */
function djp_sets_cookie() {
	foreach (headers_list() as $h) if (stripos($h, 'Set-Cookie:') === 0) return true;
	return false;
}
