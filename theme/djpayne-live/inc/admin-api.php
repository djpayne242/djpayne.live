<?php
/**
 * Website settings used by DJ Admin → Settings (plugin) — the same values as
 * Appearance → Customize → DJ Payne Live and the Elementor widgets' "shared" content.
 * Also: per-widget Advanced settings (show/hide, devices, spacing, colours, anchor, custom CSS)
 * and the banner of each inner page.
 */
if (!defined('ABSPATH')) exit;

/** Pages with a banner (Page banner widget). */
function djl_banner_pages() { return ['about' => 'About', 'book' => 'Book', 'contact' => 'Contact', 'faq' => 'FAQ', 'services' => 'Services']; }

/** Banner values of one page: theme defaults + saved settings (djl_ph_{page}_{field}). */
function djl_page_banner($page, $defaults = []) {
	$out = $defaults;
	foreach (array_keys(djl_section_defs()['page_hero']['fields']) as $k) {
		$m = get_theme_mod('djl_ph_' . $page . '_' . $k, null);
		if ($m !== null) $out[$k] = $m;
	}
	return $out;
}

/* ---------------- Advanced settings ---------------- */
function djl_adv_defs() {
	return [
		'show' => ['Show this section', 'toggle', 1],
		'hide_phone' => ['Hide on phones', 'toggle', 0],
		'hide_desktop' => ['Hide on computers & tablets', 'toggle', 0],
		'anchor' => ['Section ID (for links like #my-section)', 'text', ''],
		'css_class' => ['Extra CSS class', 'text', ''],
		'pad_top' => ['Space above (px, empty = normal)', 'number', ''],
		'pad_bottom' => ['Space below (px, empty = normal)', 'number', ''],
		'bg_color' => ['Background colour', 'color', ''],
		'text_color' => ['Text colour', 'color', ''],
		'accent_color' => ['Accent colour (red highlights)', 'color', ''],
		'custom_css' => ['Custom CSS — use & for this section, e.g. & h2{font-size:60px}', 'css', ''],
	];
}
function djl_adv($sec) {
	$saved = get_theme_mod('djl_adv_' . $sec, []);
	$out = [];
	foreach (djl_adv_defs() as $k => $f) $out[$k] = is_array($saved) && array_key_exists($k, $saved) ? $saved[$k] : $f[2];
	return $out;
}
function djl_adv_is_default($a) {
	foreach (djl_adv_defs() as $k => $f) if ((string) $a[$k] !== (string) $f[2]) return false;
	return true;
}

/** Wraps a section with its Advanced settings. Returns false when the section is switched off. */
function djl_adv_open($sec) {
	$a = djl_adv($sec);
	if (empty($a['show'])) return false;
	if (djl_adv_is_default($a)) return '';
	$cls = 'djl-s djl-s-' . str_replace('_', '-', $sec);
	if (!empty($a['hide_phone'])) $cls .= ' djl-hide-phone';
	if (!empty($a['hide_desktop'])) $cls .= ' djl-hide-desktop';
	if ($a['css_class'] !== '') $cls .= ' ' . implode(' ', array_map('sanitize_html_class', preg_split('/\s+/', $a['css_class'])));
	$sel = '.djl-s-' . str_replace('_', '-', $sec);
	$css = '';
	$rule = [];
	if ($a['pad_top'] !== '') $rule[] = 'padding-top:' . (int) $a['pad_top'] . 'px!important';
	if ($a['pad_bottom'] !== '') $rule[] = 'padding-bottom:' . (int) $a['pad_bottom'] . 'px!important';
	if ($a['bg_color'] !== '') $rule[] = 'background:' . $a['bg_color'] . '!important';
	if ($a['text_color'] !== '') $rule[] = 'color:' . $a['text_color'];
	if ($rule) $css .= $sel . '>*{' . implode(';', $rule) . '}';
	if ($a['text_color'] !== '') $css .= $sel . ' h1,' . $sel . ' h2,' . $sel . ' h3,' . $sel . ' p{color:' . $a['text_color'] . '}';
	if ($a['accent_color'] !== '') $css .= $sel . '{--red:' . $a['accent_color'] . ';--red2:' . $a['accent_color'] . '}' . $sel . ' em{color:' . $a['accent_color'] . '}';
	if (trim($a['custom_css']) !== '') $css .= str_replace('&', $sel, $a['custom_css']);
	$css = str_ireplace(['</style', '<script'], '', $css);
	return ($css ? '<style>' . $css . '</style>' : '') . '<div class="' . esc_attr($cls) . '"' . ($a['anchor'] !== '' ? ' id="' . esc_attr(sanitize_title($a['anchor'])) . '"' : '') . '>';
}

/* ---------------- sanitising ---------------- */
function djl_clean($type, $v, $opts = [], $default = '') {
	$v = is_scalar($v) ? (string) $v : '';
	switch ($type) {
		case 'html': return wp_kses_post($v);
		case 'textarea': return sanitize_textarea_field($v);
		case 'url': return function_exists('djl_cz_sanitize_url') ? djl_cz_sanitize_url($v) : esc_url_raw($v);
		case 'image': return esc_url_raw(trim($v));
		case 'toggle': return empty($v) || $v === '0' || $v === 'false' ? 0 : 1;
		case 'number': return $v === '' ? '' : max(0, (int) $v);
		case 'select': return array_key_exists($v, (array) $opts) ? $v : $default;
		case 'color': $v = trim($v); return preg_match('/^(#[0-9a-f]{3,8}|rgba?\([0-9.,\s%]+\))$/i', $v) ? $v : '';
		case 'css': return trim(wp_strip_all_tags($v));
		default: return sanitize_text_field($v);
	}
}

/* ---------------- schema for DJ Admin ---------------- */
function djl_admin_field($k, $raw) {
	$f = djl_field($raw);
	$o = ['key' => $k, 'label' => $f['label'], 'type' => $f['type']];
	if ($f['type'] === 'select') $o['options'] = $f['options'];
	if ($f['type'] === 'list') {
		$o['max'] = $f['max'];
		$o['sub'] = [];
		foreach ($f['sub'] as $sk => $sraw) {
			$s = ['key' => $sk, 'label' => $sraw[0], 'type' => $sraw[1]];
			if ($sraw[1] === 'select') $s['options'] = $sraw[2];
			$o['sub'][] = $s;
		}
	}
	return $o;
}

function djl_admin_schema() {
	$secs = [];
	foreach (djl_section_defs() as $key => $d) {
		$fields = [];
		foreach ($d['fields'] as $k => $raw) $fields[] = djl_admin_field($k, $raw);
		$s = ['key' => $key, 'title' => $d['title'], 'desc' => $d['desc'] ?? '', 'fields' => $fields, 'adv' => djl_adv($key)];
		if ($key === 'page_hero') {
			$raw = djl_el_layouts(true);
			$s['pages'] = [];
			foreach (djl_banner_pages() as $slug => $label) {
				$def = [];
				foreach ($raw[$slug] ?? [] as $r) if ($r[0] === 'page_hero') $def = array_merge(djl_get('page_hero'), $r[1] ?? []);
				$pg = get_page_by_path($slug);
				$s['pages'][$slug] = ['label' => $label, 'values' => djl_page_banner($slug, $def), 'url' => $pg ? get_permalink($pg) : home_url('/' . $slug . '/'),
					'elementor' => $pg && function_exists('djl_el_page') ? (bool) djl_el_page($pg->ID) : false];
			}
			$s['desc'] = 'The photo banner at the top of each inner page. Choose the page, then change its photo and text.';
		} else {
			$s['values'] = djl_get($key);
		}
		$secs[] = $s;
	}
	usort($secs, function ($a, $b) { return strcasecmp($a['title'], $b['title']); });
	$general = [];
	$labels = ['phone' => 'Phone', 'email' => 'Email', 'address' => 'Address', 'hours' => 'Booking hours', 'founder' => 'Founder name',
		'facebook' => 'Facebook link', 'instagram' => 'Instagram link', 'youtube' => 'YouTube link', 'twitter' => 'X / Twitter link', 'tiktok' => 'TikTok link'];
	foreach ($labels as $k => $l) $general[] = ['key' => $k, 'label' => $l, 'type' => in_array($k, ['hours', 'address'], true) ? 'textarea' : (in_array($k, ['facebook', 'instagram', 'youtube', 'twitter', 'tiktok'], true) ? 'url' : 'text'), 'value' => djl($k)];
	$adv = [];
	foreach (djl_adv_defs() as $k => $f) $adv[] = ['key' => $k, 'label' => $f[0], 'type' => $f[1]];
	return [
		'available' => true, 'theme' => DJL_VER, 'sections' => $secs, 'general' => $general, 'advanced' => $adv,
		'links' => ['customize' => admin_url('customize.php?autofocus[panel]=djl_panel'), 'elementor' => admin_url('themes.php?page=djl-elementor'), 'wp' => admin_url()],
		'elementorHome' => function_exists('djl_el_page') && ($h = (int) get_option('page_on_front')) ? djl_el_page($h) : false,
	];
}

function djl_admin_flush() {
	if (function_exists('djl_el_active') && djl_el_active()) \Elementor\Plugin::$instance->files_manager->clear_cache();
	do_action('litespeed_purge_all');
}

/** Save one widget: $vals = content, $adv = advanced, $page = banner page (Page banner only). */
function djl_admin_save($sec, $vals, $adv, $page = '') {
	$defs = djl_section_defs();
	if (empty($defs[$sec])) return new WP_Error('djl', 'Unknown section.');
	if ($sec === 'page_hero' && !isset(djl_banner_pages()[$page])) return new WP_Error('djl', 'Choose a page.');
	foreach ($defs[$sec]['fields'] as $k => $raw) {
		if (!is_array($vals) || !array_key_exists($k, $vals)) continue;
		$f = djl_field($raw);
		if ($sec === 'page_hero') { set_theme_mod('djl_ph_' . $page . '_' . $k, djl_clean($f['type'], $vals[$k], $f['options'] ?? [], $f['default'])); continue; }
		$base = 'djl_' . $sec . '_' . $k;
		if ($f['type'] === 'list') {
			$items = array_values(array_filter((array) $vals[$k], 'is_array'));
			for ($i = 0; $i < $f['max']; $i++) {
				foreach ($f['sub'] as $sk => $sraw) {
					$val = isset($items[$i]) ? djl_clean($sraw[1], $items[$i][$sk] ?? '', $sraw[2] ?? [], is_array($sraw[2] ?? null) ? array_key_first($sraw[2]) : '') : '';
					set_theme_mod($base . '_' . $i . '_' . $sk, $val);
				}
			}
		} else {
			set_theme_mod($base, djl_clean($f['type'], $vals[$k], $f['options'] ?? [], $f['default']));
		}
	}
	if (is_array($adv)) {
		$out = [];
		foreach (djl_adv_defs() as $k => $f) $out[$k] = array_key_exists($k, $adv) ? djl_clean($f[1], $adv[$k]) : $f[2];
		set_theme_mod('djl_adv_' . $sec, $out);
	}
	djl_admin_flush();
	return true;
}

/** Back to the theme's original content (and default Advanced settings). */
function djl_admin_reset($sec, $page = '') {
	$defs = djl_section_defs();
	if (empty($defs[$sec])) return new WP_Error('djl', 'Unknown section.');
	foreach ($defs[$sec]['fields'] as $k => $raw) {
		$f = djl_field($raw);
		if ($sec === 'page_hero') { if ($page) remove_theme_mod('djl_ph_' . $page . '_' . $k); continue; }
		$base = 'djl_' . $sec . '_' . $k;
		if ($f['type'] === 'list') { for ($i = 0; $i < $f['max']; $i++) foreach (array_keys($f['sub']) as $sk) remove_theme_mod($base . '_' . $i . '_' . $sk); }
		else remove_theme_mod($base);
	}
	if ($sec !== 'page_hero' || !$page) remove_theme_mod('djl_adv_' . $sec);
	djl_admin_flush();
	return true;
}

function djl_admin_save_general($vals) {
	foreach (['phone', 'email', 'address', 'hours', 'founder', 'facebook', 'instagram', 'youtube', 'twitter', 'tiktok'] as $k) {
		if (!array_key_exists($k, (array) $vals)) continue;
		$v = $vals[$k];
		if (in_array($k, ['hours', 'address'], true)) $v = sanitize_textarea_field($v);
		elseif ($k === 'email') $v = sanitize_email($v);
		elseif (in_array($k, ['facebook', 'instagram', 'youtube', 'twitter', 'tiktok'], true)) $v = esc_url_raw($v);
		else $v = sanitize_text_field($v);
		set_theme_mod('djl_' . $k, $v);
	}
	djl_admin_flush();
	return true;
}
