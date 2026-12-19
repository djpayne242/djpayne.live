<?php
/** Customer account page (/account/): login, sign-up and the customer dashboard come from the DJ Payne Live plugin. */
get_header(); ?>
<section class="page-plain page-account">
	<div class="wrap">
		<?php while (have_posts()) : the_post(); ?>
			<?php if (shortcode_exists('djp_account')) : ?>
				<div class="content content-wide"><?php the_content(); ?></div>
			<?php else : ?>
				<h1 class="pp-title"><?php the_title(); ?></h1>
				<div class="content"><p>Customer accounts need the DJ Payne Live plugin. <a href="<?php echo esc_url(wp_login_url()); ?>">Log in</a></p></div>
			<?php endif; ?>
		<?php endwhile; ?>
	</div>
</section>
<?php get_footer();
