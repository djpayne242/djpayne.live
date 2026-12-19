</main>
<?php $djl_fid = djl_el_footer_id(); ?>
<footer class="<?php echo $djl_fid ? 'site-footer-el' : 'site-footer'; ?>">
	<?php
	if ($djl_fid) echo \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($djl_fid, true); // phpcs:ignore
	else { djl_render('cta'); djl_render('footer'); }
	?>
</footer>
<?php wp_footer(); ?>
</body>
</html>
