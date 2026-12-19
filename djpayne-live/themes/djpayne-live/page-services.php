<?php get_header();
djl_page_hero('Packages &amp; <em>services</em>', 'Transparent pricing', 'hero/hero-crowd.jpg', 'Choose a curated package or build your own. Every price is shown up front — book online and get your invoice instantly.'); ?>
<section class="sec" id="packages">
	<div class="wrap">
		<div class="sec-hd reveal"><div><span class="eyebrow">Packages</span><h2>Signature <em>packages.</em></h2></div><p>Extra hours on the night are billed at the hourly rate shown on each package.</p></div>
		<div class="reveal"><?php echo do_shortcode('[djp_packages]'); ?></div>
	</div>
</section>
<section class="sec sec-alt">
	<div class="wrap">
		<div class="sec-hd reveal"><div><span class="eyebrow">À la carte</span><h2>DJ, host &amp; <em>booths.</em></h2></div><p>Hourly services are priced by the length of your event, with a minimum booking.</p></div>
		<div class="reveal"><?php echo do_shortcode('[djp_services kind="service"]'); ?></div>
	</div>
</section>
<section class="sec">
	<div class="wrap">
		<div class="sec-hd reveal"><div><span class="eyebrow">Add-ons</span><h2>Lighting, effects &amp; <em>staging.</em></h2></div><p>Add these to any package or booking.</p></div>
		<div class="reveal"><?php echo do_shortcode('[djp_services kind="addon"]'); ?></div>
	</div>
</section>
<section class="sec how sec-alt">
	<div class="wrap">
		<div class="sec-hd center reveal"><div><span class="eyebrow">Good to know</span><h2>Booking <em>questions.</em></h2></div></div>
		<div class="reveal"><?php echo do_shortcode('[djp_faq limit="6"]'); ?></div>
		<p class="center reveal" style="margin-top:26px"><a class="btn btn-line" href="<?php echo esc_url(home_url('/faq/')); ?>">All questions</a></p>
	</div>
</section>
<?php get_footer();
