<?php
/** Front-end admin shell. @var array $boot */
if (!defined('ABSPATH')) exit;
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0a0a0b">
<title>DJ Admin · Dj Payne Live</title>
<link rel="icon" href="<?php echo esc_url(DJP_IMG . 'djp-mark.png'); ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Anton&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url(DJP_URL . 'assets/front-admin.css?v=' . DJP_VERSION); ?>">
<script>window.DJP_FA = <?php echo wp_json_encode($boot); ?>;</script>
<script src="<?php echo esc_url(DJP_URL . 'assets/front-admin.js?v=' . DJP_VERSION); ?>" defer></script>
</head>
<body class="fa fa-menu-<?php echo esc_attr($boot['menu']); ?>">
<header class="fa-top">
	<div class="fa-wrap fa-top-in">
		<a class="fa-brand" href="<?php echo esc_url($boot['site']); ?>" title="View site"><img src="<?php echo esc_url($boot['logo']); ?>" alt="Dj Payne Live" height="26"><span><?php echo $boot['owner'] ? 'Admin' : 'DJ'; ?></span></a>
		<div class="fa-top-r">
			<a class="fa-link" href="<?php echo esc_url($boot['site']); ?>" target="_blank" rel="noopener">View site ↗</a>
			<a class="fa-link fa-hide-sm" href="<?php echo esc_url($boot['links']['logout']); ?>">Log out</a>
		</div>
	</div>
</header>
<nav class="fa-tabs" aria-label="Sections">
	<div class="fa-tabs-in">
		<a href="#bookings" data-tab="bookings"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg><span>Bookings</span></a>
		<a href="#customers" data-tab="customers"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2.2.6 3.5 2.8 3.5 6"/></svg><span>Customers</span></a>
		<?php if ($boot['owner']) : ?>
		<a href="#products" data-tab="products"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg><span>Products &amp; packages</span></a>
		<a href="#categories" data-tab="categories"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7l9-4 9 4-9 4-9-4z"/><path d="M3 12l9 4 9-4M3 17l9 4 9-4"/></svg><span>Categories</span></a>
		<a href="#form" data-tab="form"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/></svg><span>Booking form</span></a>
		<a href="#faq" data-tab="faq"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17.5v.01"/></svg><span>FAQ page</span></a>
		<a href="#team" data-tab="team"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="7" r="3.5"/><path d="M5 21c0-3.9 3.1-7 7-7s7 3.1 7 7"/></svg><span>Team</span></a>
		<a href="#settings" data-tab="settings"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg><span>Settings</span></a>
		<a href="#security" data-tab="security" class="fa-sub"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 4.6-3.4 8.3-8 9-4.6-.7-8-4.4-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/></svg><span>SSL &amp; security</span></a>
		<a href="#messages" data-tab="messages" class="fa-sub"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg><span>Emails &amp; texts</span></a>
		<a href="#seo" data-tab="seo" class="fa-sub"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M20.5 20.5L16 16M8.5 11l2 2 3.5-4"/></svg><span>SEO</span></a>
		<a href="#speed" data-tab="speed" class="fa-sub"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/></svg><span>Speed</span></a>
		<?php endif; ?>
	</div>
	<button type="button" class="fa-menu-sw" data-act="menupos" title="Move the menu"><?php echo $boot['menu'] === 'top' ? '⇤ Menu on the left' : '⇡ Menu on top'; ?></button>
</nav>
<main class="fa-wrap" id="fa-app"><div class="fa-loading">Loading your dashboard…</div></main>
<div class="fa-toasts" aria-live="polite"></div>
<noscript><p style="padding:20px;color:#fff">Please turn on JavaScript to use the admin page.</p></noscript>
</body>
</html>
