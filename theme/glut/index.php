<?php
defined('ABSPATH') || exit;
get_header();
?>
<section class="page-head" data-ink="dark">
    <div class="wrap">
        <h1 class="page-head__title"><?php echo is_home() ? esc_html__('Journal', 'glut') : wp_kses_post(get_the_archive_title()); ?></h1>
    </div>
</section>
<section class="page-body" data-ink="light">
    <div class="wrap prose">
        <?php if (have_posts()) : ?>
            <?php while (have_posts()) : the_post(); ?>
                <article <?php post_class('entry'); ?>>
                    <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
                    <?php the_excerpt(); ?>
                </article>
            <?php endwhile; ?>
            <?php the_posts_pagination(); ?>
        <?php else : ?>
            <p><?php esc_html_e('Nothing here yet.', 'glut'); ?></p>
        <?php endif; ?>
    </div>
</section>
<?php
get_footer();
