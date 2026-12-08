<?php
defined('ABSPATH') || exit;
get_header();
?>
<section class="page-head" data-ink="dark">
    <div class="wrap page-head__inner">
        <h1 class="page-head__title"><?php esc_html_e('This room is cold', 'glut'); ?></h1>
        <p class="page-head__lead"><?php esc_html_e('The page you asked for is not here. The timetable is.', 'glut'); ?></p>
        <p><a class="btn btn--accent" href="<?php echo esc_url(home_url('/timetable/')); ?>"><?php esc_html_e('Open the timetable', 'glut'); ?></a></p>
    </div>
</section>
<?php
get_footer();
