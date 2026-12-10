<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

function emcs_uninstall()
{
    global $wpdb;

    $table_name = $wpdb->prefix . 'emcs_event_types';

    // Table name is plugin-controlled and cannot use prepare placeholders
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
    $wpdb->query("DROP TABLE IF EXISTS `{$table_name}`");

    delete_option('emcs_settings');
    delete_option('emcs_activation_time');
    delete_option('emcs_stop_review_notice');
    delete_option('emcs_stop_newsletter_notice');
    delete_option('emcs_display_greeting');
    delete_option('emcs_encryption_key');
    delete_option('emcs_promotions');
    delete_option('emcs_stop_promotion_one');
    delete_option('emcs_stop_promotion_two');
    delete_option('emcs_promotion_two_delay');
    delete_option('emcs_promotion');
    delete_option('emcs_stop_promotions');
    delete_option('emcs_promotion_delay');
    delete_option('emcs_promotion_last_displayed');
    delete_option('emcs_ui_rebrand_notice');
    delete_option('emcs_connection');
    delete_transient('emcs_availability_cache');
    delete_transient('emcs_event_types_empty_fetch');
}

emcs_uninstall();
