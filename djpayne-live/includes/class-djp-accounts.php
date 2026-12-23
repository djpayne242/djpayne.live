<?php
if (!defined('ABSPATH')) exit;

/** Is this user the site owner / an administrator? */
function djp_is_owner($user = null) {
	return $user ? user_can($user, 'manage_options') : current_user_can('manage_options');
}
/** Admins and DJs (staff who use /dj-admin/). */
function djp_is_staff($user = null) {
	return $user ? (user_can($user, 'manage_options') || user_can($user, 'djp_manage')) : (current_user_can('manage_options') || current_user_can('djp_manage'));
}
/** Customer account page (/account/). */
function djp_account_url($args = []) {
	$p = get_page_by_path('account');
	$u = $p ? get_permalink($p) : home_url('/account/');
	return $args ? add_query_arg($args, $u) : $u;
}

/**
 * Customer accounts, DJ staff role, login/logout, customer dashboard ([djp_account] on /account/).
 * Bookings belong to an account through post meta _djp_user.
 */
class DJP_Accounts {
	const ROLE = 'djp_dj';
	const VER = 1;

	public static function init() {
		add_action('init', [__CLASS__, 'setup'], 6);
		add_action('init', [__CLASS__, 'assets']);
		add_shortcode('djp_account', [__CLASS__, 'shortcode']);
		add_action('template_redirect', [__CLASS__, 'nocache'], 1);
		add_action('template_redirect', [__CLASS__, 'woo_account'], 2);
		add_filter('woocommerce_account_menu_items', [__CLASS__, 'woo_menu'], 99);
		add_action('rest_api_init', [__CLASS__, 'routes']);
		add_filter('login_redirect', [__CLASS__, 'login_redirect'], 20, 3);
		add_action('admin_init', [__CLASS__, 'keep_out_of_admin'], 1);
		add_filter('show_admin_bar', function ($show) { return is_user_logged_in() && !current_user_can('edit_posts') && !djp_is_owner() ? false : $show; });
		add_action('djp_booking_created', [__CLASS__, 'link_owner'], 5, 2);
		add_filter('woocommerce_prevent_admin_access', function ($prevent) { return djp_is_staff() ? false : $prevent; });
	}

	/** Roles, capability and the /account/ page — once per version. */
	public static function setup() {
		if ((int) get_option('djp_acc_ver') >= self::VER) return;
		if (!get_role(self::ROLE)) add_role(self::ROLE, 'DJ', ['read' => true, 'djp_manage' => true]);
		$admin = get_role('administrator');
		if ($admin && !$admin->has_cap('djp_manage')) $admin->add_cap('djp_manage');
		$p = get_page_by_path('account');
		if (!$p) wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'My Account', 'post_name' => 'account', 'post_content' => '[djp_account]']);
		elseif (strpos($p->post_content, '[djp_account') === false) wp_update_post(['ID' => $p->ID, 'post_content' => trim($p->post_content . "\n\n[djp_account]")]);
		update_option('djp_acc_ver', self::VER);
	}

	public static function assets() {
		wp_register_style('djp-account', DJP_URL . 'assets/account.css', [], DJP_VERSION);
		wp_register_script('djp-account', DJP_URL . 'assets/account.js', [], DJP_VERSION, true);
		wp_register_script('djp-account-portal', DJP_URL . 'assets/account-portal.js', ['djp-account'], DJP_VERSION, true);
	}

	/** The account page shows personal data and forms: never cache it. */
	/**
	 * WooCommerce's "My account" pages (Orders, Downloads, Addresses…) are shop pages with nothing about DJ bookings.
	 * Send customers to the matching part of their real account instead. Password reset and log out stay with WooCommerce.
	 */
	public static function woo_account() {
		if (!function_exists('is_account_page') || !is_account_page() || is_page('account')) return;
		if (is_wc_endpoint_url('customer-logout') || is_wc_endpoint_url('lost-password') || !empty($_GET['reset-link-sent']) || !empty($_GET['show-reset-form']) || isset($_GET['key']) && isset($_GET['login'])) return;
		$map = ['orders' => 'invoices', 'view-order' => 'invoices', 'downloads' => 'invoices', 'edit-address' => 'details', 'edit-account' => 'details', 'payment-methods' => 'payments', 'add-payment-method' => 'payments'];
		$to = 'bookings';
		foreach ($map as $ep => $sec) if (is_wc_endpoint_url($ep)) { $to = $sec; break; }
		if (is_wc_endpoint_url('view-order') && is_user_logged_in()) {
			$oid = absint(get_query_var('view-order'));
			$o = $oid ? wc_get_order($oid) : null;
			if ($o && (int) $o->get_customer_id() === get_current_user_id() && ($bid = (int) $o->get_meta('_djp_booking')) && ($b = DJP_Bookings::get($bid))) { wp_safe_redirect(DJP_Bookings::invoice_url($b)); exit; }
		}
		wp_safe_redirect(djp_account_url() . '#' . $to);
		exit;
	}
	/** Same menu as the account dashboard, in case a WooCommerce page shows it. */
	public static function woo_menu($items) {
		return ['dashboard' => 'Your events', 'orders' => 'Invoices', 'payment-methods' => 'Payments', 'edit-account' => 'Your details', 'customer-logout' => $items['customer-logout'] ?? 'Log out'];
	}

	public static function nocache() {
		if (!is_page('account')) return;
		nocache_headers();
		if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
		do_action('litespeed_control_set_nocache', 'customer account');
		if (is_user_logged_in() && !empty($_GET['djp_logout'])) { wp_logout(); wp_safe_redirect(home_url('/')); exit; }
	}

	public static function customer_role() { return get_role('customer') ? 'customer' : 'subscriber'; }

	/** Create a customer account. Returns user ID or WP_Error. */
	public static function create_customer($first, $last, $email, $phone, $pass) {
		if (!is_email($email)) return new WP_Error('djp_email', 'A valid email is required.');
		if (email_exists($email)) return new WP_Error('djp_account_exists', 'You already have an account with this email — please log in.');
		if (strlen($pass) < 8) return new WP_Error('djp_pass', 'Choose a password with at least 8 characters.');
		$base = sanitize_user(strtolower(strstr($email, '@', true)), true) ?: 'client';
		$login = $base; $n = 1;
		while (username_exists($login)) $login = $base . (++$n);
		$uid = wp_insert_user([
			'user_login' => $login, 'user_email' => $email, 'user_pass' => $pass,
			'first_name' => $first, 'last_name' => $last, 'display_name' => trim($first . ' ' . $last) ?: $login,
			'role' => self::customer_role(),
		]);
		if (is_wp_error($uid)) return $uid;
		update_user_meta($uid, 'billing_phone', $phone);
		update_user_meta($uid, 'billing_first_name', $first);
		update_user_meta($uid, 'billing_last_name', $last);
		update_user_meta($uid, 'billing_email', $email);
		update_user_meta($uid, 'djp_phone', $phone);
		do_action('djp_customer_created', $uid);
		return $uid;
	}

	public static function log_in($uid, $remember = true) {
		wp_set_current_user($uid);
		wp_set_auth_cookie($uid, $remember, is_ssl());
		do_action('wp_login', get_userdata($uid)->user_login, get_userdata($uid));
	}

	/** Where a user lands after logging in. */
	public static function home_for($user) {
		if (djp_is_owner($user) || djp_is_staff($user)) return DJP_FrontAdmin::url();
		return djp_account_url();
	}

	public static function login_redirect($to, $requested, $user) {
		if (!$user instanceof WP_User) return $to;
		if ($requested !== '' && $requested !== admin_url()) return $to; // the user asked for a specific page
		if (djp_is_owner($user)) return $to;
		return self::home_for($user);
	}

	/** Customers go to their dashboard, DJs to /dj-admin/ — not wp-admin. */
	public static function keep_out_of_admin() {
		if (wp_doing_ajax() || (defined('DOING_CRON') && DOING_CRON) || !is_user_logged_in()) return;
		global $pagenow;
		if (in_array($pagenow, ['admin-post.php', 'async-upload.php'], true)) return;
		if (current_user_can('edit_posts') || djp_is_owner()) return;
		wp_safe_redirect(djp_is_staff() ? DJP_FrontAdmin::url() : djp_account_url());
		exit;
	}

	/** New booking: online → the logged-in user; made by staff → the account with that email, if any. */
	public static function link_owner($id, $data) {
		if (!empty($data['issuer'])) return; // invoices for others never go into a customer account
		$uid = 0;
		if (($data['source'] ?? '') === 'online' && is_user_logged_in()) $uid = get_current_user_id();
		elseif (!empty($data['client']['email'])) { $u = get_user_by('email', $data['client']['email']); if ($u) $uid = $u->ID; }
		if ($uid) update_post_meta($id, '_djp_user', $uid);
	}

	/** Opening an invoice link while logged in with the same email adds that booking to the account. */
	public static function claim($b) {
		if (!is_user_logged_in() || empty($b['id']) || !empty($b['issuer']) || get_post_meta($b['id'], '_djp_user', true)) return;
		$u = wp_get_current_user();
		if (strtolower($u->user_email) === strtolower($b['client']['email'] ?? '')) update_post_meta($b['id'], '_djp_user', $u->ID);
	}

	/** All bookings of an account, newest event first. */
	public static function bookings_for($uid) {
		$ids = get_posts(['post_type' => DJP_Bookings::PT, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any', 'meta_key' => '_djp_user', 'meta_value' => (int) $uid]);
		$out = [];
		foreach ($ids as $id) { if (get_post_meta($id, '_djp_cust_hidden', true)) continue; $b = DJP_Bookings::get($id); if ($b) $out[] = $b; }
		usort($out, function ($a, $b) { return strcmp($b['event']['date'] ?? '', $a['event']['date'] ?? ''); });
		return $out;
	}

	public static function phone($uid) {
		return (string) (get_user_meta($uid, 'djp_phone', true) ?: get_user_meta($uid, 'billing_phone', true));
	}

	/* ===================== REST ===================== */
	public static function routes() {
		$pub = '__return_true';
		register_rest_route('djp/v1', '/account/login', ['methods' => 'POST', 'callback' => [__CLASS__, 'rest_login'], 'permission_callback' => $pub]);
		register_rest_route('djp/v1', '/account/register', ['methods' => 'POST', 'callback' => [__CLASS__, 'rest_register'], 'permission_callback' => $pub]);
		register_rest_route('djp/v1', '/account/profile', ['methods' => 'POST', 'callback' => [__CLASS__, 'rest_profile'], 'permission_callback' => 'is_user_logged_in']);
	}

	/** Count a failed login for this IP (only failures count toward the limit). */
	private static function login_failed($who = '') { DJP_Security::login_failed($who); }
	private static function login_blocked() { return DJP_Security::login_blocked(); }

	private static function limited($what, $max = 10) {
		$ip = preg_replace('/[^0-9a-f:.]/i', '', $_SERVER['REMOTE_ADDR'] ?? '');
		$k = 'djp_' . $what . '_' . md5($ip);
		$n = (int) get_transient($k);
		if ($n >= $max) return true;
		set_transient($k, $n + 1, 10 * MINUTE_IN_SECONDS);
		return false;
	}

	private static function safe_redirect($to, $user) {
		$to = $to ? wp_validate_redirect(esc_url_raw($to), '') : '';
		return $to ?: self::home_for($user);
	}

	public static function rest_login(WP_REST_Request $r) {
		$p = $r->get_json_params();
		if (self::login_blocked()) return new WP_Error('djp_rate', 'Too many attempts — please wait a few minutes and try again.', ['status' => 429]);
		$login = sanitize_text_field(wp_unslash($p['login'] ?? ''));
		$pass = (string) ($p['password'] ?? '');
		if ($login === '' || $pass === '') return new WP_Error('djp_login', 'Enter your email and password.', ['status' => 422]);
		$user = wp_signon(['user_login' => $login, 'user_password' => $pass, 'remember' => !empty($p['remember'])], is_ssl());
		if (is_wp_error($user) && $user->get_error_code() === 'djp_locked') return new WP_Error('djp_rate', 'Too many attempts — please wait a few minutes and try again.', ['status' => 429]);
		if (is_wp_error($user)) self::login_failed($login);
		if (is_wp_error($user)) return new WP_Error('djp_login', 'That email and password don\'t match. Try again or reset your password.', ['status' => 401]);
		wp_set_current_user($user->ID);
		return ['ok' => true, 'redirect' => self::safe_redirect($p['redirect'] ?? '', $user), 'name' => $user->first_name ?: $user->display_name];
	}

	public static function rest_register(WP_REST_Request $r) {
		$p = $r->get_json_params();
		if (!empty($p['website'])) return new WP_Error('djp_spam', 'Unable to submit.', ['status' => 400]);
		if (self::limited('reg', 6)) return new WP_Error('djp_rate', 'Too many sign-ups from here — please try again later.', ['status' => 429]);
		$t = function ($k) use ($p) { return sanitize_text_field(wp_unslash($p[$k] ?? '')); };
		$first = $t('first'); $last = $t('last'); $phone = $t('phone'); $email = sanitize_email($p['email'] ?? '');
		$fields = [];
		if ($first === '') $fields['first'] = 'First name is required.';
		if ($last === '') $fields['last'] = 'Last name is required.';
		if (!is_email($email)) $fields['email'] = 'A valid email is required.';
		elseif (email_exists($email)) $fields['email'] = 'You already have an account with this email — please log in.';
		if (strlen(preg_replace('/\D/', '', $phone)) < 7) $fields['phone'] = 'A valid phone number is required.';
		if (strlen((string) ($p['password'] ?? '')) < 8) $fields['password'] = 'Choose a password with at least 8 characters.';
		if ($fields) return new WP_Error('djp_invalid', reset($fields), ['status' => 422, 'fields' => $fields]);
		if (DJP_Security::spam('sign-up', $first . ' ' . $last, $email)) return new WP_Error('djp_spam', 'Sorry, we couldn\'t create that account. Please call us if you need help.', ['status' => 400]);
		$uid = self::create_customer($first, $last, $email, $phone, (string) $p['password']);
		if (is_wp_error($uid)) return new WP_Error($uid->get_error_code(), $uid->get_error_message(), ['status' => 422]);
		self::log_in($uid, true);
		return ['ok' => true, 'redirect' => self::safe_redirect($p['redirect'] ?? '', get_userdata($uid))];
	}

	public static function rest_profile(WP_REST_Request $r) {
		$p = $r->get_json_params();
		$u = wp_get_current_user();
		$t = function ($k) use ($p) { return sanitize_text_field(wp_unslash($p[$k] ?? '')); };
		$first = $t('first'); $last = $t('last'); $phone = $t('phone'); $email = sanitize_email($p['email'] ?? '');
		$new = (string) ($p['password'] ?? ''); $cur = (string) ($p['current'] ?? '');
		if ($first === '' || $last === '') return new WP_Error('djp_invalid', 'Enter your first and last name.', ['status' => 422, 'fields' => ['first' => 1]]);
		if (!is_email($email)) return new WP_Error('djp_invalid', 'Enter a valid email.', ['status' => 422, 'fields' => ['email' => 1]]);
		$changingEmail = strtolower($email) !== strtolower($u->user_email);
		if ($changingEmail || $new !== '') {
			if (!wp_check_password($cur, $u->user_pass, $u->ID)) return new WP_Error('djp_invalid', 'Enter your current password to change your email or password.', ['status' => 422, 'fields' => ['current' => 1]]);
			if ($changingEmail && email_exists($email)) return new WP_Error('djp_invalid', 'Another account already uses that email.', ['status' => 422, 'fields' => ['email' => 1]]);
			if ($new !== '' && strlen($new) < 8) return new WP_Error('djp_invalid', 'Your new password needs at least 8 characters.', ['status' => 422, 'fields' => ['password' => 1]]);
		}
		$upd = ['ID' => $u->ID, 'first_name' => $first, 'last_name' => $last, 'display_name' => trim($first . ' ' . $last), 'user_email' => $email];
		if ($new !== '') $upd['user_pass'] = $new;
		$res = wp_update_user($upd);
		if (is_wp_error($res)) return new WP_Error('djp_invalid', $res->get_error_message(), ['status' => 422]);
		update_user_meta($u->ID, 'djp_phone', $phone);
		update_user_meta($u->ID, 'billing_phone', $phone);
		if ($new !== '') self::log_in($u->ID, true); // password change ends the old session
		return ['ok' => true, 'message' => $new !== '' ? 'Saved — your new password is set.' : 'Your details are saved.'];
	}

	/* ===================== [djp_account] ===================== */
	public static function shortcode() {
		wp_enqueue_style('djp-account');
		wp_enqueue_script('djp-account');
		$redirect = isset($_GET['redirect_to']) ? wp_validate_redirect(esc_url_raw(wp_unslash($_GET['redirect_to'])), '') : '';
		wp_add_inline_script('djp-account', 'window.DJP_ACC=' . wp_json_encode([
			'rest' => esc_url_raw(rest_url('djp/v1/account/')),
			'nonce' => is_user_logged_in() ? wp_create_nonce('wp_rest') : '',
			'redirect' => $redirect,
		] + (is_user_logged_in() && class_exists('DJP_Portal') ? self::portal_boot() : [])) . ';', 'before');
		ob_start();
		echo '<div class="djp-acc" id="djp-acc">';
		if (!is_user_logged_in()) self::render_auth($redirect);
		else { wp_enqueue_script('djp-account-portal'); self::render_dashboard(); }
		echo '</div>';
		return ob_get_clean();
	}

	private static function render_auth($redirect) {
		$tab = (isset($_GET['tab']) && $_GET['tab'] === 'register') ? 'register' : 'login';
		$lost = wp_lostpassword_url(djp_account_url());
		?>
<div class="acc-auth">
	<div class="acc-auth-copy">
		<span class="acc-eyebrow">Your DJ Payne Live account</span>
		<h1>Book, track &amp; pay — <em>all in one place.</em></h1>
		<ul class="acc-perks">
			<li><b>Book a DJ in minutes</b><span>Packages, services and add-ons with instant pricing.</span></li>
			<li><b>Every invoice, always handy</b><span>See your bookings, what's paid and what's due.</span></li>
			<li><b>Pay securely by card</b><span>Pay a deposit or your balance whenever you're ready.</span></li>
		</ul>
		<a class="acc-link-btn" href="<?php echo esc_url(DJP_Shortcodes::book_url()); ?>">Just browsing? See packages →</a>
	</div>
	<div class="acc-card">
		<div class="acc-tabs" role="tablist">
			<button type="button" role="tab" data-tab="login" class="<?php echo $tab === 'login' ? 'on' : ''; ?>" aria-selected="<?php echo $tab === 'login' ? 'true' : 'false'; ?>">Log in</button>
			<button type="button" role="tab" data-tab="register" class="<?php echo $tab === 'register' ? 'on' : ''; ?>" aria-selected="<?php echo $tab === 'register' ? 'true' : 'false'; ?>">Create account</button>
		</div>
		<form class="acc-form" data-form="login" <?php echo $tab === 'login' ? '' : 'hidden'; ?> novalidate>
			<label>Email<input type="text" name="login" autocomplete="username" required></label>
			<label>Password<span class="acc-pw"><input type="password" name="password" autocomplete="current-password" required><button type="button" class="acc-eye" aria-label="Show password">Show</button></span></label>
			<div class="acc-row"><label class="acc-check"><input type="checkbox" name="remember" checked> Keep me logged in</label><a href="<?php echo esc_url($lost); ?>">Forgot password?</a></div>
			<div class="acc-err" role="alert" hidden></div>
			<button type="submit" class="acc-btn red">Log in</button>
			<p class="acc-small">New here? <a href="#" data-tab="register">Create your free account</a></p>
		</form>
		<form class="acc-form" data-form="register" <?php echo $tab === 'register' ? '' : 'hidden'; ?> novalidate>
			<div class="acc-two"><label>First name<input type="text" name="first" autocomplete="given-name" required></label><label>Last name<input type="text" name="last" autocomplete="family-name" required></label></div>
			<label>Email<input type="email" name="email" autocomplete="email" required></label>
			<label>Phone<input type="tel" name="phone" autocomplete="tel" placeholder="(242) 000-0000" required></label>
			<label>Password<span class="acc-pw"><input type="password" name="password" autocomplete="new-password" minlength="8" required><button type="button" class="acc-eye" aria-label="Show password">Show</button></span><small>At least 8 characters.</small></label>
			<label class="acc-hp" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
			<div class="acc-err" role="alert" hidden></div>
			<button type="submit" class="acc-btn red">Create my account</button>
			<p class="acc-small">Already have an account? <a href="#" data-tab="login">Log in</a></p>
		</form>
	</div>
</div>
		<?php
	}

	/** Data for the dashboard's add-on / change / cancel / song windows. */
	private static function portal_boot() {
		$bk = [];
		foreach (self::bookings_for(get_current_user_id()) as $b) $bk[$b['id']] = DJP_Portal::client_data($b);
		$s = DJP_Settings::all();
		return ['perms' => DJP_Portal::perms(), 'addable' => DJP_Portal::addable(), 'bk' => $bk, 'phone' => $s['business_phone'], 'terms' => $s['terms'], 'minDate' => DJP_REST::public_settings()['min_date']];
	}

	/** Requests, notes and action buttons under a booking card. */
	private static function card_extras($b) {
		if (!class_exists('DJP_Portal')) return '';
		$P = DJP_Portal::perms();
		$h = ''; $old = ''; $nOld = 0;
		foreach (array_reverse((array) ($b['requests'] ?? [])) as $q) {
			$recent = $q['status'] === 'open' || (time() - (int) ($q['rt'] ?: $q['t'])) < 7 * DAY_IN_SECONDS;
			if (!$recent) $nOld++;
			$label = $q['type'] === 'cancel' ? 'Cancel request' : 'Change request';
			$st = ['open' => 'We\'re reviewing it', 'approved' => 'Approved', 'declined' => 'Not approved'][$q['status']] ?? $q['status'];
			$what = [];
			foreach ((array) $q['fields'] as $k => $v) $what[] = ucfirst($k) . ' → ' . ($k === 'date' ? date_i18n('M j, Y', strtotime($v . ' 12:00')) : date_i18n('g:i A', strtotime('2000-01-01 ' . $v)));
			$one = '<div class="acc-req r-' . esc_attr($q['status']) . '"><div><b>' . esc_html($label) . '</b> <span class="acc-pill rq-' . esc_attr($q['status']) . '">' . esc_html($st) . '</span><small>' . esc_html(date_i18n('M j', (int) $q['t'])) . ($what ? ' · ' . esc_html(implode(' · ', $what)) : '') . '</small>'
				. ($q['msg'] !== '' ? '<p>“' . esc_html(wp_trim_words($q['msg'], 40)) . '”</p>' : '')
				. ($q['reply'] !== '' ? '<p class="acc-reply"><b>Our reply:</b> ' . esc_html($q['reply']) . '</p>' : '') . '</div></div>';
			if ($recent) $h .= $one; else $old .= $one;
		}
		if ($nOld) $h .= '<details class="acc-reqs-old"><summary>Earlier requests (' . $nOld . ')</summary>' . $old . '</details>';
		$songs = (array) ($b['songs'] ?? []);
		$n = 0; foreach (['must', 'dont', 'moments'] as $k) if (trim((string) ($songs[$k] ?? '')) !== '') $n++;
		$btn = [];
		$locked = DJP_Portal::locked($b);
		if (!$locked) {
			if ($P['addons'] && (float) $b['balance'] > 0.004) $btn[] = '<button type="button" class="acc-act" data-act="addons" data-id="' . (int) $b['id'] . '"><i>＋</i>Add a service, extras or hours</button>';
			if ($P['changes'] && !DJP_Portal::open_request($b, 'change')) $btn[] = '<button type="button" class="acc-act" data-act="change" data-id="' . (int) $b['id'] . '"><i>✎</i>Change date or time</button>';
		}
		if ($P['songs'] && DJP_Portal::songs_open($b)) $btn[] = '<button type="button" class="acc-act" data-act="songs" data-id="' . (int) $b['id'] . '"><i>♫</i>' . ($n ? 'Your song list <em>' . $n . '/3</em>' : 'Add your song list') . '</button>';
		if (!$locked && $P['cancel'] && !DJP_Portal::open_request($b, 'cancel')) $btn[] = '<button type="button" class="acc-act ghost" data-act="cancel" data-id="' . (int) $b['id'] . '">Need to cancel?</button>';
		if (DJP_Bookings::can_delete($b)) $btn[] = '<button type="button" class="acc-act ghost acc-del" data-act="delete" data-id="' . (int) $b['id'] . '" data-paid="' . ((float) $b['paid'] > 0 ? 1 : 0) . '"><i>🗑</i>Delete invoice</button>';
		$note = '';
		if (!DJP_Bookings::can_delete($b) && $b['status'] !== 'cancelled') $note .= '<p class="acc-lock acc-delnote">' . esc_html(DJP_Bookings::delete_block_reason($b)) . '</p>';
		$left = DJP_Portal::days_left($b);
		if ($locked && $b['status'] !== 'cancelled' && $left !== null && $left >= 0 && ($P['addons'] || $P['changes'] || $P['cancel'])) $note .= '<p class="acc-lock">Online changes are closed this close to your event — call <a href="tel:' . esc_attr(preg_replace('/[^0-9+]/', '', DJP_Settings::get('business_phone'))) . '">' . esc_html(DJP_Settings::get('business_phone')) . '</a> and we\'ll help.</p>';
		if (!$h && !$btn && !$note) return '';
		return '<div class="acc-bk-x">' . $h . $note . ($btn ? '<button type="button" class="acc-manage" aria-expanded="false"><span>Manage booking</span><small>' . count($btn) . ' options</small><i aria-hidden="true"></i></button><div class="acc-acts">' . implode('', $btn) . '</div>' : '') . '</div>';
	}

	/** Customer-facing status words. */
	public static function nice_status($s) {
		return ['unpaid' => 'Payment needed', 'deposit' => 'Date secured', 'paid' => 'All paid', 'cancelled' => 'Cancelled'][$s] ?? ucfirst($s);
	}

	private static function fmt_date($d, $long = true) { return $d ? date_i18n($long ? 'l, F j, Y' : 'D, M j, Y', strtotime($d . ' 12:00')) : 'Date to be set'; }
	private static function fmt_time($t) { return $t ? date_i18n('g:i A', strtotime('2000-01-01 ' . $t)) : ''; }
	private static function when_text($e) {
		return trim((!empty($e['date']) ? DJP_Bookings::when($e) : self::fmt_date('', false)) . (!empty($e['venue']) ? ' · ' . $e['venue'] : ''));
	}
	private static function countdown($b) {
		$left = class_exists('DJP_Portal') ? DJP_Portal::days_left($b) : null;
		if ($left === null) return ['', ''];
		if ($left === 0) return ['Today', 'It\'s party day!'];
		if ($left === 1) return ['1', 'day to go'];
		return [(string) $left, 'days to go'];
	}
	/** Pay buttons (posts to the invoice page, which opens secure card payment). */
	private static function pay_form($b, $big = false) {
		if ($b['status'] === 'cancelled' || $b['balance'] <= 0) return '';
		$inv = DJP_Bookings::invoice_url($b);
		$dep = $b['paid'] <= 0 && $b['quote']['deposit'] < $b['quote']['total'];
		$sz = $big ? '' : ' sm';
		return '<form class="acc-pay" method="post" action="' . esc_url($inv) . '">'
			. ($dep ? '<button class="acc-btn' . ($big ? ' red' : ' ghost') . $sz . '" name="djp_pay" value="deposit">Secure my date · ' . esc_html(djp_money($b['quote']['deposit'])) . '</button>' : '')
			. '<button class="acc-btn' . ($dep && $big ? ' ghost' : ' red') . $sz . '" name="djp_pay" value="full">' . ($b['paid'] > 0 ? 'Pay the rest · ' : 'Pay in full · ') . esc_html(djp_money($b['balance'])) . '</button></form>';
	}

	/** Big highlight card for the next upcoming event. */
	private static function render_next($b) {
		$e = $b['event']; $st = $b['status'];
		list($n, $lbl) = self::countdown($b);
		$items = array_slice(array_column($b['quote']['lines'], 'label'), 0, 6);
		?>
	<section class="acc-next" aria-label="Your next event">
		<div class="acc-next-cd"><?php if ($n !== '') : ?><b><?php echo esc_html($n); ?></b><span><?php echo esc_html($lbl); ?></span><?php else : ?><b>★</b><span>Date to be set</span><?php endif; ?></div>
		<div class="acc-next-main">
			<span class="acc-eyebrow">Your next event</span>
			<h2><?php echo esc_html($e['type'] ?: 'Your event'); ?></h2>
			<p class="acc-next-when"><?php echo esc_html(!empty($e['date']) ? DJP_Bookings::when($e, true) : self::fmt_date('')); ?></p>
			<?php if (!empty($e['venue']) || !empty($e['address'])) : ?><p class="acc-next-where"><?php echo esc_html(trim(implode(', ', array_filter([$e['venue'] ?? '', $e['address'] ?? '', $e['city'] ?? ''])))); ?></p><?php endif; ?>
			<?php if ($items) : ?><p class="acc-next-items"><?php echo esc_html(implode(' · ', $items)); ?></p><?php endif; ?>
		</div>
		<div class="acc-next-side">
			<?php if ($b['balance'] > 0) : ?>
				<small><?php echo $b['paid'] > 0 ? 'Still to pay' : 'Amount owed'; ?></small><b class="due"><?php echo esc_html(djp_money($b['balance'])); ?></b>
				<?php echo self::pay_form($b, true); // phpcs:ignore ?>
			<?php else : ?>
				<small>Payment</small><b class="ok">All paid ✓</b><p>You're all set — we'll see you there!</p>
			<?php endif; ?>
			<a class="acc-next-link" href="#bk-<?php echo (int) $b['id']; ?>" data-jump="<?php echo (int) $b['id']; ?>">Booking details &amp; options ↓</a>
		</div>
	</section>
		<?php
	}

	/** One booking card. */
	private static function render_card($b, $today) {
		$e = $b['event']; $st = $b['status']; $inv = DJP_Bookings::invoice_url($b);
		$past = ($e['date'] ?? '') && $e['date'] < $today;
		$canPay = $st !== 'cancelled' && $b['balance'] > 0;
		?>
			<article class="acc-bk st-<?php echo esc_attr($st); ?><?php echo $past ? ' past' : ''; ?>" id="bk-<?php echo (int) $b['id']; ?>">
				<div class="acc-bk-top">
					<div class="acc-bk-date"><?php if (!empty($e['date'])) : ?><b><?php echo esc_html(date_i18n('j', strtotime($e['date'] . ' 12:00'))); ?></b><span><?php echo esc_html(date_i18n('M Y', strtotime($e['date'] . ' 12:00'))); ?></span><?php else : ?><b>—</b><?php endif; ?></div>
					<div class="acc-bk-main">
						<div class="acc-bk-t"><?php echo esc_html($e['type'] ?: 'Event'); ?> <span class="acc-pill p-<?php echo esc_attr($st); ?>"><?php echo esc_html($past && $st !== 'cancelled' ? 'Done' : self::nice_status($st)); ?></span></div>
						<div class="acc-bk-m"><?php echo esc_html(self::when_text($e)); ?></div>
						<div class="acc-bk-items"><?php echo esc_html(implode(' · ', array_slice(array_column($b['quote']['lines'], 'label'), 0, 5))); ?></div>
					</div>
					<div class="acc-bk-no">Invoice<br><b><?php echo esc_html($b['number']); ?></b></div>
				</div>
				<div class="acc-bk-bot">
					<div class="acc-bk-amts"><span><small>Total</small><b><?php echo esc_html(djp_money($b['quote']['total'])); ?></b></span><span><small>Paid</small><b><?php echo esc_html(djp_money($b['paid'])); ?></b></span><span class="<?php echo $canPay ? 'due' : ''; ?>"><small><?php echo $canPay ? 'Still to pay' : 'Left to pay'; ?></small><b><?php echo esc_html(djp_money(max(0, $b['balance']))); ?></b></span></div>
					<div class="acc-bk-act">
						<a class="acc-btn ghost sm" href="<?php echo esc_url($inv); ?>">See invoice</a>
						<?php echo self::pay_form($b); // phpcs:ignore ?>
					</div>
				</div>
				<?php echo self::card_extras($b); // phpcs:ignore ?>
			</article>
		<?php
	}

	private static function render_dashboard() {
		$u = wp_get_current_user();
		$list = self::bookings_for($u->ID);
		$today = wp_date('Y-m-d');
		$upcoming = []; $past = []; $due = 0; $paid = 0; $payments = [];
		foreach ($list as $b) {
			$isPast = $b['status'] === 'cancelled' || (($b['event']['date'] ?? '') !== '' && $b['event']['date'] < $today);
			if ($isPast) $past[] = $b; else $upcoming[] = $b;
			if ($b['status'] === 'cancelled') continue;
			$due += max(0, $b['balance']);
			$paid += $b['paid'];
			foreach ((array) $b['payments'] as $p) $payments[] = $p + ['number' => $b['number'], 'invoice' => DJP_Bookings::invoice_url($b)];
		}
		// soonest first for upcoming (no date last), newest first for past
		usort($upcoming, function ($a, $b) { $x = $a['event']['date'] ?? ''; $y = $b['event']['date'] ?? ''; return ($x === '') - ($y === '') ?: strcmp($x, $y); });
		usort($payments, function ($a, $b) { return ($b['t'] ?? 0) <=> ($a['t'] ?? 0); });
		$first = $u->first_name ?: $u->display_name;
		$logout = wp_logout_url(home_url('/'));
		$book = DJP_Shortcodes::book_url();
		$showPay = !class_exists('DJP_Portal') || DJP_Portal::perms()['payments'];
		$next = $upcoming[0] ?? null;
		?>
<div class="acc-dash">
	<header class="acc-hd">
		<div><span class="acc-eyebrow">Your account</span><h1>Hey, <em><?php echo esc_html($first); ?>.</em></h1><p class="acc-hd-sub"><?php echo $next ? 'Here\'s everything for your events — pay, add extras and send us your song list.' : 'Ready when you are — book your DJ in a few minutes.'; ?></p></div>
		<div class="acc-hd-btns"><a class="acc-btn red" href="<?php echo esc_url($book); ?>"><?php echo $list ? 'Book another event' : 'Book a DJ'; ?></a><a class="acc-btn ghost" href="<?php echo esc_url($logout); ?>">Log out</a></div>
	</header>
	<?php if (djp_is_staff()) : ?><a class="acc-staff" href="<?php echo esc_url(DJP_FrontAdmin::url()); ?>"><b>You're signed in as <?php echo djp_is_owner() ? 'an admin' : 'a DJ'; ?>.</b> Open DJ Admin to manage bookings, customers<?php echo djp_is_owner() ? ', products and settings' : ''; ?> →</a><?php endif; ?>

	<?php if ($next) self::render_next($next); ?>

	<?php if ($list) : ?>
	<div class="acc-stats<?php echo $next ? ' has-next' : ''; ?>">
		<a href="#bookings" data-accgo="bookings"><small>Coming up</small><b><?php echo count(array_filter($upcoming, function ($b) { return $b['status'] !== 'cancelled'; })); ?></b><span><?php echo count($upcoming) === 1 ? 'event' : 'events'; ?> · view →</span></a>
		<a href="#invoices" data-accgo="invoices" class="<?php echo $due > 0 ? 'due' : ''; ?>"><small>Amount owed</small><b><?php echo esc_html(djp_money($due)); ?></b><span><?php echo $due > 0 ? 'see invoices →' : 'nothing to pay · invoices →'; ?></span></a>
		<?php if ($showPay) : ?><a href="#payments" data-accgo="payments"><small>Paid so far</small><b><?php echo esc_html(djp_money($paid)); ?></b><span>thank you! · payments →</span></a><?php endif; ?>
	</div>
	<?php endif; ?>

	<nav class="acc-nav" aria-label="Account sections"><a href="#bookings" class="on">Your events</a><a href="#invoices">Invoices<?php if ($list) : ?> <em><?php echo count($list); ?></em><?php endif; ?></a><?php if ($showPay) : ?><a href="#payments">Payments</a><?php endif; ?><a href="#details">Your details</a></nav>

	<section class="acc-sec" id="bookings" data-sec>
		<?php if (!$list) : ?>
			<div class="acc-empty"><b>No events yet — let's change that.</b><p>Pick a package, choose your hours and extras, and your invoice shows up right here.</p><a class="acc-btn red" href="<?php echo esc_url($book); ?>">Book a DJ</a></div>
		<?php else : ?>
			<?php if ($upcoming) : ?>
				<h3 class="acc-grp">Coming up <em><?php echo count($upcoming); ?></em></h3>
				<?php foreach ($upcoming as $b) self::render_card($b, $today); ?>
			<?php else : ?>
				<div class="acc-empty sm"><b>Nothing coming up.</b><p>Planning another party? We'd love to be there.</p><a class="acc-btn red" href="<?php echo esc_url($book); ?>">Book your next event</a></div>
			<?php endif; ?>
			<?php if ($past) : ?>
				<details class="acc-past"<?php echo $upcoming ? '' : ' open'; ?>>
					<summary><span>Past &amp; cancelled</span> <em><?php echo count($past); ?></em></summary>
					<div class="acc-past-in"><?php foreach ($past as $b) self::render_card($b, $today); ?></div>
				</details>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<section class="acc-sec" id="invoices" data-sec hidden>
		<?php if (!$list) : ?><div class="acc-empty"><b>No invoices yet.</b><p>Book your event and your invoice shows up right here — view it, pay it or save it as a PDF.</p><a class="acc-btn red" href="<?php echo esc_url($book); ?>">Book a DJ</a></div>
		<?php else : ?>
		<div class="acc-invs">
			<?php foreach ($list as $b) : $e = $b['event']; $url = DJP_Bookings::invoice_url($b); ?>
			<div class="acc-inv">
				<div class="acc-inv-main">
					<span class="acc-inv-num"><?php echo esc_html($b['number']); ?></span>
					<b><?php echo esc_html(!empty($e['name']) ? $e['name'] : ($e['type'] ?: 'Event')); ?></b>
					<small><?php echo esc_html(!empty($e['date']) ? DJP_Bookings::when($e) : 'Date to be set'); ?></small>
				</div>
				<div class="acc-inv-amt"><b><?php echo esc_html(djp_money($b['quote']['total'])); ?></b><?php if ($b['status'] === 'cancelled') : ?><small>Cancelled</small><?php elseif ($b['balance'] > 0) : ?><small class="due"><?php echo esc_html(djp_money($b['balance'])); ?> due</small><?php else : ?><small class="ok">Paid in full</small><?php endif; ?></div>
				<div class="acc-inv-btns"><a class="acc-btn <?php echo $b['balance'] > 0 && $b['status'] !== 'cancelled' ? 'red' : 'ghost'; ?> sm" href="<?php echo esc_url($url); ?>"><?php echo $b['balance'] > 0 && $b['status'] !== 'cancelled' ? 'View &amp; pay' : 'View'; ?></a><a class="acc-btn ghost sm" href="<?php echo esc_url(add_query_arg('print', '1', $url)); ?>" target="_blank" rel="noopener">⬇ PDF</a></div>
			</div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</section>

	<?php if ($showPay) : ?><section class="acc-sec" id="payments" data-sec hidden>
		<?php if (!$payments) : ?><div class="acc-empty"><b>No payments yet.</b><p>When you pay by card — or we record a cash or bank payment — it shows up here.</p></div>
		<?php else : ?>
		<div class="acc-table" role="table">
			<div class="acc-tr th" role="row"><span>Date</span><span>Invoice</span><span>How</span><span>Amount</span></div>
			<?php foreach ($payments as $p) : ?>
			<div class="acc-tr" role="row"><span><?php echo esc_html(date_i18n('M j, Y', (int) $p['t'])); ?></span><span><a href="<?php echo esc_url($p['invoice']); ?>"><?php echo esc_html($p['number']); ?></a></span><span><?php echo esc_html(ucfirst((string) $p['method'])); ?></span><span><b><?php echo esc_html(djp_money($p['amount'])); ?></b></span></div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</section><?php endif; ?>

	<section class="acc-sec" id="details" data-sec hidden>
		<form class="acc-form acc-profile" data-form="profile" novalidate>
			<p class="acc-hint">We use these to send your invoices and reach you about your event.</p>
			<div class="acc-two"><label>First name<input type="text" name="first" value="<?php echo esc_attr($u->first_name); ?>" autocomplete="given-name"></label><label>Last name<input type="text" name="last" value="<?php echo esc_attr($u->last_name); ?>" autocomplete="family-name"></label></div>
			<div class="acc-two"><label>Email<input type="email" name="email" value="<?php echo esc_attr($u->user_email); ?>" autocomplete="email"></label><label>Phone<input type="tel" name="phone" value="<?php echo esc_attr(self::phone($u->ID)); ?>" autocomplete="tel"></label></div>
			<fieldset><legend>New password <small>(only if you want to change it)</small></legend>
				<div class="acc-two"><label>New password<span class="acc-pw"><input type="password" name="password" autocomplete="new-password"><button type="button" class="acc-eye" aria-label="Show password">Show</button></span></label><label>Current password<span class="acc-pw"><input type="password" name="current" autocomplete="current-password"><button type="button" class="acc-eye" aria-label="Show password">Show</button></span><small>Needed to change your email or password.</small></label></div>
			</fieldset>
			<div class="acc-err" role="alert" hidden></div>
			<div class="acc-ok" role="status" hidden></div>
			<button type="submit" class="acc-btn red">Save changes</button>
		</form>
	</section>
</div>
		<?php
	}
}
DJP_Accounts::init();
