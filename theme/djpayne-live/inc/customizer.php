<?php
/**
 * Appearance → Customize → DJ Payne Live
 * One panel section per page section (from inc/sections.php), plus contact details & social links.
 */
if (!defined('ABSPATH')) exit;

function djl_cz_sanitize_url($v) {
	$v = trim((string) $v);
	if ($v === '' || $v[0] === '#' || $v[0] === '{' || $v[0] === '/') return sanitize_text_field($v);
	return esc_url_raw($v);
}
function djl_cz_sanitize_toggle($v) { return empty($v) ? 0 : 1; }

function djl_cz_add($c, $section, $id, $type, $label, $default, $opts = [], $desc = '') {
	$san = [
		'html' => 'wp_kses_post', 'textarea' => 'sanitize_textarea_field', 'url' => 'djl_cz_sanitize_url', 'image' => 'esc_url_raw',
		'toggle' => 'djl_cz_sanitize_toggle', 'number' => 'absint', 'select' => 'sanitize_key', 'text' => 'sanitize_text_field',
	][$type] ?? 'sanitize_text_field';
	if ($type === 'select') $san = function ($v) use ($opts, $default) { return array_key_exists($v, $opts) ? $v : $default; };
	$c->add_setting($id, ['default' => $default, 'sanitize_callback' => $san, 'transport' => 'refresh']);
	$args = ['label' => $label, 'section' => $section, 'description' => $desc];
	if ($type === 'image') { $c->add_control(new WP_Customize_Image_Control($c, $id, $args)); return; }
	$args['type'] = ['html' => 'textarea', 'textarea' => 'textarea', 'toggle' => 'checkbox', 'number' => 'number', 'select' => 'select', 'url' => 'text'][$type] ?? 'text';
	if ($type === 'select') $args['choices'] = $opts;
	$c->add_control($id, $args);
}

add_action('customize_register', function ($c) {
	$c->add_panel('djl_panel', ['title' => 'DJ Payne Live', 'priority' => 25, 'description' => 'Change the text, photos and buttons of every section. The Elementor widgets start from these settings too — anything you change inside an Elementor widget overrides it for that widget only.']);

	/* contact details & social */
	$c->add_section('djl', ['title' => 'Contact details & social', 'panel' => 'djl_panel', 'priority' => 1]);
	$labels = [
		'phone' => 'Phone', 'email' => 'Email', 'address' => 'Address', 'hours' => 'Booking hours', 'founder' => 'Founder name',
		'facebook' => 'Facebook URL', 'instagram' => 'Instagram URL', 'youtube' => 'YouTube URL', 'twitter' => 'X / Twitter URL', 'tiktok' => 'TikTok URL',
	];
	foreach ($labels as $k => $l) {
		$c->add_setting('djl_' . $k, ['default' => djl_defaults()[$k], 'sanitize_callback' => in_array($k, ['hours', 'address'], true) ? 'sanitize_textarea_field' : 'sanitize_text_field']);
		$c->add_control('djl_' . $k, ['label' => $l, 'section' => 'djl', 'type' => $k === 'hours' ? 'textarea' : 'text']);
	}

	/* one section per page section */
	$prio = 10;
	foreach (djl_section_defs() as $sec => $def) {
		if (empty($def['cz'])) continue;
		$sid = 'djl_sec_' . $sec;
		$c->add_section($sid, ['title' => $def['title'], 'panel' => 'djl_panel', 'priority' => $prio++, 'description' => $def['desc'] ?? '']);
		foreach ($def['fields'] as $k => $raw) {
			$f = djl_field($raw);
			$base = 'djl_' . $sec . '_' . $k;
			if ($f['type'] !== 'list') { djl_cz_add($c, $sid, $base, $f['type'], $f['label'], $f['default'], $f['options'] ?? []); continue; }
			$single = rtrim(preg_replace('/s$/', '', $f['label']));
			for ($i = 0; $i < $f['max']; $i++) {
				foreach ($f['sub'] as $sk => $sraw) {
					$st = $sraw[1];
					$opts = $st === 'select' ? $sraw[2] : [];
					$sd = $f['default'][$i][$sk] ?? ($st === 'select' ? array_key_first($opts) : '');
					$desc = '';
					if ($sk === array_key_first($f['sub'])) $desc = $i < count($f['default']) ? '' : 'Optional — fill this in to add it.';
					djl_cz_add($c, $sid, $base . '_' . $i . '_' . $sk, $st, $single . ' ' . ($i + 1) . ' · ' . $sraw[0], $sd, $opts, $desc);
				}
			}
		}
	}

	/* footer source */
	$tpls = ['0' => 'Built-in footer (uses the settings above)'];
	foreach (get_posts(['post_type' => 'elementor_library', 'numberposts' => 50, 'post_status' => 'publish']) as $t) $tpls[(string) $t->ID] = 'Elementor template: ' . $t->post_title;
	$c->add_setting('djl_footer_tpl', ['default' => '0', 'sanitize_callback' => function ($v) { return (string) absint($v); }]);
	$c->add_control('djl_footer_tpl', ['label' => 'Footer built with', 'section' => 'djl_sec_footer', 'type' => 'select', 'choices' => $tpls, 'priority' => 1,
		'description' => 'Choose an Elementor template (Templates → Saved Templates) to design the footer in Elementor with the "Let\'s make it unforgettable" and "Footer" widgets.']);
}, 20);
