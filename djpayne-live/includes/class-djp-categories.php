<?php
if (!defined('ABSPATH')) exit;

/**
 * Product categories with subcategories (taxonomy djp_cat, 2 levels).
 * Order is kept in term meta djp_order. Each item has at most one category (a top category or a subcategory).
 */
class DJP_Categories {
	const TAX = 'djp_cat';

	public static function init() {
		add_action('init', [__CLASS__, 'register'], 5);
		add_action('init', [__CLASS__, 'seed'], 20);
	}

	public static function register() {
		register_taxonomy(self::TAX, DJP_Catalog::PT, [
			'labels' => ['name' => 'Product categories', 'singular_name' => 'Category', 'parent_item' => 'Parent category', 'add_new_item' => 'Add category'],
			'hierarchical' => true, 'public' => false, 'show_ui' => true, 'show_in_menu' => true, 'show_admin_column' => true, 'show_in_rest' => false,
			'meta_box_cb' => 'post_categories_meta_box',
		]);
	}

	/** Flat list ordered like a tree: parents (by order) each followed by their children. */
	public static function tree() {
		$terms = get_terms(['taxonomy' => self::TAX, 'hide_empty' => false]);
		if (is_wp_error($terms)) return [];
		$rows = [];
		foreach ($terms as $t) {
			$rows[] = ['id' => (int) $t->term_id, 'name' => self::clean($t->name), 'slug' => $t->slug, 'parent' => (int) $t->parent, 'order' => (int) get_term_meta($t->term_id, 'djp_order', true), 'count' => (int) $t->count];
		}
		$sort = function ($a, $b) { return $a['order'] <=> $b['order'] ?: strcasecmp($a['name'], $b['name']); };
		$parents = array_values(array_filter($rows, function ($r) { return $r['parent'] === 0; }));
		usort($parents, $sort);
		$out = [];
		$ids = array_column($rows, 'id');
		foreach ($parents as $p) {
			$out[] = $p + ['depth' => 0];
			$kids = array_values(array_filter($rows, function ($r) use ($p) { return $r['parent'] === $p['id']; }));
			usort($kids, $sort);
			foreach ($kids as $k) $out[] = $k + ['depth' => 1];
		}
		// orphans (parent deleted) at top level
		foreach ($rows as $r) if ($r['parent'] && !in_array($r['parent'], $ids, true)) $out[] = $r + ['depth' => 0];
		return $out;
	}

	/** Category info for one item: [id, name, parent_id, parent_name, sort key]. */
	public static function of($post_id) {
		$terms = wp_get_object_terms($post_id, self::TAX);
		if (is_wp_error($terms) || !$terms) return ['cat_id' => 0, 'cat' => '', 'parent_id' => 0, 'parent' => '', 'cat_rank' => 9999];
		$t = $terms[0];
		static $rank = null;
		if ($rank === null) { $rank = []; foreach (self::tree() as $i => $r) $rank[$r['id']] = $i; }
		$parent = $t->parent ? get_term($t->parent, self::TAX) : null;
		return [
			'cat_id' => (int) $t->term_id, 'cat' => self::clean($t->name),
			'parent_id' => $parent && !is_wp_error($parent) ? (int) $parent->term_id : 0,
			'parent' => $parent && !is_wp_error($parent) ? self::clean($parent->name) : '',
			'cat_rank' => $rank[$t->term_id] ?? 9999,
		];
	}

	public static function clean($name) { return html_entity_decode((string) $name, ENT_QUOTES, 'UTF-8'); }

	public static function save($id, $name, $parent) {
		$name = sanitize_text_field($name);
		$parent = (int) $parent;
		if ($name === '') return new WP_Error('djp_cat', 'Give the category a name.');
		if ($parent) {
			$p = get_term($parent, self::TAX);
			if (!$p || is_wp_error($p)) return new WP_Error('djp_cat', 'Parent category not found.');
			if ($p->parent) return new WP_Error('djp_cat', 'Subcategories can only go one level deep — choose a main category as the parent.');
			if ($id && $parent === (int) $id) return new WP_Error('djp_cat', 'A category cannot be its own parent.');
		}
		if ($id) {
			// a category that has subcategories cannot itself become a subcategory
			if ($parent && get_terms(['taxonomy' => self::TAX, 'parent' => $id, 'hide_empty' => false, 'fields' => 'ids'])) return new WP_Error('djp_cat', 'This category has subcategories, so it must stay a main category.');
			$r = wp_update_term($id, self::TAX, ['name' => $name, 'parent' => $parent]);
		} else {
			$r = wp_insert_term($name, self::TAX, ['parent' => $parent]);
			if (!is_wp_error($r)) update_term_meta($r['term_id'], 'djp_order', 1000 + count(self::tree()));
		}
		if (is_wp_error($r)) return new WP_Error('djp_cat', $r->get_error_code() === 'term_exists' ? 'A category with that name already exists here.' : $r->get_error_message());
		return (int) $r['term_id'];
	}

	/** Delete: subcategories move up to main categories; items in it move to its parent (or none). */
	public static function delete($id) {
		$t = get_term($id, self::TAX);
		if (!$t || is_wp_error($t)) return false;
		foreach (get_terms(['taxonomy' => self::TAX, 'parent' => $id, 'hide_empty' => false, 'fields' => 'ids']) as $kid) wp_update_term($kid, self::TAX, ['parent' => 0]);
		$posts = get_posts(['post_type' => DJP_Catalog::PT, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => [['taxonomy' => self::TAX, 'terms' => $id]]]);
		foreach ($posts as $pid) wp_set_object_terms($pid, $t->parent ? [(int) $t->parent] : [], self::TAX);
		return (bool) wp_delete_term($id, self::TAX);
	}

	public static function reorder($ids) {
		foreach (array_values((array) $ids) as $i => $id) update_term_meta((int) $id, 'djp_order', $i * 10);
	}

	/** One-time starter categories for existing items (matched by title). */
	public static function seed() {
		if (get_option('djp_cat_seed_v1')) return;
		update_option('djp_cat_seed_v1', 1);
		$existing = get_terms(['taxonomy' => self::TAX, 'hide_empty' => false, 'fields' => 'ids']);
		if (!is_wp_error($existing) && $existing) return;
		$map = [
			'DJ & Host' => ['DJ Services', 'MC / Host', 'Sound System'],
			'Photo Booths' => ['Photo Booth', '360 Booth'],
			'Effects' => ['Cold Sparkles', 'Fog Machine', 'Low Fog Machine'],
			'Lighting' => ['LED Uplighting', 'Party Lighting', 'Bistro String Lights'],
			'Floors & Staging' => ['Dance Floor', 'Staging'],
		];
		$i = 0;
		foreach ($map as $cat => $titles) {
			$r = wp_insert_term($cat, self::TAX);
			if (is_wp_error($r)) continue;
			update_term_meta($r['term_id'], 'djp_order', ($i++) * 10);
			foreach ($titles as $title) {
				$p = get_posts(['post_type' => DJP_Catalog::PT, 'post_status' => 'any', 'title' => $title, 'numberposts' => 1, 'fields' => 'ids']);
				if ($p) wp_set_object_terms($p[0], [(int) $r['term_id']], self::TAX);
			}
		}
	}
}
