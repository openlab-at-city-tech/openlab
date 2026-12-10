<?php
// Exit if accessed directly
defined('ABSPATH') || exit;

class EMCS_Customizer
{
    public static function init()
    {
        add_submenu_page(
            'emcs-event-types',
            __('Customize Widget - EMC', 'embed-calendly-scheduling'),
            __('Customizer', 'embed-calendly-scheduling'),
            'manage_options',
            'emcs-customizer',
            'EMCS_Customizer::get_layout'
        );
    }

    /**
     * Free version: showcases the visual Advanced Customizer.
     * EMC Pro replaces this page with the customizer itself.
     */
    public static function get_layout()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        EMCS_Admin::page_header(
            __('Customizer', 'embed-calendly-scheduling'),
            __('Design your booking widget visually and match it to your brand.', 'embed-calendly-scheduling')
        );

        $example = '[calendly url="https://calendly.com/your-name/30min" type="2" text="Book a free call" text_color="#ffffff" button_color="#0e346d" button_size="2"]';
?>
        <div class="emcs-wrapper emcs-options-page">
            <?php if (EMCS_Admin::show_pro_hints()) : ?>
                <div class="emcs-card emcs-pro-panel">
                    <div class="emcs-pro-panel-text">
                        <span class="emcs-pro-pill"><?php esc_html_e('Pro', 'embed-calendly-scheduling'); ?></span>
                        <h2><?php esc_html_e('Your Calendly widget, styled to match your site', 'embed-calendly-scheduling'); ?></h2>
                        <ul class="emcs-checklist">
                            <li><?php esc_html_e('Live preview as you design', 'embed-calendly-scheduling'); ?></li>
                            <li><?php esc_html_e('Fonts, colors, borders and icons', 'embed-calendly-scheduling'); ?></li>
                            <li><?php esc_html_e('Place the floating button anywhere', 'embed-calendly-scheduling'); ?></li>
                            <li><?php esc_html_e('Save ready-made presets', 'embed-calendly-scheduling'); ?></li>
                        </ul>
                        <a class="button button-primary button-hero" href="<?php echo esc_url('https://simpma.com/emc/pricing/?utm_source=plugin&utm_medium=customizer&utm_campaign=pro'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get EMC Pro', 'embed-calendly-scheduling'); ?></a>
                    </div>
                    <div class="emcs-pro-panel-image">
                        <img src="<?php echo esc_url(EMCS_URL . 'assets/img/emc-customizer.png'); ?>" alt="<?php esc_attr_e('EMC Pro visual customizer with live preview', 'embed-calendly-scheduling'); ?>">
                    </div>
                </div>
            <?php endif; ?>

            <div class="emcs-card emcs-example">
                <h2 class="emcs-section-title"><?php esc_html_e('Start from an example', 'embed-calendly-scheduling'); ?></h2>
                <p class="emcs-help"><?php esc_html_e('A medium navy popup button with white text. Copy it and replace the link with your own.', 'embed-calendly-scheduling'); ?></p>
                <div class="emcs-copy-group">
                    <textarea id="emcs-shortcode-example" class="emcs-shortcode" rows="2" readonly><?php echo esc_textarea($example); ?></textarea>
                    <button type="button" class="button button-primary emcs-copy" data-copy-target="emcs-shortcode-example"><?php esc_html_e('Copy shortcode', 'embed-calendly-scheduling'); ?></button>
                </div>
                <p class="emcs-help emcs-example-footnote">
                    <?php
                    printf(
                        /* translators: %1$s opens a link tag, %2$s closes a link tag */
                        esc_html__('Need a different style? Get inline and text link shortcodes on the %1$sEmbed Calendly%2$s page.', 'embed-calendly-scheduling'),
                        '<a href="' . esc_url(admin_url('admin.php?page=emcs-event-types')) . '">',
                        '</a>'
                    );
                    ?>
                </p>
            </div>
        </div>
<?php
    }
}
