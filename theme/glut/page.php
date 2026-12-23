<?php
defined('ABSPATH') || exit;
get_header();
while (have_posts()) :
    the_post();
    $lead = get_post_meta(get_the_ID(), 'glut_lead', true);
    $picture = get_post_meta(get_the_ID(), 'glut_picture', true);
    $is_shop = function_exists('is_woocommerce') && (is_cart() || is_checkout() || is_account_page());
    ?>
    <section class="page-head<?php echo $picture ? ' page-head--picture' : ''; ?>" data-ink="dark">
        <?php if ($picture) : ?>
            <figure class="page-head__media" data-parallax>
                <?php echo glut_image($picture, 'glut-wide', ['loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => 'max(100vw, 148vh)']); ?>
            </figure>
        <?php endif; ?>
        <div class="wrap page-head__inner">
            <h1 class="page-head__title" data-reveal><?php the_title(); ?></h1>
            <?php if ($lead) : ?>
                <p class="page-head__lead" data-reveal><?php echo esc_html($lead); ?></p>
            <?php endif; ?>
        </div>
    </section>
    <section class="page-body<?php echo $is_shop ? ' page-body--shop' : ''; ?>" data-ink="light">
        <div class="wrap prose">
            <?php the_content(); ?>
        </div>
    </section>
<?php endwhile;
get_footer();
