<?php get_header();
djl_page_hero('Frequently asked <em>questions</em>', 'FAQ', 'hero/ballroom.jpg', 'Everything you need to know about booking Dj Payne Live. Still have a question? Call or message us.'); ?>
<section class="sec">
	<div class="wrap">
		<div class="reveal"><?php echo shortcode_exists('djp_faq') ? do_shortcode('[djp_faq]') : ''; ?></div>
		<div class="center reveal" style="margin-top:40px;display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
			<a class="btn btn-red btn-lg" href="<?php echo esc_url(djl_book_url()); ?>">Book online</a>
			<a class="btn btn-line btn-lg" href="<?php echo esc_url(home_url('/contact/')); ?>">Ask a question</a>
		</div>
	</div>
</section>
<?php get_footer();
