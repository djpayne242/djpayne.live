<?php
/* Services page — same sections as the Elementor widgets (Appearance → Elementor pages). */
if (djl_el_render()) return;
get_header();
foreach (djl_el_layouts()['services'] as $djl_r) djl_render($djl_r[0], $djl_r[1] ?? []);
get_footer();
