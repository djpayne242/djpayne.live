<?php
if (!defined('ABSPATH')) exit;

/**
 * Front-end admin at /dj-admin/ (admins only): products & packages, categories/subcategories,
 * booking form settings, FAQ. Talks to REST routes under djp/v1/admin/*.
 */
class DJP_FrontAdmin {
	const SLUG = 'dj-admin';

	public static function init() {
		add_action('init', [__CLASS__, 'rewrite']);
		add_filter('query_vars', function ($v) { $v[] = 'djp_fadmin'; return $v; });
		add_action('template_redirect', [__CLASS__, 'route'], 0);
		add_action('rest_api_init', [__CLASS__, 'routes']);
		add_action('admin_bar_menu', function ($bar) {
			if (current_user_can('manage_options')) $bar->add_node(['id' => 'djp-fadmin', 'title' => '🎛 DJ Admin', 'href' => self::url()]);
		}, 90);
		add_action('admin_menu', function () {
			global $submenu;
			if (current_user_can('manage_options')) $submenu['djp-bookings'][] = ['Front-end admin ↗', 'manage_options', self::url()];
		}, 99);
	}

	public static function url() { return home_url('/' . self::SLUG . '/'); }

	public static function rewrite() {
		add_rewrite_rule('^' . self::SLUG . '/?$', 'index.php?djp_fadmin=1', 'top');
	}

	public static function route() {
		if (!get_query_var('djp_fadmin')) return;
		nocache_headers();
		header('X-Robots-Tag: noindex, nofollow');
		if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
		do_action('litespeed_control_set_nocache', 'DJ admin');
		if (!is_user_logged_in()) { wp_safe_redirect(wp_login_url(self::url())); exit; }
		if (!current_user_can('manage_options')) wp_die('Only the site owner can open this page.', 'Not allowed', ['response' => 403]);
		$boot = [
			'rest' => esc_url_raw(rest_url('djp/v1/admin/')),
			'nonce' => wp_create_nonce('wp_rest'),
			'site' => home_url('/'),
			'logo' => DJL_THEME_URL . 'assets/img/logo-dark-bg.png',
			'logoLight' => DJL_THEME_URL . 'assets/img/logo-light-bg.png',
			'links' => [
				'bookings' => admin_url('admin.php?page=djp-bookings'),
				'newInvoice' => admin_url('admin.php?page=djp-new'),
				'payments' => admin_url('admin.php?page=wc-settings&tab=checkout'),
				'design' => admin_url('admin.php?page=djl-design'),
				'book' => home_url('/book/'),
				'faq' => home_url('/faq/'),
				'services' => home_url('/services/'),
				'logout' => wp_logout_url(home_url('/')),
			],
			'user' => wp_get_current_user()->display_name,
		];
		include DJP_DIR . 'templates/front-admin.php';
		exit;
	}

	/* ===================== REST ===================== */
	public static function routes() {
		$perm = function () { return current_user_can('manage_options'); };
		$r = function ($path, $methods, $cb) use ($perm) { register_rest_route('djp/v1', '/admin/' . $path, ['methods' => $methods, 'callback' => [__CLASS__, $cb], 'permission_callback' => $perm]); };
		$r('state', 'GET', 'state');
		$r('item', 'POST', 'save_item');
		$r('item/(?P<id>\d+)', 'DELETE', 'delete_item');
		$r('item/(?P<id>\d+)/duplicate', 'POST', 'duplicate_item');
		$r('items/order', 'POST', 'order_items');
		$r('category', 'POST', 'save_category');
		$r('category/(?P<id>\d+)', 'DELETE', 'delete_category');
		$r('categories/order', 'POST', 'order_categories');
		$r('settings', 'POST', 'save_settings');
		$r('faq', 'POST', 'save_faq');
		$r('upload', 'POST', 'upload');
	}

	public static function state() {
		$s = DJP_Settings::all();
		$sym = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '$';
		// quick numbers for the dashboard strip
		$today = wp_date('Y-m-d'); $up = 0; $owed = 0; $waiting = 0;
		foreach (get_posts(['post_type' => DJP_Bookings::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any']) as $id) {
			$b = DJP_Bookings::get($id);
			if (!$b || $b['status'] === 'cancelled') continue;
			if (($b['event']['date'] ?? '') >= $today && $b['status'] !== 'unpaid') $up++;
			if ($b['status'] === 'unpaid') $waiting++;
			$owed += $b['balance'];
		}
		return [
			'items' => DJP_Catalog::items(null, true),
			'categories' => DJP_Categories::tree(),
			'settings' => $s,
			'blocked' => array_values(array_filter(array_map('trim', explode("\n", (string) get_option('djp_blocked_dates', ''))))),
			'faq' => DJP_FAQ::all(),
			'currency' => $sym,
			'stats' => ['upcoming' => $up, 'owed' => round($owed, 2), 'waiting' => $waiting],
			'payReady' => DJP_Woo::has_gateway(),
		];
	}

	private static function err($msg, $status = 400) { return new WP_Error('djp_admin', $msg, ['status' => $status]); }

	public static function save_item(WP_REST_Request $req) {
		$p = $req->get_json_params();
		$id = (int) ($p['id'] ?? 0);
		$title = sanitize_text_field($p['title'] ?? '');
		if ($title === '') return self::err('Give the item a name.');
		$kind = in_array($p['kind'] ?? '', ['package', 'service', 'addon'], true) ? $p['kind'] : 'service';
		$unit = ($p['unit'] ?? '') === 'hour' && $kind !== 'package' ? 'hour' : 'event';
		$price = round((float) ($p['price'] ?? 0), 2);
		if ($price < 0) return self::err('Price cannot be negative.');
		if ($id && get_post_type($id) !== DJP_Catalog::PT) return self::err('Item not found.', 404);
		$post = [
			'post_type' => DJP_Catalog::PT, 'post_title' => $title,
			'post_content' => sanitize_textarea_field($p['description'] ?? ''),
			'post_status' => !empty($p['active']) ? 'publish' : 'draft',
		];
		if ($id) { $post['ID'] = $id; $res = wp_update_post($post, true); }
		else {
			$max = 0; foreach (DJP_Catalog::items(null, true) as $it) $max = max($max, $it['order']);
			$post['menu_order'] = $max + 10;
			$res = wp_insert_post($post, true);
		}
		if (is_wp_error($res)) return self::err($res->get_error_message());
		$id = (int) $res;
		$features = $p['features'] ?? [];
		if (is_string($features)) $features = explode("\n", $features);
		$meta = [
			'kind' => $kind, 'unit' => $unit, 'price' => $price,
			'min_hours' => max(0, (float) ($p['min_hours'] ?? 0)), 'included_hours' => max(0, (float) ($p['included_hours'] ?? 0)),
			'extra_hour' => max(0, round((float) ($p['extra_hour'] ?? 0), 2)), 'max_qty' => max(1, min(50, (int) ($p['max_qty'] ?? 1))),
			'price_note' => sanitize_text_field($p['price_note'] ?? ''), 'badge' => sanitize_text_field($p['badge'] ?? ''),
			'featured' => !empty($p['featured']) ? 1 : 0, 'short' => sanitize_text_field($p['short'] ?? ''),
			'features' => implode("\n", array_filter(array_map('sanitize_text_field', array_map('trim', (array) $features)))),
		];
		foreach ($meta as $k => $v) update_post_meta($id, '_djp_' . $k, $v);
		$cat = (int) ($p['cat_id'] ?? 0);
		wp_set_object_terms($id, $cat && term_exists($cat, DJP_Categories::TAX) ? [$cat] : [], DJP_Categories::TAX);
		if (array_key_exists('image_id', $p)) {
			$img = (int) $p['image_id'];
			if ($img && wp_attachment_is_image($img)) set_post_thumbnail($id, $img); else delete_post_thumbnail($id);
		}
		do_action('litespeed_purge_all');
		foreach (DJP_Catalog::items(null, true) as $it) if ($it['id'] === $id) return ['ok' => true, 'item' => $it];
		return ['ok' => true];
	}

	public static function delete_item(WP_REST_Request $req) {
		$id = (int) $req['id'];
		if (get_post_type($id) !== DJP_Catalog::PT) return self::err('Item not found.', 404);
		wp_trash_post($id);
		do_action('litespeed_purge_all');
		return ['ok' => true];
	}

	public static function duplicate_item(WP_REST_Request $req) {
		$id = (int) $req['id'];
		$src = get_post($id);
		if (!$src || $src->post_type !== DJP_Catalog::PT) return self::err('Item not found.', 404);
		$new = wp_insert_post(['post_type' => DJP_Catalog::PT, 'post_status' => 'draft', 'post_title' => $src->post_title . ' (copy)', 'post_content' => $src->post_content, 'menu_order' => $src->menu_order + 1]);
		if (is_wp_error($new)) return self::err($new->get_error_message());
		foreach (array_keys(DJP_Catalog::fields()) as $k) update_post_meta($new, '_djp_' . $k, get_post_meta($id, '_djp_' . $k, true));
		update_post_meta($new, '_djp_featured', 0);
		wp_set_object_terms($new, wp_get_object_terms($id, DJP_Categories::TAX, ['fields' => 'ids']), DJP_Categories::TAX);
		if ($t = get_post_thumbnail_id($id)) set_post_thumbnail($new, $t);
		foreach (DJP_Catalog::items(null, true) as $it) if ($it['id'] === (int) $new) return ['ok' => true, 'item' => $it];
		return ['ok' => true];
	}

	public static function order_items(WP_REST_Request $req) {
		$ids = array_map('intval', (array) ($req->get_json_params()['ids'] ?? []));
		foreach ($ids as $i => $id) if (get_post_type($id) === DJP_Catalog::PT) wp_update_post(['ID' => $id, 'menu_order' => ($i + 1) * 10]);
		do_action('litespeed_purge_all');
		return ['ok' => true];
	}

	public static function save_category(WP_REST_Request $req) {
		$p = $req->get_json_params();
		$r = DJP_Categories::save((int) ($p['id'] ?? 0), $p['name'] ?? '', (int) ($p['parent'] ?? 0));
		if (is_wp_error($r)) return self::err($r->get_error_message());
		do_action('litespeed_purge_all');
		return ['ok' => true, 'id' => $r, 'categories' => DJP_Categories::tree()];
	}

	public static function delete_category(WP_REST_Request $req) {
		DJP_Categories::delete((int) $req['id']);
		do_action('litespeed_purge_all');
		return ['ok' => true, 'categories' => DJP_Categories::tree(), 'items' => DJP_Catalog::items(null, true)];
	}

	public static function order_categories(WP_REST_Request $req) {
		DJP_Categories::reorder($req->get_json_params()['ids'] ?? []);
		do_action('litespeed_purge_all');
		return ['ok' => true, 'categories' => DJP_Categories::tree()];
	}

	public static function save_settings(WP_REST_Request $req) {
		$p = $req->get_json_params();
		$in = array_merge(DJP_Settings::all(), (array) ($p['settings'] ?? []));
		if (isset($in['business_email']) && $in['business_email'] !== '' && !is_email($in['business_email'])) return self::err('Business email is not valid.');
		if (isset($in['notify_email']) && $in['notify_email'] !== '' && !is_email($in['notify_email'])) return self::err('Booking alert email is not valid.');
		if (!empty($in['deposit_on']) && ((float) $in['deposit_pct'] < 1 || (float) $in['deposit_pct'] > 99)) return self::err('Deposit % must be between 1 and 99.');
		if (!DJP_Settings::event_types_from($in['event_types'] ?? '')) return self::err('Add at least one event type.');
		DJP_Settings::save($in);
		if (isset($p['blocked'])) {
			$dates = array_values(array_unique(array_filter(array_map('sanitize_text_field', (array) $p['blocked']), function ($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d); })));
			sort($dates);
			update_option('djp_blocked_dates', implode("\n", $dates));
		}
		do_action('litespeed_purge_all');
		return ['ok' => true, 'settings' => DJP_Settings::all(), 'blocked' => array_values(array_filter(explode("\n", (string) get_option('djp_blocked_dates', ''))))];
	}

	public static function save_faq(WP_REST_Request $req) {
		$r = DJP_FAQ::save($req->get_json_params()['items'] ?? []);
		if (is_wp_error($r)) return self::err($r->get_error_message());
		do_action('litespeed_purge_all');
		return ['ok' => true, 'faq' => $r];
	}

	public static function upload(WP_REST_Request $req) {
		if (!current_user_can('upload_files')) return self::err('You cannot upload files.', 403);
		$files = $req->get_file_params();
		if (empty($files['file']['tmp_name'])) return self::err('No photo received.');
		$type = wp_check_filetype_and_ext($files['file']['tmp_name'], $files['file']['name']);
		if (!in_array($type['type'] ?? '', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) return self::err('Please upload a JPG, PNG, WEBP or GIF photo.');
		if ($files['file']['size'] > 15 * MB_IN_BYTES) return self::err('That photo is over 15 MB — please use a smaller one.');
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_handle_sideload(['name' => $files['file']['name'], 'tmp_name' => $files['file']['tmp_name']], 0);
		if (is_wp_error($id)) return self::err($id->get_error_message());
		$src = wp_get_attachment_image_src($id, 'large');
		return ['ok' => true, 'id' => (int) $id, 'url' => $src ? $src[0] : wp_get_attachment_url($id)];
	}
}
