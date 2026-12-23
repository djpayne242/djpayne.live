<?php
/**
 * Plugin Name: DJ Payne Live
 * Plugin URI:  https://github.com/djpayne242/djpayne.live
 * Description: DJ Payne Live bookings — packages and services, online booking, instant invoices, credit-card payment through WooCommerce, the /dj-admin/ page and FAQ. Pair it with the "DJ Payne Live" theme; Preview mode lets admins see the new theme before visitors do.
 * Version:     1.13.0
 * Author:      Dj Payne Events
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: djpayne-live
 */

if (!defined('ABSPATH')) exit;

// Don't load twice if the separate "DJ Payne Bookings & Invoices" plugin is also active.
if (defined('DJP_VERSION') || class_exists('DJP_Catalog')) {
	add_action('admin_notices', function () {
		echo '<div class="notice notice-error"><p><strong>DJ Payne Live:</strong> please deactivate the separate "DJ Payne Bookings &amp; Invoices" plugin — it is already included in DJ Payne Live.</p></div>';
	});
	return;
}

define('DJP_VERSION', '1.13.0');
define('DJP_FILE', __FILE__);
define('DJP_DIR', plugin_dir_path(__FILE__));
define('DJP_URL', plugin_dir_url(__FILE__));
define('DJL_THEME', 'djpayne-live');
define('DJP_IMG', DJP_URL . 'assets/img/');
define('DJL_THEME_ZIP', 'https://github.com/djpayne242/djpayne.live/releases/latest');

/* ---------- booking engine ---------- */
require_once DJP_DIR . 'includes/class-djp-speed.php';
require_once DJP_DIR . 'includes/class-djp-settings.php';
require_once DJP_DIR . 'includes/class-djp-catalog.php';
require_once DJP_DIR . 'includes/class-djp-pricing.php';
require_once DJP_DIR . 'includes/class-djp-bookings.php';
require_once DJP_DIR . 'includes/class-djp-emails.php';
require_once DJP_DIR . 'includes/class-djp-woo.php';
require_once DJP_DIR . 'includes/class-djp-invoice.php';
require_once DJP_DIR . 'includes/class-djp-rest.php';
require_once DJP_DIR . 'includes/class-djp-shortcodes.php';
require_once DJP_DIR . 'includes/class-djp-admin.php';
require_once DJP_DIR . 'includes/class-djp-categories.php';
require_once DJP_DIR . 'includes/class-djp-faq.php';
require_once DJP_DIR . 'includes/class-djp-frontadmin.php';
require_once DJP_DIR . 'includes/class-djp-accounts.php';
require_once DJP_DIR . 'includes/class-djp-portal.php';
require_once DJP_DIR . 'includes/class-djp-updater.php';
require_once DJP_DIR . 'includes/class-djp-security.php';
require_once DJP_DIR . 'includes/class-djp-seo.php';
require_once DJP_DIR . 'includes/class-djp-messages.php';
require_once DJP_DIR . 'includes/class-djp-calendar.php';
require_once DJP_DIR . 'includes/class-djp-bank.php';
require_once DJP_DIR . 'includes/class-djp-issuers.php';

DJP_Catalog::init();
DJP_Bookings::init();
DJP_Woo::init();
DJP_Invoice::init();
DJP_REST::init();
DJP_Shortcodes::init();
if (is_admin()) DJP_Admin::init();
DJP_Categories::init();
DJP_FAQ::init();
DJP_FrontAdmin::init();
DJP_Updater::init();
DJP_Security::init();
DJP_SEO::init();
DJP_Messages::init();
DJP_Calendar::init();
DJP_Bank::init();
DJP_Issuers::init();
DJP_Speed::init();

function djp_money($amount) {
	$amount = (float) $amount;
	$sym = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '$';
	return ($amount < 0 ? '-' : '') . $sym . number_format(abs($amount), 2);
}

// Logo and starter service photos ship with the plugin, so they work with any theme.
add_filter('djp_invoice_logo', function ($logo) { return $logo ?: DJP_IMG . 'logo-light-bg.png'; });
add_filter('djp_service_image_fallback', function ($url, $id) {
	$key = sanitize_file_name((string) get_post_meta($id, '_djp_img', true));
	return ($key && file_exists(DJP_DIR . 'assets/img/services/' . $key . '.jpg')) ? DJP_IMG . 'services/' . $key . '.jpg' : $url;
}, 10, 2);

/* ---------- site design: Off / Preview / Live (uses the separately installed "DJ Payne Live" theme) ---------- */

/** Is the DJ Payne Live theme installed in wp-content/themes? */
function djl_theme_installed() {
	return is_dir(get_theme_root() . '/' . DJL_THEME) && file_exists(get_theme_root() . '/' . DJL_THEME . '/style.css');
}

/** Refresh WordPress's theme list (used when moving from the old all-in-one plugin, which carried the theme inside it). */
function djl_refresh_theme_roots() {
	delete_site_transient('theme_roots');
	search_theme_directories(true);
	if (get_stylesheet() === DJL_THEME) {
		$root = get_raw_theme_root(DJL_THEME, true);
		if ($root) { update_option('stylesheet_root', $root); update_option('template_root', $root); }
	}
}
// Upgrade safety: versions up to 1.2.0 carried the theme inside the plugin. If the live theme's files are gone,
// point WordPress at the installed theme, or fall back to the previous theme until the theme ZIP is installed.
add_action('setup_theme', function () {
	if (get_option('stylesheet') !== DJL_THEME || is_dir(get_stylesheet_directory())) return;
	djl_refresh_theme_roots();
	if (is_dir(get_stylesheet_directory())) return;
	DJL_Design::restore();
	update_option(DJL_Design::OPT, 'preview');
	update_option('djl_need_theme', 1);
}, 0);

// The theme ZIP gets its own Version; make sure WordPress sees it as installed theme "djpayne-live".
add_action('admin_init', function () { if (djl_theme_installed()) delete_option('djl_need_theme'); });

class DJL_Design {
	const OPT = 'djl_design_mode'; // off | preview | live

	public static function mode() { return get_option(self::OPT, 'preview'); }

	public static function key() {
		$k = get_option('djl_preview_key');
		if (!$k) { $k = wp_generate_password(16, false, false); update_option('djl_preview_key', $k, false); }
		return $k;
	}

	public static function preview_url() { return add_query_arg('djl_preview', self::key(), home_url('/')); }

	/** Should this front-end request see the new design while in Preview mode? */
	public static function previewing() {
		if (self::mode() !== 'preview' || is_admin()) return false;
		static $yes = null;
		if ($yes !== null) return $yes;
		$key = self::key();
		if (isset($_GET['djl_preview'])) {
			$v = sanitize_text_field(wp_unslash($_GET['djl_preview']));
			if ($v === 'off') { setcookie('djl_prev', '', time() - 3600, COOKIEPATH ?: '/', COOKIE_DOMAIN); $_COOKIE['djl_prev'] = ''; return $yes = false; }
			if (hash_equals($key, $v)) { setcookie('djl_prev', $key, time() + 14 * DAY_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true); $_COOKIE['djl_prev'] = $key; }
		}
		if (!empty($_COOKIE['djl_prev']) && hash_equals($key, (string) $_COOKIE['djl_prev'])) return $yes = true;
		return $yes = (is_user_logged_in() && current_user_can('manage_options'));
	}

	public static function init() {
		add_action('setup_theme', function () {
			if (!self::previewing()) return;
			if (!djl_theme_installed()) return; // theme not installed: keep current site
			add_filter('stylesheet', function () { return DJL_THEME; });
			add_filter('template', function () { return DJL_THEME; });
			// Never let a page cache store the preview for normal visitors.
			if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
			add_action('send_headers', function () { nocache_headers(); header('X-LiteSpeed-Cache-Control: no-cache'); });
			do_action('litespeed_control_set_nocache', 'DJ Payne Live preview');
		}, 1);
		add_action('admin_bar_menu', [__CLASS__, 'bar'], 100);
		add_action('wp_body_open', [__CLASS__, 'ribbon']);
		if (is_admin()) {
			add_action('admin_menu', function () { add_submenu_page('djp-bookings', 'Website design', 'Website design', 'manage_options', 'djl-design', [__CLASS__, 'page']); }, 20);
			add_action('admin_post_djl_design', [__CLASS__, 'save']);
			add_action('admin_notices', [__CLASS__, 'notice']);
		}
	}

	public static function ribbon() {
		if (!self::previewing()) return;
		echo '<div style="position:fixed;left:12px;bottom:12px;z-index:9999;background:#e31b23;color:#fff;font:700 12px/1 Manrope,Arial,sans-serif;letter-spacing:.06em;padding:9px 12px;border-radius:999px;box-shadow:0 8px 24px rgba(0,0,0,.4)">PREVIEW · new design — visitors still see the current site'
			. (current_user_can('manage_options') ? ' · <a style="color:#fff" href="' . esc_url(admin_url('admin.php?page=djl-design')) . '">Go live</a>' : '') . '</div>';
	}

	public static function bar($bar) {
		if (!current_user_can('manage_options')) return;
		$m = self::mode();
		$bar->add_node(['id' => 'djl', 'title' => $m === 'live' ? 'DJ Payne design: Live' : ($m === 'preview' ? 'DJ Payne design: Preview' : 'DJ Payne design: Off'), 'href' => admin_url('admin.php?page=djl-design')]);
	}

	public static function notice() {
		$s = get_current_screen();
		if (!$s || !current_user_can('manage_options')) return;
		if (!djl_theme_installed() && in_array($s->id, ['dashboard', 'plugins', 'themes', 'toplevel_page_djp-bookings'], true)) {
			echo '<div class="notice notice-warning"><p><strong>Install the DJ Payne Live theme</strong> to use the new website design. ' . (get_option('djl_need_theme') ? 'Your site went back to its previous theme because the design is now a separate theme. ' : '') . '<a href="' . esc_url(DJL_THEME_ZIP) . '">Download the theme ZIP (djpayne-live-theme-…zip)</a>, then upload it in <a href="' . esc_url(admin_url('theme-install.php?upload')) . '">Appearance → Themes → Add New → Upload Theme</a> (no need to activate it — use <a href="' . esc_url(admin_url('admin.php?page=djl-design')) . '">Website design</a> to preview and go live).</p></div>';
			return;
		}
		if (strpos((string) $s->id, 'djl-design') !== false) return;
		if (self::mode() === 'preview' && in_array($s->id, ['dashboard', 'plugins', 'themes'], true)) {
			echo '<div class="notice notice-info"><p><strong>DJ Payne Live is in Preview mode.</strong> <a href="' . esc_url(home_url('/')) . '" target="_blank">View the new design</a> (only you and people with your preview link see it) · <a href="' . esc_url(admin_url('admin.php?page=djl-design')) . '">Go live or share preview</a></p></div>';
		}
	}

	public static function page() {
		$m = self::mode();
		$cur = wp_get_theme();
		echo '<div class="wrap"><h1>Website design</h1>';
		if (!empty($_GET['djl_msg'])) echo '<div class="notice notice-success"><p>' . esc_html(wp_unslash($_GET['djl_msg'])) . '</p></div>';
		echo '<style>.djl-modes{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;max-width:1000px;margin:18px 0}.djl-modes label{display:block;background:#fff;border:2px solid #ddd;border-radius:12px;padding:16px 18px;cursor:pointer}.djl-modes input:checked+div{color:#000}.djl-modes label:has(input:checked){border-color:#e31b23;box-shadow:0 0 0 3px rgba(227,27,35,.12)}.djl-modes b{font-size:15px}.djl-modes p{margin:6px 0 0;color:#555}.djl-link{display:flex;gap:6px;max-width:760px}.djl-link input{flex:1;font-family:monospace}</style>';
		if (!djl_theme_installed()) echo '<div class="notice notice-warning inline"><p><strong>The DJ Payne Live theme is not installed yet.</strong> <a href="' . esc_url(DJL_THEME_ZIP) . '">Download the theme ZIP (djpayne-live-theme-…zip)</a> and upload it in <a href="' . esc_url(admin_url('theme-install.php?upload')) . '">Appearance → Themes → Add New → Upload Theme</a>. You don\'t need to activate it — Preview and Go live below take care of that.</p></div>';
		else echo '<p>DJ Payne Live theme: <strong>installed (version ' . esc_html(wp_get_theme(DJL_THEME)->get('Version')) . ')</strong></p>';
		echo '<p>Active theme for visitors: <strong>' . esc_html($m === 'live' ? 'DJ Payne Live (new design)' : $cur->get('Name')) . '</strong></p>';
		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">' . wp_nonce_field('djl_design', '_wpnonce', true, false) . '<input type="hidden" name="action" value="djl_design"><div class="djl-modes">';
		$opts = [
			'preview' => ['Preview', 'You (logged-in admins) and anyone with the private link below see the new design. Everyone else sees the current site.'],
			'live' => ['Go live', 'Everyone sees the new design. Your current theme is remembered so you can switch back any time.'],
			'off' => ['Off', 'Everyone sees the current site. Booking pages and invoices still work.'],
		];
		foreach ($opts as $k => $o) echo '<label><input type="radio" name="mode" value="' . $k . '"' . checked($m, $k, false) . '> <b>' . esc_html($o[0]) . '</b><p>' . esc_html($o[1]) . '</p></label>';
		echo '</div>';
		submit_button('Save');
		echo '</form>';
		if ($m === 'preview') {
			$u = self::preview_url();
			echo '<h2>Private preview link</h2><p>Open this on your phone or send it to someone — it shows the new design for 14 days on that device without logging in. Add <code>?djl_preview=off</code> to any page to stop previewing.</p>';
			echo '<div class="djl-link"><input readonly value="' . esc_attr($u) . '" onclick="this.select()"><a class="button" target="_blank" href="' . esc_url($u) . '">Open</a></div>';
			echo '<p><a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=djl_design&newkey=1'), 'djl_design')) . '">Make a new link (old link stops working)</a></p>';
		}
		echo '<h2>Next steps</h2><ol><li>Check prices in <a href="' . esc_url(admin_url('edit.php?post_type=djp_service')) . '">Packages &amp; Services</a> and options in <a href="' . esc_url(admin_url('admin.php?page=djp-settings')) . '">Settings</a>.</li><li>Turn on a card payment method in <a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=checkout')) . '">WooCommerce → Payments</a>.</li><li>Try a booking at <a target="_blank" href="' . esc_url(home_url('/book/')) . '">/book/</a>.</li></ol></div>';
	}

	public static function save() {
		if (!current_user_can('manage_options')) wp_die('Not allowed');
		check_admin_referer('djl_design');
		$back = admin_url('admin.php?page=djl-design');
		if (!empty($_GET['newkey'])) { delete_option('djl_preview_key'); self::key(); wp_safe_redirect(add_query_arg('djl_msg', rawurlencode('New preview link created.'), $back)); exit; }
		$to = sanitize_key($_POST['mode'] ?? 'preview');
		if (!in_array($to, ['off', 'preview', 'live'], true)) $to = 'preview';
		$was = self::mode();
		djl_refresh_theme_roots();
		if ($to === 'live' && !djl_theme_installed()) { wp_safe_redirect(add_query_arg('djl_msg', rawurlencode('Install the DJ Payne Live theme first (see the note below), then click Go live.'), $back)); exit; }
		if ($to === 'live' && get_stylesheet() !== DJL_THEME) {
			update_option('djl_prev_theme', ['stylesheet' => get_stylesheet(), 'template' => get_template()]);
			switch_theme(DJL_THEME);
		} elseif ($to !== 'live' && $was === 'live') {
			self::restore();
		}
		update_option(self::OPT, $to);
		do_action('litespeed_purge_all');
		$msg = ['live' => 'The new design is live for everyone.', 'preview' => 'Preview mode on — only admins and people with the preview link see the new design.', 'off' => 'New design turned off.'][$to];
		wp_safe_redirect(add_query_arg('djl_msg', rawurlencode($msg), $back));
		exit;
	}

	public static function restore() {
		$prev = get_option('djl_prev_theme');
		if (is_array($prev) && !empty($prev['stylesheet']) && wp_get_theme($prev['stylesheet'])->exists()) switch_theme($prev['stylesheet']);
		elseif (get_stylesheet() === DJL_THEME) { $fallback = WP_Theme::get_core_default_theme(); if ($fallback) switch_theme($fallback->get_stylesheet()); }
	}
}
DJL_Design::init();

/* ---------- activation ---------- */
register_activation_hook(__FILE__, function () {
	DJP_Catalog::register();
	DJP_Bookings::register();
	DJP_Invoice::rewrite();
	DJP_Categories::register();
	DJP_FrontAdmin::rewrite();
	DJP_Catalog::seed();
	if (!get_option(DJL_Design::OPT)) update_option(DJL_Design::OPT, 'preview');
	DJL_Design::key();
	djl_refresh_theme_roots();
	if (!get_page_by_path('book')) wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Book', 'post_name' => 'book', 'post_content' => '[djp_booking]']);
	foreach (['services' => 'Services', 'about' => 'About', 'contact' => 'Contact'] as $slug => $title) {
		if (!get_page_by_path($slug)) wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug]);
	}
	flush_rewrite_rules();
});
register_deactivation_hook(__FILE__, function () {
	// The theme is separate now and keeps working on its own, so it is left as it is.
	do_action('litespeed_purge_all');
	flush_rewrite_rules();
});

/** One-time correction of the old phone number and address in saved settings. */
add_action('init', function () {
	if (get_option('djp_contact_fix_v1')) return;
	$s = get_option('djp_settings');
	if (is_array($s)) {
		if (isset($s['business_phone'])) $s['business_phone'] = str_replace('810-4246', '820-4246', $s['business_phone']);
		if (isset($s['business_addr'])) $s['business_addr'] = trim(str_replace(['#22 Jean Street, ', '#22 Jean Street'], '', $s['business_addr']));
		update_option('djp_settings', $s);
	}
	foreach (['djl_phone' => ['810-4246', '820-4246'], 'djl_address' => ['#22 Jean Street, ', '']] as $mod => $r) {
		$v = get_theme_mod($mod);
		if (is_string($v) && $v !== '') set_theme_mod($mod, trim(str_replace($r[0], $r[1], $v)));
	}
	update_option('djp_contact_fix_v1', 1);
}, 5);

/* ---------- updates: install new GitHub releases automatically ---------- */
// Turn on WordPress auto-updates for this plugin once (it can still be switched off on the Plugins screen).
add_action('admin_init', function () {
	if (get_option('djp_autoupdate_v1')) return;
	$list = (array) get_site_option('auto_update_plugins', []);
	$me = plugin_basename(__FILE__);
	if (!in_array($me, $list, true)) { $list[] = $me; update_site_option('auto_update_plugins', $list); }
	update_option('djp_autoupdate_v1', 1);
});
// "Check again" on Dashboard → Updates asks GitHub right away instead of using the 6-hour cache.
add_action('load-update-core.php', function () { if (!empty($_GET['force-check'])) delete_site_transient('djp_gh_release'); });
