<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="utf-8"><?php wp_head(); ?></head>
<body <?php body_class(); ?>>
<header><?php get_search_form(); ?></header>
<main>
<?php while ( have_posts() ) : the_post(); ?>
<h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
<?php endwhile; ?>
</main>
<footer style="margin-top: 30rem"><?php get_search_form(); ?></footer>
<?php wp_footer(); ?>
</body>
</html>
