<?php

/**
 * Plugin Name: EMC - Embed Calendly Scheduling With Ease
 * Description: Embed Calendly scheduling pages in WordPress and optimize your booking flow with analytics, availability indicator, and conversion tools.
 * Author: Simpma Solutions
 * Author URI: https://simpma.com/emc/
 * Version: 6.1
 * License: GPLv2 or later
 * Text Domain: embed-calendly-scheduling
 */

defined('ABSPATH') or die('No script kiddies please.');
defined('EMCS_DIR')                             || define('EMCS_DIR', plugin_dir_path(__FILE__));
defined('EMCS_URL')                             || define('EMCS_URL', plugin_dir_url(__FILE__));
defined('EMCS_INCLUDES')                        || define('EMCS_INCLUDES', EMCS_DIR . 'includes/');
defined('EMCS_EVENT_TYPES')                     || define('EMCS_EVENT_TYPES', EMCS_INCLUDES . 'event-types/');
defined('EMCS_CIPHER')                          || define('EMCS_CIPHER', 'aes-256-cbc');

include_once(EMCS_INCLUDES . 'admin.php');
include_once(EMCS_INCLUDES . 'shortcode.php');
include_once(EMCS_EVENT_TYPES . 'event-types-dashboard.php');
include_once(EMCS_INCLUDES . 'widget-customizer/customizer.php');
include_once(EMCS_INCLUDES . 'promotions.php');
include_once(EMCS_INCLUDES . 'availability/shortcode.php');

register_activation_hook(__FILE__, 'EMCS_Admin::on_activation');

add_action('admin_enqueue_scripts', 'emcs_admin_scripts');

function emcs_admin_scripts()
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page check
    if (isset($_GET['page'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page check
        $page = sanitize_text_field(wp_unslash($_GET['page']));

        $allowed_pages = [
            'emcs-customizer',
            'emcs-settings',
            'emcs-event-types',
            'emcs-licenses'
        ];

        if (in_array($page, $allowed_pages, true)) {
            wp_enqueue_style(
                'emcs_admin_css',
                EMCS_URL . 'assets/css/admin.css',
                [],
                filemtime(EMCS_DIR . 'assets/css/admin.css')
            );
            wp_enqueue_style(
                'emcs_util_css',
                EMCS_URL . 'assets/css/util.css',
                [],
                filemtime(EMCS_DIR . 'assets/css/util.css')
            );
            wp_enqueue_script(
                'emcs_admin_js',
                EMCS_URL . 'assets/js/admin.js',
                [],
                filemtime(EMCS_DIR . 'assets/js/admin.js'),
                true
            );
            wp_localize_script('emcs_admin_js', 'emcsAdmin', [
                'copied'     => __('Copied!', 'embed-calendly-scheduling'),
                'copyFailed' => __('Press Ctrl+C to copy', 'embed-calendly-scheduling'),
                'linkUsed'   => __('Added above', 'embed-calendly-scheduling'),
            ]);
        }
    }

    wp_register_style(
        'emcs_style',
        EMCS_URL . 'assets/css/style.css',
        [],
        filemtime(EMCS_DIR . 'assets/css/style.css')
    );
}

add_action('wp_enqueue_scripts', 'emcs_calendly_scripts');
add_action('admin_enqueue_scripts', 'emcs_calendly_scripts');

function emcs_calendly_scripts()
{
    wp_register_style('emcs_calendly_css', EMCS_URL . 'assets/css/widget.css', [], filemtime(EMCS_DIR . 'assets/css/widget.css'));
    wp_register_script('emcs_calendly_js',  EMCS_URL . 'assets/js/widget.js', [], filemtime(EMCS_DIR . 'assets/js/widget.js'), true);
}

add_shortcode('calendly', array('EMCS_Shortcode', 'basic_embedder'));
add_shortcode('calendly_dynamic_embedder', array('EMCS_Shortcode', 'dynamic_embedder'));
add_action('admin_menu', 'EMCS_Event_Types_Dashboard::init');
add_action('admin_menu', 'EMCS_Customizer::init');
include_once(EMCS_INCLUDES . 'settings.php');
add_action('in_admin_header', 'EMCS_Admin::clear_unwanted_notices', 1000);
add_action('admin_post_emcs_sync_event_types', 'EMCS_Admin::sync_event_types_button_listener');
add_action('plugins_loaded', 'EMCS_Availability::init');
add_action('admin_init', 'EMCS_Promotions::init');
add_action('admin_menu', 'EMCS_Promotions::init_menu');
