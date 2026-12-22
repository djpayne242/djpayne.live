<?php
/* Home page. Built with Elementor? Then Elementor shows it. Otherwise the sections below use Appearance → Customize → DJ Payne Live. */
if (djl_el_render()) return;
get_header();
foreach (['hero', 'ticker', 'intro', 'packages', 'calendar', 'services', 'how', 'why', 'team', 'mixes', 'gallery', 'contact'] as $djl_s) djl_render($djl_s);
get_footer();
