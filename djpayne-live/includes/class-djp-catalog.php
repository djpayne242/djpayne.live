<?php
if (!defined('ABSPATH')) exit;

/**
 * Packages, services and add-ons (custom post type djp_service).
 * kind:  package | service | addon
 * unit:  hour (price x event hours, with a minimum) | event (flat price x quantity)
 * Packages: flat price that includes N hours; extra hours billed at extra_hour.
 */
class DJP_Catalog {
	const PT = 'djp_service';

	public static function init() {
		add_action('init', [__CLASS__, 'register']);
		add_action('add_meta_boxes', [__CLASS__, 'meta_boxes']);
		add_action('save_post_' . self::PT, [__CLASS__, 'save'], 10, 2);
		add_filter('manage_' . self::PT . '_posts_columns', [__CLASS__, 'cols']);
		add_action('manage_' . self::PT . '_posts_custom_column', [__CLASS__, 'col'], 10, 2);
	}

	public static function register() {
		register_post_type(self::PT, [
			'labels' => [
				'name' => 'Packages & Services', 'singular_name' => 'Package / Service', 'add_new' => 'Add new',
				'add_new_item' => 'Add package, service or add-on', 'edit_item' => 'Edit package / service', 'all_items' => 'Packages & Services',
			],
			'public' => false, 'show_ui' => true, 'show_in_menu' => 'djp-bookings', 'supports' => ['title', 'editor', 'thumbnail', 'page-attributes'],
			'menu_icon' => 'dashicons-format-audio', 'show_in_rest' => false,
		]);
	}

	public static function fields() {
		return [
			'kind' => 'service', 'price' => 0, 'unit' => 'event', 'min_hours' => 0, 'included_hours' => 0,
			'extra_hour' => 0, 'max_qty' => 1, 'features' => '', 'badge' => '', 'short' => '', 'img' => '', 'featured' => 0, 'price_note' => '',
		];
	}

	public static function meta($id) {
		$out = [];
		foreach (self::fields() as $k => $d) {
			$v = get_post_meta($id, '_djp_' . $k, true);
			$out[$k] = ($v === '' || $v === null) ? $d : $v;
		}
		foreach (['price', 'min_hours', 'included_hours', 'extra_hour'] as $k) $out[$k] = (float) $out[$k];
		$out['max_qty'] = max(1, (int) $out['max_qty']);
		$out['featured'] = (int) $out['featured'];
		return $out;
	}

	/** Image URL: featured image > theme asset assets/img/services/{img}.jpg > plugin placeholder. */
	public static function image($id, $size = 'large') {
		if (has_post_thumbnail($id)) return get_the_post_thumbnail_url($id, $size);
		$key = sanitize_file_name((string) get_post_meta($id, '_djp_img', true));
		if ($key) {
			foreach (['jpg', 'webp', 'png'] as $ext) {
				$rel = 'assets/img/services/' . $key . '.' . $ext;
				if (file_exists(get_stylesheet_directory() . '/' . $rel)) return get_stylesheet_directory_uri() . '/' . $rel;
				if (file_exists(get_template_directory() . '/' . $rel)) return get_template_directory_uri() . '/' . $rel;
			}
		}
		return apply_filters('djp_service_image_fallback', '', $id);
	}

	/** Public catalog used by the booking form, the site and pricing. */
	public static function items($kind = null, $all = false) {
		$q = get_posts(['post_type' => self::PT, 'post_status' => $all ? ['publish', 'draft', 'pending', 'private'] : 'publish', 'numberposts' => -1, 'orderby' => ['menu_order' => 'ASC', 'date' => 'ASC']]);
		$out = [];
		foreach ($q as $p) {
			$m = self::meta($p->ID);
			if ($kind && $m['kind'] !== $kind) continue;
			$out[] = [
				'id' => $p->ID, 'slug' => $p->post_name, 'title' => get_the_title($p), 'kind' => $m['kind'], 'price' => $m['price'],
				'unit' => $m['unit'], 'min_hours' => $m['min_hours'], 'included_hours' => $m['included_hours'], 'extra_hour' => $m['extra_hour'],
				'max_qty' => $m['max_qty'], 'badge' => $m['badge'], 'featured' => $m['featured'], 'price_note' => $m['price_note'],
				'short' => $m['short'] ?: wp_trim_words(wp_strip_all_tags($p->post_content), 22),
				'description' => wp_strip_all_tags($p->post_content),
				'features' => array_values(array_filter(array_map('trim', explode("\n", (string) $m['features'])))),
				'image' => self::image($p->ID),
				'image_id' => (int) get_post_thumbnail_id($p->ID),
				'active' => $p->post_status === 'publish',
				'order' => (int) $p->menu_order,
			] + (class_exists('DJP_Categories') ? DJP_Categories::of($p->ID) : []);
		}
		return $out;
	}

	public static function find($id) {
		foreach (self::items() as $it) if ((int) $it['id'] === (int) $id) return $it;
		return null;
	}

	/** Human price label, e.g. "$175 / hr" or "from $450". */
	public static function price_label($it) {
		$p = djp_money($it['price']);
		$p = preg_replace('/\.00$/', '', $p);
		if ($it['kind'] === 'package') return $p;
		return $it['unit'] === 'hour' ? $p . ' / hr' : $p . ($it['price_note'] ? ' ' . $it['price_note'] : '');
	}

	/* ---------- admin ---------- */
	public static function meta_boxes() {
		add_meta_box('djp_service_box', 'Pricing & booking details', [__CLASS__, 'box'], self::PT, 'normal', 'high');
	}

	public static function box($post) {
		$m = self::meta($post->ID);
		wp_nonce_field('djp_service', 'djp_service_nonce');
		$f = function ($k, $label, $type = 'number', $help = '', $attr = '') use ($m) {
			echo '<p class="djp-f"><label><strong>' . esc_html($label) . '</strong><br>';
			if ($type === 'textarea') echo '<textarea name="djp[' . $k . ']" rows="5" style="width:100%">' . esc_textarea($m[$k]) . '</textarea>';
			else echo '<input type="' . $type . '" name="djp[' . $k . ']" value="' . esc_attr($m[$k]) . '" ' . $attr . ' style="width:100%;max-width:340px">';
			echo '</label>' . ($help ? '<br><span class="description">' . esc_html($help) . '</span>' : '') . '</p>';
		};
		echo '<style>.djp-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:4px 24px}</style><div class="djp-grid">';
		echo '<p><label><strong>Type</strong><br><select name="djp[kind]">';
		foreach (['package' => 'Package (bundle)', 'service' => 'Service (DJ, MC, booths…)', 'addon' => 'Add-on / effect'] as $k => $l) echo '<option value="' . $k . '"' . selected($m['kind'], $k, false) . '>' . $l . '</option>';
		echo '</select></label></p>';
		echo '<p><label><strong>Charged</strong><br><select name="djp[unit]">';
		foreach (['event' => 'Flat price per event (x quantity)', 'hour' => 'Per hour of the event'] as $k => $l) echo '<option value="' . $k . '"' . selected($m['unit'], $k, false) . '>' . $l . '</option>';
		echo '</select></label><br><span class="description">Packages are always a flat price.</span></p>';
		$f('price', 'Price', 'number', 'Package price, hourly rate, or flat price.', 'step="0.01" min="0"');
		$f('min_hours', 'Minimum hours (hourly items)', 'number', '', 'step="0.5" min="0"');
		$f('included_hours', 'Hours included (packages)', 'number', '', 'step="0.5" min="0"');
		$f('extra_hour', 'Extra hour rate (packages)', 'number', 'Billed for each hour beyond the included hours.', 'step="0.01" min="0"');
		$f('max_qty', 'Max quantity a customer can pick', 'number', 'For flat items, e.g. 2 sparkler pairs.', 'min="1"');
		$f('price_note', 'Price note', 'text', 'Optional, e.g. "15x15 floor" or "per pair".');
		$f('badge', 'Badge', 'text', 'Optional, e.g. "Most popular".');
		$f('img', 'Theme image key', 'text', 'Used when no featured image is set (dj, sound, floor, sparks, fog, booth, booth360, uplight, lights, bistro, stage, mc, wedding).');
		echo '<p><label><input type="checkbox" name="djp[featured]" value="1"' . checked($m['featured'], 1, false) . '> <strong>Highlight this package</strong></label></p>';
		echo '</div>';
		$f('short', 'Short description (cards)', 'text', '', 'style="width:100%"');
		$f('features', "What's included — one per line", 'textarea');
	}

	public static function save($id, $post) {
		if (!isset($_POST['djp_service_nonce']) || !wp_verify_nonce($_POST['djp_service_nonce'], 'djp_service')) return;
		if (!current_user_can('edit_post', $id) || wp_is_post_autosave($id)) return;
		$in = isset($_POST['djp']) ? wp_unslash((array) $_POST['djp']) : [];
		foreach (self::fields() as $k => $d) {
			if ($k === 'featured') { update_post_meta($id, '_djp_featured', empty($in['featured']) ? 0 : 1); continue; }
			$v = $in[$k] ?? $d;
			if ($k === 'features') $v = sanitize_textarea_field($v);
			elseif (in_array($k, ['kind'], true)) $v = in_array($v, ['package', 'service', 'addon'], true) ? $v : 'service';
			elseif ($k === 'unit') $v = $v === 'hour' ? 'hour' : 'event';
			elseif (is_numeric($d)) $v = max(0, (float) $v);
			else $v = sanitize_text_field($v);
			update_post_meta($id, '_djp_' . $k, $v);
		}
	}

	public static function cols($c) {
		return ['cb' => $c['cb'], 'title' => 'Name', 'djp_kind' => 'Type', 'djp_price' => 'Price', 'menu_order' => 'Order', 'date' => $c['date']];
	}

	public static function col($c, $id) {
		$m = self::meta($id);
		if ($c === 'djp_kind') echo esc_html(ucfirst($m['kind']));
		if ($c === 'djp_price') {
			$it = ['price' => $m['price'], 'kind' => $m['kind'], 'unit' => $m['unit'], 'price_note' => $m['price_note']];
			echo esc_html(self::price_label($it));
			if ($m['kind'] === 'package') echo ' <span class="description">(' . esc_html($m['included_hours']) . ' hrs incl.)</span>';
		}
		if ($c === 'menu_order') echo (int) get_post_field('menu_order', $id);
	}

	/* ---------- starter catalog from djpayne.live ---------- */
	public static function seed() {
		if (get_option('djp_seeded')) return;
		$existing = get_posts(['post_type' => self::PT, 'numberposts' => 1, 'post_status' => 'any']);
		if ($existing) { update_option('djp_seeded', 1); return; }
		$items = [
			// Packages
			['The Essential', 'package', 750, 'event', ['included_hours' => 4, 'extra_hour' => 175, 'img' => 'dj', 'short' => 'A professional DJ and crystal-clear sound for parties, birthdays and intimate celebrations.',
				'features' => "4 hours of live DJ performance\nProfessional sound system\nWireless microphone for toasts\nCustom playlist consultation\nSet-up & breakdown included"]],
			['Signature Celebration', 'package', 1450, 'event', ['included_hours' => 5, 'extra_hour' => 175, 'img' => 'uplight', 'featured' => 1, 'badge' => 'Most popular', 'short' => 'DJ + MC, premium sound and ambient uplighting that transforms any room.',
				'features' => "5 hours DJ + MC / Host\nPremium sound system\n10 LED uplights in your colours\nLow fog for the first dance\nPlanning call & run-of-show\nSet-up & breakdown included"]],
			['The Grand Wedding', 'package', 2750, 'event', ['included_hours' => 6, 'extra_hour' => 175, 'img' => 'wedding', 'short' => 'Ceremony to last dance — the full luxury production for your wedding day.',
				'features' => "6 hours DJ + MC / Host\nCeremony & reception sound\n15x15 white dance floor\nCold sparkle fountains\nLow fog first dance\nLED uplighting package\nDedicated wedding coordinator call"]],
			// Services
			['DJ Services', 'service', 175, 'hour', ['min_hours' => 2, 'img' => 'dj', 'short' => 'Seasoned DJs who read the room and keep the floor full all night.']],
			['MC / Host', 'service', 100, 'hour', ['min_hours' => 2, 'img' => 'mc', 'short' => 'A polished host to run introductions, toasts and announcements.']],
			['Sound System', 'service', 75, 'event', ['img' => 'sound', 'price_note' => 'and up', 'short' => 'Professional speakers and mics sized for your venue.']],
			['Photo Booth', 'service', 300, 'hour', ['min_hours' => 2, 'img' => 'booth', 'short' => 'Props, backdrop and instant prints your guests will love.']],
			['360 Booth', 'service', 300, 'hour', ['min_hours' => 2, 'img' => 'booth360', 'short' => 'Slow-motion 360° video clips, ready to share instantly.']],
			// Add-ons
			['Dance Floor', 'addon', 450, 'event', ['img' => 'floor', 'price_note' => '15x15 floor', 'short' => 'Elegant white 15x15 dance floor, installed and levelled.']],
			['Cold Sparkles', 'addon', 300, 'event', ['img' => 'sparks', 'max_qty' => 3, 'short' => 'Safe, cool-to-touch sparkler fountains for grand entrances.']],
			['Fog Machine', 'addon', 250, 'event', ['img' => 'fog', 'short' => 'Atmospheric haze that makes lighting pop.']],
			['Low Fog Machine', 'addon', 300, 'event', ['img' => 'fog', 'short' => '“Dancing on the clouds” low-lying fog for the first dance.']],
			['LED Uplighting', 'addon', 250, 'event', ['img' => 'uplight', 'short' => 'Wireless uplights colour-matched to your theme.']],
			['Party Lighting', 'addon', 200, 'event', ['img' => 'lights', 'short' => 'Moving heads and beams for club-style energy.']],
			['Bistro String Lights', 'addon', 300, 'event', ['img' => 'bistro', 'short' => 'Warm overhead string lights for outdoor receptions.']],
			['Staging', 'addon', 400, 'event', ['img' => 'stage', 'short' => 'Raised staging for performers, speeches and head tables.']],
		];
		$order = 0;
		foreach ($items as $it) {
			[$title, $kind, $price, $unit, $extra] = $it;
			$id = wp_insert_post(['post_type' => self::PT, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $extra['short'] ?? '', 'menu_order' => $order += 10]);
			if (!$id || is_wp_error($id)) continue;
			$meta = array_merge(self::fields(), ['kind' => $kind, 'price' => $price, 'unit' => $unit], $extra);
			foreach ($meta as $k => $v) update_post_meta($id, '_djp_' . $k, $v);
		}
		update_option('djp_seeded', 1);
	}
}
