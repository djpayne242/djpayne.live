<?php get_header();
$types = class_exists('DJP_Settings') ? DJP_Settings::event_types() : ['Wedding', 'Birthday', 'Anniversary', 'Corporate Event', 'Club Night', 'Other'];
$minDate = wp_date('Y-m-d', time() + DAY_IN_SECONDS * (class_exists('DJP_Settings') ? (int) DJP_Settings::get('min_notice_days') : 2));
?>
<section class="hero">
	<div class="hero-bg" aria-hidden="true">
		<div class="hb on hb-payne" style="background-image:url(<?php echo esc_url(djl_img('hero/hero-dj-payne.jpg')); ?>)"></div>
	</div>
	<div class="wrap hero-in">
		<div class="hero-copy">
			<?php if (djl('promo')) : ?><a class="promo" href="<?php echo esc_url(djl_book_url()); ?>"><span class="dot"></span><?php echo esc_html(djl('promo')); ?> <i>→</i></a><?php endif; ?>
			<span class="eyebrow"><?php echo esc_html(djl('hero_kicker')); ?></span>
			<h1><?php echo wp_kses(djl('hero_title'), ['em' => [], 'br' => [], 'strong' => []]); ?></h1>
			<p class="lead"><?php echo esc_html(djl('hero_sub')); ?></p>
			<div class="hero-btns">
				<a class="btn btn-red btn-lg" href="<?php echo esc_url(djl_book_url()); ?>">Book your date</a>
				<a class="btn btn-glass btn-lg" href="#packages">Explore packages</a>
			</div>
		</div>
		<form class="quick" action="<?php echo esc_url(djl_book_url()); ?>" method="get" aria-label="Check your date">
			<label><span>Event</span><select name="type"><?php foreach ($types as $t) echo '<option>' . esc_html($t) . '</option>'; ?></select></label>
			<label><span>Date</span><input type="date" name="date" min="<?php echo esc_attr($minDate); ?>"></label>
			<label><span>Guests</span><input type="number" name="guests" min="1" placeholder="150" inputmode="numeric"></label>
			<button class="btn btn-red" type="submit">Start booking <i>→</i></button>
		</form>
	</div>
	<a href="#intro" class="scroll-cue" aria-label="Scroll"><span></span></a>
</section>

<div class="ticker" aria-hidden="true"><div class="ticker-in">
	<?php for ($i = 0; $i < 2; $i++) foreach (['Weddings', 'Birthdays', 'Corporate Events', 'Boat Cruises', 'Club Nights', 'Concerts', 'Pool Parties', 'Anniversaries', 'Proms', 'Fundraisers'] as $w) echo '<span>' . esc_html($w) . '</span><b>✦</b>'; ?>
</div></div>

<section class="intro" id="intro">
	<div class="wrap intro-grid">
		<div class="reveal">
			<span class="eyebrow">The Dj Payne experience</span>
			<h2>Three decades of <em>reading the room</em> — and filling the dance floor.</h2>
		</div>
		<div class="reveal">
			<p class="lead">From intimate garden receptions to packed ballrooms and boat cruises, we bring the music, the sound, the lighting and the effects — and we handle every detail so you can be a guest at your own event.</p>
			<div class="stats">
				<div><b data-count="30">30</b><span>Years undefeated</span></div>
				<div><b data-count="12" data-suffix="k">12k</b><span>Events played</span></div>
				<div><b data-count="5.8" data-suffix="k">5.8k</b><span>Happy clients</span></div>
				<div><b data-count="4">4</b><span>Resident DJs</span></div>
			</div>
		</div>
	</div>
</section>

<section class="sec" id="packages">
	<div class="wrap">
		<div class="sec-hd reveal"><div><span class="eyebrow">Packages</span><h2>Curated for the way <em>you</em> celebrate.</h2></div>
			<p>Every package includes set-up, breakdown and a planning call. Need something different? Build your own when you book.</p></div>
		<div class="reveal"><?php echo do_shortcode('[djp_packages]'); ?></div>
	</div>
</section>

<section class="sec sec-alt" id="services">
	<div class="wrap">
		<div class="sec-hd reveal"><div><span class="eyebrow">Services &amp; add-ons</span><h2>Everything for the <em>perfect night.</em></h2></div>
			<a class="btn btn-line" href="<?php echo esc_url(home_url('/services/')); ?>">All services &amp; prices</a></div>
		<div class="reveal"><?php echo do_shortcode('[djp_services kind="service,addon" limit="8"]'); ?></div>
	</div>
</section>

<section class="sec how">
	<div class="wrap">
		<div class="sec-hd center reveal"><div><span class="eyebrow">How booking works</span><h2>Booked in <em>minutes.</em> Paid in seconds.</h2></div></div>
		<ol class="steps">
			<li class="reveal"><span class="n">01</span><h3>Choose</h3><p>Pick a package or build your own from DJs, sound, lighting, booths and effects — your price updates live.</p></li>
			<li class="reveal"><span class="n">02</span><h3>Get your invoice</h3><p>Tell us your date, times and venue. Your invoice is created instantly and emailed to you.</p></li>
			<li class="reveal"><span class="n">03</span><h3>Pay by card</h3><p>Secure your date with a deposit or pay in full by credit card. Then relax — we take it from here.</p></li>
		</ol>
		<div class="center reveal"><a class="btn btn-red btn-lg" href="<?php echo esc_url(djl_book_url()); ?>">Start your booking</a></div>
	</div>
</section>

<section class="split">
	<div class="split-img reveal" style="background-image:url(<?php echo esc_url(djl_img('hero/hero-sparks.jpg')); ?>)"></div>
	<div class="split-copy reveal">
		<span class="eyebrow">Why choose us</span>
		<h2>The best standard — <em>and beyond.</em></h2>
		<ul class="why">
			<li><b>Premium sound &amp; lighting</b><span>Professional-grade speakers, mics, uplighting and effects, sized for your venue.</span></li>
			<li><b>DJs who read the room</b><span>Soca, dancehall, R&amp;B, hip-hop, Afrobeats, oldies and more — mixed for your crowd.</span></li>
			<li><b>Seamless planning</b><span>A planning call, a clear run-of-show and an MC who keeps the night on time.</span></li>
			<li><b>Transparent pricing</b><span>See every price up front and get an itemised invoice — no surprises.</span></li>
		</ul>
		<a class="btn btn-line" href="<?php echo esc_url(home_url('/about/')); ?>">About Dj Payne Live</a>
	</div>
</section>

<section class="sec" id="team">
	<div class="wrap">
		<div class="sec-hd reveal"><div><span class="eyebrow">The team</span><h2>Meet the <em>DJs.</em></h2></div>
			<p>Four resident DJs, one standard. Tell us your vibe and we'll match you with the right selector.</p></div>
		<div class="team">
			<?php foreach (djl_team() as $m) : ?>
			<figure class="tm reveal"><div class="tm-img"><img src="<?php echo esc_url(djl_img($m[2])); ?>" alt="<?php echo esc_attr($m[0]); ?>" loading="lazy" width="520" height="634"></div>
				<figcaption><b><?php echo esc_html($m[0]); ?></b><span><?php echo esc_html($m[1]); ?></span></figcaption></figure>
			<?php endforeach; ?>
		</div>
	</div>
</section>

<section class="mixes">
	<div class="mixes-bg" style="background-image:url(<?php echo esc_url(djl_img('hero/mixer.jpg')); ?>)"></div>
	<div class="wrap mixes-in reveal">
		<span class="eyebrow">Looking for my mix CDs?</span>
		<h2>The Dj Payne <em>Mix CD</em> series.</h2>
		<p class="lead">Recognised as one of the best mix CD series to hit the streets of The Bahamas. Stream the latest mixes on YouTube.</p>
		<a class="btn btn-red btn-lg" href="<?php echo esc_url(djl('youtube')); ?>" target="_blank" rel="noopener">▶ Listen on YouTube</a>
	</div>
</section>

<section class="gallery" aria-label="Event gallery">
	<?php foreach (['services/uplight.jpg', 'services/floor.jpg', 'services/booth.jpg', 'services/bistro.jpg', 'services/sound.jpg', 'hero/confetti.jpg'] as $g) : ?>
		<div class="g" style="background-image:url(<?php echo esc_url(djl_img($g)); ?>)"></div>
	<?php endforeach; ?>
</section>

<section class="sec contact-band">
	<div class="wrap cb-grid">
		<div class="reveal"><span class="eyebrow">Visit or call</span><h2>Let's talk about <em>your event.</em></h2>
			<p class="lead">Have questions before you book? Call, email or send a message — we usually reply the same day.</p></div>
		<div class="cb-cards reveal">
			<a href="<?php echo esc_attr(djl_tel()); ?>" class="cb"><small>Phone</small><b><?php echo esc_html(djl('phone')); ?></b></a>
			<a href="mailto:<?php echo esc_attr(djl('email')); ?>" class="cb"><small>Email</small><b><?php echo esc_html(djl('email')); ?></b></a>
			<div class="cb"><small>Booking hours</small><b><?php echo nl2br(esc_html(djl('hours'))); ?></b></div>
			<div class="cb"><small>Address</small><b><?php echo esc_html(djl('address')); ?></b></div>
		</div>
	</div>
</section>
<?php get_footer();
