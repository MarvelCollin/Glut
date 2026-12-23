<?php
defined('ABSPATH') || exit;
get_header();
$paths = [
    ['label' => __('This week\'s timetable', 'glut'), 'text' => __('Every session, with places left and the price.', 'glut'), 'url' => home_url('/timetable/')],
    ['label' => __('Passes', 'glut'), 'text' => __('Single sessions, packs of five and ten, the month pass.', 'glut'), 'url' => home_url('/passes/')],
    ['label' => __('Visit', 'glut'), 'text' => __('What to bring, how to find the jetty, the first time.', 'glut'), 'url' => home_url('/visit/')],
    ['label' => __('Home', 'glut'), 'text' => __('Back to the stove.', 'glut'), 'url' => home_url('/')],
];
?>
<section class="page-head page-head--picture page-head--lost" data-ink="dark">
    <figure class="page-head__media" data-parallax>
        <?php echo glut_image('ice-lake', 'glut-wide', ['loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => 'max(100vw, 148vh)', 'alt' => '']); ?>
    </figure>
    <div class="wrap page-head__inner">
        <div>
            <p class="page-head__kicker" data-reveal><?php esc_html_e('Error 404', 'glut'); ?></p>
            <h1 class="page-head__title" data-reveal><?php esc_html_e('This room is cold', 'glut'); ?></h1>
        </div>
        <p class="page-head__lead" data-reveal><?php esc_html_e('The page you asked for is not here. It may have moved, or the link has a typo. One of these will warm you up.', 'glut'); ?></p>
    </div>
</section>
<section class="page-body" data-ink="light">
    <div class="wrap">
        <ul class="lost">
            <?php foreach ($paths as $i => $path) : ?>
                <li class="lost__item" data-reveal>
                    <a class="lost__link" href="<?php echo esc_url($path['url']); ?>"<?php echo $i === 0 ? ' data-cursor-label="' . esc_attr__('Book', 'glut') . '"' : ''; ?>>
                        <span class="lost__label"><?php echo esc_html($path['label']); ?></span>
                        <span class="lost__text"><?php echo esc_html($path['text']); ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<?php
get_footer();
