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
<body class="fa">
<header class="fa-top">
	<div class="fa-wrap fa-top-in">
		<a class="fa-brand" href="<?php echo esc_url($boot['site']); ?>" title="View site"><img src="<?php echo esc_url($boot['logo']); ?>" alt="Dj Payne Live" height="26"><span><?php echo $boot['owner'] ? 'Admin' : 'DJ'; ?></span></a>
		<div class="fa-top-r">
			<a class="fa-link" href="<?php echo esc_url($boot['site']); ?>" target="_blank" rel="noopener">View site ↗</a>
			<?php if ($boot['owner']) : ?><a class="fa-link fa-hide-sm" href="<?php echo esc_url(admin_url()); ?>">WordPress</a><?php endif; ?>
			<a class="fa-link fa-hide-sm" href="<?php echo esc_url($boot['links']['logout']); ?>">Log out</a>
		</div>
	</div>
	<nav class="fa-wrap fa-tabs" aria-label="Sections">
		<a href="#bookings" data-tab="bookings">Bookings</a>
		<a href="#customers" data-tab="customers">Customers</a>
		<?php if ($boot['owner']) : ?>
		<a href="#products" data-tab="products">Products &amp; packages</a>
		<a href="#categories" data-tab="categories">Categories</a>
		<a href="#form" data-tab="form">Booking form</a>
		<a href="#faq" data-tab="faq">FAQ page</a>
		<a href="#team" data-tab="team">Team</a>
		<?php endif; ?>
	</nav>
</header>
<main class="fa-wrap" id="fa-app"><div class="fa-loading">Loading your dashboard…</div></main>
<div class="fa-toasts" aria-live="polite"></div>
<noscript><p style="padding:20px;color:#fff">Please turn on JavaScript to use the admin page.</p></noscript>
</body>
</html>
