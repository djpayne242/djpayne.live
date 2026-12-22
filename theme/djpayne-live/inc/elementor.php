<?php
/**
 * DJ Payne Live × Elementor
 * - "DJ Payne Live" widget category with one widget per section,
 * - pages built with Elementor are shown full width between the theme's header and footer,
 * - optional Elementor footer template,
 * - Appearance → Elementor pages: build every page with the widgets in one click (with undo).
 */
if (!defined('ABSPATH')) exit;

function djl_el_active() { return did_action('elementor/loaded') && class_exists('\Elementor\Plugin'); }

/** Widget classes keyed by section. */
function djl_el_widget_classes() {
	return [
		'hero' => 'DJL_W_Hero', 'ticker' => 'DJL_W_Ticker', 'intro' => 'DJL_W_Intro', 'packages' => 'DJL_W_Packages', 'calendar' => 'DJL_W_Calendar', 'services' => 'DJL_W_Services',
		'how' => 'DJL_W_How', 'why' => 'DJL_W_Why', 'team' => 'DJL_W_Team', 'mixes' => 'DJL_W_Mixes', 'gallery' => 'DJL_W_Gallery', 'contact' => 'DJL_W_Contact',
		'cta' => 'DJL_W_Cta', 'footer' => 'DJL_W_Footer', 'page_hero' => 'DJL_W_Page_Hero', 'booking' => 'DJL_W_Booking', 'faq' => 'DJL_W_Faq',
		'about_story' => 'DJL_W_About_Story', 'values' => 'DJL_W_Values', 'contact_form' => 'DJL_W_Contact_Form', 'map' => 'DJL_W_Map',
	];
}

add_action('elementor/elements/categories_registered', function ($m) {
	$m->add_category('djpayne', ['title' => 'DJ Payne Live', 'icon' => 'eicon-headphones']);
});
add_action('elementor/widgets/register', function ($m) {
	require_once get_template_directory() . '/inc/elementor-widgets.php';
	foreach (djl_el_widget_classes() as $cls) $m->register(new $cls());
});
// Theme styles + slider script inside the Elementor preview.
add_action('elementor/preview/enqueue_styles', function () { wp_enqueue_style('djl-main'); });
// Customizer changes → refresh Elementor's cached CSS / element output so pages update straight away.
add_action('customize_save_after', function () {
	if (djl_el_active()) \Elementor\Plugin::$instance->files_manager->clear_cache();
	do_action('litespeed_purge_all');
});

/** Is the current page built with Elementor (or open in the Elementor editor)? */
function djl_el_page($id = null) {
	if (!djl_el_active()) return false;
	$id = $id ?: get_the_ID();
	if (!$id) return false;
	$P = \Elementor\Plugin::$instance;
	if (isset($P->preview) && $P->preview->is_preview_mode($id)) return true;
	$doc = $P->documents->get($id);
	// An Elementor page with nothing in it (e.g. opened once and saved empty) never hides the theme layout.
	return $doc && $doc->is_built_with_elementor() && djl_el_has_content($id);
}

/** Does the page's Elementor layout contain at least one widget? */
function djl_el_has_content($id) {
	$data = get_post_meta($id, '_elementor_data', true);
	if (is_array($data)) $data = wp_json_encode($data);
	return is_string($data) && strpos($data, '"widgetType"') !== false;
}

/** Use at the top of a page template: shows the Elementor layout and returns true when the page is built with Elementor. */
function djl_el_render() {
	if (!is_singular() || !djl_el_page(get_queried_object_id())) return false;
	get_header();
	echo '<div class="djl-el">';
	while (have_posts()) { the_post(); the_content(); }
	echo '</div>';
	get_footer();
	return true;
}

/** Elementor footer template, if chosen in Appearance → Customize → DJ Payne Live → Footer. */
function djl_el_footer_id() {
	$id = (int) get_theme_mod('djl_footer_tpl', 0);
	return ($id && djl_el_active() && get_post_status($id) === 'publish') ? $id : 0;
}

/* ---------- body class + transparent header on Elementor pages that start with a hero ---------- */
add_filter('body_class', function ($c) {
	if (is_singular() && djl_el_page(get_queried_object_id())) $c[] = 'djl-el-page';
	return $c;
});

/* ================= Appearance → Elementor pages ================= */
function djl_el_id() { return substr(md5(uniqid('', true) . wp_rand()), 0, 7); }

/** Plain section values → Elementor widget settings (images as media, toggles as yes/'', lists with _id). */
function djl_el_settings($sec, $vals) {
	$defs = djl_section_defs()[$sec]['fields'];
	$out = [];
	foreach ($vals as $k => $v) {
		if (!isset($defs[$k])) continue;
		$f = djl_field($defs[$k]);
		if ($f['type'] === 'image') $v = ['url' => (string) $v, 'id' => ''];
		elseif ($f['type'] === 'toggle') $v = $v ? 'yes' : '';
		elseif ($f['type'] === 'list') {
			$v = array_map(function ($it) use ($f) {
				$row = ['_id' => djl_el_id()];
				foreach ($f['sub'] as $sk => $sraw) $row[$sk] = $sraw[1] === 'image' ? ['url' => (string) ($it[$sk] ?? ''), 'id' => ''] : ($it[$sk] ?? '');
				return $row;
			}, (array) $v);
		}
		$out[$k] = $v;
	}
	if ($out && !empty(djl_section_defs()[$sec]['cz'])) $out['djl_source'] = 'custom';
	return $out;
}

/** One full-width row holding one widget (container or section/column, whichever the site uses). */
function djl_el_row($sec, $vals = []) {
	$w = ['id' => djl_el_id(), 'elType' => 'widget', 'widgetType' => 'djl-' . str_replace('_', '-', $sec), 'settings' => (object) djl_el_settings($sec, $vals), 'elements' => []];
	$zero = ['unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => true];
	$containers = djl_el_active() && \Elementor\Plugin::$instance->experiments->is_feature_active('container');
	if ($containers) {
		return ['id' => djl_el_id(), 'elType' => 'container', 'isInner' => false, 'elements' => [$w], 'settings' => [
			'content_width' => 'full', 'padding' => $zero, 'flex_gap' => ['unit' => 'px', 'size' => 0, 'column' => '0', 'row' => '0', 'isLinked' => true], '_title' => djl_section_defs()[$sec]['title'],
		]];
	}
	return ['id' => djl_el_id(), 'elType' => 'section', 'isInner' => false, 'settings' => ['layout' => 'full_width', 'gap' => 'no', '_title' => djl_section_defs()[$sec]['title']], 'elements' => [
		['id' => djl_el_id(), 'elType' => 'column', 'isInner' => false, 'settings' => ['_column_size' => 100, 'padding' => $zero], 'elements' => [$w]],
	]];
}

/** The layout of each page, built from the widgets. Empty values = follow the Customizer. */
function djl_el_layouts($raw = false) {
	$I = 'djl_img';
	$L = [
		'home' => [['hero'], ['ticker'], ['intro'], ['packages'], ['calendar'], ['services'], ['how'], ['why'], ['team'], ['mixes'], ['gallery'], ['contact']],
		'services' => [
			['page_hero', ['image' => $I('hero/hero-crowd.jpg'), 'kicker' => 'Transparent pricing', 'title' => 'Packages &amp; <em>services</em>', 'lead' => 'Choose a curated package or build your own. Every price is shown up front — book online and get your invoice instantly.']],
			['packages', ['kicker' => 'Packages', 'title' => 'Signature <em>packages.</em>', 'text' => 'Extra hours on the night are billed at the hourly rate shown on each package.', 'bg' => 'plain']],
			['services', ['kicker' => 'À la carte', 'title' => 'DJ, host &amp; <em>booths.</em>', 'text' => 'Hourly services are booked by the hour — choose the hours you need when you book (minimums apply).', 'kinds' => 'service', 'limit' => 0, 'btn_label' => '', 'bg' => 'alt']],
			['services', ['kicker' => 'Add-ons', 'title' => 'Lighting, effects &amp; <em>staging.</em>', 'text' => 'Add these to any package or booking.', 'kinds' => 'addon', 'limit' => 0, 'btn_label' => '', 'bg' => 'plain']],
			['faq', ['kicker' => 'Good to know', 'title' => 'Booking <em>questions.</em>', 'limit' => 6, 'buttons' => 'all', 'bg' => 'alt']],
		],
		'about' => [
			['page_hero', ['image' => $I('hero/confetti.jpg'), 'kicker' => 'Our story', 'title' => 'About <em>Dj Payne Live</em>', 'lead' => 'Ready to handle any event, any time — with the most recognised DJ team in The Bahamas.']],
			['about_story'],
			['team', ['kicker' => 'Our team', 'title' => 'Meet the <em>DJs.</em>', 'text' => 'Every DJ is a seasoned professional who knows how to read a room.', 'bg' => 'alt']],
			['values'],
		],
		'contact' => [
			['page_hero', ['image' => $I('hero/ballroom.jpg'), 'kicker' => 'Contact', 'title' => 'Get in <em>touch</em>', 'lead' => 'Questions about a date, a package or a custom quote? We usually reply the same day.']],
			['contact_form'], ['map'],
		],
		'faq' => [
			['page_hero', ['image' => $I('hero/ballroom.jpg'), 'kicker' => 'FAQ', 'title' => 'Frequently asked <em>questions</em>', 'lead' => 'Everything you need to know about booking Dj Payne Live. Still have a question? Call or message us.']],
			['faq', ['buttons' => 'book']],
		],
		'book' => [
			['page_hero', ['image' => $I('hero/hero-dj.jpg'), 'kicker' => 'Book online', 'title' => 'Book <em>Dj Payne Live</em>', 'lead' => 'Choose your package, tell us about your event and get your invoice instantly — pay a deposit or in full by credit card.', 'slim' => 1]],
			['booking'],
		],
	];
	if ($raw || !function_exists('djl_page_banner')) return $L;
	// Page banners changed in DJ Admin → Settings → Page banner
	foreach ($L as $slug => &$rows) foreach ($rows as &$row) if ($row[0] === 'page_hero') $row[1] = djl_page_banner($slug, $row[1] ?? []);
	unset($rows, $row);
	return $L;
}

function djl_el_page_ids() {
	$ids = [];
	foreach (array_keys(djl_el_layouts()) as $slug) {
		if ($slug === 'home') { $id = (int) get_option('page_on_front'); if (!$id) { $p = get_page_by_path('home'); $id = $p ? $p->ID : 0; } }
		else { $p = get_page_by_path($slug); $id = $p ? $p->ID : 0; }
		if ($id) $ids[$slug] = $id;
	}
	return $ids;
}

function djl_el_build($only = null, $footer = true) {
	$done = [];
	foreach (djl_el_page_ids() as $slug => $id) {
		if ($only && !in_array($slug, (array) $only, true)) continue;
		if (!get_post_meta($id, '_djl_el_backup', true)) {
			update_post_meta($id, '_djl_el_backup', [
				'mode' => get_post_meta($id, '_elementor_edit_mode', true), 'data' => get_post_meta($id, '_elementor_data', true),
				'type' => get_post_meta($id, '_elementor_template_type', true), 'tpl' => get_post_meta($id, '_wp_page_template', true), 't' => time(),
			]);
		}
		$rows = array_map(function ($r) { return djl_el_row($r[0], $r[1] ?? []); }, djl_el_layouts()[$slug]);
		update_post_meta($id, '_elementor_edit_mode', 'builder');
		update_post_meta($id, '_elementor_template_type', 'wp-page');
		update_post_meta($id, '_elementor_version', defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : '');
		update_post_meta($id, '_elementor_data', wp_slash(wp_json_encode($rows)));
		update_post_meta($id, '_wp_page_template', 'default');
		delete_post_meta($id, '_elementor_css');
		$done[] = get_the_title($id);
	}
	// footer template
	$fid = 0;
	if ($footer) $fid = (int) get_option('djl_el_footer_tpl_id');
	if ($footer && (!$fid || get_post_status($fid) !== 'publish')) {
		$fid = wp_insert_post(['post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => 'DJ Payne Footer']);
		if ($fid && !is_wp_error($fid)) {
			$containers = \Elementor\Plugin::$instance->experiments->is_feature_active('container');
			update_post_meta($fid, '_elementor_edit_mode', 'builder');
			update_post_meta($fid, '_elementor_template_type', $containers ? 'container' : 'section');
			update_post_meta($fid, '_elementor_version', defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : '');
			update_post_meta($fid, '_elementor_data', wp_slash(wp_json_encode([djl_el_row('cta'), djl_el_row('footer')])));
			wp_set_object_terms($fid, $containers ? 'container' : 'section', 'elementor_library_type');
			update_option('djl_el_footer_tpl_id', $fid);
		}
	}
	if ($footer && $fid && !is_wp_error($fid)) set_theme_mod('djl_footer_tpl', (string) $fid);
	if (djl_el_active()) \Elementor\Plugin::$instance->files_manager->clear_cache();
	do_action('litespeed_purge_all');
	update_option('djl_el_built', time());
	return $done;
}

function djl_el_undo() {
	foreach (djl_el_page_ids() as $slug => $id) {
		$b = get_post_meta($id, '_djl_el_backup', true);
		if (!is_array($b)) continue;
		foreach (['mode' => '_elementor_edit_mode', 'data' => '_elementor_data', 'type' => '_elementor_template_type', 'tpl' => '_wp_page_template'] as $k => $meta) {
			if ($b[$k] === '' || $b[$k] === null) delete_post_meta($id, $meta); else update_post_meta($id, $meta, wp_slash($b[$k]));
		}
		delete_post_meta($id, '_djl_el_backup');
		delete_post_meta($id, '_elementor_css');
	}
	set_theme_mod('djl_footer_tpl', '0');
	if (djl_el_active()) \Elementor\Plugin::$instance->files_manager->clear_cache();
	do_action('litespeed_purge_all');
	delete_option('djl_el_built');
}

add_action('admin_menu', function () {
	add_theme_page('Elementor pages', 'Elementor pages', 'manage_options', 'djl-elementor', 'djl_el_admin_page');
});

add_action('admin_post_djl_el', function () {
	if (!current_user_can('manage_options')) wp_die('Not allowed');
	check_admin_referer('djl_el');
	$do = sanitize_key($_POST['do'] ?? '');
	$back = admin_url('themes.php?page=djl-elementor');
	if (!djl_el_active()) { wp_safe_redirect(add_query_arg('m', 'noel', $back)); exit; }
	if ($do === 'build') { djl_el_build(); wp_safe_redirect(add_query_arg('m', 'built', $back)); exit; }
	if ($do === 'undo') { djl_el_undo(); wp_safe_redirect(add_query_arg('m', 'undone', $back)); exit; }
	wp_safe_redirect($back); exit;
});

function djl_el_admin_page() {
	$m = sanitize_key($_GET['m'] ?? '');
	$built = (int) get_option('djl_el_built');
	echo '<div class="wrap"><h1>Elementor pages</h1>';
	if ($m === 'built') echo '<div class="notice notice-success"><p><strong>Done!</strong> Your pages are now built with the DJ Payne Live widgets. Open any page and click <strong>Edit with Elementor</strong>.</p></div>';
	if ($m === 'undone') echo '<div class="notice notice-success"><p>Pages are back to the theme layouts.</p></div>';
	if ($m === 'noel' || !djl_el_active()) {
		echo '<div class="notice notice-warning"><p><strong>Elementor is not active.</strong> Install and activate the free Elementor plugin (Plugins → Add New → search "Elementor"), then come back here.</p></div></div>';
		return;
	}
	echo '<p style="max-width:760px;font-size:14px">This rebuilds your pages with the <strong>DJ Payne Live</strong> Elementor widgets — Hero slider, Category ticker, The Dj Payne experience, Packages, Services &amp; add-ons, How booking works, Why choose us, The team, Mix CDs, Photo strip, Visit or call, Let\'s make it unforgettable and Footer — plus page banners, booking form, FAQ and contact widgets for the inner pages.</p>';
	echo '<p style="max-width:760px;font-size:14px">The pages look the same afterwards. Every widget starts from <a href="' . esc_url(admin_url('customize.php?autofocus[panel]=djl_panel')) . '">Appearance → Customize → DJ Payne Live</a>; change a widget in Elementor to override it for that spot only. Drag widgets to reorder, add Elementor\'s own widgets anywhere, or remove what you don\'t need.</p>';
	echo '<table class="widefat striped" style="max-width:760px;margin:18px 0"><thead><tr><th>Page</th><th>Status</th><th></th></tr></thead><tbody>';
	foreach (djl_el_page_ids() as $slug => $id) {
		$isEl = djl_el_page($id);
		echo '<tr><td><strong>' . esc_html(get_the_title($id)) . '</strong></td><td>' . ($isEl ? '<span style="color:#1a7f37">Built with Elementor</span>' : 'Theme layout') . '</td><td>'
			. ($isEl ? '<a class="button" href="' . esc_url(admin_url('post.php?post=' . $id . '&action=elementor')) . '">Edit with Elementor</a>' : '') . ' <a class="button-link" href="' . esc_url(get_permalink($id)) . '" target="_blank">View</a></td></tr>';
	}
	$fid = djl_el_footer_id();
	echo '<tr><td><strong>Footer</strong></td><td>' . ($fid ? '<span style="color:#1a7f37">Elementor template</span>' : 'Built-in footer') . '</td><td>' . ($fid ? '<a class="button" href="' . esc_url(admin_url('post.php?post=' . $fid . '&action=elementor')) . '">Edit with Elementor</a>' : '') . '</td></tr>';
	echo '</tbody></table>';
	echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:10px;align-items:center">' . wp_nonce_field('djl_el', '_wpnonce', true, false) . '<input type="hidden" name="action" value="djl_el">';
	echo '<button class="button button-primary button-hero" name="do" value="build" onclick="return confirm(\'Rebuild Home, Services, About, Contact, FAQ and Book with the DJ Payne Live widgets? ' . ($built ? 'Any changes you made in Elementor on these pages will be replaced.' : 'You can undo this here.') . '\')">' . ($built ? 'Rebuild pages' : 'Build my pages with Elementor') . '</button>';
	if ($built) echo '<button class="button button-hero" name="do" value="undo" onclick="return confirm(\'Go back to the theme layouts? The Elementor versions of these pages will be removed.\')">Undo — back to theme layouts</button>';
	echo '</form></div>';
}

/* 1.8.1 — one time: a home page that Elementor left empty is rebuilt with the DJ Payne Live widgets (backup kept; Undo on Appearance → Elementor pages). */
add_action('wp_loaded', function () {
	if (get_option('djl_el_home_fix_v1') || !djl_el_active()) return;
	$ids = djl_el_page_ids();
	if (empty($ids['home'])) return;
	update_option('djl_el_home_fix_v1', time());
	$id = $ids['home'];
	if (get_post_meta($id, '_elementor_edit_mode', true) === 'builder' && !djl_el_has_content($id)) {
		djl_el_build(['home'], false);
		update_option('djl_el_home_fix_done', $id);
	}
}, 20);

/* 1.10 — one time: put the Booking calendar right under Packages on an Elementor-built home page. */
add_action('wp_loaded', function () {
	if (get_option('djl_cal_home_v1') || !djl_el_active()) return;
	update_option('djl_cal_home_v1', time());
	$id = (int) get_option('page_on_front');
	if (!$id || get_post_meta($id, '_elementor_edit_mode', true) !== 'builder') return;
	$raw = get_post_meta($id, '_elementor_data', true);
	$rows = is_array($raw) ? $raw : json_decode((string) $raw, true);
	if (!is_array($rows)) return;
	$json = wp_json_encode($rows);
	if (strpos($json, '"djl-calendar"') !== false || strpos($json, '"djl-packages"') === false) return;
	$out = [];
	foreach ($rows as $row) {
		$out[] = $row;
		if (strpos(wp_json_encode($row), '"djl-packages"') !== false) $out[] = djl_el_row('calendar');
	}
	update_post_meta($id, '_elementor_data', wp_slash(wp_json_encode($out)));
	delete_post_meta($id, '_elementor_css');
	\Elementor\Plugin::$instance->files_manager->clear_cache();
	do_action('litespeed_purge_all');
}, 25);
