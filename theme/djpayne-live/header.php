<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<script>(function(){try{var m=localStorage.getItem('djl-theme')||'auto';var d=m==='night'||(m==='auto'&&!(window.matchMedia&&matchMedia('(prefers-color-scheme: light)').matches));var h=document.documentElement;h.setAttribute('data-theme',d?'dark':'light');h.setAttribute('data-theme-mode',m);}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#main">Skip to content</a>
<header class="site-header<?php echo (is_front_page() || is_page(['services', 'about', 'contact', 'book', 'faq'])) ? ' is-over' : ''; ?>" id="top">
	<div class="wrap hd">
		<a class="brand" href="<?php echo esc_url(home_url('/')); ?>" aria-label="<?php bloginfo('name'); ?> — home">
			<?php if (has_custom_logo()) { echo wp_get_attachment_image(get_theme_mod('custom_logo'), 'medium', false, ['class' => 'brand-img', 'alt' => get_bloginfo('name')]); }
			else { ?><img class="brand-img logo-on-dark" src="<?php echo esc_url(djl_img('logo-dark-bg.png')); ?>" alt="<?php bloginfo('name'); ?>" width="225" height="40"><img class="brand-img logo-on-light" src="<?php echo esc_url(djl_img('logo-light-bg.png')); ?>" alt="" aria-hidden="true" width="225" height="40"><?php } ?>
		</a>
		<nav class="nav" id="nav" aria-label="Main">
			<?php wp_nav_menu(['theme_location' => 'primary', 'container' => false, 'menu_class' => 'nav-list', 'fallback_cb' => 'djl_menu_fallback', 'depth' => 1]); ?>
			<div class="nav-m">
				<a class="nav-phone" href="<?php echo esc_attr(djl_tel()); ?>"><?php echo esc_html(djl('phone')); ?></a>
				<a class="btn btn-red" href="<?php echo esc_url(djl_book_url()); ?>">Book now</a>
				<?php djl_account_mobile(); ?>
			</div>
		</nav>
		<div class="hd-r">
			<a class="hd-phone" href="<?php echo esc_attr(djl_tel()); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.6 10.8a15.2 15.2 0 006.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1A17 17 0 013 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1l-2.3 2.2z"/></svg><span><?php echo esc_html(djl('phone')); ?></span></a>
			<a class="btn btn-red hd-book" href="<?php echo esc_url(djl_book_url()); ?>">Book now</a>
			<?php djl_account_menu(); ?>
			<?php djl_mode_switch(); ?>
			<button class="burger" aria-label="Menu" aria-expanded="false" aria-controls="nav"><span></span><span></span></button>
		</div>
	</div>
</header>
<main id="main">
