<?php if (djl_el_render()) return; get_header(); ?>
<section class="page-plain">
	<div class="wrap">
		<?php while (have_posts()) : the_post(); ?>
			<?php if (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-pay')) : ?><div class="pay-head"><span class="eyebrow">Secure checkout</span><h1 class="pp-title" style="margin:12px 0 0">Card payment</h1><p>Your payment is encrypted and processed securely. You'll return to your invoice when it's done.</p></div>
			<?php elseif (!function_exists('is_checkout') || (!is_checkout() && !is_cart())) : ?><h1 class="pp-title"><?php the_title(); ?></h1><?php endif; ?>
			<div class="content"><?php the_content(); ?></div>
		<?php endwhile; ?>
	</div>
</section>
<?php get_footer();
