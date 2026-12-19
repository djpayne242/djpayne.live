</main>
<footer class="site-footer">
	<div class="wrap ft-cta reveal">
		<div>
			<span class="eyebrow">Let's make it unforgettable</span>
			<h2>Ready to lock in your date?</h2>
		</div>
		<div class="ft-cta-btns">
			<a class="btn btn-red btn-lg" href="<?php echo esc_url(djl_book_url()); ?>">Book online</a>
			<a class="btn btn-line btn-lg" href="<?php echo esc_attr(djl_tel()); ?>">Call <?php echo esc_html(djl('phone')); ?></a>
		</div>
	</div>
	<div class="wrap ft-grid">
		<div class="ft-brand">
			<img src="<?php echo esc_url(djl_img('logo-dark-bg.png')); ?>" alt="<?php bloginfo('name'); ?>" width="225" height="40" loading="lazy">
			<p>Professional DJ, sound, lighting and effects for weddings, celebrations and corporate events across The Bahamas.</p>
			<?php djl_socials(); ?>
		</div>
		<div>
			<h4>Explore</h4>
			<ul>
				<li><a href="<?php echo esc_url(home_url('/services/')); ?>">Packages &amp; services</a></li>
				<li><a href="<?php echo esc_url(home_url('/about/')); ?>">About &amp; team</a></li>
				<li><a href="<?php echo esc_url(djl_book_url()); ?>">Book online</a></li>
				<li><a href="<?php echo esc_url(home_url('/faq/')); ?>">FAQ</a></li>
				<li><a href="<?php echo esc_url(home_url('/contact/')); ?>">Contact</a></li>
				<li><a href="<?php echo esc_url(djl('youtube')); ?>" target="_blank" rel="noopener">Mix CDs on YouTube</a></li>
			</ul>
		</div>
		<div>
			<h4>Contact</h4>
			<ul>
				<li><a href="<?php echo esc_attr(djl_tel()); ?>"><?php echo esc_html(djl('phone')); ?></a></li>
				<li><a href="mailto:<?php echo esc_attr(djl('email')); ?>"><?php echo esc_html(djl('email')); ?></a></li>
				<li><?php echo esc_html(djl('address')); ?></li>
			</ul>
		</div>
		<div>
			<h4>Booking hours</h4>
			<p class="ft-hours"><?php echo nl2br(esc_html(djl('hours'))); ?></p>
		</div>
	</div>
	<div class="wrap ft-bot">
		<span>© <?php echo esc_html(wp_date('Y')); ?> Dj Payne Live · Powered by Dj Payne Events. All rights reserved.</span>
		<a href="#top" class="to-top">Back to top ↑</a>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
