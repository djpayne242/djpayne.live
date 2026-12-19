<?php get_header(); ?>
<section class="page-hero slim">
	<div class="ph-bg" style="background-image:url(<?php echo esc_url(djl_img('hero/hero-dj.jpg')); ?>)"></div>
	<div class="wrap ph-in">
		<span class="eyebrow">Book online</span>
		<h1>Book <em>Dj Payne Live</em></h1>
		<p class="lead">Choose your package, tell us about your event and get your invoice instantly — pay a deposit or in full by credit card.</p>
	</div>
</section>
<section class="sec book-sec">
	<div class="wrap">
		<?php
		if (shortcode_exists('djp_booking')) echo do_shortcode('[djp_booking]');
		else echo '<p class="note err">Online booking is being set up. Please call ' . esc_html(djl('phone')) . ' to book.</p>';
		?>
		<p class="book-help">Prefer to talk it through? Call <a href="<?php echo esc_attr(djl_tel()); ?>"><?php echo esc_html(djl('phone')); ?></a> or <a href="<?php echo esc_url(home_url('/contact/')); ?>">send us a message</a>.</p>
	</div>
</section>
<?php get_footer();
