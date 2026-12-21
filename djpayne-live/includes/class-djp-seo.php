<?php
if (!defined('ABSPATH')) exit;

/**
 * SEO: page titles & descriptions, social sharing (Open Graph / X cards), Google business info (schema.org),
 * FAQ rich results, sitemap & robots.txt, search-engine verification and Google Analytics.
 * Settings: DJ Admin → Settings → SEO. Stays quiet when Yoast, Rank Math, AIOSEO or SEOPress is active.
 */
class DJP_SEO {
	const OPT = 'djp_seo';

	public static function defaults() {
		return [
			'on' => 1, 'sep' => '–',
			'home_title' => 'DJ Payne Live – Professional DJ Services in Nassau, Bahamas',
			'home_desc' => 'Book Nassau\'s most trusted DJs for weddings, birthdays, corporate events and parties across The Bahamas. Clear packages, instant online invoices and card payments.',
			'default_desc' => 'Professional DJ, MC, sound, lighting and photo booth services in Nassau, The Bahamas. Book online with Dj Payne Live.',
			'share_image' => '', 'twitter' => '',
			'biz_type' => 'EntertainmentBusiness', 'price_range' => '$$', 'area' => 'The Bahamas',
			'street' => 'Prince Charles Drive', 'city' => 'Nassau', 'region' => 'New Providence', 'postal' => '', 'country' => 'BS',
			'hours' => "Mo-Sa 08:00-20:00", 'lat' => '', 'lng' => '',
			'schema' => 1, 'faq_schema' => 1, 'offers_schema' => 1,
			'sitemap' => 1, 'google_verify' => '', 'bing_verify' => '', 'ga4' => '',
		];
	}
	public static function all() { return array_merge(self::defaults(), (array) get_option(self::OPT, [])); }
	public static function get($k) { $a = self::all(); return $a[$k] ?? null; }

	/** Another SEO plugin in charge? */
	public static function other() {
		if (defined('WPSEO_VERSION')) return 'Yoast SEO';
		if (defined('RANK_MATH_VERSION')) return 'Rank Math';
		if (defined('AIOSEO_VERSION')) return 'All in One SEO';
		if (defined('SEOPRESS_VERSION')) return 'SEOPress';
		return '';
	}
	public static function active() { return self::get('on') && !self::other(); }

	public static function init() {
		add_filter('robots_txt', [__CLASS__, 'robots'], 20, 2);
		add_action('wp_head', [__CLASS__, 'verify'], 1);
		add_action('wp_head', [__CLASS__, 'analytics'], 2);
		add_filter('wp_sitemaps_enabled', function ($on) { return self::get('sitemap') ? $on : false; });
		add_filter('wp_sitemaps_post_types', function ($t) { foreach (['attachment', 'product', 'djp_service', 'elementor_library', 'e-landing-page'] as $x) unset($t[$x]); return $t; });
		add_filter('wp_sitemaps_taxonomies', function ($t) { return []; });
		add_filter('wp_sitemaps_posts_query_args', function ($a, $type) {
			if ($type !== 'page') return $a;
			$hide = get_posts(['post_type' => 'page', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_djp_seo_noindex', 'meta_value' => '1']);
			foreach (['account', 'cart', 'checkout', 'my-account', 'dj-admin'] as $slug) { $p = get_page_by_path($slug); if ($p) $hide[] = $p->ID; }
			$a['post__not_in'] = array_merge((array) ($a['post__not_in'] ?? []), $hide);
			return $a;
		}, 10, 2);
		if (!self::active()) return;
		add_filter('pre_get_document_title', [__CLASS__, 'title'], 20);
		add_filter('document_title_separator', function () { return self::get('sep') ?: '–'; });
		add_filter('wp_robots', [__CLASS__, 'wp_robots']);
		add_action('wp_head', [__CLASS__, 'head'], 3);
	}

	/* ---------- per page ---------- */
	public static function page_meta($id) {
		return ['title' => (string) get_post_meta($id, '_djp_seo_title', true), 'desc' => (string) get_post_meta($id, '_djp_seo_desc', true), 'image' => (string) get_post_meta($id, '_djp_seo_img', true), 'noindex' => (int) get_post_meta($id, '_djp_seo_noindex', true)];
	}
	private static function private_page() {
		if (is_page(['account', 'cart', 'checkout', 'my-account'])) return true;
		if (function_exists('is_account_page') && (is_account_page() || is_cart() || is_checkout())) return true;
		return is_search() || is_404();
	}
	public static function title($t) {
		$s = self::all();
		if (is_front_page()) { $m = self::page_meta((int) get_option('page_on_front')); return $m['title'] ?: $s['home_title']; }
		if (is_singular()) { $m = self::page_meta(get_queried_object_id()); if ($m['title']) return $m['title']; }
		return $t;
	}
	public static function description() {
		$s = self::all();
		if (is_front_page()) { $m = self::page_meta((int) get_option('page_on_front')); return $m['desc'] ?: $s['home_desc']; }
		if (is_singular()) {
			$id = get_queried_object_id();
			$m = self::page_meta($id); if ($m['desc']) return $m['desc'];
			$ex = has_excerpt($id) ? get_the_excerpt($id) : '';
			if ($ex) return wp_trim_words(wp_strip_all_tags($ex), 30, '…');
		}
		return $s['default_desc'];
	}
	public static function image() {
		if (is_singular()) { $m = self::page_meta(get_queried_object_id()); if ($m['image']) return $m['image']; }
		$s = self::get('share_image');
		if ($s) return $s;
		return function_exists('djl_img') ? djl_img('hero/hero-dj-payne.jpg') : '';
	}
	public static function wp_robots($r) {
		$no = self::private_page() || (is_singular() && self::page_meta(get_queried_object_id())['noindex']);
		if ($no) { $r['noindex'] = true; $r['follow'] = true; unset($r['max-image-preview']); }
		else $r['max-image-preview'] = 'large';
		return $r;
	}

	/* ---------- <head> ---------- */
	public static function verify() {
		$g = self::get('google_verify'); $b = self::get('bing_verify');
		if ($g) echo '<meta name="google-site-verification" content="' . esc_attr($g) . '">' . "\n";
		if ($b) echo '<meta name="msvalidate.01" content="' . esc_attr($b) . '">' . "\n";
	}
	public static function analytics() {
		$id = self::get('ga4');
		if (!$id || current_user_can('edit_posts')) return; // don't count yourself
		echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr($id) . '"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag("js",new Date());gtag("config",' . wp_json_encode($id) . ');</script>' . "\n";
	}
	public static function head() {
		$s = self::all();
		$title = wp_get_document_title();
		$desc = self::description();
		$url = is_front_page() ? home_url('/') : (is_singular() ? get_permalink() : home_url(add_query_arg([])));
		$img = self::image();
		$site = class_exists('DJP_Settings') ? DJP_Settings::get('business_name') : get_bloginfo('name');
		$o = "\n<!-- DJ Payne Live SEO -->\n";
		$o .= '<meta name="description" content="' . esc_attr($desc) . '">' . "\n";
		$o .= '<meta property="og:locale" content="en_US">' . "\n" . '<meta property="og:type" content="' . (is_front_page() ? 'website' : 'article') . '">' . "\n";
		$o .= '<meta property="og:site_name" content="' . esc_attr($site) . '">' . "\n";
		$o .= '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n" . '<meta property="og:description" content="' . esc_attr($desc) . '">' . "\n";
		$o .= '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
		if ($img) $o .= '<meta property="og:image" content="' . esc_url($img) . '">' . "\n";
		$o .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
		if ($s['twitter']) $o .= '<meta name="twitter:site" content="@' . esc_attr(ltrim($s['twitter'], '@')) . '">' . "\n";
		$o .= '<meta name="twitter:title" content="' . esc_attr($title) . '">' . "\n" . '<meta name="twitter:description" content="' . esc_attr($desc) . '">' . "\n";
		if ($img) $o .= '<meta name="twitter:image" content="' . esc_url($img) . '">' . "\n";
		echo $o; // phpcs:ignore
		if ($s['schema']) foreach (self::schema() as $g) echo '<script type="application/ld+json">' . wp_json_encode($g, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "</script>\n";
		echo "<!-- / DJ Payne Live SEO -->\n";
	}

	/* ---------- schema.org ---------- */
	public static function business() {
		$s = self::all();
		$d = function_exists('djl') ? 'djl' : null;
		$phone = $d ? djl('phone') : (class_exists('DJP_Settings') ? DJP_Settings::get('business_phone') : '');
		$email = $d ? djl('email') : (class_exists('DJP_Settings') ? DJP_Settings::get('business_email') : '');
		$same = [];
		if ($d) foreach (['facebook', 'instagram', 'youtube', 'twitter', 'tiktok'] as $k) if (djl($k)) $same[] = djl($k);
		$b = [
			'@type' => $s['biz_type'] ?: 'EntertainmentBusiness', '@id' => home_url('/#business'),
			'name' => class_exists('DJP_Settings') ? DJP_Settings::get('business_name') : get_bloginfo('name'),
			'url' => home_url('/'), 'telephone' => $phone, 'email' => $email,
			'image' => self::get('share_image') ?: (function_exists('djl_img') ? djl_img('hero/hero-dj-payne.jpg') : ''),
			'logo' => defined('DJP_IMG') ? DJP_IMG . 'logo-dark-bg.png' : '',
			'description' => $s['default_desc'], 'priceRange' => $s['price_range'],
			'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => $s['street'], 'addressLocality' => $s['city'], 'addressRegion' => $s['region'], 'postalCode' => $s['postal'], 'addressCountry' => $s['country']]),
			'areaServed' => $s['area'],
		];
		$hrs = array_values(array_filter(array_map('trim', explode("\n", (string) $s['hours']))));
		if ($hrs) $b['openingHours'] = $hrs;
		if ($s['lat'] !== '' && $s['lng'] !== '') $b['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float) $s['lat'], 'longitude' => (float) $s['lng']];
		if ($same) $b['sameAs'] = $same;
		if ($s['offers_schema'] && class_exists('DJP_Catalog')) {
			$cur = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD';
			$offers = [];
			foreach (DJP_Catalog::items() as $it) {
				if ((float) $it['price'] <= 0) continue;
				$offers[] = ['@type' => 'Offer', 'price' => number_format((float) $it['price'], 2, '.', ''), 'priceCurrency' => $cur, 'itemOffered' => ['@type' => 'Service', 'name' => $it['title'], 'description' => wp_trim_words($it['short'], 30, '…')]];
			}
			if ($offers) $b['hasOfferCatalog'] = ['@type' => 'OfferCatalog', 'name' => 'DJ packages, services & add-ons', 'itemListElement' => array_slice($offers, 0, 40)];
		}
		return array_filter($b, function ($v) { return $v !== '' && $v !== [] && $v !== null; });
	}
	public static function schema() {
		$out = [];
		$graph = [self::business(), ['@type' => 'WebSite', '@id' => home_url('/#website'), 'url' => home_url('/'), 'name' => class_exists('DJP_Settings') ? DJP_Settings::get('business_name') : get_bloginfo('name'), 'publisher' => ['@id' => home_url('/#business')]]];
		if (is_singular() && !is_front_page()) $graph[] = ['@type' => 'WebPage', '@id' => get_permalink() . '#webpage', 'url' => get_permalink(), 'name' => wp_get_document_title(), 'isPartOf' => ['@id' => home_url('/#website')], 'about' => ['@id' => home_url('/#business')]];
		$out[] = ['@context' => 'https://schema.org', '@graph' => $graph];
		if (self::get('faq_schema') && class_exists('DJP_FAQ') && (is_page('faq') || (is_singular() && has_shortcode((string) get_post_field('post_content', get_queried_object_id()), 'djp_faq')))) {
			$qs = [];
			foreach (DJP_FAQ::all() as $f) if (!empty($f['q']) && !empty($f['a'])) $qs[] = ['@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']]];
			if ($qs) $out[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $qs];
		}
		return $out;
	}

	public static function robots($txt, $public) {
		if (!$public) return $txt;
		$add = "\n# DJ Payne Live\nUser-agent: *\nDisallow: /dj-admin/\nDisallow: /account/\nDisallow: /invoice/\nDisallow: /wp-login.php\n";
		if (self::get('sitemap') && strpos($txt, 'Sitemap:') === false) $add .= "\nSitemap: " . home_url('/wp-sitemap.xml') . "\n";
		return rtrim($txt) . "\n" . $add;
	}

	/* ---------- DJ Admin ---------- */
	public static function pages() {
		$front = (int) get_option('page_on_front');
		$skip = ['cart', 'checkout', 'my-account', 'account', 'dj-admin'];
		$out = [];
		foreach (get_pages(['post_status' => 'publish', 'sort_column' => 'menu_order,post_title']) as $p) {
			if (in_array($p->post_name, $skip, true)) continue;
			$m = self::page_meta($p->ID);
			$out[] = ['id' => $p->ID, 'name' => $p->ID === $front ? 'Home' : get_the_title($p), 'url' => get_permalink($p), 'home' => $p->ID === $front] + $m;
		}
		usort($out, function ($a, $b) { return $b['home'] <=> $a['home'] ?: strcasecmp($a['name'], $b['name']); });
		return $out;
	}
	public static function save($site, $pages) {
		$d = self::defaults(); $cur = self::all(); $out = [];
		foreach ($d as $k => $def) {
			$v = is_array($site) && array_key_exists($k, $site) ? $site[$k] : $cur[$k];
			if (in_array($k, ['on', 'schema', 'faq_schema', 'offers_schema', 'sitemap'], true)) $v = empty($v) || $v === '0' ? 0 : 1;
			elseif (in_array($k, ['home_desc', 'default_desc', 'hours'], true)) $v = sanitize_textarea_field(wp_unslash((string) $v));
			elseif ($k === 'share_image') $v = esc_url_raw(trim((string) $v));
			elseif ($k === 'biz_type') $v = in_array($v, array_keys(self::biz_types()), true) ? $v : $def;
			elseif (in_array($k, ['lat', 'lng'], true)) $v = $v === '' ? '' : (string) (float) $v;
			elseif ($k === 'google_verify' || $k === 'bing_verify') { $v = (string) $v; if (preg_match('/content=["\']([^"\']+)/', $v, $m)) $v = $m[1]; $v = sanitize_text_field($v); }
			elseif ($k === 'ga4') $v = preg_match('/^G-[A-Z0-9]{4,}$/i', trim((string) $v)) ? strtoupper(trim((string) $v)) : '';
			else $v = sanitize_text_field(wp_unslash((string) $v));
			$out[$k] = $v;
		}
		update_option(self::OPT, $out);
		foreach ((array) $pages as $p) {
			$id = (int) ($p['id'] ?? 0);
			if (!$id || get_post_type($id) !== 'page') continue;
			update_post_meta($id, '_djp_seo_title', sanitize_text_field(wp_unslash((string) ($p['title'] ?? ''))));
			update_post_meta($id, '_djp_seo_desc', sanitize_textarea_field(wp_unslash((string) ($p['desc'] ?? ''))));
			update_post_meta($id, '_djp_seo_img', esc_url_raw((string) ($p['image'] ?? '')));
			if (!empty($p['noindex'])) update_post_meta($id, '_djp_seo_noindex', 1); else delete_post_meta($id, '_djp_seo_noindex');
		}
		if (array_key_exists('public', (array) $site)) update_option('blog_public', empty($site['public']) ? '0' : '1');
		do_action('litespeed_purge_all');
		return $out;
	}
	public static function biz_types() {
		return ['EntertainmentBusiness' => 'Entertainment business (DJ / events)', 'LocalBusiness' => 'Local business', 'ProfessionalService' => 'Professional service', 'Organization' => 'Organization'];
	}
	public static function check() {
		$s = self::all(); $items = [];
		$add = function ($ok, $title, $detail, $fix = '', $level = 'warn') use (&$items) { $items[] = ['ok' => (bool) $ok, 'title' => $title, 'detail' => $detail, 'fix' => $fix, 'level' => $ok ? 'ok' : $level]; };
		$other = self::other();
		if ($other) $add(false, 'Another SEO plugin is in charge', $other . ' is active, so these SEO settings are paused to avoid double tags.', 'Use ' . $other . ', or deactivate it to use these settings.', 'info');
		$pub = (bool) get_option('blog_public');
		$add($pub, 'Google can find the site', $pub ? 'Search engines are allowed.' : '"Discourage search engines" is ticked — Google won\'t list the site.', 'Turn on "Let search engines find the site" below.', 'bad');
		$add((bool) $s['sitemap'], 'Sitemap', $s['sitemap'] ? home_url('/wp-sitemap.xml') : 'Off', 'Turn on "XML sitemap".');
		$tl = mb_strlen(self::get('home_title'));
		$add($tl >= 30 && $tl <= 65, 'Home page title length', $tl . ' characters (best 30–65).', 'Edit the home page title.');
		$dl = mb_strlen(self::get('home_desc'));
		$add($dl >= 70 && $dl <= 160, 'Home page description length', $dl . ' characters (best 70–160).', 'Edit the home page description.');
		$missing = array_filter(self::pages(), function ($p) { return !$p['home'] && !$p['noindex'] && $p['desc'] === ''; });
		$add(!$missing, 'Every page has a description', $missing ? count($missing) . ' page' . (count($missing) === 1 ? '' : 's') . ' use the general description: ' . implode(', ', array_column($missing, 'name')) : 'Done.', 'Add a description for each page below.', 'info');
		$add((bool) $s['share_image'], 'Share image', $s['share_image'] ? 'Set.' : 'Using the hero photo.', 'Upload a 1200×630 photo for Facebook, WhatsApp and X previews.', 'info');
		$add((bool) $s['google_verify'], 'Google Search Console', $s['google_verify'] ? 'Verification code added.' : 'Not connected yet.', 'Add the site in Google Search Console, choose "HTML tag" and paste the code below.', 'info');
		$add((bool) $s['schema'], 'Google business info', $s['schema'] ? 'Name, address, phone, hours, prices and socials are shared with Google.' : 'Off', 'Turn on "Business info for Google".');
		$add(strpos(home_url(), 'https://') === 0, 'Secure address (HTTPS)', 'Google ranks secure sites higher.', 'See SSL & security.');
		$okN = count(array_filter($items, function ($i) { return $i['ok']; }));
		return ['items' => $items, 'score' => (int) round(100 * $okN / max(1, count($items)))];
	}
	public static function state() {
		return ['settings' => self::all(), 'pages' => self::pages(), 'public' => (int) (bool) get_option('blog_public'), 'other' => self::other(), 'types' => self::biz_types(), 'check' => self::check(), 'sitemap' => home_url('/wp-sitemap.xml'), 'site' => home_url('/')];
	}
}
