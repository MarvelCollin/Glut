<?php

namespace Glut\Classes\Front;

defined('ABSPATH') || exit;

final class Block
{
    public function __construct(private Shortcodes $shortcodes)
    {
    }

    public function register(): void
    {
        add_action('init', [$this, 'block']);
    }

    public function block(): void
    {
        register_block_type(GLUT_CLASSES_DIR . 'blocks/timetable', [
            'render_callback' => fn(array $attributes) => $this->shortcodes->timetable(['days' => $attributes['days'] ?? 7]),
        ]);
    }
}
