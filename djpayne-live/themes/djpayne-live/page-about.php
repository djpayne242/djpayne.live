<?php get_header();
djl_page_hero('About <em>Dj Payne Live</em>', 'Our story', 'hero/confetti.jpg', 'Ready to handle any event, any time — with the most recognised DJ team in The Bahamas.'); ?>
<section class="sec">
	<div class="wrap about-grid">
		<div class="about-img reveal"><img src="<?php echo esc_url(djl_img('team/dj-payne-portrait.jpg')); ?>" alt="DJ Payne" loading="lazy" width="800" height="1000">
			<div class="about-badge"><b>30</b><span>years of<br>undefeated success</span></div></div>
		<div class="reveal">
			<span class="eyebrow">Founded by <?php echo esc_html(djl('founder')); ?></span>
			<h2>Music, sound and moments people <em>remember.</em></h2>
			<p class="lead">For three decades, Dj Payne Live has been the name Bahamians trust for weddings, celebrations, corporate events and club nights.</p>
			<p>What started behind the decks with DJ Payne has grown into a full events company — resident DJs and hosts, professional sound systems, dance floors, lighting, photo and 360 booths, and special effects like cold sparkles and low fog. Our services are among the most recognised in The Bahamas because we're committed to amazing service, from the first call to the last song.</p>
			<p>The Dj Payne Mix CD series is recognised as one of the best mix CD series to hit the streets of The Bahamas — and that same energy comes to every event we play.</p>
			<div class="stats">
				<div><b data-count="12" data-suffix="k">12k</b><span>Events played</span></div>
				<div><b data-count="5.8" data-suffix="k">5.8k</b><span>Trusted clients</span></div>
				<div><b data-count="30">30</b><span>Years</span></div>
			</div>
		</div>
	</div>
</section>
<section class="sec sec-alt" id="team">
	<div class="wrap">
		<div class="sec-hd reveal"><div><span class="eyebrow">Our team</span><h2>Meet the <em>DJs.</em></h2></div><p>Every DJ is a seasoned professional who knows how to read a room.</p></div>
		<div class="team">
			<?php foreach (djl_team() as $m) : ?>
			<figure class="tm reveal"><div class="tm-img"><img src="<?php echo esc_url(djl_img($m[2])); ?>" alt="<?php echo esc_attr($m[0]); ?>" loading="lazy" width="520" height="634"></div><figcaption><b><?php echo esc_html($m[0]); ?></b><span><?php echo esc_html($m[1]); ?></span></figcaption></figure>
			<?php endforeach; ?>
		</div>
	</div>
</section>
<section class="sec">
	<div class="wrap values">
		<div class="reveal"><span class="n">01</span><h3>Safety</h3><p>Professional, well-maintained equipment, safe cabling and effects approved for indoor venues.</p></div>
		<div class="reveal"><span class="n">02</span><h3>Community</h3><p>Proudly Bahamian — supporting local events, fundraisers and celebrations across the islands.</p></div>
		<div class="reveal"><span class="n">03</span><h3>Service</h3><p>Clear pricing, fast replies and a team that shows up early and leaves the room better than we found it.</p></div>
	</div>
</section>
<?php get_footer();
