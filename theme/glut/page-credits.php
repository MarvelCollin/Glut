<?php
defined('ABSPATH') || exit;
get_header();
while (have_posts()) :
    the_post();
    ?>
    <section class="page-head" data-ink="dark">
        <div class="wrap page-head__inner">
            <h1 class="page-head__title" data-reveal><?php the_title(); ?></h1>
            <p class="page-head__lead" data-reveal><?php echo esc_html(get_post_meta(get_the_ID(), 'glut_lead', true)); ?></p>
        </div>
    </section>
    <section class="page-body" data-ink="light">
        <div class="wrap prose">
            <ul class="credits-list">
                <?php foreach (glut_credits() as $slug => $credit) : ?>
                    <li>
                        <?php echo glut_image($slug, 'glut-card', ['sizes' => '(min-width: 900px) 30vw, 90vw']); ?>
                        <p><strong><?php echo esc_html($credit['title']); ?></strong></p>
                        <p><?php echo esc_html(sprintf(__('By %s', 'glut'), $credit['creator'])); ?>, <a href="<?php echo esc_url($credit['licenceUrl']); ?>" rel="license noopener"><?php echo esc_html($credit['licence']); ?></a>, <a href="<?php echo esc_url($credit['source']); ?>" rel="noopener"><?php esc_html_e('source on Wikimedia Commons', 'glut'); ?></a></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
<?php endwhile;
get_footer();
