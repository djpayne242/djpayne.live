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
		<div class="faq reveal">
			<details open><summary>How do I secure my date?</summary><p>Book online and pay the deposit shown on your invoice by credit card. Your date is reserved as soon as the deposit is received.</p></details>
			<details><summary>When is the balance due?</summary><p>Any remaining balance is due before your event. Use the same invoice link to pay it online at any time.</p></details>
			<details><summary>Can I customise a package?</summary><p>Yes — start with a package and add services or effects, or build your own booking from scratch. For anything unusual, call us and we'll create a custom invoice.</p></details>
			<details><summary>Do you travel to other islands?</summary><p>We play events across New Providence and the Family Islands. Travel and accommodation are quoted separately and added to your invoice.</p></details>
			<details><summary>Which cards do you accept?</summary><p>All major credit and debit cards through our secure online checkout. We never see or store your card number.</p></details>
		</div>
	</div>
</section>
<?php get_footer();
