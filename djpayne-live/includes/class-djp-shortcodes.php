<?php
if (!defined('ABSPATH')) exit;

/**
 * [djp_booking]                      — the 3-step booking & instant invoice form
 * [djp_packages]                     — package cards
 * [djp_services kind="service|addon"] — service / add-on cards
 */
class DJP_Shortcodes {

	public static function init() {
		add_shortcode('djp_booking', [__CLASS__, 'booking']);
		add_shortcode('djp_packages', [__CLASS__, 'packages']);
		add_shortcode('djp_services', [__CLASS__, 'services']);
		add_action('init', [__CLASS__, 'assets']); // register early: block themes render content before wp_enqueue_scripts
	}

	public static function assets() {
		if (wp_script_is('djp-booking', 'registered')) return;
		wp_register_style('djp-booking', DJP_URL . 'assets/booking.css', [], DJP_VERSION);
		wp_register_script('djp-booking', DJP_URL . 'assets/booking.js', [], DJP_VERSION, true);
	}

	public static function book_url($args = []) {
		$page = get_page_by_path('book');
		$url = $page ? get_permalink($page) : home_url('/book/');
		return $args ? add_query_arg($args, $url) : $url;
	}

	public static function booking($atts = []) {
		self::assets();
		wp_enqueue_style('djp-booking');
		wp_enqueue_script('djp-booking');
		$data = [
			'rest' => esc_url_raw(rest_url('djp/v1/')),
			'nonce' => wp_create_nonce('wp_rest'),
			'items' => DJP_Catalog::items(),
			'settings' => DJP_REST::public_settings(),
			'terms' => DJP_Settings::get('terms'),
			'requireAccount' => (bool) DJP_Settings::get('require_account'),
			'accountUrl' => djp_account_url(),
			'lostUrl' => wp_lostpassword_url(djp_account_url()),
			'user' => null,
		];
		if (is_user_logged_in()) {
			$u = wp_get_current_user();
			$data['user'] = ['first' => $u->first_name, 'last' => $u->last_name, 'email' => $u->user_email, 'phone' => DJP_Accounts::phone($u->ID), 'name' => $u->display_name];
			$data['logoutUrl'] = wp_logout_url(self::book_url());
		}
		wp_add_inline_script('djp-booking', 'window.DJP_BOOK=' . wp_json_encode($data) . ';', 'before');
		$S = DJP_Settings::all();
		ob_start(); ?>
<div class="djp-book" id="djp-book" data-step="1">
	<noscript><p class="djp-alert">Please enable JavaScript to book online, or call <?php echo esc_html(DJP_Settings::get('business_phone')); ?>.</p></noscript>
	<ol class="djp-steps" aria-label="Booking steps">
		<li class="on" data-go="1"><span>1</span>Choose</li>
		<li data-go="2"><span>2</span>Your event</li>
		<li data-go="3"><span>3</span>Details &amp; invoice</li>
	</ol>
	<div class="djp-grid">
		<form class="djp-main" novalidate autocomplete="on">
			<section class="djp-pane" data-pane="1">
				<?php if (trim((string) $S['form_intro']) !== '') : ?><div class="djp-intro"><?php echo nl2br(esc_html($S['form_intro'])); ?></div><?php endif; ?>
				<header class="djp-ph"><h2>Start with a package</h2><p>Pick a curated package — or skip it and build your own below.</p></header>
				<div class="djp-pk" data-list="package"></div>
				<header class="djp-ph"><h2>Services</h2><p>Pick a service, then choose how many hours you need.</p></header>
				<div class="djp-sv" data-list="service"></div>
				<header class="djp-ph"><h2>Add-ons &amp; effects</h2><p>Make the night unforgettable.</p></header>
				<div class="djp-ad" data-list="addon"></div>
			</section>

			<section class="djp-pane" data-pane="2" hidden>
				<header class="djp-ph"><h2>Tell us about your event</h2><p>We'll check your date and price everything to your exact hours.</p></header>
				<div class="djp-fields">
					<label class="w2">Event type<select name="type" required><option value="">Select…</option></select></label>
					<label>Event date<input type="date" name="date" required></label>
					<?php if ($S['f_guests']) : ?><label>Number of guests<input type="number" name="guests" min="1" max="5000" inputmode="numeric" placeholder="e.g. 150"></label><?php else : ?><span></span><?php endif; ?>
					<label>Start time<input type="time" name="start" step="900" required value="19:00"></label>
					<label>End time<input type="time" name="end" step="900" required value="23:00"></label>
					<div class="djp-hours w2" aria-live="polite"></div>
					<?php if ($S['f_venue']) : ?>
					<label class="w2">Venue name<input type="text" name="venue" placeholder="e.g. Baha Mar, private residence…"></label>
					<label>Street address<?php echo $S['f_address_req'] ? '' : ' <em>(optional)</em>'; ?><input type="text" name="address" autocomplete="street-address"<?php echo $S['f_address_req'] ? ' required' : ''; ?>></label>
					<label>City / Island<input type="text" name="city" value="Nassau" autocomplete="address-level2"></label>
					<?php endif; ?>
				</div>
			</section>

			<section class="djp-pane" data-pane="3" hidden>
				<header class="djp-ph"><h2>Your details</h2><p>Your invoice is created instantly — pay a deposit or in full by credit card.</p></header>
				<div class="djp-acct" hidden></div>
				<div class="djp-fields">
					<label>First name<input type="text" name="first" required autocomplete="given-name"></label>
					<label>Last name<input type="text" name="last" required autocomplete="family-name"></label>
					<label>Email<input type="email" name="email" required autocomplete="email"></label>
					<label>Phone<input type="tel" name="phone" required autocomplete="tel" placeholder="(242) 000-0000"></label>
					<label class="w2 djp-pass" hidden><span class="djp-pass-l">Create a password for your account</span><span class="djp-pw"><input type="password" name="password" autocomplete="new-password" minlength="8"><button type="button" class="djp-eye" aria-label="Show password">Show</button></span><small>At least 8 characters. You'll use it to see your bookings, invoices and payments.</small></label>
					<?php if ($S['f_notes']) : ?><label class="w2">Anything we should know? (optional)<textarea name="notes" rows="3" maxlength="1000" placeholder="Must-play songs, first dance, timeline, MC announcements…"></textarea></label><?php endif; ?>
					<label class="djp-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
					<label class="djp-check w2 djp-nc-wrap"><input type="checkbox" name="newclient"><span>This is my first time booking Dj Payne Live — apply the <strong class="djp-nc-pct"></strong> new-client discount.</span></label>
					<label class="djp-check w2"><input type="checkbox" name="agree" required><span>I agree to the booking terms: <em class="djp-terms"></em></span></label>
				</div>
			</section>

			<div class="djp-err" role="alert" hidden></div>
			<div class="djp-nav">
				<button type="button" class="djp-btn ghost" data-act="back" hidden>Back</button>
				<button type="button" class="djp-btn gold" data-act="next">Continue</button>
			</div>
		</form>

		<aside class="djp-sum" aria-label="Booking summary">
			<div class="djp-sum-in">
				<div class="djp-sum-k">Your booking</div>
				<div class="djp-sum-ev"></div>
				<ul class="djp-sum-lines"></ul>
				<div class="djp-sum-tot"></div>
				<p class="djp-sum-note">Final price confirmed on your invoice. Secure card payment.</p>
			</div>
		</aside>
	</div>
	<div class="djp-mbar"><div><small>Total</small><strong class="djp-mtot">—</strong></div><button type="button" class="djp-btn gold" data-act="next">Continue</button></div>
</div>
		<?php
		return ob_get_clean();
	}

	public static function packages($atts = []) {
		$items = DJP_Catalog::items('package');
		if (!$items) return '';
		wp_enqueue_style('djp-booking');
		ob_start();
		echo '<div class="djp-cards djp-cards-pk">';
		foreach ($items as $it) {
			echo '<article class="djp-card-pk' . ($it['featured'] ? ' is-featured' : '') . '">';
			if ($it['image']) echo '<div class="pk-img" style="background-image:url(' . esc_url($it['image']) . ')"></div>';
			echo '<div class="pk-body">';
			if ($it['badge']) echo '<span class="pk-badge">' . esc_html($it['badge']) . '</span>';
			echo '<h3>' . esc_html($it['title']) . '</h3><p class="pk-short">' . esc_html($it['short']) . '</p>';
			echo '<div class="pk-price"><span>' . esc_html(DJP_Catalog::price_label($it)) . '</span><small>' . esc_html(DJP_Pricing::num($it['included_hours'])) . ' hours · extra hr ' . esc_html(preg_replace('/\.00$/', '', djp_money($it['extra_hour']))) . '</small></div>';
			if ($it['features']) { echo '<ul>'; foreach ($it['features'] as $f) echo '<li>' . esc_html($f) . '</li>'; echo '</ul>'; }
			echo '<a class="btn ' . ($it['featured'] ? 'btn-gold' : 'btn-line') . '" href="' . esc_url(self::book_url(['package' => $it['slug']])) . '">Book this package</a>';
			echo '</div></article>';
		}
		echo '</div>';
		return ob_get_clean();
	}

	public static function services($atts = []) {
		$a = shortcode_atts(['kind' => 'service', 'limit' => 0, 'group' => 1], $atts);
		$items = [];
		foreach (array_map('trim', explode(',', $a['kind'])) as $k) $items = array_merge($items, DJP_Catalog::items($k));
		if ($a['limit']) $items = array_slice($items, 0, (int) $a['limit']);
		if (!$items) return '';
		wp_enqueue_style('djp-booking');
		ob_start();
		// group by category (main category, then subcategory) when categories are used
		$groups = [];
		if ($a['group'] && !$a['limit']) {
			usort($items, function ($x, $y) { return ($x['cat_rank'] ?? 9999) <=> ($y['cat_rank'] ?? 9999) ?: $x['order'] <=> $y['order']; });
			foreach ($items as $it) { $k = $it['cat_id'] ?? 0; if (!isset($groups[$k])) $groups[$k] = ['main' => $it['parent'] ?: ($it['cat'] ?? ''), 'sub' => $it['parent'] ? $it['cat'] : '', 'items' => []]; $groups[$k]['items'][] = $it; }
		} else {
			$groups[0] = ['main' => '', 'sub' => '', 'items' => $items];
		}
		$lastMain = null;
		foreach ($groups as $g) {
			if ($g['main'] !== '' && $g['main'] !== $lastMain) echo '<h3 class="djp-grp-h">' . esc_html($g['main']) . '</h3>';
			if ($g['sub'] !== '') echo '<h4 class="djp-grp-s">' . esc_html($g['sub']) . '</h4>';
			$lastMain = $g['main'];
		$items = $g['items'];
		echo '<div class="djp-cards djp-cards-sv">';
		foreach ($items as $it) {
			echo '<a class="djp-card-sv" href="' . esc_url(self::book_url(['add' => $it['slug']])) . '">';
			echo '<div class="sv-img"' . ($it['image'] ? ' style="background-image:url(' . esc_url($it['image']) . ')"' : '') . '></div>';
			echo '<div class="sv-body"><div class="sv-top"><h3>' . esc_html($it['title']) . '</h3><span class="sv-price">' . esc_html(($it['unit'] === 'hour' ? '' : 'from ') . DJP_Catalog::price_label($it)) . '</span></div>';
			echo '<p>' . esc_html($it['short']) . '</p><span class="sv-cta">Add to booking <i>→</i></span></div></a>';
		}
		echo '</div>';
		}
		return ob_get_clean();
	}
}
