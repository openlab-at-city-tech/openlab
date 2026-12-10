<?php
// Exit if accessed directly
defined('ABSPATH') || exit;

class EMCS_Event_Types_Dashboard
{

    public static function init()
    {
        add_menu_page(
            __('EMC Scheduling Manager', 'embed-calendly-scheduling'),
            __('EMC', 'embed-calendly-scheduling'),
            'manage_options',
            'emcs-event-types',
            'EMCS_Event_Types_Dashboard::emcs_event_list_html',
            'dashicons-calendar-alt',
            30
        );

        add_submenu_page(
            'emcs-event-types',
            __('Embed Calendly - EMC', 'embed-calendly-scheduling'),
            __('Embed Calendly', 'embed-calendly-scheduling'),
            'manage_options',
            'emcs-event-types',
            'EMCS_Event_Types_Dashboard::emcs_event_list_html'
        );
    }


    /**
     * Placeholder link shown in the shortcodes until the user enters their own.
     */
    const PLACEHOLDER_URL = 'https://calendly.com/your-name/30min';

    public static function emcs_event_list_html()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        include_once(EMCS_EVENT_TYPES . 'event-types.php');

        $has_key = EMCS_Admin::has_api_key();
        $events = $has_key ? EMCS_Event_Types::get_event_types() : [];
        $events = is_array($events) ? $events : [];

        $first_url = '';
        foreach ($events as $event) {
            if (!empty($event->url)) {
                $first_url = $event->url;
                break;
            }
        }

        EMCS_Admin::page_header(
            __('Embed Calendly', 'embed-calendly-scheduling'),
            __('Add Calendly to any page with a shortcode.', 'embed-calendly-scheduling')
        );
?>
        <div class="emcs-wrapper emcs-embed-page">
            <?php
            self::display_greeting();
            self::display_greeting_listener();
            self::display_sync_error();
            self::connection_bar($has_key, $events);
            ?>

            <ol class="emcs-steps">
                <li><?php esc_html_e('Paste your Calendly link', 'embed-calendly-scheduling'); ?></li>
                <li><?php esc_html_e('Copy a shortcode', 'embed-calendly-scheduling'); ?></li>
                <li>
                    <?php
                    printf(
                        /* translators: %s: name of the WordPress "Shortcode" block */
                        esc_html__('Paste it into any %s block and publish', 'embed-calendly-scheduling'),
                        '<strong>' . esc_html__('Page or Shortcode', 'embed-calendly-scheduling') . '</strong>'
                    );
                    ?>
                </li>
            </ol>

            <div class="emcs-card emcs-link-field">
                <label for="emcs-calendly-link"><?php esc_html_e('Your Calendly link', 'embed-calendly-scheduling'); ?></label>
                <input type="url" id="emcs-calendly-link" class="emcs-input" list="emcs-event-type-links"
                    value="<?php echo esc_attr($first_url); ?>"
                    placeholder="<?php echo esc_attr(self::PLACEHOLDER_URL); ?>"
                    data-placeholder="<?php echo esc_attr(self::PLACEHOLDER_URL); ?>" />
                <?php if (!empty($events)) : ?>
                    <datalist id="emcs-event-type-links">
                        <?php foreach ($events as $event) : ?>
                            <option value="<?php echo esc_attr($event->url); ?>"><?php echo esc_html($event->name); ?></option>
                        <?php endforeach; ?>
                    </datalist>
                <?php endif; ?>
                <p class="emcs-help">
                    <?php
                    if (!empty($events)) {
                        esc_html_e('Pick an event type below, or paste any Calendly link.', 'embed-calendly-scheduling');
                    } else {
                        esc_html_e('In Calendly, click "Copy link" on any event type.', 'embed-calendly-scheduling');
                    }
                    ?>
                </p>
            </div>

            <h2 class="emcs-section-title"><?php esc_html_e('Choose How Visitors Book', 'embed-calendly-scheduling'); ?></h2>
            <div class="emcs-embed-grid">
                <?php
                $url = $first_url ? $first_url : self::PLACEHOLDER_URL;

                self::embed_option_card(
                    'inline',
                    __('Inline embed', 'embed-calendly-scheduling'),
                    __('Your calendar, right on the page.', 'embed-calendly-scheduling'),
                    __('Best for: booking and contact pages.', 'embed-calendly-scheduling'),
                    sprintf('[calendly url="%s" type="1" form_height="700px"]', $url)
                );

                self::embed_option_card(
                    'button',
                    __('Popup button', 'embed-calendly-scheduling'),
                    __('A button that opens your calendar in a popup.', 'embed-calendly-scheduling'),
                    __('Best for: landing pages and headers.', 'embed-calendly-scheduling'),
                    sprintf('[calendly url="%s" type="2" text="Book a call"]', $url),
                    true
                );

                self::embed_option_card(
                    'text',
                    __('Popup text link', 'embed-calendly-scheduling'),
                    __('A text link that opens your calendar in a popup.', 'embed-calendly-scheduling'),
                    __('Best for: blog posts and FAQs.', 'embed-calendly-scheduling'),
                    sprintf('[calendly url="%s" type="3" text="Schedule a call with me"]', $url)
                );
                ?>
            </div>
            <p class="emcs-help emcs-grid-footnote">
                <a href="<?php echo esc_url(self::customizer_url()); ?>">
                    <?php
                    if (EMCS_Admin::show_pro_hints()) {
                        esc_html_e('Want it to match your brand? Design it visually', 'embed-calendly-scheduling');
                    } else {
                        esc_html_e('Style it in the Advanced Customizer', 'embed-calendly-scheduling');
                    }
                    ?> &rarr;</a>
            </p>

            <?php
            /**
             * Fires after the embed option cards on the Embed Calendly page.
             */
            do_action('emcs_embed_page_after_embed_options', $events);

            self::event_types_section($has_key, $events);
            self::more_options_section($has_key, $events);
            ?>
        </div>
    <?php
    }

    /**
     * Status of the Calendly connection, with the next action to take.
     */
    private static function connection_bar($has_key, $events)
    {
        $connection = get_option('emcs_connection');
        $settings_url = admin_url('admin.php?page=emcs-settings');
    ?>
        <div class="emcs-connection <?php echo $has_key ? 'emcs-connection-on' : 'emcs-connection-off'; ?>">
            <span class="emcs-connection-dot" aria-hidden="true"></span>
            <div class="emcs-connection-text">
                <?php if ($has_key) : ?>
                    <strong>
                        <?php
                        if (is_array($connection) && !empty($connection['name']) && 'connected' === $connection['status']) {
                            /* translators: %s: Calendly account name */
                            printf(esc_html__('Connected to Calendly as %s', 'embed-calendly-scheduling'), esc_html($connection['name']));
                        } else {
                            esc_html_e('Calendly api key detected', 'embed-calendly-scheduling');
                        }
                        ?>
                    </strong>
                    &middot;
                    <?php
                    /* translators: %d: number of event types */
                    printf(esc_html(_n('%d event type', '%d event types', count($events), 'embed-calendly-scheduling')), count($events));
                    ?>
                <?php else : ?>
                    <strong><?php esc_html_e('Calendly account not connected', 'embed-calendly-scheduling'); ?></strong>
                    &middot;
                    <?php esc_html_e('Optional. Shortcodes work without it.', 'embed-calendly-scheduling'); ?>
                <?php endif; ?>
            </div>
            <div class="emcs-connection-action">
                <?php if ($has_key) : ?>
                    <?php self::sync_button(); ?>
                <?php else : ?>
                    <a class="button" href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Connect Calendly', 'embed-calendly-scheduling'); ?></a>
                <?php endif; ?>
            </div>
        </div>
    <?php
    }

    private static function sync_button()
    {
    ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="POST" class="emcs-sync-form">
            <input type="hidden" name="action" value="emcs_sync_event_types">
            <?php wp_nonce_field('emcs_sync_event_types_action', '_wpnonce', true, true); ?>
            <button type="submit" name="emcs_sync_event_types" class="button emcs-sync-button" title="<?php esc_attr_e('Fetch the latest event types from Calendly', 'embed-calendly-scheduling'); ?>">
                <span class="dashicons dashicons-update-alt emcs-dashicon" aria-hidden="true"></span>
                <?php esc_html_e('Sync event types', 'embed-calendly-scheduling'); ?>
            </button>
        </form>
    <?php
    }

    /**
     * One embed style: a sketch of how it looks, when to use it, and its shortcode.
     */
    private static function embed_option_card($id, $title, $description, $best_for, $shortcode, $floating_toggle = false)
    {
        $field_id = 'emcs-shortcode-' . $id;
    ?>
        <div class="emcs-card emcs-embed-option" data-embed="<?php echo esc_attr($id); ?>">
            <div class="emcs-embed-sketch emcs-sketch-<?php echo esc_attr($id); ?>" aria-hidden="true">
                <span class="emcs-sketch-line"></span>
                <span class="emcs-sketch-line emcs-sketch-line-short"></span>
                <?php if ('inline' === $id) : ?>
                    <span class="emcs-sketch-calendar"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
                <?php elseif ('button' === $id) : ?>
                    <span class="emcs-sketch-button"></span>
                    <span class="emcs-sketch-badge"></span>
                <?php else : ?>
                    <span class="emcs-sketch-line"></span>
                    <span class="emcs-sketch-line emcs-sketch-link"></span>
                    <span class="emcs-sketch-line emcs-sketch-line-short"></span>
                <?php endif; ?>
            </div>
            <h3><?php echo esc_html($title); ?></h3>
            <p><?php echo esc_html($description); ?></p>
            <p class="emcs-best-for"><?php echo esc_html($best_for); ?></p>
            <?php if ($floating_toggle) : ?>
                <label class="emcs-toggle">
                    <input type="checkbox" class="emcs-floating-toggle" />
                    <?php esc_html_e('Float in the bottom corner', 'embed-calendly-scheduling'); ?>
                </label>
            <?php endif; ?>
            <label class="screen-reader-text" for="<?php echo esc_attr($field_id); ?>">
                <?php
                /* translators: %s: embed style name */
                printf(esc_html__('%s shortcode', 'embed-calendly-scheduling'), esc_html($title));
                ?>
            </label>
            <div class="emcs-copy-group">
                <textarea id="<?php echo esc_attr($field_id); ?>" class="emcs-shortcode" rows="3" readonly data-template="<?php echo esc_attr($shortcode); ?>"><?php echo esc_textarea($shortcode); ?></textarea>
                <button type="button" class="button button-primary emcs-copy" data-copy-target="<?php echo esc_attr($field_id); ?>"><?php esc_html_e('Copy shortcode', 'embed-calendly-scheduling'); ?></button>
            </div>
        </div>
    <?php
    }

    /**
     * Synced event types and their links, or why connecting is worth it.
     */
    private static function event_types_section($has_key, $events)
    {
    ?>
        <div class="emcs-section">
            <h2 class="emcs-section-title"><?php esc_html_e('Your Event Types', 'embed-calendly-scheduling'); ?></h2>

            <?php if (!empty($events)) : ?>
                <p class="emcs-help">
                    <?php esc_html_e('Click "Use this link" to put an event type into the shortcodes above, or copy its link into any shortcode\'s url="...".', 'embed-calendly-scheduling'); ?>
                </p>
                <ul class="emcs-card emcs-event-list">
                    <?php foreach ($events as $event) :
                        $is_active = !empty($event->status) && '0' !== (string) $event->status;
                        $link_id = 'emcs-event-link-' . absint($event->id);
                    ?>
                        <li class="emcs-event">
                            <div class="emcs-event-main">
                                <span class="emcs-event-name"><?php echo esc_html($event->name); ?></span>
                                <span class="emcs-badge <?php echo $is_active ? 'emcs-badge-active' : 'emcs-badge-inactive'; ?>">
                                    <?php echo $is_active ? esc_html__('Active', 'embed-calendly-scheduling') : esc_html__('Inactive', 'embed-calendly-scheduling'); ?>
                                </span>
                                <code id="<?php echo esc_attr($link_id); ?>" class="emcs-event-url"><?php echo esc_html($event->url); ?></code>
                            </div>
                            <div class="emcs-event-actions">
                                <button type="button" class="button emcs-copy" data-copy-target="<?php echo esc_attr($link_id); ?>"><?php esc_html_e('Copy link', 'embed-calendly-scheduling'); ?></button>
                                <button type="button" class="button button-primary emcs-use-link" data-url="<?php echo esc_attr($event->url); ?>"><?php esc_html_e('Use this link', 'embed-calendly-scheduling'); ?></button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count(array_filter($events, function ($event) {
                    return empty($event->status) || '0' === (string) $event->status;
                }))) : ?>
                    <p class="emcs-help"><?php esc_html_e('Inactive event types can\'t be booked until you turn them on in Calendly.', 'embed-calendly-scheduling'); ?></p>
                <?php endif; ?>
                <?php EMCS_Admin::pro_hint(__('See which pages bring you bookings.', 'embed-calendly-scheduling'), 'event-types'); ?>

            <?php elseif ($has_key) : ?>
                <div class="emcs-card emcs-empty">
                    <p><strong><?php esc_html_e('No event types found yet.', 'embed-calendly-scheduling'); ?></strong></p>
                    <p><?php esc_html_e('Create or turn on an event type in Calendly, then click "Sync event types".', 'embed-calendly-scheduling'); ?></p>
                </div>

            <?php else : ?>
                <div class="emcs-card emcs-empty">
                    <p><strong><?php esc_html_e('Connect Calendly to list your event types here', 'embed-calendly-scheduling'); ?></strong></p>
                    <ul class="emcs-checklist">
                        <li><?php esc_html_e('Add event types to shortcodes in one click', 'embed-calendly-scheduling'); ?></li>
                        <li><?php esc_html_e('Let visitors switch between event types', 'embed-calendly-scheduling'); ?></li>
                        <li><?php esc_html_e('Show your weekly availability', 'embed-calendly-scheduling'); ?></li>
                    </ul>
                    <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=emcs-settings')); ?>"><?php esc_html_e('Connect Calendly', 'embed-calendly-scheduling'); ?></a>
                    <span class="emcs-help"><?php esc_html_e('Takes about a minute.', 'embed-calendly-scheduling'); ?></span>
                </div>
            <?php endif; ?>
        </div>
    <?php
    }

    /**
     * Availability text and the dynamic embedder.
     */
    private static function more_options_section($has_key, $events)
    {
        $availability_shortcode = '[calendly_availability]';
        $dynamic_shortcode = '[calendly_dynamic_embedder form_height="700px"]';

        $preview = '';
        if ($has_key && class_exists('EMCS_Availability_Api') && class_exists('EMCS_Availability')) {
            $preview = EMCS_Availability::format_availability(EMCS_Availability_Api::get_availability());
        }
    ?>
        <div class="emcs-section">
            <h2 class="emcs-section-title"><?php esc_html_e('More Ways To Show Your Calendar', 'embed-calendly-scheduling'); ?></h2>
            <div class="emcs-more-grid">

                <div class="emcs-card emcs-more-option">
                    <h3><?php esc_html_e('Show your availability', 'embed-calendly-scheduling'); ?></h3>
                    <p><?php esc_html_e('Show your weekly hours as text. Updates from Calendly automatically.', 'embed-calendly-scheduling'); ?></p>

                    <div class="emcs-preview">
                        <span class="emcs-preview-label">
                            <?php echo $preview ? esc_html__('Preview from your Calendly', 'embed-calendly-scheduling') : esc_html__('Example', 'embed-calendly-scheduling'); ?>
                        </span>
                        <span class="emcs-preview-text">
                            <?php echo $preview ? esc_html($preview) : esc_html__('Monday(9am-5pm), Tuesday(9am-5pm), Wednesday(1pm-6pm)', 'embed-calendly-scheduling'); ?>
                        </span>
                    </div>

                    <div class="emcs-copy-group">
                        <textarea id="emcs-shortcode-availability" class="emcs-shortcode" rows="1" readonly><?php echo esc_textarea($availability_shortcode); ?></textarea>
                        <button type="button" class="button button-primary emcs-copy" data-copy-target="emcs-shortcode-availability"><?php esc_html_e('Copy shortcode', 'embed-calendly-scheduling'); ?></button>
                    </div>
                    <?php if (!$has_key) : ?>
                        <p class="emcs-help"><?php esc_html_e('Requires a connected Calendly account.', 'embed-calendly-scheduling'); ?></p>
                    <?php endif; ?>
                    <?php EMCS_Admin::pro_hint(__('Add "Only 3 slots left" badges.', 'embed-calendly-scheduling'), 'availability'); ?>
                </div>

                <div class="emcs-card emcs-more-option">
                    <h3><?php esc_html_e('Let visitors pick an event type', 'embed-calendly-scheduling'); ?></h3>
                    <p><?php esc_html_e('One calendar with a button for each event type.', 'embed-calendly-scheduling'); ?></p>

                    <div class="emcs-copy-group">
                        <textarea id="emcs-shortcode-dynamic" class="emcs-shortcode" rows="1" readonly><?php echo esc_textarea($dynamic_shortcode); ?></textarea>
                        <button type="button" class="button button-primary emcs-copy" data-copy-target="emcs-shortcode-dynamic"><?php esc_html_e('Copy shortcode', 'embed-calendly-scheduling'); ?></button>
                    </div>
                    <p class="emcs-help">
                        <?php
                        if (count($events) > 1) {
                            /* translators: %d: number of event types */
                            printf(esc_html__('Your %d synced event types will appear as buttons.', 'embed-calendly-scheduling'), count($events));
                        } else {
                            esc_html_e('Requires a connected account with 2 or more event types.', 'embed-calendly-scheduling');
                        }
                        ?>
                    </p>
                    <?php EMCS_Admin::pro_hint(__('Styled tabs in your brand colors.', 'embed-calendly-scheduling'), 'dynamic-embedder'); ?>
                </div>

            </div>
        </div>
    <?php
    }

    /**
     * The customizer page: Pro's advanced customizer when available, otherwise the free options reference.
     */
    public static function customizer_url()
    {
        if (class_exists('\EMCP\Modules\Customizer\Customizer')) {
            return admin_url('admin.php?page=emcp-customizer');
        }

        return admin_url('admin.php?page=emcs-customizer');
    }

        private static function display_greeting_listener()
        {
            if (!isset($_GET['emcs_display_greeting'])) {
                return;
            }

            if (
                !isset($_GET['_wpnonce']) ||
                !wp_verify_nonce(
                    sanitize_text_field(wp_unslash($_GET['_wpnonce'])),
                    'emcs_display_greeting_action'
                )
            ) {
                return;
            }

            $display_greeting = sanitize_text_field(wp_unslash($_GET['emcs_display_greeting']));

            if ($display_greeting === '0') {

                update_option('emcs_display_greeting', 0);

                wp_safe_redirect(remove_query_arg(array('emcs_display_greeting', '_wpnonce')));
                exit;
            }
        }

        private static function display_sync_error()
        {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if (!isset($_GET['emcs_sync_error'])) {
                return;
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $error_msg = isset($_GET['emcs_error_msg']) ? sanitize_text_field(wp_unslash($_GET['emcs_error_msg'])) : '';

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $error_code = isset($_GET['emcs_error_code']) ? sanitize_text_field(wp_unslash($_GET['emcs_error_code'])) : '';

            $message = '';

            if ($error_code) {
                $message = sprintf(
                    /* translators: %1$d HTTP error code, %2$s error message */
                    __('Calendly sync failed (HTTP %1$d): %2$s', 'embed-calendly-scheduling'),
                    (int) $error_code,
                    $error_msg
                );
            } elseif ($error_msg) {
                $message = sprintf(
                    /* translators: %s error message */
                    __('Calendly sync failed: %s', 'embed-calendly-scheduling'),
                    $error_msg
                );
            } else {
                $message = __('Calendly sync failed. Please check your API key and try again.', 'embed-calendly-scheduling');
            }

            // Remove the query args from the URL so the notice doesn't persist
            $clean_url = remove_query_arg(array('emcs_sync_error', 'emcs_error_msg', 'emcs_error_code'));
    ?>
    <div class="emcs-sync-error notice notice-error is-dismissible">
        <p><?php echo esc_html($message); ?></p>
        <p class="emcs-sync-error-hint"><?php esc_html_e('Check your API key in Settings and ensure your Calendly account is active.', 'embed-calendly-scheduling'); ?></p>
    </div>
    <script>
        (function() {
            var cleanUrl = <?php echo json_encode($clean_url); ?>;
            if (window.location.search.indexOf('emcs_sync_error') !== -1 && cleanUrl) {
                window.history.replaceState({}, document.title, cleanUrl);
            }
        })();
    </script>
<?php
        }

        private static function display_greeting()
        {
            $option = get_option('emcs_display_greeting');

            if ($option) {

                if (isset($_GET['emcs_display_greeting'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    $display_greeting = sanitize_text_field(wp_unslash($_GET['emcs_display_greeting'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

                    if ($display_greeting === '0') {
                        return;
                    }
                }

                self::display_greeting_html();
            }
        }

        private static function display_greeting_html()
        {

            $dismiss_notice_url = wp_nonce_url(
                add_query_arg(
                    array(
                        'page' => 'emcs-event-types',
                        'emcs_display_greeting' => '0',
                    ),
                    admin_url('admin.php')
                ),
                'emcs_display_greeting_action'
            );
?>
    <div class="emcs-dashboard-greeting">
        <?php esc_html_e('Thanks for using EMC! How\'s your experience?', 'embed-calendly-scheduling'); ?>
        <div class="emcs-greeting-right">
            <a href="https://wordpress.org/support/plugin/embed-calendly-scheduling/reviews/#new-post" target="_blank"><?php esc_html_e('Leave a review', 'embed-calendly-scheduling'); ?></a> |
            <a href="<?php echo esc_url($dismiss_notice_url); ?>" class="emcs-greeting-dismiss"><?php esc_html_e('Dismiss', 'embed-calendly-scheduling'); ?></a>
        </div>
    </div>
<?php
        }
    }
