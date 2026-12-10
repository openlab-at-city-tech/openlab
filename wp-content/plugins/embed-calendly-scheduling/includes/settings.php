<?php

// Exit if accessed directly
defined('ABSPATH') || exit;

add_action('admin_init', 'emcs_settings_init');

function emcs_settings_init()
{
    register_setting('emcs', 'emcs_settings', ['sanitize_callback' => 'emcs_sanitize_input']);

    add_settings_section(
        'emcs_api_section',
        __('Connect your Calendly account', 'embed-calendly-scheduling'),
        'emcs_api_section_cb',
        'emcs'
    );

    add_settings_field(
        'emcs_v2api_field',
        __('Personal access token', 'embed-calendly-scheduling'),
        'emcs_v2api_field_cb',
        'emcs',
        'emcs_api_section',
        array(
            'label_for' => 'emcs_v2api_key'
        )
    );

    // The v1 API is retired by Calendly. Only show the field to sites that already saved a v1 key.
    $options = get_option('emcs_settings');

    if (!empty($options['emcs_v1api_key'])) {
        add_settings_field(
            'emcs_v1api_field',
            __('Legacy API key (v1)', 'embed-calendly-scheduling'),
            'emcs_api_field_cb',
            'emcs',
            'emcs_api_section',
            array(
                'label_for' => 'emcs_v1api_key'
            )
        );
    }
}

function emcs_api_section_cb()
{
    $connection = get_option('emcs_connection');
    $is_connected = is_array($connection) && isset($connection['status']) && 'connected' === $connection['status']
        && class_exists('EMCS_Admin') && EMCS_Admin::has_api_key();

    if ($is_connected) {
        echo '<details class="emcs-settings-intro"><summary>' . esc_html__('How to replace your token', 'embed-calendly-scheduling') . '</summary>';
    } else {
        echo '<div class="emcs-settings-intro">';
    }
?>

    <p><strong><?php esc_html_e('Get your personal access token:', 'embed-calendly-scheduling'); ?></strong></p>
    <ol class="emcs-numbered">
        <li>
            <?php
            /* translators: %1$s opens a link tag, %2$s closes a link tag */
            printf(esc_html__('In Calendly, open %1$sIntegrations &rarr; API and webhooks%2$s.', 'embed-calendly-scheduling'), '<a href="https://calendly.com/integrations/api_webhooks" target="_blank" rel="noopener noreferrer">', '</a>');
            ?>
        </li>
        <li><?php esc_html_e('Generate a personal access token. If asked for permissions, allow read access.', 'embed-calendly-scheduling'); ?></li>
        <li><?php esc_html_e('Paste it below and click "Save Settings".', 'embed-calendly-scheduling'); ?></li>
    </ol>
<?php
    echo $is_connected ? '</details>' : '</div>';
}

function emcs_v2api_field_cb($args)
{
    $options = get_option('emcs_settings');
    $is_saved = !empty($options[$args['label_for']]);
?>
    <div class="form-row">
        <div class="form-group col-md-8">
            <input type="password" autocomplete="off" id="<?php echo esc_attr($args['label_for']); ?>" name="emcs_settings[<?php echo esc_attr($args['label_for']); ?>]" placeholder="<?php echo $is_saved ? esc_attr__('Saved. Paste a new token to replace it.', 'embed-calendly-scheduling') : esc_attr__('Paste your Calendly personal access token', 'embed-calendly-scheduling'); ?>" class="form-control" />
            <p id="<?php echo esc_attr($args['label_for']); ?>_description" class="emcs-help">
                <?php esc_html_e('Stored encrypted. Leave blank to keep the current token.', 'embed-calendly-scheduling'); ?>
            </p>
        </div>
    </div>
<?php
}


function emcs_api_field_cb($args)
{
    $options = get_option('emcs_settings');
?>
    <div class="form-row">
        <div class="form-group col-md-8">
            <input type="password" autocomplete="off" id="<?php echo esc_attr($args['label_for']); ?>" name="emcs_settings[<?php echo esc_attr($args['label_for']); ?>]" placeholder="<?php echo !empty($options[$args['label_for']]) ? '*****************' : ''; ?>" class="form-control" />
            <p id="<?php echo esc_attr($args['label_for']); ?>_description" class="emcs-help">
                <?php esc_html_e('Calendly has retired v1 keys. Add a personal access token above instead.', 'embed-calendly-scheduling'); ?>
            </p>
        </div>
    </div>
    <?php
}

add_action('admin_menu', 'emcs_settings_page');

function emcs_settings_page()
{
    add_submenu_page(
        'emcs-event-types',
        __('EMC - Settings', 'embed-calendly-scheduling'),
        __('Settings', 'embed-calendly-scheduling'),
        'manage_options',
        'emcs-settings',
        'emcs_settings_page_html'
    );
}

/**
 * Connection result box shown at the top of the settings form.
 */
function emcs_connection_status_html()
{
    $connection = get_option('emcs_connection');
    $has_key = class_exists('EMCS_Admin') ? EMCS_Admin::has_api_key() : false;
    $embed_url = admin_url('admin.php?page=emcs-event-types');

    if (!$has_key) {
    ?>
        <div class="emcs-connection emcs-connection-off">
            <span class="emcs-connection-dot" aria-hidden="true"></span>
            <div class="emcs-connection-text">
                <strong><?php esc_html_e('Not connected', 'embed-calendly-scheduling'); ?></strong>
            </div>
        </div>
    <?php
        return;
    }

    if (is_array($connection) && isset($connection['status']) && 'error' === $connection['status']) {
    ?>
        <div class="emcs-connection emcs-connection-error">
            <span class="emcs-connection-dot" aria-hidden="true"></span>
            <div class="emcs-connection-text">
                <strong><?php esc_html_e('Calendly couldn\'t verify this token', 'embed-calendly-scheduling'); ?></strong>
                <?php if (!empty($connection['message'])) : ?>
                    &middot; <?php echo esc_html($connection['message']); ?>
                <?php endif; ?>
                <br>
                <span class="emcs-help"><?php esc_html_e('Paste the full token again, or create a new one in Calendly.', 'embed-calendly-scheduling'); ?></span>
            </div>
        </div>
    <?php
        return;
    }
    ?>
    <div class="emcs-connection emcs-connection-on">
        <span class="emcs-connection-dot" aria-hidden="true"></span>
        <div class="emcs-connection-text">
            <strong>
                <?php
                if (is_array($connection) && !empty($connection['name'])) {
                    /* translators: %s: Calendly account name */
                    printf(esc_html__('Connected as %s', 'embed-calendly-scheduling'), esc_html($connection['name']));

                    if (!empty($connection['email'])) {
                        echo ' (' . esc_html($connection['email']) . ')';
                    }
                } else {
                    esc_html_e('Calendly api key detected', 'embed-calendly-scheduling');
                }
                ?>
            </strong>
            <?php if (is_array($connection) && isset($connection['event_types'])) : ?>
                &middot;
                <?php
                /* translators: %d: number of event types */
                printf(esc_html(_n('%d event type imported', '%d event types imported', (int) $connection['event_types'], 'embed-calendly-scheduling')), (int) $connection['event_types']);
                ?>
            <?php endif; ?>
        </div>
        <div class="emcs-connection-action">
            <a class="button button-primary" href="<?php echo esc_url($embed_url); ?>"><?php esc_html_e('Get your shortcodes', 'embed-calendly-scheduling'); ?> &rarr;</a>
        </div>
    </div>
<?php
}

function emcs_settings_page_html()
{
    // Show the settings page to only admins
    if (!current_user_can('manage_options')) {
        return;
    }

    // set encryption key if it's not already done
    $encryption_key = get_option('emcs_encryption_key');

    if (!$encryption_key || empty($encryption_key)) {
        add_option('emcs_encryption_key', bin2hex(openssl_random_pseudo_bytes(10)));
    }

    // settings-updated is generated by the WordPress Settings API.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $settings_updated = isset($_GET['settings-updated'])

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        ? sanitize_text_field(wp_unslash($_GET['settings-updated']))
        : '';

    if (!empty($settings_updated)) {
        add_settings_error(
            'emcs_messages',
            'emcs_message',
            __('Settings Saved', 'embed-calendly-scheduling'),
            'updated'
        );
    }

    EMCS_Admin::page_header(
        __('Settings', 'embed-calendly-scheduling'),
        __('Connect Calendly to list your event types and show your availability.', 'embed-calendly-scheduling')
    );
?>
    <?php settings_errors('emcs_messages'); ?>
    <div class="sc-wrapper emcs-settings-page">
        <div class="sc-container">
            <div class="row emcs-settings-form">
                <div class="col-md-9">
                    <?php emcs_connection_status_html(); ?>
                    <form action="options.php" method="post">
                        <?php
                        settings_fields('emcs');
                        do_settings_sections('emcs');
                        submit_button(__('Save Settings', 'embed-calendly-scheduling'));
                        ?>
                    </form>
                </div>
                <div class="col-md-3">
                    <div class="emcs-card emcs-sidebar-card">
                        <h2><?php esc_html_e('Need help?', 'embed-calendly-scheduling'); ?></h2>
                        <p>
                            <?php
                            /* translators: %1$s & %2$s opens a link tag, %3$s closes a link tag */
                            printf(wp_kses_post(__('Create a %1$ssupport ticket%3$s, or ask in the %2$sWordPress.org support forum%3$s.', 'embed-calendly-scheduling')), '<a href="https://simpma.com/contact/" target="_blank" rel="noopener noreferrer">', '<a href="https://wordpress.org/support/plugin/embed-calendly-scheduling/" target="_blank" rel="noopener noreferrer">', '</a>');
                            ?>
                        </p>
                    </div>
                    <div class="emcs-card emcs-sidebar-card">
                        <h2><?php esc_html_e('Is EMC saving you time?', 'embed-calendly-scheduling'); ?></h2>
                        <p>
                            <?php
                            /* translators: %1$s opens a link tag, %2$s closes a link tag */
                            printf(wp_kses_post(__('A quick %1$sreview on WordPress.org%2$s helps others find it, and helps us decide what to improve next.', 'embed-calendly-scheduling')), '<a href="https://wordpress.org/support/plugin/embed-calendly-scheduling/reviews/#new-post" target="_blank" rel="noopener noreferrer">', '</a>');
                            ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php
}

/**
 * After the API key changes: verify it, import event types and remember the result,
 * so the user lands on a working Embed Calendly page without pressing Sync.
 */
add_action('update_option_emcs_settings', 'emcs_settings_updated', 10, 2);
add_action('add_option_emcs_settings', 'emcs_settings_added', 10, 2);

function emcs_settings_added($option, $value)
{
    emcs_settings_updated(array(), $value);
}

function emcs_settings_updated($old_value, $new_value)
{
    $old_value = is_array($old_value) ? $old_value : array();
    $new_value = is_array($new_value) ? $new_value : array();

    $key_changed = false;

    foreach (array('emcs_v2api_key', 'emcs_v1api_key') as $field) {
        $old = isset($old_value[$field]) ? $old_value[$field] : '';
        $new = isset($new_value[$field]) ? $new_value[$field] : '';

        if ($old !== $new) {
            $key_changed = true;
        }
    }

    if (!$key_changed) {
        return;
    }

    emcs_refresh_connection($new_value);
}

function emcs_refresh_connection($settings)
{
    if (class_exists('EMCS_Availability_Api')) {
        EMCS_Availability_Api::clear_cache();
    }

    if (!empty($settings['emcs_v2api_key'])) {
        $version = 'v2';
        $encrypted = $settings['emcs_v2api_key'];
    } elseif (!empty($settings['emcs_v1api_key'])) {
        $version = 'v1';
        $encrypted = $settings['emcs_v1api_key'];
    } else {
        delete_option('emcs_connection');
        return;
    }

    include_once(EMCS_INCLUDES . 'api.php');

    $api = new EMCS_API($version, emcs_decrypt_key($encrypted));
    $account = $api->verify_connection();

    if (is_wp_error($account)) {

        update_option('emcs_connection', array(
            'status'  => 'error',
            'message' => $account->get_error_message(),
            'checked' => time(),
        ), false);

        return;
    }

    include_once(EMCS_EVENT_TYPES . 'event-types.php');

    EMCS_Event_Types::sync_event_types();
    $events = EMCS_Event_Types::get_event_types();

    update_option('emcs_connection', array(
        'status'      => 'connected',
        'name'        => $account['name'],
        'email'       => $account['email'],
        'event_types' => is_array($events) ? count($events) : 0,
        'checked'     => time(),
    ), false);
}

function emcs_sanitize_input($inputs)
{
    $options = get_option('emcs_settings');
    $options = is_array($options) ? $options : array();
    $inputs = is_array($inputs) ? $inputs : array();
    $key_fields = [
        'emcs_v1api_key',
        'emcs_v2api_key',
        'emcp_license_key'
    ];
    $pro_reminder_email_template_field = 'emcp_email_reminder_template';
    $sanitized_input = [];

    // WordPress runs this callback twice when the option is first created (update_option falls through to add_option).
    // Remember what we encrypted so the second pass doesn't encrypt it again.
    static $encrypted_values = [];

    // Keep saved keys whose fields aren't on the form (e.g. the hidden legacy v1 key, or the Pro license key while Pro is inactive).
    foreach ($key_fields as $key_field) {
        if (!array_key_exists($key_field, $inputs) && !empty($options[$key_field])) {
            $sanitized_input[$key_field] = $options[$key_field];
        }
    }

    foreach ($inputs as $input_key => $input_value) {

        if (empty($input_value) && isset($options[$input_key])) {

            $sanitized_input[$input_key] = $options[$input_key];
        } else {

            if (!empty($input_value)) {

                // we preserve limited set of html tags for the reminder email template field
                if ($input_key === $pro_reminder_email_template_field) {
                    $input_value = trim(wp_kses_post($input_value));
                } else {
                    $input_value = sanitize_text_field(wp_unslash($input_value));
                }

                // only perform encryption on fields that store keys
                if (in_array($input_key, $key_fields)) {
                    if (in_array($input_value, $encrypted_values, true)) {
                        $sanitized_input[$input_key] = $input_value;
                    } else {
                        $input_value = str_replace(' ', '', $input_value);
                        $sanitized_input[$input_key] = emcs_encrypt_key($input_value);
                        $encrypted_values[] = $sanitized_input[$input_key];
                    }
                } else {
                    $sanitized_input[$input_key] = $input_value;
                }
            } else {
                $sanitized_input[$input_key] = false;
            }
        }
    }

    return $sanitized_input;
}

function emcs_encrypt_key($api_key)
{
    $encryption_key = get_option('emcs_encryption_key');

    if (in_array(EMCS_CIPHER, openssl_get_cipher_methods()) && !empty($encryption_key)) {

        $encryption_key_iv = substr($encryption_key, 0, 16);

        return base64_encode(openssl_encrypt($api_key, EMCS_CIPHER, $encryption_key, 0, $encryption_key_iv));
    }

    return false;
}

function emcs_decrypt_key($api_key)
{
    $encryption_key = get_option('emcs_encryption_key');

    if (in_array(EMCS_CIPHER, openssl_get_cipher_methods()) && !empty($encryption_key)) {

        $encryption_key_iv = substr($encryption_key, 0, 16);

        return openssl_decrypt(base64_decode($api_key), EMCS_CIPHER, $encryption_key, 0, $encryption_key_iv);
    }

    return false;
}
