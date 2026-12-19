<?php get_header();
djl_page_hero('Get in <em>touch</em>', 'Contact', 'hero/ballroom.jpg', 'Questions about a date, a package or a custom quote? We usually reply the same day.');
$sent = sanitize_key($_GET['sent'] ?? ''); ?>
<section class="sec">
	<div class="wrap contact-grid">
		<div class="reveal">
			<div class="cb-cards one">
				<a href="<?php echo esc_attr(djl_tel()); ?>" class="cb"><small>Phone</small><b><?php echo esc_html(djl('phone')); ?></b></a>
				<a href="mailto:<?php echo esc_attr(djl('email')); ?>" class="cb"><small>Email</small><b><?php echo esc_html(djl('email')); ?></b></a>
				<div class="cb"><small>Booking hours</small><b><?php echo nl2br(esc_html(djl('hours'))); ?></b></div>
				<div class="cb"><small>Location</small><b><?php echo esc_html(djl('address')); ?></b></div>
			</div>
			<div class="follow"><span class="eyebrow">Follow us</span><?php djl_socials(); ?></div>
		</div>
		<div class="reveal" id="contact-form">
			<form class="cform" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<h2>Send a message</h2>
				<?php if ($sent === '1') : ?><p class="note ok">Thank you — your message was sent. We'll be in touch soon.</p>
				<?php elseif ($sent) : ?><p class="note err">Sorry, your message could not be sent. Please check the fields or call us.</p><?php endif; ?>
				<input type="hidden" name="action" value="djl_contact"><?php wp_nonce_field('djl_contact', '_djl'); ?>
				<div class="f2">
					<label>Name<input name="name" required autocomplete="name"></label>
					<label>Phone<input name="phone" type="tel" autocomplete="tel"></label>
					<label class="w2">Email<input name="email" type="email" required autocomplete="email"></label>
					<label class="w2">Message<textarea name="message" rows="5" required placeholder="Tell us about your event…"></textarea></label>
					<label class="hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
				</div>
				<div class="cform-btns"><button class="btn btn-red btn-lg">Send message</button><a class="link" href="<?php echo esc_url(djl_book_url()); ?>">Ready to book? Get an instant invoice →</a></div>
			</form>
		</div>
	</div>
</section>
<section class="map"><iframe title="Map" loading="lazy" referrerpolicy="no-referrer-when-downgrade" src="https://www.google.com/maps?q=<?php echo rawurlencode('Prince Charles Drive, Nassau, Bahamas'); ?>&output=embed"></iframe></section>
<?php get_footer();
