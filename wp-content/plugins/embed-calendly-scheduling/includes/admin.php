<?php
// Exit if accessed directly
defined('ABSPATH') || exit;

class EMCS_Admin
{
    /**
     * Whether upgrade hints may be shown. EMC Pro turns this off via the emcs_promotions filter.
     */
    public static function show_pro_hints()
    {
        return (bool) apply_filters('emcs_promotions', true);
    }

    /**
     * Whether a Calendly API key (v2 or legacy v1) has been saved.
     */
    public static function has_api_key()
    {
        $options = get_option('emcs_settings');

        return is_array($options) && (!empty($options['emcs_v2api_key']) || !empty($options['emcs_v1api_key']));
    }

    /**
     * Shared header for EMC admin pages: brand bar, page title, one-line purpose and help links.
     */
    public static function page_header($title, $description = '')
    {
?>
        <div class="emcs-title">
            <img src="<?php echo esc_url(EMCS_URL . 'assets/img/emc-logo.svg') ?>" alt="<?php esc_attr_e('emc logo', 'embed-calendly-scheduling'); ?>" width="200px" />
        </div>
        <div class="emcs-subtitle emcs-page-header">
            <div class="emcs-page-heading">
                <h1><?php echo esc_html($title); ?></h1>
                <?php if ($description) : ?>
                    <p class="emcs-page-description"><?php echo wp_kses_post($description); ?></p>
                <?php endif; ?>
            </div>
            <div class="emcs-links">
                <a href="https://simpma.com/contact/?utm_source=plugin&utm_medium=menu" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Ask a Question', 'embed-calendly-scheduling'); ?></a> |
                <a href="https://simpma.com/emc/?utm_source=plugin&utm_medium=menu" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Watch Tutorial', 'embed-calendly-scheduling'); ?></a>
                <?php if (self::show_pro_hints()) : ?>
                    | <a href="https://simpma.com/emc/pricing/?utm_source=plugin&utm_medium=menu&utm_campaign=pro" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get Pro', 'embed-calendly-scheduling'); ?></a>
                <?php endif; ?>
            </div>
        </div>
    <?php
    }

    /**
     * A single, quiet upgrade hint tied to the feature it sits next to. Hidden when Pro is active.
     */
    public static function pro_hint($message, $utm_content)
    {
        if (!self::show_pro_hints()) {
            return;
        }

        $url = add_query_arg(
            array(
                'utm_source'   => 'plugin',
                'utm_medium'   => 'pro-hint',
                'utm_campaign' => 'pro',
                'utm_content'  => $utm_content,
            ),
            'https://simpma.com/emc/pricing/'
        );
    ?>
        <p class="emcs-pro-hint">
            <span class="emcs-pro-pill"><?php esc_html_e('Pro', 'embed-calendly-scheduling'); ?></span>
            <?php echo esc_html($message); ?>
            <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Learn more', 'embed-calendly-scheduling'); ?> &rarr;</a>
        </p>
<?php
    }

    public static function clear_unwanted_notices()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reading admin page slug.
        if (!isset($_GET['page'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reading admin page slug.
        $page = sanitize_text_field(wp_unslash($_GET['page']));

        $allowed_pages = [
            'emcs-customizer',
            'emcs-event-types',
            'emcs-settings',
            'emcp-analytics',
            'emcp-events',
            'emcs-licenses'
        ];

        if (in_array($page, $allowed_pages, true)) {
            remove_all_actions('admin_notices');
            remove_all_actions('all_admin_notices');
        }
    }

    public static function on_activation()
    {
        add_option('emcs_activation_time', strtotime('now'));
        add_option('emcs_display_greeting', 1);
        add_option('emcs_encryption_key', bin2hex(openssl_random_pseudo_bytes(10)));

        require_once(EMCS_EVENT_TYPES . 'event-types.php');
        EMCS_Event_Types::create_emcs_event_types_table();
    }

    public static function sync_event_types_button_listener()
    {
        if (
            !isset($_POST['_wpnonce']) ||
            !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['_wpnonce'])),
                'emcs_sync_event_types_action'
            )
        ) {
            wp_die('Invalid nonce');
        }

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'embed-calendly-scheduling'));
        }

        include_once(EMCS_EVENT_TYPES . 'event-types.php');
        $result = EMCS_Event_Types::sync_event_types();

        $redirect = isset($_POST['_wp_http_referer'])
            ? sanitize_text_field(wp_unslash($_POST['_wp_http_referer']))
            : admin_url('admin.php?page=emcs-event-types');

        // If sync returned a WP_Error, pass the error message via redirect
        if (is_wp_error($result)) {

            $error_message = $result->get_error_message();
            $error_data = $result->get_error_data();
            $http_code = is_array($error_data) && isset($error_data['http_code']) ? $error_data['http_code'] : '';

            $redirect = add_query_arg(
                array(
                    'emcs_sync_error' => '1',
                    'emcs_error_msg'  => rawurlencode($error_message),
                ),
                $redirect
            );

            if ($http_code) {
                $redirect = add_query_arg('emcs_error_code', $http_code, $redirect);
            }
        }

        wp_safe_redirect($redirect);
        exit;
    }
}
