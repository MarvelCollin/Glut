<?php

namespace Glut\Classes\Content;

use Glut\Classes\Install\Schema;

defined('ABSPATH') || exit;

final class PostTypes
{
    public const CLASS_TYPE = 'glut_class';
    public const INSTRUCTOR = 'glut_instructor';
    public const ROOM = 'glut_room';

    private const META = [
        'glut_duration' => ['default' => 60, 'min' => 10, 'max' => 240],
        'glut_capacity' => ['default' => 12, 'min' => 1, 'max' => 200],
        'glut_credits' => ['default' => 1, 'min' => 0, 'max' => 10],
    ];

    public function register(): void
    {
        add_action('init', [$this, 'types']);
        add_action('add_meta_boxes_' . self::CLASS_TYPE, [$this, 'metaBox']);
        add_action('save_post_' . self::CLASS_TYPE, [$this, 'save'], 10, 2);
        add_action(self::ROOM . '_add_form_fields', [$this, 'roomFieldNew']);
        add_action(self::ROOM . '_edit_form_fields', [$this, 'roomFieldEdit']);
        add_action('created_' . self::ROOM, [$this, 'saveRoom']);
        add_action('edited_' . self::ROOM, [$this, 'saveRoom']);
    }

    public function types(): void
    {
        $caps = [
            'edit_post' => Schema::CAPABILITY,
            'read_post' => 'read',
            'delete_post' => Schema::CAPABILITY,
            'edit_posts' => Schema::CAPABILITY,
            'edit_others_posts' => Schema::CAPABILITY,
            'publish_posts' => Schema::CAPABILITY,
            'read_private_posts' => Schema::CAPABILITY,
            'delete_posts' => Schema::CAPABILITY,
            'create_posts' => Schema::CAPABILITY,
        ];
        register_post_type(self::CLASS_TYPE, [
            'labels' => [
                'name' => __('Class types', 'glut-classes'),
                'singular_name' => __('Class type', 'glut-classes'),
                'add_new_item' => __('Add class type', 'glut-classes'),
                'edit_item' => __('Edit class type', 'glut-classes'),
            ],
            'public' => true,
            'has_archive' => false,
            'rewrite' => ['slug' => 'classes'],
            'show_in_menu' => 'glut',
            'show_in_rest' => true,
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail'],
            'capabilities' => $caps,
            'map_meta_cap' => false,
        ]);
        register_post_type(self::INSTRUCTOR, [
            'labels' => [
                'name' => __('Hosts', 'glut-classes'),
                'singular_name' => __('Host', 'glut-classes'),
                'add_new_item' => __('Add host', 'glut-classes'),
                'edit_item' => __('Edit host', 'glut-classes'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => 'glut',
            'show_in_rest' => true,
            'supports' => ['title', 'editor', 'thumbnail'],
            'capabilities' => $caps,
            'map_meta_cap' => false,
        ]);
        register_taxonomy(self::ROOM, [self::CLASS_TYPE], [
            'labels' => [
                'name' => __('Rooms', 'glut-classes'),
                'singular_name' => __('Room', 'glut-classes'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_rest' => true,
            'hierarchical' => true,
            'capabilities' => [
                'manage_terms' => Schema::CAPABILITY,
                'edit_terms' => Schema::CAPABILITY,
                'delete_terms' => Schema::CAPABILITY,
                'assign_terms' => Schema::CAPABILITY,
            ],
        ]);
        foreach (self::META as $key => $field) {
            register_post_meta(self::CLASS_TYPE, $key, [
                'type' => 'integer',
                'single' => true,
                'default' => $field['default'],
                'show_in_rest' => true,
                'sanitize_callback' => 'absint',
                'auth_callback' => static fn() => current_user_can(Schema::CAPABILITY),
            ]);
        }
    }

    public static function meta(int $classId, string $key): int
    {
        $value = get_post_meta($classId, $key, true);
        return $value === '' ? (int) self::META[$key]['default'] : (int) $value;
    }

    public static function room(int $classId): int
    {
        $terms = get_the_terms($classId, self::ROOM);
        return $terms && !is_wp_error($terms) ? (int) $terms[0]->term_id : 0;
    }

    private function labels(): array
    {
        return [
            'glut_duration' => __('Length in minutes', 'glut-classes'),
            'glut_capacity' => __('Places per session', 'glut-classes'),
            'glut_credits' => __('Credits per booking', 'glut-classes'),
        ];
    }

    public function metaBox(): void
    {
        add_meta_box('glut_class_rules', __('Booking rules', 'glut-classes'), [$this, 'renderMetaBox'], self::CLASS_TYPE, 'side');
    }

    public function renderMetaBox(\WP_Post $post): void
    {
        wp_nonce_field('glut_class_meta', 'glut_class_meta_nonce');
        foreach (self::META as $key => $field) {
            printf(
                '<p><label for="%1$s">%2$s</label><br><input type="number" id="%1$s" name="%1$s" value="%3$d" min="%4$d" max="%5$d" class="small-text"></p>',
                esc_attr($key),
                esc_html($this->labels()[$key]),
                self::meta($post->ID, $key),
                (int) $field['min'],
                (int) $field['max']
            );
        }
    }

    public function save(int $postId, \WP_Post $post): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        $nonce = isset($_POST['glut_class_meta_nonce']) ? sanitize_text_field(wp_unslash($_POST['glut_class_meta_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'glut_class_meta') || !current_user_can(Schema::CAPABILITY)) {
            return;
        }
        foreach (self::META as $key => $field) {
            if (isset($_POST[$key])) {
                $value = max($field['min'], min($field['max'], absint(wp_unslash($_POST[$key]))));
                update_post_meta($postId, $key, $value);
            }
        }
    }

    public function roomFieldNew(): void
    {
        wp_nonce_field('glut_room_meta', 'glut_room_nonce');
        echo '<div class="form-field"><label for="glut_room_note">' . esc_html__('Temperature or note', 'glut-classes') . '</label><input type="text" name="glut_room_note" id="glut_room_note"></div>';
    }

    public function roomFieldEdit(\WP_Term $term): void
    {
        wp_nonce_field('glut_room_meta', 'glut_room_nonce');
        printf(
            '<tr class="form-field"><th><label for="glut_room_note">%s</label></th><td><input type="text" name="glut_room_note" id="glut_room_note" value="%s"></td></tr>',
            esc_html__('Temperature or note', 'glut-classes'),
            esc_attr(get_term_meta($term->term_id, 'glut_room_note', true))
        );
    }

    public function saveRoom(int $termId): void
    {
        $nonce = isset($_POST['glut_room_nonce']) ? sanitize_text_field(wp_unslash($_POST['glut_room_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'glut_room_meta') || !current_user_can(Schema::CAPABILITY)) {
            return;
        }
        if (isset($_POST['glut_room_note'])) {
            update_term_meta($termId, 'glut_room_note', sanitize_text_field(wp_unslash($_POST['glut_room_note'])));
        }
    }
}
