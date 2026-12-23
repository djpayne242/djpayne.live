<?php
/**
 * DJ Payne Live — page sections.
 * One definition per section drives three things:
 *   1. the theme's own pages (front-page.php, footer.php …),
 *   2. Appearance → Customize → DJ Payne Live (one panel section each),
 *   3. the Elementor widgets (inc/elementor.php) — their controls start from the Customizer values.
 */
if (!defined('ABSPATH')) exit;

/** Replace {book}, {tel}, {youtube}, {home} and {phone} in URLs / labels. */
function djl_tokens($s) {
	if (!is_string($s) || strpos($s, '{') === false) return $s;
	return strtr($s, [
		'{book}' => djl_book_url(), '{tel}' => djl_tel(), '{youtube}' => djl('youtube'), '{phone}' => djl('phone'),
		'{home}' => untrailingslashit(home_url()), '{email}' => 'mailto:' . djl('email'),
	]);
}
function djl_t($s) { return djl_tokens((string) $s); }

/** Section definitions. type: text | textarea | html | url | image | toggle | number | select | list */
function djl_section_defs() {
	static $defs = null;
	if ($defs !== null) return $defs;
	$I = 'djl_img';
	$defs = [
		'hero' => ['title' => 'Hero slider', 'icon' => 'eicon-slides', 'cz' => true, 'desc' => 'The big photo section at the top of the home page. Add up to 4 slides — with more than one, they crossfade automatically.', 'fields' => [
			'promo' => ['Promo badge (leave empty to hide)', 'text', djl('promo')],
			'quick' => ['Show the Event / Date / Guests booking bar', 'toggle', 1],
			'autoplay' => ['Seconds per slide', 'number', 7],
			'slides' => ['Slides', 'list', [
				['image' => $I('hero/hero-dj-payne.jpg'), 'focus' => 'right', 'kicker' => djl('hero_kicker'), 'title' => djl('hero_title'), 'sub' => djl('hero_sub'), 'b1_label' => 'Book your date', 'b1_url' => '{book}', 'b2_label' => 'Explore packages', 'b2_url' => '#packages'],
			], 4, [
				'image' => ['Photo', 'image'], 'focus' => ['Photo focus', 'select', ['right' => 'Person on the right', 'center' => 'Centre', 'left' => 'Person on the left']],
				'kicker' => ['Small heading', 'text'], 'title' => ['Headline (put *stars* around words to make them red)', 'html'], 'sub' => ['Text', 'textarea'],
				'b1_label' => ['Button 1 text', 'text'], 'b1_url' => ['Button 1 link', 'url'], 'b2_label' => ['Button 2 text', 'text'], 'b2_url' => ['Button 2 link', 'url'],
			]],
		]],
		'ticker' => ['title' => 'Category ticker', 'icon' => 'eicon-animation-text', 'cz' => true, 'desc' => 'The scrolling list of event types under the hero.', 'fields' => [
			'words' => ['Event types (one per line)', 'textarea', "Weddings\nBirthdays\nCorporate Events\nBoat Cruises\nClub Nights\nConcerts\nPool Parties\nAnniversaries\nProms\nFundraisers"],
			'speed' => ['Speed (seconds per loop — lower is faster)', 'number', 40],
		]],
		'intro' => ['title' => 'The Dj Payne experience', 'icon' => 'eicon-info-box', 'cz' => true, 'fields' => [
			'kicker' => ['Small heading', 'text', 'The Dj Payne experience'],
			'title' => ['Headline (put *stars* around words to make them red)', 'html', 'Three decades of <em>reading the room</em> — and filling the dance floor.'],
			'lead' => ['Text', 'textarea', 'From intimate garden receptions to packed ballrooms and boat cruises, we bring the music, the sound, the lighting and the effects — and we handle every detail so you can be a guest at your own event.'],
			'stats' => ['Numbers', 'list', [
				['number' => '30', 'suffix' => '', 'label' => 'Years undefeated'], ['number' => '12', 'suffix' => 'k', 'label' => 'Events played'],
				['number' => '5.8', 'suffix' => 'k', 'label' => 'Happy clients'], ['number' => '4', 'suffix' => '', 'label' => 'Resident DJs'],
			], 4, ['number' => ['Number', 'text'], 'suffix' => ['After the number (e.g. k or +)', 'text'], 'label' => ['Label', 'text']]],
		]],
		'packages' => ['title' => 'Packages', 'icon' => 'eicon-price-table', 'cz' => true, 'desc' => 'Package cards come from DJ Admin → Products & packages.', 'fields' => [
			'kicker' => ['Small heading', 'text', 'Packages'],
			'title' => ['Headline (*stars* = red words)', 'html', 'Curated for the way <em>you</em> celebrate.'],
			'text' => ['Text', 'textarea', 'Every package includes set-up, breakdown and a planning call. Need something different? Build your own when you book.'],
			'bg' => ['Background', 'select', 'plain', ['plain' => 'Plain', 'alt' => 'Tinted']],
		]],
		'calendar' => ['title' => 'Booking calendar', 'icon' => 'eicon-calendar', 'cz' => true, 'desc' => 'Your bookings as a calendar for guests — open dates in green, unpaid invoices in yellow, booked in red. Only times are shown, never names.', 'fields' => [
			'kicker' => ['Small heading', 'text', 'Availability'],
			'title' => ['Headline (*stars* = red words)', 'html', 'Check your *date.*'],
			'text' => ['Text', 'textarea', 'Green dates are open, yellow are held by an invoice that isn\'t paid yet, red are booked. Tap a date to see the times — then book it in a minute.'],
			'months' => ['How many months ahead', 'number', 12],
			'bg' => ['Background', 'select', 'alt', ['plain' => 'Plain', 'alt' => 'Tinted']],
		]],
		'services' => ['title' => 'Services & add-ons', 'icon' => 'eicon-gallery-grid', 'cz' => true, 'desc' => 'Cards come from DJ Admin → Products & packages.', 'fields' => [
			'kicker' => ['Small heading', 'text', 'Services & add-ons'],
			'title' => ['Headline (*stars* = red words)', 'html', 'Everything for the <em>perfect night.</em>'],
			'text' => ['Text (shown when there is no button)', 'textarea', ''],
			'kinds' => ['Show', 'select', 'service,addon', ['service,addon' => 'Services and add-ons', 'service' => 'Services only', 'addon' => 'Add-ons only']],
			'limit' => ['How many (0 = all, grouped by category)', 'number', 8],
			'btn_label' => ['Button text (empty = no button)', 'text', 'All services & prices'],
			'btn_url' => ['Button link', 'url', '{home}/services/'],
			'bg' => ['Background', 'select', 'alt', ['plain' => 'Plain', 'alt' => 'Tinted']],
		]],
		'how' => ['title' => 'How booking works', 'icon' => 'eicon-number-field', 'cz' => true, 'fields' => [
			'kicker' => ['Small heading', 'text', 'How booking works'],
			'title' => ['Headline (*stars* = red words)', 'html', 'Booked in <em>minutes.</em> Paid in seconds.'],
			'steps' => ['Steps', 'list', [
				['title' => 'Choose', 'text' => 'Pick a package or build your own from DJs, sound, lighting, booths and effects — your price updates live.'],
				['title' => 'Get your invoice', 'text' => 'Tell us your date, times and venue. Your invoice is created instantly and emailed to you.'],
				['title' => 'Pay by card', 'text' => 'Secure your date with a deposit or pay in full by credit card. Then relax — we take it from here.'],
			], 4, ['title' => ['Step title', 'text'], 'text' => ['Step text', 'textarea']]],
			'btn_label' => ['Button text (empty = no button)', 'text', 'Start your booking'],
			'btn_url' => ['Button link', 'url', '{book}'],
		]],
		'why' => ['title' => 'Why choose us', 'icon' => 'eicon-check-circle', 'cz' => true, 'fields' => [
			'image' => ['Photo', 'image', $I('hero/hero-sparks.jpg')],
			'kicker' => ['Small heading', 'text', 'Why choose us'],
			'title' => ['Headline (*stars* = red words)', 'html', 'The best standard — <em>and beyond.</em>'],
			'items' => ['Reasons', 'list', [
				['title' => 'Premium sound & lighting', 'text' => 'Professional-grade speakers, mics, uplighting and effects, sized for your venue.'],
				['title' => 'DJs who read the room', 'text' => 'Soca, dancehall, R&B, hip-hop, Afrobeats, oldies and more — mixed for your crowd.'],
				['title' => 'Seamless planning', 'text' => 'A planning call, a clear run-of-show and an MC who keeps the night on time.'],
				['title' => 'Transparent pricing', 'text' => 'See every price up front and get an itemised invoice — no surprises.'],
			], 6, ['title' => ['Title', 'text'], 'text' => ['Text', 'textarea']]],
			'btn_label' => ['Button text (empty = no button)', 'text', 'About Dj Payne Live'],
			'btn_url' => ['Button link', 'url', '{home}/about/'],
			'side' => ['Photo side', 'select', 'left', ['left' => 'Left', 'right' => 'Right']],
		]],
		'team' => ['title' => 'The team', 'icon' => 'eicon-person', 'cz' => true, 'fields' => [
			'kicker' => ['Small heading', 'text', 'The team'],
			'title' => ['Headline (*stars* = red words)', 'html', 'Meet the <em>DJs.</em>'],
			'text' => ['Text', 'textarea', "Four resident DJs, one standard. Tell us your vibe and we'll match you with the right selector."],
			'members' => ['Team members', 'list', [
				['photo' => $I('team/dj-payne.jpg'), 'name' => 'DJ Payne', 'role' => 'Founder · Resident DJ'],
				['photo' => $I('team/selector-3d.jpg'), 'name' => 'Selector 3D', 'role' => 'Resident DJ'],
				['photo' => $I('team/selector-ty.jpg'), 'name' => 'Selector Ty', 'role' => 'Resident DJ · Host'],
				['photo' => $I('team/dj-hype.jpg'), 'name' => 'DJ Hype', 'role' => 'Resident DJ'],
			], 8, ['photo' => ['Photo', 'image'], 'name' => ['Name', 'text'], 'role' => ['Role', 'text']]],
			'bg' => ['Background', 'select', 'plain', ['plain' => 'Plain', 'alt' => 'Tinted']],
		]],
		'mixes' => ['title' => 'Looking for my mix CDs?', 'icon' => 'eicon-headphones', 'cz' => true, 'fields' => [
			'image' => ['Background photo', 'image', $I('hero/mixer.jpg')],
			'kicker' => ['Small heading', 'text', 'Looking for my mix CDs?'],
			'title' => ['Headline (*stars* = red words)', 'html', 'The Dj Payne <em>Mix CD</em> series.'],
			'text' => ['Text', 'textarea', 'Recognised as one of the best mix CD series to hit the streets of The Bahamas. Stream the latest mixes on YouTube.'],
			'btn_label' => ['Button text', 'text', '▶ Listen on YouTube'],
			'btn_url' => ['Button link', 'url', '{youtube}'],
		]],
		'gallery' => ['title' => 'Photo strip', 'icon' => 'eicon-gallery-justified', 'cz' => true, 'desc' => 'The row of event photos.', 'fields' => [
			'images' => ['Photos', 'list', array_map(function ($g) use ($I) { return ['image' => $I($g)]; }, ['services/uplight.jpg', 'services/floor.jpg', 'services/booth.jpg', 'services/bistro.jpg', 'services/sound.jpg', 'hero/confetti.jpg']), 8, ['image' => ['Photo', 'image']]],
		]],
		'contact' => ['title' => 'Visit or call', 'icon' => 'eicon-call-to-action', 'cz' => true, 'desc' => 'Phone, email, hours and address come from the "Contact details & social" section.', 'fields' => [
			'kicker' => ['Small heading', 'text', 'Visit or call'],
			'title' => ['Headline (*stars* = red words)', 'html', "Let's talk about <em>your event.</em>"],
			'text' => ['Text', 'textarea', 'Have questions before you book? Call, email or send a message — we usually reply the same day.'],
		]],
		'cta' => ['title' => "Let's make it unforgettable", 'icon' => 'eicon-button', 'cz' => true, 'desc' => 'The call-to-action band at the top of the footer (every page).', 'fields' => [
			'show' => ['Show this band', 'toggle', 1],
			'kicker' => ['Small heading', 'text', "Let's make it unforgettable"],
			'title' => ['Headline (*stars* = red words)', 'html', 'Ready to lock in your date?'],
			'b1_label' => ['Button 1 text', 'text', 'Book online'],
			'b1_url' => ['Button 1 link', 'url', '{book}'],
			'b2_label' => ['Button 2 text', 'text', 'Call {phone}'],
			'b2_url' => ['Button 2 link', 'url', '{tel}'],
		]],
		'footer' => ['title' => 'Footer', 'icon' => 'eicon-footer', 'cz' => true, 'fields' => [
			'logo' => ['Logo', 'image', $I('logo-dark-bg.png')],
			'about' => ['About text', 'textarea', 'Professional DJ, sound, lighting and effects for weddings, celebrations and corporate events across The Bahamas.'],
			'socials' => ['Show social icons', 'toggle', 1],
			'links_title' => ['Links column title', 'text', 'Explore'],
			'links' => ['Links (one per line: Label | link)', 'textarea', "Packages & services | {home}/services/\nAbout & team | {home}/about/\nBook online | {book}\nFAQ | {home}/faq/\nContact | {home}/contact/\nMix CDs on YouTube | {youtube}"],
			'contact_title' => ['Contact column title', 'text', 'Contact'],
			'hours_title' => ['Hours column title', 'text', 'Booking hours'],
			'copyright' => ['Copyright line ({year} = this year)', 'text', '© {year} Dj Payne Live · Powered by Dj Payne Events. All rights reserved.'],
		]],
		/* ---- inner-page widgets (Elementor only) ---- */
		'page_hero' => ['title' => 'Page banner', 'icon' => 'eicon-header', 'cz' => false, 'fields' => [
			'image' => ['Background photo', 'image', $I('hero/ballroom.jpg')],
			'kicker' => ['Small heading', 'text', 'Dj Payne Live'],
			'title' => ['Title (*stars* = red words)', 'html', 'Page <em>title</em>'],
			'lead' => ['Text', 'textarea', ''],
			'slim' => ['Shorter banner', 'toggle', 0],
		]],
		'booking' => ['title' => 'Booking form', 'icon' => 'eicon-form-horizontal', 'cz' => true, 'desc' => 'The 3-step booking & instant invoice form. Settings: DJ Admin → Booking form.', 'fields' => [
			'help' => ['Show "Prefer to talk it through?" line', 'toggle', 1],
		]],
		'faq' => ['title' => 'FAQ', 'icon' => 'eicon-accordion', 'cz' => true, 'desc' => 'Questions come from DJ Admin → FAQ page.', 'fields' => [
			'kicker' => ['Small heading (empty = none)', 'text', ''],
			'title' => ['Headline (empty = none)', 'html', ''],
			'limit' => ['How many (0 = all)', 'number', 0],
			'buttons' => ['Buttons under the list', 'select', 'book', ['book' => 'Book online + Ask a question', 'all' => 'All questions', 'none' => 'None']],
			'bg' => ['Background', 'select', 'plain', ['plain' => 'Plain', 'alt' => 'Tinted']],
		]],
		'about_story' => ['title' => 'About — story', 'icon' => 'eicon-image-box', 'cz' => true, 'fields' => [
			'image' => ['Photo', 'image', $I('team/dj-payne-portrait.jpg')],
			'badge_n' => ['Badge number', 'text', '30'],
			'badge_text' => ['Badge text', 'text', 'years of undefeated success'],
			'kicker' => ['Small heading', 'text', 'Founded by {founder}'],
			'title' => ['Headline (*stars* = red words)', 'html', 'Music, sound and moments people <em>remember.</em>'],
			'lead' => ['Intro', 'textarea', 'For three decades, Dj Payne Live has been the name Bahamians trust for weddings, celebrations, corporate events and club nights.'],
			'body' => ['Story (blank line = new paragraph)', 'textarea', "What started behind the decks with DJ Payne has grown into a full events company — resident DJs and hosts, professional sound systems, dance floors, lighting, photo and 360 booths, and special effects like cold sparkles and low fog. Our services are among the most sought-after in the country.\n\nThe Dj Payne Mix CD series is recognised as one of the best mix CD series to hit the streets of The Bahamas — and that same energy comes to every event we play."],
			'stats' => ['Numbers', 'list', [['number' => '12', 'suffix' => 'k', 'label' => 'Events played'], ['number' => '5.8', 'suffix' => 'k', 'label' => 'Trusted clients'], ['number' => '30', 'suffix' => '', 'label' => 'Years']], 4, ['number' => ['Number', 'text'], 'suffix' => ['After the number', 'text'], 'label' => ['Label', 'text']]],
		]],
		'values' => ['title' => 'Values', 'icon' => 'eicon-number-field', 'cz' => true, 'fields' => [
			'items' => ['Values', 'list', [
				['title' => 'Safety', 'text' => 'Professional, well-maintained equipment, safe cabling and effects approved for indoor venues.'],
				['title' => 'Community', 'text' => 'Proudly Bahamian — supporting local events, fundraisers and celebrations across the islands.'],
				['title' => 'Service', 'text' => 'Clear pricing, fast replies and a team that shows up early and leaves the room better than we found it.'],
			], 6, ['title' => ['Title', 'text'], 'text' => ['Text', 'textarea']]],
		]],
		'contact_form' => ['title' => 'Contact details & form', 'icon' => 'eicon-envelope', 'cz' => true, 'desc' => 'Phone, email, hours and address come from Appearance → Customize → DJ Payne Live → Contact details & social.', 'fields' => [
			'form_title' => ['Form title', 'text', 'Send a message'],
			'socials' => ['Show "Follow us"', 'toggle', 1],
		]],
		'map' => ['title' => 'Map', 'icon' => 'eicon-google-maps', 'cz' => true, 'fields' => [
			'address' => ['Address to show', 'text', 'Prince Charles Drive, Nassau, Bahamas'],
			'height' => ['Height (px)', 'number', 420],
		]],
	];
	return $defs;
}

/** Normalised field: [label, type, default, options/max, subfields] */
function djl_field($f) {
	$type = $f[1];
	if ($type === 'select') return ['label' => $f[0], 'type' => 'select', 'default' => $f[2], 'options' => $f[3]];
	if ($type === 'list') return ['label' => $f[0], 'type' => 'list', 'default' => $f[2], 'max' => $f[3], 'sub' => $f[4]];
	return ['label' => $f[0], 'type' => $type, 'default' => $f[2] ?? ''];
}

/** Current values of a section: Customizer (theme mods) over defaults. */
function djl_get($sec) {
	$defs = djl_section_defs();
	if (empty($defs[$sec])) return [];
	$out = [];
	foreach ($defs[$sec]['fields'] as $k => $raw) {
		$f = djl_field($raw);
		$base = 'djl_' . $sec . '_' . $k;
		if ($f['type'] === 'list') {
			if (empty($defs[$sec]['cz'])) { $out[$k] = $f['default']; continue; }
			$items = [];
			$first = array_key_first($f['sub']);
			for ($i = 0; $i < $f['max']; $i++) {
				$it = [];
				foreach ($f['sub'] as $sk => $sraw) {
					$sd = $f['default'][$i][$sk] ?? ($sraw[1] === 'select' ? array_key_first($sraw[2]) : '');
					$it[$sk] = get_theme_mod($base . '_' . $i . '_' . $sk, $sd);
				}
				if (trim((string) $it[$first]) !== '') $items[] = $it;
			}
			$out[$k] = $items;
		} else {
			$out[$k] = empty($defs[$sec]['cz']) ? $f['default'] : get_theme_mod($base, $f['default']);
		}
	}
	return $out;
}

/** Render a section. $vals overrides Customizer values (used by the Elementor widgets). */
function djl_render($sec, $vals = null) {
	$v = is_array($vals) ? array_merge(djl_get($sec), $vals) : djl_get($sec);
	$fn = 'djl_sec_' . $sec;
	if (!function_exists($fn)) return;
	$wrap = function_exists('djl_adv_open') ? djl_adv_open($sec) : '';
	if ($wrap === false) return; // switched off in Advanced settings
	echo $wrap;
	$fn($v);
	if ($wrap !== '') echo '</div>';
}
function djl_render_html($sec, $vals = null) { ob_start(); djl_render($sec, $vals); return ob_get_clean(); }

/* ---------- small helpers ---------- */
function djl_h($s) { $s = preg_replace('/\*([^*\n]+)\*/u', '<em>$1</em>', (string) $s); return wp_kses(djl_t($s), ['em' => [], 'br' => [], 'strong' => [], 'span' => ['class' => []]]); }
function djl_btn($label, $url, $cls = 'btn btn-red btn-lg', $attrs = '') {
	$label = djl_t($label); if (trim($label) === '') return '';
	$url = djl_t($url);
	$ext = preg_match('#^https?://#', $url) && strpos($url, home_url()) !== 0;
	return '<a class="' . esc_attr($cls) . '" href="' . esc_url($url) . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . $attrs . '>' . esc_html($label) . '</a>';
}
function djl_head($v, $center = false, $right = '') {
	echo '<div class="sec-hd' . ($center ? ' center' : '') . ' reveal"><div>';
	if (!empty($v['kicker'])) echo '<span class="eyebrow">' . esc_html(djl_t($v['kicker'])) . '</span>';
	if (!empty($v['title'])) echo '<h2>' . djl_h($v['title']) . '</h2>';
	echo '</div>' . $right . '</div>';
}
function djl_stats($stats) {
	if (!$stats) return;
	echo '<div class="stats">';
	foreach ($stats as $s) { $n = (string) $s['number']; echo '<div><b' . (is_numeric($n) ? ' data-count="' . esc_attr($n) . '"' . ($s['suffix'] !== '' ? ' data-suffix="' . esc_attr($s['suffix']) . '"' : '') : '') . '>' . esc_html($n . $s['suffix']) . '</b><span>' . esc_html($s['label']) . '</span></div>'; }
	echo '</div>';
}

/* ================= section markup ================= */
function djl_sec_hero($v) {
	$slides = array_values($v['slides'] ?: djl_get('hero')['slides']);
	$types = class_exists('DJP_Settings') ? DJP_Settings::event_types() : ['Wedding', 'Birthday', 'Anniversary', 'Corporate Event', 'Club Night', 'Other'];
	$minDate = wp_date('Y-m-d', time() + DAY_IN_SECONDS * (class_exists('DJP_Settings') ? (int) DJP_Settings::get('min_notice_days') : 2));
	$n = count($slides);
	echo '<section class="hero djl-hero" data-autoplay="' . (int) max(3, (int) $v['autoplay']) . '">';
	echo '<div class="hero-bg" aria-hidden="true">';
	// Speed: only the first slide's photo loads with the page; the others load right after.
	foreach ($slides as $i => $s) echo '<div class="hb f-' . esc_attr($s['focus'] ?: 'right') . ($i === 0 ? ' on' : '') . (strpos((string) $s['image'], 'hero-dj-payne') !== false ? ' hb-payne' : '') . '"' . ($i === 0 ? ' style="background-image:url(' . esc_url($s['image']) . ')"' : ' data-bg="' . esc_url($s['image']) . '"') . '></div>';
	if ($n > 1) echo '<script>(function(){function g(){document.querySelectorAll(".hb[data-bg]").forEach(function(e){e.style.backgroundImage="url("+e.getAttribute("data-bg")+")";e.removeAttribute("data-bg");});}if(document.readyState==="complete")setTimeout(g,200);else addEventListener("load",function(){setTimeout(g,200);});})();</script>';
	echo '</div><div class="wrap hero-in"><div class="hero-slides">';
	foreach ($slides as $i => $s) {
		echo '<div class="hero-copy' . ($i === 0 ? ' on' : '') . '"' . ($i ? ' aria-hidden="true"' : '') . '>';
		if ($i === 0 && trim((string) $v['promo']) !== '') echo '<a class="promo" href="' . esc_url(djl_book_url()) . '"><span class="dot"></span>' . esc_html(djl_t($v['promo'])) . ' <i>→</i></a>';
		if ($s['kicker'] !== '') echo '<span class="eyebrow">' . esc_html(djl_t($s['kicker'])) . '</span>';
		echo '<' . ($i === 0 ? 'h1' : 'h2') . ' class="hero-h">' . djl_h($s['title']) . '</' . ($i === 0 ? 'h1' : 'h2') . '>';
		if ($s['sub'] !== '') echo '<p class="lead">' . esc_html(djl_t($s['sub'])) . '</p>';
		$b = djl_btn($s['b1_label'], $s['b1_url']) . djl_btn($s['b2_label'], $s['b2_url'], 'btn btn-glass btn-lg');
		if ($b) echo '<div class="hero-btns">' . $b . '</div>';
		echo '</div>';
	}
	echo '</div>';
	if ($n > 1) { echo '<div class="hero-dots" role="tablist" aria-label="Slides">'; for ($i = 0; $i < $n; $i++) echo '<button type="button" class="' . ($i === 0 ? 'on' : '') . '" aria-label="Slide ' . ($i + 1) . '" data-go="' . $i . '"></button>'; echo '</div>'; }
	if (!empty($v['quick'])) { ?>
		<form class="quick" action="<?php echo esc_url(djl_book_url()); ?>" method="get" aria-label="Check your date">
			<label><span>Event</span><select name="type"><?php foreach ($types as $t) echo '<option>' . esc_html($t) . '</option>'; ?></select></label>
			<label><span>Date</span><input type="date" name="date" min="<?php echo esc_attr($minDate); ?>"></label>
			<label><span>Guests</span><input type="number" name="guests" min="1" placeholder="150" inputmode="numeric"></label>
			<button class="btn btn-red" type="submit">Start booking <i>→</i></button>
		</form>
	<?php }
	echo '</div><a href="#intro" class="scroll-cue" aria-label="Scroll"><span></span></a></section>';
}

function djl_sec_ticker($v) {
	$w = array_values(array_filter(array_map('trim', preg_split('/\r\n|\n/', (string) $v['words']))));
	if (!$w) return;
	echo '<div class="ticker" aria-hidden="true"><div class="ticker-in" style="animation-duration:' . (int) max(8, (int) $v['speed']) . 's">';
	for ($i = 0; $i < 2; $i++) foreach ($w as $x) echo '<span>' . esc_html($x) . '</span><b>✦</b>';
	echo '</div></div>';
}

function djl_sec_intro($v) { ?>
<section class="intro" id="intro">
	<div class="wrap intro-grid">
		<div class="reveal">
			<?php if ($v['kicker'] !== '') : ?><span class="eyebrow"><?php echo esc_html(djl_t($v['kicker'])); ?></span><?php endif; ?>
			<h2><?php echo djl_h($v['title']); ?></h2>
		</div>
		<div class="reveal">
			<?php if ($v['lead'] !== '') : ?><p class="lead"><?php echo esc_html(djl_t($v['lead'])); ?></p><?php endif; ?>
			<?php djl_stats($v['stats']); ?>
		</div>
	</div>
</section>
<?php }

function djl_sec_packages($v) {
	echo '<section class="sec' . ($v['bg'] === 'alt' ? ' sec-alt' : '') . '" id="packages"><div class="wrap">';
	djl_head($v, false, $v['text'] !== '' ? '<p>' . esc_html(djl_t($v['text'])) . '</p>' : '');
	echo '<div class="reveal">' . djl_sc('[djp_packages]') . '</div></div></section>';
}

function djl_sec_calendar($v) {
	if (!shortcode_exists('djp_calendar')) return;
	echo '<section class="sec' . ($v['bg'] === 'alt' ? ' sec-alt' : '') . '" id="availability"><div class="wrap">';
	djl_head($v, false, $v['text'] !== '' ? '<p>' . esc_html(djl_t($v['text'])) . '</p>' : '');
	echo '<div class="reveal">' . do_shortcode('[djp_calendar months="' . max(1, min(24, (int) $v['months'])) . '"]') . '</div></div></section>';
}

function djl_sec_services($v) {
	$kinds = in_array($v['kinds'], ['service,addon', 'service', 'addon'], true) ? $v['kinds'] : 'service,addon';
	$limit = max(0, (int) $v['limit']);
	$right = djl_btn($v['btn_label'], $v['btn_url'], 'btn btn-line');
	if (!$right && $v['text'] !== '') $right = '<p>' . esc_html(djl_t($v['text'])) . '</p>';
	echo '<section class="sec' . ($v['bg'] === 'alt' ? ' sec-alt' : '') . '" id="' . ($kinds === 'addon' ? 'addons' : 'services') . '"><div class="wrap">';
	djl_head($v, false, $right);
	echo '<div class="reveal">' . djl_sc('[djp_services kind="' . $kinds . '"' . ($limit ? ' limit="' . $limit . '"' : '') . ']') . '</div></div></section>';
}

function djl_sec_how($v) {
	echo '<section class="sec how"><div class="wrap">';
	djl_head($v, true);
	echo '<ol class="steps">';
	foreach (array_values($v['steps']) as $i => $s) echo '<li class="reveal"><span class="n">' . sprintf('%02d', $i + 1) . '</span><h3>' . esc_html($s['title']) . '</h3><p>' . esc_html($s['text']) . '</p></li>';
	echo '</ol>';
	$b = djl_btn($v['btn_label'], $v['btn_url']);
	if ($b) echo '<div class="center reveal">' . $b . '</div>';
	echo '</div></section>';
}

function djl_sec_why($v) {
	echo '<section class="split' . ($v['side'] === 'right' ? ' split-rev' : '') . '">';
	echo '<div class="split-img reveal" style="background-image:url(' . esc_url($v['image']) . ')"></div><div class="split-copy reveal">';
	if ($v['kicker'] !== '') echo '<span class="eyebrow">' . esc_html(djl_t($v['kicker'])) . '</span>';
	echo '<h2>' . djl_h($v['title']) . '</h2><ul class="why">';
	foreach ($v['items'] as $it) echo '<li><b>' . esc_html($it['title']) . '</b><span>' . esc_html($it['text']) . '</span></li>';
	echo '</ul>' . djl_btn($v['btn_label'], $v['btn_url'], 'btn btn-line') . '</div></section>';
}

function djl_sec_team($v) {
	echo '<section class="sec' . ($v['bg'] === 'alt' ? ' sec-alt' : '') . '" id="team"><div class="wrap">';
	djl_head($v, false, $v['text'] !== '' ? '<p>' . esc_html(djl_t($v['text'])) . '</p>' : '');
	echo '<div class="team">';
	foreach ($v['members'] as $m) echo '<figure class="tm reveal"><div class="tm-img"><img src="' . esc_url($m['photo']) . '" alt="' . esc_attr($m['name']) . '" loading="lazy" width="520" height="634"></div><figcaption><b>' . esc_html($m['name']) . '</b><span>' . esc_html($m['role']) . '</span></figcaption></figure>';
	echo '</div></div></section>';
}

function djl_sec_mixes($v) { ?>
<section class="mixes">
	<div class="mixes-bg" style="background-image:url(<?php echo esc_url($v['image']); ?>)"></div>
	<div class="wrap mixes-in reveal">
		<?php if ($v['kicker'] !== '') : ?><span class="eyebrow"><?php echo esc_html(djl_t($v['kicker'])); ?></span><?php endif; ?>
		<h2><?php echo djl_h($v['title']); ?></h2>
		<?php if ($v['text'] !== '') : ?><p class="lead"><?php echo esc_html(djl_t($v['text'])); ?></p><?php endif; ?>
		<?php echo djl_btn($v['btn_label'], $v['btn_url']); ?>
	</div>
</section>
<?php }

function djl_sec_gallery($v) {
	if (!$v['images']) return;
	echo '<section class="gallery" aria-label="Event gallery" style="--g-n:' . count($v['images']) . '">';
	foreach ($v['images'] as $g) echo '<div class="g" style="background-image:url(' . esc_url($g['image']) . ')"></div>';
	echo '</section>';
}

function djl_contact_cards($one = false) { ?>
	<div class="cb-cards<?php echo $one ? ' one' : ''; ?> reveal">
		<a href="<?php echo esc_attr(djl_tel()); ?>" class="cb"><small>Phone</small><b><?php echo esc_html(djl('phone')); ?></b></a>
		<a href="mailto:<?php echo esc_attr(djl('email')); ?>" class="cb"><small>Email</small><b><?php echo esc_html(djl('email')); ?></b></a>
		<div class="cb"><small>Booking hours</small><b><?php echo nl2br(esc_html(djl('hours'))); ?></b></div>
		<div class="cb"><small><?php echo $one ? 'Location' : 'Address'; ?></small><b><?php echo esc_html(djl('address')); ?></b></div>
	</div>
<?php }

function djl_sec_contact($v) { ?>
<section class="sec contact-band">
	<div class="wrap cb-grid">
		<div class="reveal"><?php if ($v['kicker'] !== '') : ?><span class="eyebrow"><?php echo esc_html(djl_t($v['kicker'])); ?></span><?php endif; ?><h2><?php echo djl_h($v['title']); ?></h2>
			<?php if ($v['text'] !== '') : ?><p class="lead"><?php echo esc_html(djl_t($v['text'])); ?></p><?php endif; ?></div>
		<?php djl_contact_cards(); ?>
	</div>
</section>
<?php }

function djl_sec_cta($v) {
	if (empty($v['show'])) return; ?>
	<div class="wrap ft-cta reveal">
		<div>
			<?php if ($v['kicker'] !== '') : ?><span class="eyebrow"><?php echo esc_html(djl_t($v['kicker'])); ?></span><?php endif; ?>
			<h2><?php echo djl_h($v['title']); ?></h2>
		</div>
		<div class="ft-cta-btns"><?php echo djl_btn($v['b1_label'], $v['b1_url']) . djl_btn($v['b2_label'], $v['b2_url'], 'btn btn-line btn-lg'); ?></div>
	</div>
<?php }

function djl_sec_footer($v) {
	$links = [];
	foreach (preg_split('/\r\n|\n/', (string) $v['links']) as $line) { $p = array_map('trim', explode('|', $line, 2)); if ($p[0] !== '') $links[] = [$p[0], $p[1] ?? '#']; } ?>
	<div class="wrap ft-grid">
		<div class="ft-brand">
			<?php if ($v['logo']) : ?><img src="<?php echo esc_url($v['logo']); ?>" alt="<?php bloginfo('name'); ?>" width="225" height="40" loading="lazy"><?php endif; ?>
			<?php if ($v['about'] !== '') : ?><p><?php echo esc_html(djl_t($v['about'])); ?></p><?php endif; ?>
			<?php if (!empty($v['socials'])) djl_socials(); ?>
		</div>
		<?php if ($links) : ?><div>
			<h4><?php echo esc_html($v['links_title']); ?></h4>
			<ul><?php foreach ($links as $l) { $u = djl_t($l[1]); $ext = preg_match('#^https?://#', $u) && strpos($u, home_url()) !== 0; echo '<li><a href="' . esc_url($u) . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . '>' . esc_html($l[0]) . '</a></li>'; } ?></ul>
		</div><?php endif; ?>
		<div>
			<h4><?php echo esc_html($v['contact_title']); ?></h4>
			<ul>
				<li><a href="<?php echo esc_attr(djl_tel()); ?>"><?php echo esc_html(djl('phone')); ?></a></li>
				<li><a href="mailto:<?php echo esc_attr(djl('email')); ?>"><?php echo esc_html(djl('email')); ?></a></li>
				<li><?php echo esc_html(djl('address')); ?></li>
			</ul>
		</div>
		<div>
			<h4><?php echo esc_html($v['hours_title']); ?></h4>
			<p class="ft-hours"><?php echo nl2br(esc_html(djl('hours'))); ?></p>
		</div>
	</div>
	<div class="wrap ft-bot">
		<span><?php echo esc_html(str_replace('{year}', wp_date('Y'), djl_t($v['copyright']))); ?></span>
		<a href="#top" class="to-top">Back to top ↑</a>
	</div>
<?php }

/* ---- inner pages ---- */
function djl_sec_page_hero($v) { ?>
	<section class="page-hero<?php echo !empty($v['slim']) ? ' slim' : ''; ?>">
		<div class="ph-bg" style="background-image:url(<?php echo esc_url($v['image']); ?>)"></div>
		<div class="wrap ph-in reveal">
			<?php if ($v['kicker'] !== '') : ?><span class="eyebrow"><?php echo esc_html(djl_t(str_replace('{founder}', djl('founder'), $v['kicker']))); ?></span><?php endif; ?>
			<h1><?php echo djl_h($v['title']); ?></h1>
			<?php if ($v['lead'] !== '') : ?><p class="lead"><?php echo esc_html(djl_t($v['lead'])); ?></p><?php endif; ?>
		</div>
	</section>
<?php }

function djl_sec_booking($v) {
	echo '<section class="sec book-sec"><div class="wrap">';
	echo shortcode_exists('djp_booking') ? do_shortcode('[djp_booking]') : '<p class="note err">Online booking is being set up. Please call ' . esc_html(djl('phone')) . ' to book.</p>';
	if (!empty($v['help'])) echo '<p class="book-help">Prefer to talk it through? Call <a href="' . esc_attr(djl_tel()) . '">' . esc_html(djl('phone')) . '</a> or <a href="' . esc_url(home_url('/contact/')) . '">send us a message</a>.</p>';
	echo '</div></section>';
}

function djl_sec_faq($v) {
	$lim = max(0, (int) $v['limit']);
	echo '<section class="sec' . ($v['bg'] === 'alt' ? ' sec-alt how' : '') . '"><div class="wrap">';
	if ($v['kicker'] !== '' || $v['title'] !== '') djl_head($v, true);
	echo '<div class="reveal">' . djl_sc('[djp_faq' . ($lim ? ' limit="' . $lim . '"' : '') . ']') . '</div>';
	if ($v['buttons'] === 'book') echo '<div class="center reveal" style="margin-top:40px;display:flex;gap:12px;justify-content:center;flex-wrap:wrap">' . djl_btn('Book online', '{book}') . djl_btn('Ask a question', '{home}/contact/', 'btn btn-line btn-lg') . '</div>';
	elseif ($v['buttons'] === 'all') echo '<p class="center reveal" style="margin-top:26px">' . djl_btn('All questions', '{home}/faq/', 'btn btn-line') . '</p>';
	echo '</div></section>';
}

function djl_sec_about_story($v) { ?>
<section class="sec">
	<div class="wrap about-grid">
		<div class="about-img reveal"><img src="<?php echo esc_url($v['image']); ?>" alt="DJ Payne" loading="lazy" width="800" height="1000">
			<?php if ($v['badge_n'] !== '') : ?><div class="about-badge"><b><?php echo esc_html($v['badge_n']); ?></b><span><?php echo esc_html($v['badge_text']); ?></span></div><?php endif; ?></div>
		<div class="reveal">
			<?php if ($v['kicker'] !== '') : ?><span class="eyebrow"><?php echo esc_html(str_replace('{founder}', djl('founder'), $v['kicker'])); ?></span><?php endif; ?>
			<h2><?php echo djl_h($v['title']); ?></h2>
			<?php if ($v['lead'] !== '') : ?><p class="lead"><?php echo esc_html($v['lead']); ?></p><?php endif; ?>
			<?php foreach (array_filter(array_map('trim', preg_split('/\n\s*\n/', (string) $v['body']))) as $p) echo '<p>' . esc_html($p) . '</p>'; ?>
			<?php djl_stats($v['stats']); ?>
		</div>
	</div>
</section>
<?php }

function djl_sec_values($v) {
	echo '<section class="sec"><div class="wrap values">';
	foreach (array_values($v['items']) as $i => $it) echo '<div class="reveal"><span class="n">' . sprintf('%02d', $i + 1) . '</span><h3>' . esc_html($it['title']) . '</h3><p>' . esc_html($it['text']) . '</p></div>';
	echo '</div></section>';
}

function djl_sec_contact_form($v) {
	$sent = sanitize_key($_GET['sent'] ?? ''); ?>
<section class="sec">
	<div class="wrap contact-grid">
		<div class="reveal">
			<?php djl_contact_cards(true); ?>
			<?php if (!empty($v['socials'])) : ?><div class="follow"><span class="eyebrow">Follow us</span><?php djl_socials(); ?></div><?php endif; ?>
		</div>
		<div class="reveal" id="contact-form">
			<form class="cform" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<h2><?php echo esc_html($v['form_title']); ?></h2>
				<?php if ($sent === '1') : ?><p class="note ok">Thank you — your message was sent. We'll be in touch soon.</p>
				<?php elseif ($sent === 'spam') : ?><p class="note err">Sorry, our spam filter stopped that message. Please remove any links, or call us.</p>
				<?php elseif ($sent) : ?><p class="note err">Sorry, your message could not be sent. Please check the fields or call us.</p><?php endif; ?>
				<input type="hidden" name="action" value="djl_contact"><input type="hidden" name="_t" value="<?php echo esc_attr(time()); ?>"><?php wp_nonce_field('djl_contact', '_djl'); ?>
				<div class="f2">
					<label>Name<input name="name" required autocomplete="name"></label>
					<label>Phone<input name="phone" type="tel" autocomplete="tel"></label>
					<label class="w2">Email<input name="email" type="email" required autocomplete="email"></label>
					<label class="w2">Message<textarea name="message" rows="5" required placeholder="Tell us about your event…"></textarea></label>
					<label class="hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
				</div>
				<div class="cform-btns"><button class="btn btn-red btn-lg">Send message</button><a class="link" href="<?php echo esc_url(djl_book_url()); ?>">Ready to book? Get an instant invoice →</a></div>
			</form>
		</div>
	</div>
</section>
<?php }

function djl_sec_map($v) {
	echo '<section class="map"><iframe title="Map" loading="lazy" style="height:' . (int) max(200, (int) $v['height']) . 'px" referrerpolicy="no-referrer-when-downgrade" src="https://www.google.com/maps?q=' . rawurlencode($v['address']) . '&output=embed"></iframe></section>';
}
