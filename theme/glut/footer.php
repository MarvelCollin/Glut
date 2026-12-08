<?php defined('ABSPATH') || exit; ?>
</main>
<footer class="site-footer" data-ink="light">
    <div class="footer__marquee" aria-hidden="true">
        <div class="footer__track" data-marquee>
            <span>Glut</span><span>Sauna</span><span>Kaltbad</span><span>Glut</span><span>Sauna</span><span>Kaltbad</span>
        </div>
    </div>
    <div class="footer__grid wrap">
        <div class="footer__col">
            <h2 class="footer__title"><?php esc_html_e('Glut Sauna & Kaltbad', 'glut'); ?></h2>
            <p><?php esc_html_e('Grosse Elbstrasse 212', 'glut'); ?><br><?php esc_html_e('22767 Hamburg-Altona', 'glut'); ?></p>
            <p><a href="mailto:hello@glut.test">hello@glut.test</a></p>
        </div>
        <div class="footer__col">
            <h2 class="footer__title"><?php esc_html_e('Open', 'glut'); ?></h2>
            <dl class="hours">
                <div><dt><?php esc_html_e('Monday to Friday', 'glut'); ?></dt><dd>07:00 to 22:00</dd></div>
                <div><dt><?php esc_html_e('Saturday and Sunday', 'glut'); ?></dt><dd>09:00 to 22:00</dd></div>
            </dl>
        </div>
        <nav class="footer__col footer__nav" aria-label="<?php esc_attr_e('Footer', 'glut'); ?>">
            <ul>
                <?php foreach (glut_menu_items() as $item) : ?>
                    <li><a href="<?php echo esc_url($item['url']); ?>"><?php echo glut_roll($item['label']); ?></a></li>
                <?php endforeach; ?>
                <li><a href="<?php echo esc_url(home_url('/credits/')); ?>"><?php echo glut_roll(__('Picture credits', 'glut')); ?></a></li>
            </ul>
        </nav>
    </div>
    <p class="footer__legal wrap"><?php echo esc_html(sprintf(__('© %s Glut Sauna & Kaltbad, a fictional business made for a portfolio demo.', 'glut'), wp_date('Y'))); ?></p>
</footer>
<div class="cursor" aria-hidden="true" data-cursor><span></span></div>
<?php wp_footer(); ?>
</body>
</html>
