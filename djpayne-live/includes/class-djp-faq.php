<?php
if (!defined('ABSPATH')) exit;

/** FAQ items (option djp_faq) — edited on the front-end admin page, shown with [djp_faq] on the FAQ and Services pages. */
class DJP_FAQ {
	const OPT = 'djp_faq';

	public static function init() {
		add_shortcode('djp_faq', [__CLASS__, 'shortcode']);
		add_action('init', [__CLASS__, 'ensure_page'], 30);
	}

	public static function defaults() {
		return [
			['q' => 'How do I secure my date?', 'a' => 'Book online and pay the deposit shown on your invoice by credit card. Your date is reserved as soon as the deposit is received.'],
			['q' => 'When is the balance due?', 'a' => 'Any remaining balance is due before your event. Use the same invoice link to pay it online at any time.'],
			['q' => 'Can I customise a package?', 'a' => "Yes — start with a package and add services or effects, or build your own booking from scratch. For anything unusual, call us and we'll create a custom invoice."],
			['q' => 'Do you travel to other islands?', 'a' => 'We play events across New Providence and the Family Islands. Travel and accommodation are quoted separately and added to your invoice.'],
			['q' => 'Which cards do you accept?', 'a' => 'All major credit and debit cards through our secure online checkout. We never see or store your card number.'],
		];
	}

	public static function all() {
		$v = get_option(self::OPT, null);
		return is_array($v) ? $v : self::defaults();
	}

	public static function save($items) {
		$out = [];
		foreach ((array) $items as $it) {
			$q = sanitize_text_field(wp_unslash($it['q'] ?? ''));
			$a = sanitize_textarea_field(wp_unslash($it['a'] ?? ''));
			if ($q === '' && $a === '') continue;
			if ($q === '') return new WP_Error('djp_faq', 'Every answer needs a question.');
			$out[] = ['q' => $q, 'a' => $a];
		}
		update_option(self::OPT, array_slice($out, 0, 100));
		return $out;
	}

	public static function shortcode($atts = []) {
		$a = shortcode_atts(['limit' => 0, 'open' => 1], $atts);
		$items = self::all();
		if ($a['limit']) $items = array_slice($items, 0, (int) $a['limit']);
		if (!$items) return '';
		$html = '<div class="faq">';
		foreach ($items as $i => $it) {
			$html .= '<details' . ($i === 0 && $a['open'] ? ' open' : '') . '><summary>' . esc_html($it['q']) . '</summary><p>' . nl2br(esc_html($it['a'])) . '</p></details>';
		}
		$html .= '</div>';
		// FAQ rich results for Google
		$schema = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(function ($it) {
			return ['@type' => 'Question', 'name' => $it['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $it['a']]];
		}, $items)];
		$html .= '<script type="application/ld+json">' . wp_json_encode($schema) . '</script>';
		return $html;
	}

	/** Make sure a /faq/ page exists (created once). */
	public static function ensure_page() {
		if (get_option('djp_faq_page_v1')) return;
		update_option('djp_faq_page_v1', 1);
		if (!get_page_by_path('faq')) wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'FAQ', 'post_name' => 'faq', 'post_content' => '[djp_faq]']);
	}
}
