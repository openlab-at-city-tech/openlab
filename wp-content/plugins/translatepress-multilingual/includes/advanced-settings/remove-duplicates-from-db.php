<?php

if ( !defined('ABSPATH' ) )
    exit();

add_filter( 'trp_register_advanced_settings', 'trp_register_remove_duplicate_entries_from_db', 530 );
function trp_register_remove_duplicate_entries_from_db( $settings_array ){
    $optimizations = array(
        'gettext_tables_optimization'    => array(
            'option_name'    => 'trp_updated_database_gettext_tables_optimization',
            'batch_task'     => 'trp_gettext_tables_optimization_330',
            'setting_name'   => 'pending_gettext_database_optimization',
            'label'          => esc_html__( 'Pending gettext database optimization', 'translatepress-multilingual' ),
            'failed_message' => esc_html__( 'TranslatePress gettext database optimization failed.', 'translatepress-multilingual' ),
            'start_message'  => __( 'TranslatePress needs to optimize its gettext database tables. Back up the database, then <a href="%s">start the optimization</a>.', 'translatepress-multilingual' ),
        ),
        'dictionary_tables_optimization' => array(
            'option_name'    => 'trp_updated_database_dictionary_tables_optimization',
            'batch_task'     => 'trp_dictionary_tables_optimization_343',
            'setting_name'   => 'pending_dictionary_database_optimization',
            'label'          => esc_html__( 'Pending dictionary database optimization', 'translatepress-multilingual' ),
            'failed_message' => esc_html__( 'TranslatePress dictionary database optimization failed.', 'translatepress-multilingual' ),
            'start_message'  => __( 'TranslatePress needs to remove duplicate strings from its dictionary database tables. Back up the database, then <a href="%s">start the optimization</a>.', 'translatepress-multilingual' ),
        ),
    );

    foreach ( $optimizations as $update_key => $optimization ) {
        $batch_status = get_option( $optimization['batch_task'], 'is not set' );

        if ( get_option( $optimization['option_name'], 'yes' ) !== 'no' || $batch_status === 'no' ) {
            continue;
        }

        if ( $batch_status === 'failed' ) {
            $action_urls = array();
            foreach ( array( 'retry', 'restart' ) as $batch_action ) {
                $action_urls[ $batch_action ] = wp_nonce_url(
                    add_query_arg(
                        array(
                            'page'             => 'trp_advanced_page',
                            'tab'              => 'troubleshooting',
                            'trp_batch_action' => $batch_action,
                            'trp_batch_task'   => $optimization['batch_task'],
                        ),
                        admin_url( 'admin.php' )
                    ),
                    'trp_batch_task_action_' . $optimization['batch_task']
                );
            }
            $description = $optimization['failed_message'] . ' <a href="' . esc_url( $action_urls['retry'] ) . '">' . esc_html__( 'Retry', 'translatepress-multilingual' ) . '</a> | <a href="' . esc_url( $action_urls['restart'] ) . '">' . esc_html__( 'Start over', 'translatepress-multilingual' ) . '</a>';
        } else {
            $action_url = wp_nonce_url(
                add_query_arg(
                    array(
                        'page'                            => 'trp_advanced_page',
                        'tab'                             => 'troubleshooting',
                        'trp_start_database_optimization' => $update_key,
                    ),
                    admin_url( 'admin.php' )
                ),
                'trp_start_database_optimization'
            );
            $description = sprintf( wp_kses( $optimization['start_message'], array( 'a' => array( 'href' => array() ) ) ), esc_url( $action_url ) );
        }

        $settings_array[] = array(
            'name'        => $optimization['setting_name'],
            'type'        => 'text',
            'label'       => $optimization['label'],
            'description' => $description,
            'id'          => 'debug',
            'container'   => 'debug',
        );
    }

    $settings_array[] = array(
        'name'          => 'remove_duplicate_entries_from_db',
        'type'          => 'text',
        'label'         => esc_html__( 'Optimize TranslatePress database tables', 'translatepress-multilingual' ),
        'description'   => wp_kses_post( sprintf( __( '<a href="%s">Click here</a> to access the database optimization tool.', 'translatepress-multilingual' ), admin_url('admin.php?page=trp_remove_duplicate_rows') ) ) . '<br>' . esc_html__('It helps remove possible duplicate translations, clear unnecessary data and repair possible metadata issues.','translatepress-multilingual') . '<br>' . wp_kses_post(sprintf( __( '<a href="%s" target="_blank">Here</a> you can observe the last 5 SQL errors relevant to TranslatePress if they exist.', 'translatepress-multilingual' ), admin_url('admin.php?page=trp_error_manager') ) ),
        'id'            => 'debug',
        'container'     => 'debug'
    );
    return $settings_array;
}
