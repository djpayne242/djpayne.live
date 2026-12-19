<?php
if (!defined('ABSPATH')) exit;
define('DJL_VER', '1.6.0');

/* ---------- options (Appearance → Customize → DJ Payne Live) ---------- */
function djl_defaults() {
	return [
		'phone' => '(242) 820-4246',
		'email' => 'info@djpayne.live',
		'address' => 'Prince Charles Drive, Nassau, The Bahamas',
		'hours' => "Mon – Sat: 8:00 am – 8:00 pm\nSunday: Closed",
		'promo' => '25% off for new clients',
		'hero_kicker' => 'Nassau · The Bahamas',
		'hero_title' => 'Your next event, <em>painless.</em>',
		'hero_sub' => 'Professional DJ services you can trust — weddings, birthdays, corporate events and club nights across The Bahamas.',
		'facebook' => 'https://www.facebook.com/paynethedj',
		'instagram' => 'https://www.instagram.com/djpaynedaledgen/',
		'youtube' => 'https://www.youtube.com/@djpaynedaledgen/videos',
		'twitter' => 'https://twitter.com/djpaynedaledgen',
		'tiktok' => 'https://tiktok.com/@djpaynelive',
		'founder' => 'Francis Joseph',
	];
}
function djl($key) {
	$d = djl_defaults();
	$v = get_theme_mod('djl_' . $key, $d[$key] ?? '');
	return $v === '' ? ($d[$key] ?? '') : $v;
}
function djl_tel() { return 'tel:+1' . substr(preg_replace('/\D/', '', djl('phone')), -10); }
function djl_img($rel) { return get_template_directory_uri() . '/assets/img/' . $rel; }
function djl_book_url($args = []) {
	if (class_exists('DJP_Shortcodes')) return DJP_Shortcodes::book_url($args);
	return $args ? add_query_arg($args, home_url('/book/')) : home_url('/book/');
}

add_action('customize_register', function ($c) {
	$c->add_section('djl', ['title' => 'DJ Payne Live', 'priority' => 25]);
	$labels = [
		'phone' => 'Phone', 'email' => 'Email', 'address' => 'Address', 'hours' => 'Booking hours', 'promo' => 'Promo badge (leave blank to hide)',
		'hero_kicker' => 'Hero small heading', 'hero_title' => 'Hero headline (use <em> for the red italic word)', 'hero_sub' => 'Hero text',
		'facebook' => 'Facebook URL', 'instagram' => 'Instagram URL', 'youtube' => 'YouTube URL', 'twitter' => 'X / Twitter URL', 'tiktok' => 'TikTok URL', 'founder' => 'Founder name',
	];
	foreach ($labels as $k => $l) {
		$c->add_setting('djl_' . $k, ['default' => djl_defaults()[$k], 'sanitize_callback' => in_array($k, ['hero_title'], true) ? 'wp_kses_post' : (in_array($k, ['hours', 'hero_sub', 'address'], true) ? 'sanitize_textarea_field' : 'sanitize_text_field')]);
		$c->add_control('djl_' . $k, ['label' => $l, 'section' => 'djl', 'type' => in_array($k, ['hours', 'hero_sub'], true) ? 'textarea' : 'text']);
	}
});

/* ---------- setup ---------- */
add_action('after_setup_theme', function () {
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
	add_theme_support('woocommerce');
	add_theme_support('custom-logo', ['height' => 80, 'width' => 400, 'flex-width' => true, 'flex-height' => true]);
	register_nav_menus(['primary' => 'Main menu', 'footer' => 'Footer menu']);
});

add_action('wp_enqueue_scripts', function () {
	wp_enqueue_style('djl-fonts', 'https://fonts.googleapis.com/css2?family=Anton&family=Manrope:wght@400;500;600;700;800&display=swap', [], null);
	wp_enqueue_style('djl-main', get_template_directory_uri() . '/assets/css/main.css', [], DJL_VER);
	wp_enqueue_script('djl-main', get_template_directory_uri() . '/assets/js/main.js', [], DJL_VER, true);
	// The booking plugin's card styles are used on several pages.
	if (wp_style_is('djp-booking', 'registered')) wp_enqueue_style('djp-booking');
}, 20);

add_action('wp_head', function () {
	echo '<link rel="icon" href="' . esc_url(djl_img('djp-mark.png')) . '">' . "\n";
	echo '<meta name="theme-color" content="#0a0a0b">' . "\n";
}, 2);

/* ---------- first activation: pages, home page, menu ---------- */
add_action('after_switch_theme', 'djl_install');
function djl_install() {
	$pages = ['home' => 'Home', 'services' => 'Services', 'about' => 'About', 'book' => 'Book', 'contact' => 'Contact'];
	$ids = [];
	foreach ($pages as $slug => $title) {
		$p = get_page_by_path($slug);
		$ids[$slug] = $p ? $p->ID : wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug, 'post_content' => $slug === 'book' ? '[djp_booking]' : '']);
	}
	if (!empty($ids['home'])) { update_option('show_on_front', 'page'); update_option('page_on_front', $ids['home']); }
	$locs = get_theme_mod('nav_menu_locations', []);
	if (empty($locs['primary'])) {
		$menu = wp_get_nav_menu_object('DJ Payne Main') ?: null;
		$mid = $menu ? $menu->term_id : wp_create_nav_menu('DJ Payne Main');
		if (!is_wp_error($mid) && !$menu) {
			foreach (['home', 'services', 'about', 'contact'] as $i => $slug) {
				wp_update_nav_menu_item($mid, 0, ['menu-item-title' => $pages[$slug], 'menu-item-object' => 'page', 'menu-item-object-id' => $ids[$slug], 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish', 'menu-item-position' => $i + 1]);
			}
		}
		if (!is_wp_error($mid)) { $locs['primary'] = $mid; set_theme_mod('nav_menu_locations', $locs); }
	}
	flush_rewrite_rules();
}

/* Old URLs from the previous site. */
add_action('template_redirect', function () {
	$path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
	$map = ['request-quote' => djl_book_url(), 'pricing' => home_url('/services/'), 'services-detail' => home_url('/services/')];
	if (isset($map[$path])) { wp_redirect($map[$path], 301); exit; }
});

/* Fallback menu when none is assigned. */
function djl_menu_fallback() {
	echo '<ul class="nav-list">';
	foreach (['/' => 'Home', '/services/' => 'Services', '/about/' => 'About', '/contact/' => 'Contact'] as $u => $l) echo '<li><a href="' . esc_url(home_url($u)) . '">' . esc_html($l) . '</a></li>';
	echo '</ul>';
}

/* ---------- contact form ---------- */
add_action('admin_post_nopriv_djl_contact', 'djl_contact');
add_action('admin_post_djl_contact', 'djl_contact');
function djl_contact() {
	$back = wp_get_referer() ?: home_url('/contact/');
	if (!isset($_POST['_djl']) || !wp_verify_nonce($_POST['_djl'], 'djl_contact') || !empty($_POST['website'])) { wp_safe_redirect(add_query_arg('sent', 'err', $back)); exit; }
	$name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
	$email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
	$phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
	$msg = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));
	if (!$name || !is_email($email) || !$msg) { wp_safe_redirect(add_query_arg('sent', 'err', $back) . '#contact-form'); exit; }
	$to = class_exists('DJP_Settings') ? DJP_Settings::get('notify_email') : get_option('admin_email');
	$ok = wp_mail($to, 'Website message from ' . $name, "Name: $name\nEmail: $email\nPhone: $phone\n\n$msg", ['Reply-To: ' . $name . ' <' . $email . '>']);
	wp_safe_redirect(add_query_arg('sent', $ok ? '1' : 'mailfail', $back) . '#contact-form');
	exit;
}

/* ---------- helpers for templates ---------- */
function djl_page_hero($title, $kicker = '', $img = 'hero/ballroom.jpg', $lead = '') { ?>
	<section class="page-hero">
		<div class="ph-bg" style="background-image:url(<?php echo esc_url(djl_img($img)); ?>)"></div>
		<div class="wrap ph-in reveal">
			<?php if ($kicker) : ?><span class="eyebrow"><?php echo esc_html($kicker); ?></span><?php endif; ?>
			<h1><?php echo wp_kses_post($title); ?></h1>
			<?php if ($lead) : ?><p class="lead"><?php echo esc_html($lead); ?></p><?php endif; ?>
		</div>
	</section>
<?php }

function djl_team() {
	return [
		['DJ Payne', 'Founder · Resident DJ', 'team/dj-payne.jpg'],
		['Selector 3D', 'Resident DJ', 'team/selector-3d.jpg'],
		['Selector Ty', 'Resident DJ · Host', 'team/selector-ty.jpg'],
		['DJ Hype', 'Resident DJ', 'team/dj-hype.jpg'],
	];
}

function djl_socials() {
	$icons = [
		'instagram' => '<svg viewBox="0 0 24 24"><path d="M12 2.2c3.2 0 3.6 0 4.8.1 3.3.1 4.8 1.7 4.9 4.9.1 1.3.1 1.6.1 4.8s0 3.6-.1 4.8c-.1 3.2-1.7 4.8-4.9 4.9-1.3.1-1.6.1-4.8.1s-3.6 0-4.8-.1c-3.3-.1-4.8-1.7-4.9-4.9C2.2 15.6 2.2 15.2 2.2 12s0-3.6.1-4.8C2.4 3.9 3.9 2.4 7.2 2.3 8.4 2.2 8.8 2.2 12 2.2zm0 4.7a5.1 5.1 0 100 10.2 5.1 5.1 0 000-10.2zm0 8.4a3.3 3.3 0 110-6.6 3.3 3.3 0 010 6.6zm5.3-9.8a1.2 1.2 0 100 2.4 1.2 1.2 0 000-2.4z"/></svg>',
		'facebook' => '<svg viewBox="0 0 24 24"><path d="M14 8.5V6.8c0-.8.5-1 1-1h2.4V2.1L14.1 2C10.5 2 9.7 4.7 9.7 6.4v2.1H7.6v3.9h2.1V22h4.3v-9.6h3l.4-3.9H14z"/></svg>',
		'youtube' => '<svg viewBox="0 0 24 24"><path d="M23 7.2a3 3 0 00-2.1-2.1C19 4.6 12 4.6 12 4.6s-7 0-8.9.5A3 3 0 001 7.2 31 31 0 00.6 12 31 31 0 001 16.8a3 3 0 002.1 2.1c1.9.5 8.9.5 8.9.5s7 0 8.9-.5a3 3 0 002.1-2.1 31 31 0 00.4-4.8 31 31 0 00-.4-4.8zM9.7 15V9l5.8 3-5.8 3z"/></svg>',
		'tiktok' => '<svg viewBox="0 0 24 24"><path d="M19.6 6.7a4.8 4.8 0 01-3.8-4.2V2h-3.4v13.4a2.9 2.9 0 11-2-2.7V9.2a6.3 6.3 0 105.4 6.2V8.6a8.2 8.2 0 003.8 1V6.7z"/></svg>',
		'twitter' => '<svg viewBox="0 0 24 24"><path d="M17.8 3h3.1l-6.8 7.7 8 10.3h-6.3l-4.9-6.4L5.3 21H2.2l7.3-8.3L1.8 3h6.4l4.4 5.9L17.8 3zm-1.1 16.2h1.7L7.4 4.7H5.6l11.1 14.5z"/></svg>',
	];
	echo '<div class="socials">';
	foreach ($icons as $k => $svg) { $u = djl($k); if ($u) echo '<a href="' . esc_url($u) . '" target="_blank" rel="noopener" aria-label="' . esc_attr(ucfirst($k)) . '">' . $svg . '</a>'; }
	echo '</div>';
}


/* Day / Night / Auto switch (header, top right). Choice is saved in the browser; Auto follows the device setting. */
function djl_mode_switch() {
	$sun = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4.2"/><path d="M12 1.8v2.6M12 19.6v2.6M4.8 4.8l1.8 1.8M17.4 17.4l1.8 1.8M1.8 12h2.6M19.6 12h2.6M4.8 19.2l1.8-1.8M17.4 6.6l1.8-1.8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
	$moon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 14.6A8.6 8.6 0 019.4 3.5a8.6 8.6 0 1011.1 11.1z"/></svg>';
	$auto = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.6" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 3.4a8.6 8.6 0 010 17.2z"/></svg>';
	echo '<div class="mode-switch" role="radiogroup" aria-label="Colour mode">';
	foreach (['day' => ['Day', $sun], 'night' => ['Night', $moon], 'auto' => ['Auto', $auto]] as $k => $v) {
		echo '<button type="button" role="radio" class="ms-btn ms-' . $k . '" data-mode="' . $k . '" aria-checked="false" title="' . esc_attr($v[0]) . '">' . $v[1] . '<span>' . esc_html($v[0]) . '</span></button>';
	}
	echo '</div>';
}

/* ---------- works with or without the DJ Payne Live plugin ---------- */
/** Run a booking-plugin shortcode only when the plugin is active (otherwise show nothing instead of raw [codes]). */
function djl_sc($code) {
	if (!preg_match('/^\[([a-z0-9_]+)/', $code, $m) || !shortcode_exists($m[1])) return '';
	return do_shortcode($code);
}
add_action('admin_notices', function () {
	if (!current_user_can('activate_plugins') || shortcode_exists('djp_booking')) return;
	$s = function_exists('get_current_screen') ? get_current_screen() : null;
	if (!$s || !in_array($s->id, ['dashboard', 'themes', 'plugins'], true)) return;
	echo '<div class="notice notice-warning"><p><strong>DJ Payne Live theme:</strong> install and activate the <strong>DJ Payne Live</strong> plugin for packages, booking, invoices and card payments. <a href="https://github.com/djpayne242/djpayne.live/releases/latest/download/djpayne-live.zip">Download djpayne-live.zip</a> → <a href="' . esc_url(admin_url('plugin-install.php?tab=upload')) . '">Plugins → Add New → Upload Plugin</a>.</p></div>';
});

/* ---------- one-click theme updates from GitHub (djpayne242/djpayne.live releases) ---------- */
function djl_gh_release($force = false) {
	$c = get_site_transient('djl_gh_release');
	if (!$force && is_array($c)) return $c;
	$out = ['version' => '', 'zip' => '', 'url' => 'https://github.com/djpayne242/djpayne.live/releases'];
	$res = wp_remote_get('https://api.github.com/repos/djpayne242/djpayne.live/releases/latest', ['timeout' => 12, 'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'DJ-Payne-Live-Theme']]);
	if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) {
		$j = json_decode(wp_remote_retrieve_body($res), true);
		$out['version'] = ltrim((string) ($j['tag_name'] ?? ''), 'vV');
		$out['url'] = (string) ($j['html_url'] ?? $out['url']);
		foreach ((array) ($j['assets'] ?? []) as $a) if (($a['name'] ?? '') === 'djpayne-live-theme.zip') $out['zip'] = $a['browser_download_url'];
		set_site_transient('djl_gh_release', $out, 6 * HOUR_IN_SECONDS);
	} else {
		set_site_transient('djl_gh_release', $out, 30 * MINUTE_IN_SECONDS);
	}
	return $out;
}
add_filter('pre_set_site_transient_update_themes', function ($t) {
	if (!is_object($t)) return $t;
	$slug = basename(get_template_directory());
	$mine = wp_get_theme($slug);
	if (!$mine->exists()) return $t;
	$r = djl_gh_release();
	$item = ['theme' => $slug, 'new_version' => $r['version'] ?: $mine->get('Version'), 'url' => $r['url'], 'package' => $r['zip'], 'requires' => '6.2', 'requires_php' => '7.4'];
	if ($r['version'] && $r['zip'] && version_compare($r['version'], $mine->get('Version'), '>')) { $t->response[$slug] = $item; unset($t->no_update[$slug]); }
	else { $t->no_update[$slug] = $item; unset($t->response[$slug]); }
	return $t;
});
// Keep the folder name "djpayne-live" whatever the download unzips to.
add_filter('upgrader_source_selection', function ($source, $remote, $upgrader, $extra = []) {
	if (empty($extra['theme']) || $extra['theme'] !== basename(get_template_directory())) return $source;
	$want = trailingslashit($remote) . $extra['theme'] . '/';
	if (trailingslashit($source) === $want) return $source;
	global $wp_filesystem;
	return ($wp_filesystem && $wp_filesystem->move($source, $want, true)) ? $want : $source;
}, 10, 4);
add_action('upgrader_process_complete', function () { delete_site_transient('djl_gh_release'); }, 10, 0);

// Turn on WordPress auto-updates for this theme once (it can still be switched off under Appearance → Themes).
add_action('admin_init', function () {
	if (get_option('djl_autoupdate_v1')) return;
	$list = (array) get_site_option('auto_update_themes', []);
	$me = basename(get_template_directory());
	if (!in_array($me, $list, true)) { $list[] = $me; update_site_option('auto_update_themes', $list); }
	update_option('djl_autoupdate_v1', 1);
});
add_action('load-update-core.php', function () { if (!empty($_GET['force-check'])) delete_site_transient('djl_gh_release'); });

/* ---------- login / account menu (header) ---------- */
function djl_account_links() {
	$acc = function_exists('djp_account_url') ? djp_account_url() : wp_login_url();
	if (!is_user_logged_in()) {
		return ['in' => false, 'login' => function_exists('djp_account_url') ? $acc : wp_login_url(home_url(add_query_arg([]))), 'register' => function_exists('djp_account_url') ? djp_account_url(['tab' => 'register']) : wp_registration_url()];
	}
	$u = wp_get_current_user();
	$items = [];
	$staff = function_exists('djp_is_staff') ? djp_is_staff() : current_user_can('manage_options');
	if ($staff && class_exists('DJP_FrontAdmin')) $items[] = ['DJ Admin', DJP_FrontAdmin::url(), 'admin'];
	if (current_user_can('manage_options')) $items[] = ['WordPress dashboard', admin_url(), 'wp'];
	if (function_exists('djp_account_url')) {
		$items[] = [$staff ? 'My account' : 'My dashboard', $acc, 'dash'];
		if (!$staff) { $items[] = ['My bookings & invoices', $acc . '#bookings', 'inv']; $items[] = ['My details', $acc . '#details', 'me']; }
	}
	$items[] = ['Book a DJ', djl_book_url(), 'book'];
	return ['in' => true, 'name' => $u->first_name ?: $u->display_name, 'initial' => strtoupper(mb_substr($u->first_name ?: $u->display_name, 0, 1)), 'role' => current_user_can('manage_options') ? 'Admin' : ($staff ? 'DJ' : 'Customer'), 'items' => $items, 'logout' => wp_logout_url(home_url('/'))];
}
function djl_account_menu() {
	$a = djl_account_links();
	if (!$a['in']) {
		echo '<a class="acct-btn acct-login" href="' . esc_url($a['login']) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg><span>Log in</span></a>';
		return;
	}
	echo '<div class="acct"><button type="button" class="acct-btn acct-toggle" aria-expanded="false" aria-haspopup="true" aria-controls="acct-menu"><span class="acct-av">' . esc_html($a['initial']) . '</span><span class="acct-name">' . esc_html($a['name']) . '</span><svg class="acct-caret" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>';
	echo '<div class="acct-menu" id="acct-menu" hidden><div class="acct-hd"><b>' . esc_html($a['name']) . '</b><small>' . esc_html($a['role']) . '</small></div>';
	foreach ($a['items'] as $it) echo '<a href="' . esc_url($it[1]) . '" class="acct-i acct-' . esc_attr($it[2]) . '">' . esc_html($it[0]) . '</a>';
	echo '<a href="' . esc_url($a['logout']) . '" class="acct-i acct-out">Log out</a></div></div>';
}
/** Login / account links inside the phone menu. */
function djl_account_mobile() {
	$a = djl_account_links();
	echo '<div class="nav-acct">';
	if (!$a['in']) { echo '<a href="' . esc_url($a['login']) . '">Log in</a><a href="' . esc_url($a['register']) . '">Create account</a>'; }
	else {
		echo '<span class="nav-acct-who">Signed in as <b>' . esc_html($a['name']) . '</b></span>';
		foreach ($a['items'] as $it) if ($it[2] !== 'book' && $it[2] !== 'wp') echo '<a href="' . esc_url($it[1]) . '">' . esc_html($it[0]) . '</a>';
		echo '<a href="' . esc_url($a['logout']) . '">Log out</a>';
	}
	echo '</div>';
}
