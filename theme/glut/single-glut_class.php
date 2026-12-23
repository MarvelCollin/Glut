<?php
defined('ABSPATH') || exit;
get_header();
while (have_posts()) :
    the_post();
    $minutes = (int) get_post_meta(get_the_ID(), 'glut_duration', true);
    $places = (int) get_post_meta(get_the_ID(), 'glut_capacity', true);
    $cost = (int) get_post_meta(get_the_ID(), 'glut_credits', true);
    $host = get_post_meta(get_the_ID(), 'glut_host_name', true);
    $picture = get_post_meta(get_the_ID(), 'glut_picture', true);
    ?>
    <section class="page-head page-head--picture" data-ink="dark">
        <figure class="page-head__media" data-parallax>
            <?php echo glut_image($picture ?: 'steam-leil', 'glut-wide', ['loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => 'max(100vw, 148vh)']); ?>
        </figure>
        <div class="wrap page-head__inner">
            <h1 class="page-head__title" data-reveal><?php the_title(); ?></h1>
            <p class="page-head__lead" data-reveal><?php echo esc_html(sprintf(__('%1$d minutes, up to %2$d people, %3$s.', 'glut'), $minutes, $places, $cost === 1 ? __('1 credit', 'glut') : sprintf(__('%d credits', 'glut'), $cost))); ?><?php echo $host ? ' ' . esc_html(sprintf(__('Led by %s.', 'glut'), $host)) : ''; ?></p>
        </div>
    </section>
    <section class="page-body" data-ink="light">
        <div class="wrap class-detail">
            <div class="prose">
                <?php the_content(); ?>
            </div>
            <div class="class-detail__sessions">
                <h2 class="section-title section-title--left"><?php esc_html_e('Next sessions', 'glut'); ?></h2>
                <?php echo do_shortcode('[glut_timetable days="14" class="' . get_the_ID() . '"]'); ?>
            </div>
        </div>
    </section>
<?php endwhile;
get_footer();
