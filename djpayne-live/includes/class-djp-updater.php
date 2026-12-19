<?php
if (!defined('ABSPATH')) exit;

/**
 * One-click updates from GitHub: checks the latest release of djpayne242/djpayne.live and offers its
 * plugin ZIP through the normal WordPress "Update available" flow.
 *
 * The plugin's version comes from the ZIP's name (djpayne-live-plugin-1.8.2.zip), not from the release tag,
 * so a theme-only release never shows a plugin update. Older releases (djpayne-live.zip) fall back to the tag.
 */
class DJP_Updater {
	const REPO = 'djpayne242/djpayne.live';
	const ASSET = 'djpayne-live.zip'; // legacy name
	const CACHE = 'djp_gh_release_v2';

	public static function init() {
		add_filter('pre_set_site_transient_update_plugins', [__CLASS__, 'inject']);
		add_filter('plugins_api', [__CLASS__, 'info'], 20, 3);
		add_filter('upgrader_source_selection', [__CLASS__, 'fix_folder'], 10, 4);
		add_action('upgrader_process_complete', function () { delete_site_transient(self::CACHE); }, 10, 0);
		add_filter('plugin_action_links_' . plugin_basename(DJP_FILE), [__CLASS__, 'links']);
		add_action('admin_init', [__CLASS__, 'manual_check']);
	}

	/** Latest release info, cached for 6 hours. */
	public static function release($force = false) {
		$cached = get_site_transient(self::CACHE);
		if (!$force && is_array($cached)) return $cached;
		$res = wp_remote_get('https://api.github.com/repos/' . self::REPO . '/releases/latest', [
			'timeout' => 12, 'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'DJ-Payne-Live-Updater'],
		]);
		$out = ['version' => '', 'zip' => '', 'notes' => '', 'url' => 'https://github.com/' . self::REPO . '/releases', 'date' => ''];
		if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) {
			$j = json_decode(wp_remote_retrieve_body($res), true);
			$tag = ltrim((string) ($j['tag_name'] ?? ''), 'vV');
			$out['notes'] = (string) ($j['body'] ?? '');
			$out['url'] = (string) ($j['html_url'] ?? $out['url']);
			$out['date'] = (string) ($j['published_at'] ?? '');
			$legacy = '';
			foreach ((array) ($j['assets'] ?? []) as $a) {
				$n = (string) ($a['name'] ?? '');
				if (preg_match('/^djpayne-live-plugin-(\d+(?:\.\d+)+)\.zip$/i', $n, $m)) { $out['version'] = $m[1]; $out['zip'] = $a['browser_download_url']; }
				elseif ($n === self::ASSET) $legacy = $a['browser_download_url'];
			}
			if (!$out['zip'] && $legacy) { $out['version'] = $tag; $out['zip'] = $legacy; }
			set_site_transient(self::CACHE, $out, 6 * HOUR_IN_SECONDS);
		} else {
			set_site_transient(self::CACHE, $out, 30 * MINUTE_IN_SECONDS); // try again later
		}
		return $out;
	}

	public static function inject($t) {
		if (!is_object($t)) return $t;
		$r = self::release();
		$file = plugin_basename(DJP_FILE);
		$item = (object) [
			'id' => 'github.com/' . self::REPO, 'slug' => 'djpayne-live', 'plugin' => $file,
			'new_version' => $r['version'] ?: DJP_VERSION, 'url' => $r['url'], 'package' => $r['zip'],
			'tested' => get_bloginfo('version'), 'requires_php' => '7.4', 'icons' => [], 'banners' => [],
		];
		if ($r['version'] && $r['zip'] && version_compare($r['version'], DJP_VERSION, '>')) {
			$t->response[$file] = $item;
			unset($t->no_update[$file]);
		} else {
			$t->no_update[$file] = $item;
			unset($t->response[$file]);
		}
		return $t;
	}

	public static function info($res, $action, $args) {
		if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'djpayne-live') return $res;
		$r = self::release();
		return (object) [
			'name' => 'DJ Payne Live', 'slug' => 'djpayne-live', 'version' => $r['version'] ?: DJP_VERSION,
			'author' => 'Dj Payne Events', 'homepage' => 'https://github.com/' . self::REPO, 'download_link' => $r['zip'],
			'requires' => '6.2', 'requires_php' => '7.4', 'last_updated' => $r['date'],
			'sections' => ['changelog' => wpautop(esc_html($r['notes'] ?: 'See the release notes on GitHub.')), 'description' => 'The complete djpayne.live site: design, booking, invoices and card payments.'],
		];
	}

	/** Make sure the unzipped folder is always "djpayne-live". */
	public static function fix_folder($source, $remote, $upgrader, $extra = []) {
		if (empty($extra['plugin']) || $extra['plugin'] !== plugin_basename(DJP_FILE)) return $source;
		$want = trailingslashit($remote) . 'djpayne-live/';
		if (trailingslashit($source) === $want) return $source;
		global $wp_filesystem;
		if ($wp_filesystem && $wp_filesystem->move($source, $want, true)) return $want;
		return $source;
	}

	public static function links($links) {
		$links[] = '<a href="' . esc_url(wp_nonce_url(admin_url('plugins.php?djp_check_update=1'), 'djp_check_update')) . '">Check for updates</a>';
		return $links;
	}

	public static function manual_check() {
		if (empty($_GET['djp_check_update']) || !current_user_can('update_plugins')) return;
		check_admin_referer('djp_check_update');
		self::release(true);
		delete_site_transient('update_plugins');
		wp_update_plugins();
		$r = self::release();
		$msg = ($r['version'] && version_compare($r['version'], DJP_VERSION, '>')) ? 'DJ Payne Live ' . $r['version'] . ' is available — click "update now" below.' : 'DJ Payne Live is up to date (' . DJP_VERSION . ').';
		set_transient('djp_update_msg', $msg, 60);
		wp_safe_redirect(admin_url('plugins.php'));
		exit;
	}
}
add_action('admin_notices', function () {
	$m = get_transient('djp_update_msg');
	if ($m) { delete_transient('djp_update_msg'); echo '<div class="notice notice-info is-dismissible"><p>' . esc_html($m) . '</p></div>'; }
});
