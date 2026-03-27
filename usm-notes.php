<?php
/*
Plugin Name: USM Notes
Description: Educational plugin for managing notes with priorities and due dates.
Version: 1.0
Author: Marina Glavceva
*/

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register Custom Post Type: Notes
 */
function usm_register_notes_cpt() {
    $labels = array(
        'name' => 'Notițe',
        'singular_name' => 'Notiță',
        'add_new' => 'Adaugă notiță',
        'add_new_item' => 'Adaugă notiță nouă',
        'edit_item' => 'Editează notița',
        'new_item' => 'Notiță nouă',
        'view_item' => 'Vezi notița',
        'search_items' => 'Caută notițe',
        'not_found' => 'Nu au fost găsite notițe',
        'not_found_in_trash' => 'Nu au fost găsite notițe în coș',
        'all_items' => 'Toate notițele',
        'menu_name' => 'Notițe',
    );

    $args = array(
        'labels' => $labels,
        'public' => true,
        'has_archive' => true,
        'menu_icon' => 'dashicons-edit-page',
        'supports' => array('title', 'editor', 'author', 'thumbnail'),
        'show_in_rest' => true,
    );

    register_post_type('usm_note', $args);
}
add_action('init', 'usm_register_notes_cpt');

/**
 * Register Taxonomy: Priority
 */
function usm_register_priority_taxonomy() {
    $labels = array(
        'name' => 'Priorități',
        'singular_name' => 'Prioritate',
        'search_items' => 'Caută priorități',
        'all_items' => 'Toate prioritățile',
        'edit_item' => 'Editează prioritatea',
        'update_item' => 'Actualizează prioritatea',
        'add_new_item' => 'Adaugă prioritate nouă',
        'new_item_name' => 'Nume prioritate nouă',
        'menu_name' => 'Prioritate',
    );

    $args = array(
        'hierarchical' => true,
        'labels' => $labels,
        'public' => true,
        'show_in_rest' => true,
    );

    register_taxonomy('usm_priority', array('usm_note'), $args);
}
add_action('init', 'usm_register_priority_taxonomy');

/**
 * Add metabox for due date
 */
function usm_add_due_date_metabox() {
    add_meta_box(
        'usm_due_date',
        'Due Date',
        'usm_due_date_metabox_callback',
        'usm_note',
        'side',
        'default'
    );
}
add_action('add_meta_boxes', 'usm_add_due_date_metabox');

/**
 * Metabox HTML
 */
function usm_due_date_metabox_callback($post) {
    wp_nonce_field('usm_save_due_date', 'usm_due_date_nonce');
    $value = get_post_meta($post->ID, '_usm_due_date', true);

    echo '<label for="usm_due_date_field">Select reminder date:</label><br>';
    echo '<input type="date" id="usm_due_date_field" name="usm_due_date_field" value="' . esc_attr($value) . '" required>';
}

/**
 * Save due date
 */
function usm_save_due_date($post_id) {
    if (!isset($_POST['usm_due_date_nonce'])) {
        return;
    }

    if (!wp_verify_nonce($_POST['usm_due_date_nonce'], 'usm_save_due_date')) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (isset($_POST['post_type']) && $_POST['post_type'] !== 'usm_note') {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    if (!isset($_POST['usm_due_date_field']) || empty($_POST['usm_due_date_field'])) {
        update_post_meta($post_id, '_usm_due_date_error', 'Дата обязательна');
        return;
    }

    $due_date = sanitize_text_field($_POST['usm_due_date_field']);
    $today = date('Y-m-d');

    if ($due_date < $today) {
        update_post_meta($post_id, '_usm_due_date_error', 'Дата не может быть в прошлом');
        return;
    }

    delete_post_meta($post_id, '_usm_due_date_error');
    update_post_meta($post_id, '_usm_due_date', $due_date);
}
add_action('save_post', 'usm_save_due_date');

/**
 * Show admin notice if due date invalid
 */
function usm_due_date_admin_notice() {
    global $post;

    if (!$post || $post->post_type !== 'usm_note') {
        return;
    }

    $error = get_post_meta($post->ID, '_usm_due_date_error', true);

    if ($error) {
        echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
        delete_post_meta($post->ID, '_usm_due_date_error');
    }
}
add_action('admin_notices', 'usm_due_date_admin_notice');

/**
 * Add Due Date column in admin list
 */
function usm_add_due_date_column($columns) {
    $columns['usm_due_date'] = 'Due Date';
    return $columns;
}
add_filter('manage_usm_note_posts_columns', 'usm_add_due_date_column');

/**
 * Fill Due Date column
 */
function usm_show_due_date_column($column, $post_id) {
    if ($column === 'usm_due_date') {
        $due_date = get_post_meta($post_id, '_usm_due_date', true);
        echo esc_html($due_date ? $due_date : '—');
    }
}
add_action('manage_usm_note_posts_custom_column', 'usm_show_due_date_column', 10, 2);

/**
 * Shortcode: [usm_notes priority="high" before_date="2025-04-30"]
 */
function usm_notes_shortcode($atts) {
    $atts = shortcode_atts(array(
        'priority' => '',
        'before_date' => '',
    ), $atts, 'usm_notes');

    $meta_query = array();
    $tax_query = array();

    if (!empty($atts['before_date'])) {
        $meta_query[] = array(
            'key' => '_usm_due_date',
            'value' => sanitize_text_field($atts['before_date']),
            'compare' => '<=',
            'type' => 'DATE',
        );
    }

    if (!empty($atts['priority'])) {
        $tax_query[] = array(
            'taxonomy' => 'usm_priority',
            'field' => 'slug',
            'terms' => sanitize_title($atts['priority']),
        );
    }

    $args = array(
        'post_type' => 'usm_note',
        'posts_per_page' => -1,
        'meta_query' => $meta_query,
        'tax_query' => $tax_query,
    );

    $query = new WP_Query($args);

    ob_start();

    echo '<div class="usm-notes-list">';

    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();

            $due_date = get_post_meta(get_the_ID(), '_usm_due_date', true);
            $terms = get_the_terms(get_the_ID(), 'usm_priority');
            $priority = $terms && !is_wp_error($terms) ? $terms[0]->name : 'No priority';

            echo '<div class="usm-note-item" style="border:1px solid #ccc; padding:15px; margin-bottom:15px; border-radius:8px;">';
            echo '<h3>' . get_the_title() . '</h3>';
            echo '<div>' . get_the_excerpt() . '</div>';
            echo '<p><strong>Priority:</strong> ' . esc_html($priority) . '</p>';
            echo '<p><strong>Due Date:</strong> ' . esc_html($due_date) . '</p>';
            echo '</div>';
        }
    } else {
        echo '<p>Nu există notițe cu parametrii specificați</p>';
    }

    echo '</div>';

    wp_reset_postdata();

    return ob_get_clean();
}
add_shortcode('usm_notes', 'usm_notes_shortcode');

/**
 * Flush rewrite rules on activation/deactivation
 */
function usm_notes_activate() {
    usm_register_notes_cpt();
    usm_register_priority_taxonomy();
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'usm_notes_activate');

function usm_notes_deactivate() {
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'usm_notes_deactivate');