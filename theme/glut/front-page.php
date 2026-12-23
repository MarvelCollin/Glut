<?php
defined('ABSPATH') || exit;
get_header();

$classes = get_posts(['post_type' => 'glut_class', 'numberposts' => 6, 'orderby' => 'menu_order', 'order' => 'ASC']);
$class_pictures = ['steam-leil', 'ice-lake', 'winter-steps', 'smoke-stove', 'bucket-vihta'];
$fly = ['smoke-stove', 'steam-leil', 'ladle-bucket', 'bucket-vihta', 'ice-lake', 'winter-steps', 'birch-whisks', 'barrel-sauna'];
?>
<section class="hero" data-ink="dark" data-hero>
    <figure class="hero__media" data-hero-media>
        <?php echo glut_image('steam-leil', 'full', ['loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '100vw', 'alt' => esc_attr__('Water poured on hot sauna stones, steam rising', 'glut')]); ?>
    </figure>
    <div class="hero__inner wrap">
        <div class="hero__copy">
            <h1 class="hero__title"><span class="screen-reader-text"><?php esc_html_e('Glut:', 'glut'); ?> </span><?php esc_html_e('Wood-fired sauna on the Elbe', 'glut'); ?></h1>
            <p class="hero__lead"><?php esc_html_e('Aufguss rituals, plunge courses and silent evenings in Hamburg-Altona, booked by the session.', 'glut'); ?></p>
            <a class="btn btn--accent" href="<?php echo esc_url(home_url('/timetable/')); ?>"><?php echo glut_roll(__("This week's timetable", 'glut')); ?></a>
        </div>
        <p class="hero__mark" aria-hidden="true" data-hero-mark><?php foreach (str_split('Glut') as $i => $letter) : ?><span class="mark-c" style="--i:<?php echo (int) $i; ?>"><?php echo esc_html($letter); ?></span><?php endforeach; ?></p>
    </div>
</section>

<section class="statement" data-ink="dark" aria-labelledby="statement-title">
    <div class="wrap statement__grid">
        <figure class="statement__media" data-parallax>
            <?php echo glut_image('ladle-bucket', 'glut-tall', ['sizes' => '(min-width: 900px) 30vw, 90vw']); ?>
        </figure>
        <div class="statement__text">
            <h2 class="statement__title" id="statement-title" data-words><?php esc_html_e('Heat. Plunge. Rest. Again.', 'glut'); ?></h2>
            <p class="statement__body" data-reveal><?php esc_html_e('Ninety degrees on the top bench, four in the plunge, twenty minutes on the jetty. Three rounds and the week falls off you.', 'glut'); ?></p>
        </div>
    </div>
</section>

<section class="round" data-ink="dark" aria-labelledby="round-title" data-round>
    <div class="round__stage">
        <h2 class="round__title" id="round-title"><?php esc_html_e('One round, forty minutes', 'glut'); ?></h2>
        <svg class="round__door" viewBox="0 0 200 320" aria-hidden="true" focusable="false">
            <rect x="20" y="10" width="160" height="300" rx="4" />
            <rect x="20" y="300" width="160" height="10" />
        </svg>
        <div class="round__flyers">
            <?php foreach ($fly as $i => $slug) : ?>
                <figure class="round__flyer" data-flyer="<?php echo esc_attr((string) $i); ?>">
                    <?php echo glut_image($slug, 'glut-card', ['sizes' => '(min-width: 900px) 34vw, 70vw', 'alt' => '']); ?>
                </figure>
            <?php endforeach; ?>
        </div>
        <ol class="round__phases">
            <li class="round__phase" data-phase>
                <p class="round__figure">12<span> <?php esc_html_e('min', 'glut'); ?></span></p>
                <p class="round__label"><?php esc_html_e('On the top bench at ninety degrees while the stove takes the water.', 'glut'); ?></p>
            </li>
            <li class="round__phase" data-phase>
                <p class="round__figure">1<span> <?php esc_html_e('min', 'glut'); ?></span></p>
                <p class="round__label"><?php esc_html_e('Down the ladder into the four-degree plunge. Slow breaths, shoulders under.', 'glut'); ?></p>
            </li>
            <li class="round__phase" data-phase>
                <p class="round__figure">20<span> <?php esc_html_e('min', 'glut'); ?></span></p>
                <p class="round__label"><?php esc_html_e('On the jetty, wrapped up, watching the ferries go by.', 'glut'); ?></p>
            </li>
        </ol>
    </div>
</section>

<section class="rooms" data-ink="light" aria-labelledby="rooms-title">
    <div class="wrap">
        <div class="section-head">
            <h2 class="section-title" id="rooms-title" data-reveal><?php esc_html_e('Three temperatures', 'glut'); ?></h2>
        </div>
        <div class="rooms__steps" data-steps>
            <article class="room room--ofen" data-step>
                <p class="room__figure">90°</p>
                <h3 class="room__name"><?php esc_html_e('Ofenraum', 'glut'); ?> <span class="room__gloss"><?php esc_html_e('the stove room', 'glut'); ?></span></h3>
                <p><?php esc_html_e('A Finnish wood stove under 300 kilos of peridotite, three benches of aspen, fourteen places. The fire is lit at six every morning.', 'glut'); ?></p>
            </article>
            <article class="room room--kalt" data-step>
                <p class="room__figure">4°</p>
                <h3 class="room__name"><?php esc_html_e('Kaltbecken', 'glut'); ?> <span class="room__gloss"><?php esc_html_e('the cold plunge', 'glut'); ?></span></h3>
                <p><?php esc_html_e('A chilled plunge for four, kept at four degrees. From December to February the jetty ladder goes straight into the Elbe.', 'glut'); ?></p>
            </article>
            <article class="room room--ruhe" data-step>
                <p class="room__figure">21°</p>
                <h3 class="room__name"><?php esc_html_e('Ruhehaus', 'glut'); ?> <span class="room__gloss"><?php esc_html_e('the rest house', 'glut'); ?></span></h3>
                <p><?php esc_html_e('Wool blankets, low chairs and a long window onto the river and the cranes of Waltershof.', 'glut'); ?></p>
            </article>
        </div>
    </div>
</section>

<section class="bleed" data-ink="dark" aria-label="<?php esc_attr_e('The Elbe at Altona', 'glut'); ?>">
    <figure class="bleed__media" data-parallax>
        <?php echo glut_image('altona-ferry', 'full', ['sizes' => '100vw']); ?>
    </figure>
    <p class="bleed__chips"><span><?php esc_html_e('Ferry 62', 'glut'); ?></span><span><?php esc_html_e('Six minutes from the jetty', 'glut'); ?></span></p>
</section>

<section class="week" data-ink="light" aria-labelledby="week-title">
    <div class="wrap">
        <div class="section-head">
            <h2 class="section-title" id="week-title" data-reveal><?php esc_html_e('This week at Glut', 'glut'); ?></h2>
        </div>
        <?php echo do_shortcode('[glut_timetable days="7"]'); ?>
    </div>
</section>

<section class="classes" data-ink="dark" aria-labelledby="classes-title">
    <div class="wrap">
        <div class="section-head">
            <h2 class="section-title" id="classes-title" data-reveal><?php esc_html_e('The classes', 'glut'); ?></h2>
        </div>
        <ul class="classes__grid">
            <?php foreach ($classes as $i => $class) :
                $minutes = (int) get_post_meta($class->ID, 'glut_duration', true);
                $places = (int) get_post_meta($class->ID, 'glut_capacity', true);
                $cost = (int) get_post_meta($class->ID, 'glut_credits', true);
                $host = get_post_meta($class->ID, 'glut_host_name', true);
                $featured = $i % 2 === 0 && $i === count($classes) - 1;
                $shape = in_array($i % 4, [0, 3], true) ? 'square' : 'wide';
                ?>
                <li class="class-item class-item--<?php echo esc_attr($shape); ?>" data-reveal>
                    <a class="class-item__link" href="<?php echo esc_url(get_permalink($class)); ?>" data-cursor-label="<?php esc_attr_e('Read', 'glut'); ?>">
                        <figure class="class-item__media">
                            <?php echo glut_image($class_pictures[$i] ?? 'steam-leil', $shape === 'square' ? 'glut-square' : 'glut-card', ['sizes' => $featured ? '(min-width: 900px) 61vw, 92vw' : '(min-width: 900px) 45vw, 92vw']); ?>
                        </figure>
                        <h3 class="class-item__name"><?php echo esc_html(get_the_title($class)); ?></h3>
                    </a>
                    <p class="class-item__meta"><?php echo esc_html(sprintf(__('%1$d min, up to %2$d people, %3$s', 'glut'), $minutes, $places, $cost === 1 ? __('1 credit', 'glut') : sprintf(__('%d credits', 'glut'), $cost))); ?></p>
                    <p class="class-item__text"><?php echo esc_html(get_the_excerpt($class)); ?></p>
                    <?php if ($host) : ?>
                        <p class="class-item__host"><?php echo esc_html(sprintf(__('Led by %s', 'glut'), $host)); ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>

<section class="passes" data-ink="light" aria-labelledby="passes-title">
    <div class="wrap passes__grid">
        <div class="passes__intro">
            <h2 class="section-title section-title--left" id="passes-title" data-reveal><?php esc_html_e('Passes', 'glut'); ?></h2>
            <p><?php esc_html_e('Credits do not expire. A booking takes one or two credits, shown on every session. Cancel up to six hours before and the credit comes back.', 'glut'); ?></p>
            <p><?php esc_html_e('The month pass books without credits for thirty days. We email you five days before it ends; nothing renews without you.', 'glut'); ?></p>
        </div>
        <div class="passes__list">
            <?php echo do_shortcode('[glut_plans]'); ?>
        </div>
    </div>
</section>

<section class="hosts" data-ink="dark" aria-labelledby="hosts-title">
    <div class="wrap">
        <h2 class="section-title section-title--left" id="hosts-title" data-reveal><?php esc_html_e('The hosts', 'glut'); ?></h2>
        <p class="hosts__lead" data-reveal><?php esc_html_e('Four people run Glut. They light the stove, pour the infusions, keep the plunge at four degrees and know most regulars by their towel.', 'glut'); ?></p>
        <div class="hosts__mosaic">
            <figure class="hosts__media" data-reveal>
                <?php echo glut_image('birch-whisks', 'glut-wide', ['sizes' => '(min-width: 900px) 64vw, 92vw']); ?>
                <figcaption><?php esc_html_e('Tying sauna whisks from fresh birch, Finland, 1962.', 'glut'); ?></figcaption>
            </figure>
            <ul class="hosts__list" data-reveal>
                <li><strong>Ines Hartwig</strong><span><?php esc_html_e('Aufguss master, pours the evening rituals', 'glut'); ?></span></li>
                <li><strong>Joost de Vries</strong><span><?php esc_html_e('Cold water coach, came over from Scheveningen', 'glut'); ?></span></li>
                <li><strong>Frieda Lamm</strong><span><?php esc_html_e('Breathwork, mornings and the Sunday class', 'glut'); ?></span></li>
                <li><strong>Malte Sörensen</strong><span><?php esc_html_e('Birch whisks and the stove, every day at six', 'glut'); ?></span></li>
            </ul>
        </div>
    </div>
</section>

<section class="visit" data-ink="dark" aria-labelledby="visit-title">
    <figure class="visit__media" data-parallax>
        <?php echo glut_image('barrel-sauna', 'full', ['sizes' => '100vw']); ?>
    </figure>
    <div class="visit__card">
        <h2 class="visit__title" id="visit-title"><?php esc_html_e('Find the jetty', 'glut'); ?></h2>
        <p><?php esc_html_e('Grosse Elbstrasse 212', 'glut'); ?><br><?php esc_html_e('22767 Hamburg-Altona', 'glut'); ?></p>
        <dl class="hours">
            <div><dt><?php esc_html_e('Mon to Fri', 'glut'); ?></dt><dd>07:00 to 22:00</dd></div>
            <div><dt><?php esc_html_e('Sat and Sun', 'glut'); ?></dt><dd>09:00 to 22:00</dd></div>
        </dl>
        <p><?php esc_html_e('Ferry 62 to Dockland, then six minutes along the water. S-Bahn Königstrasse is twelve minutes on foot.', 'glut'); ?></p>
        <a class="btn btn--accent" href="<?php echo esc_url(home_url('/visit/')); ?>"><?php echo glut_roll(__('Questions before you come', 'glut')); ?></a>
    </div>
</section>
<?php
get_footer();
