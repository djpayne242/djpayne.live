<?php get_header(); ?>
<section class="page-plain">
	<div class="wrap">
		<?php if (is_404()) : ?>
			<h1 class="pp-title">Page not found</h1>
			<p class="lead">The track you're looking for isn't in this set. Try the <a href="<?php echo esc_url(home_url('/')); ?>">home page</a> or <a href="<?php echo esc_url(djl_book_url()); ?>">book online</a>.</p>
		<?php elseif (have_posts()) : ?>
			<?php if (!is_singular()) : ?><h1 class="pp-title"><?php echo esc_html(is_home() ? 'News' : get_the_archive_title()); ?></h1><?php endif; ?>
			<?php while (have_posts()) : the_post(); ?>
				<article <?php post_class('entry'); ?>>
					<?php if (is_singular()) : ?><h1 class="pp-title"><?php the_title(); ?></h1><div class="content"><?php the_content(); ?></div>
					<?php else : ?><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><div class="content"><?php the_excerpt(); ?></div><?php endif; ?>
				</article>
			<?php endwhile; the_posts_pagination(); ?>
		<?php else : ?>
			<p>Nothing here yet.</p>
		<?php endif; ?>
	</div>
</section>
<?php get_footer();
