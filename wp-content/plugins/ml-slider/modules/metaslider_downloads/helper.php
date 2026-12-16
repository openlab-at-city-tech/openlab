<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Helpers for the MetaSlider Downloads slide type: reading downloads through MetaSlider
 * Downloads' own functions, plus slide images, the download button and responsive titles.
 *
 * @since 3.116.0
 */
class MetaMSDownloadsHelper
{
    /**
     * The download post type registered by MetaSlider Downloads
     */
    const POST_TYPE = 'metaslider_file';

    /**
     * Plugin name, kept out of translatable strings
     */
    const PLUGIN_NAME = 'MetaSlider Downloads';

    /**
     * Plugin folder and wordpress.org slug
     */
    const PLUGIN_SLUG = 'metaslider-downloads';

    /**
     * Download meta that holds the image URL
     */
    const THUMBNAIL_META = 'metaslider_downloads_upload_thumbnail';

    /**
     * Whether MetaSlider Downloads is active and its download functions are loaded.
     *
     * @return bool
     */
    public function is_downloads_active()
    {
        return function_exists('metaslider_downloads_get_download_url') && post_type_exists(self::POST_TYPE);
    }

    /**
     * Names of the taxonomies shown in the admin for downloads: categories and tags, plus any a site adds.
     *
     * @return array
     */
    public function get_taxonomies()
    {
        $taxonomies = get_object_taxonomies(self::POST_TYPE, 'objects');

        return array_values(array_map(function ($taxonomy) {
            return $taxonomy->name;
        }, array_filter($taxonomies, function ($taxonomy) {
            return ! empty($taxonomy->show_ui);
        })));
    }

    /**
     * Install, activate or update link for MetaSlider Downloads.
     *
     * @return array url, label and dashicon class
     */
    public function install_action()
    {
        $path = function_exists('metaslider_plugin_is_installed') ? metaslider_plugin_is_installed(self::PLUGIN_SLUG) : false;

        if (! function_exists('is_plugin_active')) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        // Active but older than 1.1.0, which added the functions this slide type needs
        if ($path && is_plugin_active($path)) {
            return array(
                'url' => self_admin_url('plugins.php?plugin_status=upgrade'),
                /* translators: %s: MetaSlider Downloads, the plugin name */
                'label' => sprintf(__('Update %s', 'ml-slider'), self::PLUGIN_NAME),
                'icon' => 'dashicons-update',
            );
        }

        if ($path) {
            return array(
                'url' => wp_nonce_url(
                    self_admin_url('plugins.php?action=activate&plugin=' . rawurlencode($path)),
                    'activate-plugin_' . $path
                ),
                /* translators: %s: MetaSlider Downloads, the plugin name */
                'label' => sprintf(__('Activate %s', 'ml-slider'), self::PLUGIN_NAME),
                'icon' => 'dashicons-admin-plugins',
            );
        }

        return array(
            'url' => wp_nonce_url(
                self_admin_url('update.php?action=install-plugin&plugin=' . self::PLUGIN_SLUG),
                'install-plugin_' . self::PLUGIN_SLUG
            ),
            /* translators: %s: MetaSlider Downloads, the plugin name */
            'label' => sprintf(__('Install %s', 'ml-slider'), self::PLUGIN_NAME),
            'icon' => 'dashicons-download',
        );
    }

    /**
     * The download's description, filtered the way MetaSlider Downloads shows it.
     *
     * @param int $download_id Download ID
     * @return string
     */
    public function get_description($download_id)
    {
        if (function_exists('metaslider_downloads_get_item_description_output')) {
            return (string) metaslider_downloads_get_item_description_output($download_id);
        }

        return wp_kses_post((string) get_post_meta($download_id, 'metaslider_downloads_description', true));
    }

    /**
     * File size as entered on the download.
     *
     * @param int $download_id Download ID
     * @return string
     */
    public function get_file_size($download_id)
    {
        return (string) get_post_meta($download_id, 'metaslider_downloads_item_file_size', true);
    }

    /**
     * File version as entered on the download.
     *
     * @param int $download_id Download ID
     * @return string
     */
    public function get_version($download_id)
    {
        return (string) get_post_meta($download_id, 'metaslider_downloads_item_version', true);
    }

    /**
     * How many times the file was downloaded, with the download's count offset.
     *
     * @param int $download_id Download ID
     * @return string
     */
    public function get_download_count($download_id)
    {
        if (! function_exists('metaslider_downloads_get_download_count_for_post')) {
            return '';
        }

        return (string) (int) metaslider_downloads_get_download_count_for_post($download_id);
    }

    /**
     * The download button text set on the download, or MetaSlider Downloads' default.
     *
     * @param int $download_id Download ID
     * @return string
     */
    public function get_button_text($download_id)
    {
        if (function_exists('metaslider_downloads_get_dl_button_text')) {
            return (string) metaslider_downloads_get_dl_button_text($download_id);
        }

        return __('Download', 'ml-slider');
    }

    /**
     * Whether the file is behind a password, terms or reCAPTCHA, which only the download page can show.
     *
     * @param int $download_id Download ID
     * @return bool
     */
    public function needs_download_page($download_id)
    {
        $post = get_post($download_id);

        if ($post && '' !== $post->post_password) {
            return true;
        }

        $options = get_option('metaslider_downloads_options');
        $advanced = get_option('metaslider_downloads_advanced_options');

        return isset($options['termscond_enable']) || isset($advanced['recaptcha_enable']);
    }

    /**
     * Where the download button goes: the file itself, or the download page when it has checks to pass first.
     *
     * @param int $download_id Download ID
     * @return string
     */
    public function get_button_url($download_id)
    {
        if ($this->needs_download_page($download_id)) {
            return (string) get_permalink($download_id);
        }

        return function_exists('metaslider_downloads_get_download_url')
            ? (string) metaslider_downloads_get_download_url($download_id)
            : '';
    }

    /**
     * The download button.
     *
     * @param int    $download_id Download ID
     * @param string $class       Extra CSS class, for button colors set in the caption
     * @return string
     */
    public function get_button_html($download_id, $class = '')
    {
        $url = $this->get_button_url($download_id);

        if ('' === $url) {
            return '';
        }

        $classes = trim('ms-msdownloads-button ' . $class);
        $target = get_post_meta($download_id, 'metaslider_downloads_item_new_window', true) ? ' target="_blank" rel="noopener"' : '';

        return '<a class="' . esc_attr($classes) . '" href="' . esc_url($url) . '"' . $target . '>' . esc_html($this->get_button_text($download_id)) . '</a>';
    }

    /**
     * The valid colors among the button shortcode's options; anything that isn't a color is dropped.
     *
     * @param array $atts Shortcode options
     * @return array Colors by option name
     */
    public function sanitize_button_colors($atts)
    {
        $colors = array();

        foreach (array('background', 'color', 'background-hover', 'color-hover') as $name) {
            $value = isset($atts[$name]) ? trim((string) $atts[$name]) : '';

            if ('' !== $value && preg_match('/^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\)|[a-z]+)$/i', $value)) {
                $colors[$name] = $value;
            }
        }

        return $colors;
    }

    /**
     * CSS for one set of button colors, scoped to a class.
     *
     * @param string $class  CSS class of the buttons
     * @param array  $colors Colors from sanitize_button_colors()
     * @return string
     */
    public function button_colors_css($class, $colors)
    {
        $selector = '.metaslider .flexslider .slides .ms-msdownloads .caption .' . $class;
        $css = '';
        $normal = '';
        $hover = '';

        if (isset($colors['background'])) {
            $normal .= 'background-color:' . $colors['background'] . ' !important;';
        }
        if (isset($colors['color'])) {
            $normal .= 'color:' . $colors['color'] . ' !important;';
        }
        if (isset($colors['background-hover'])) {
            $hover .= 'background-color:' . $colors['background-hover'] . ' !important;opacity:1;';
        }
        if (isset($colors['color-hover'])) {
            $hover .= 'color:' . $colors['color-hover'] . ' !important;';
        }

        if ($normal) {
            $css .= $selector . '{' . $normal . '}';
        }
        if ($hover) {
            $css .= $selector . ':hover,' . $selector . ':active,' . $selector . ':focus{' . $hover . '}';
        }

        return $css;
    }

    /**
     * The image URL saved on a download.
     *
     * @param int $download_id Download ID
     * @return string
     */
    public function get_image_url($download_id)
    {
        return (string) get_post_meta($download_id, self::THUMBNAIL_META, true);
    }

    /**
     * Media Library ID of the download's image, or 0 when it isn't in the Media Library.
     *
     * @param int $download_id Download ID
     * @return int
     */
    public function get_thumb_id($download_id)
    {
        $url = $this->get_image_url($download_id);

        return '' === $url ? 0 : (int) attachment_url_to_postid($url);
    }

    /**
     * Whether the download has an image.
     *
     * @param int $download_id Download ID
     * @return bool
     */
    public function has_image($download_id)
    {
        return '' !== $this->get_image_url($download_id);
    }

    /**
     * URL of a download's image, cropped to the slideshow size when it's in the Media Library.
     *
     * @param int $download_id  Download ID
     * @param int $slideshow_id Slideshow ID
     * @return string
     */
    public function get_thumb_url($download_id, $slideshow_id)
    {
        $image_id = $this->get_thumb_id($download_id);

        // An image from elsewhere can't be cropped, so it's shown as it is
        if (! $image_id) {
            return $this->get_image_url($download_id);
        }

        $settings = get_post_meta($slideshow_id, 'ml-slider_settings', true);
        $image_helper = new MetaSliderImageHelper(
            $image_id,
            metaslider_image_cropped_size('width', $settings),
            metaslider_image_cropped_size('height', $settings),
            isset($settings['smartCrop']) ? $settings['smartCrop'] : 'false',
            true,
            null,
            isset($settings['cropMultiply']) ? absint($settings['cropMultiply']) : 1
        );

        return (string) $image_helper->get_image_url();
    }

    /**
     * Whether per-device settings are turned on in the MetaSlider settings.
     *
     * @return bool
     */
    public function mobile_settings_enabled()
    {
        $global_settings = metaslider_global_settings();

        return ! isset($global_settings['mobileSettings']) || true == $global_settings['mobileSettings'];
    }

    /**
     * The download title, wrapped so it can be shortened per device.
     *
     * @param array $slide_settings Slide settings
     * @return string
     */
    public function responsive_title_tag($slide_settings)
    {
        $title = get_the_title();

        if (! $this->mobile_settings_enabled()) {
            return $title;
        }

        $attributes = ' class="ms-msdownloads-title" data-title="' . esc_attr(wp_strip_all_tags($title)) . '"';

        foreach (array('smartphone', 'tablet', 'laptop', 'desktop') as $device) {
            $length = isset($slide_settings['title_length_' . $device]) ? (int) $slide_settings['title_length_' . $device] : 100;
            $attributes .= ' data-' . $device . '-length="' . esc_attr($length) . '"';
        }

        return '<span' . $attributes . '>' . $title . '</span>';
    }

    /**
     * JavaScript that shortens download titles to each device's length on load and on resize.
     *
     * @return string
     */
    public function responsive_titles_js()
    {
        if (! $this->mobile_settings_enabled()) {
            return '';
        }

        $breakpoints = metaslider_breakpoints();

        if (! $breakpoints) {
            return '';
        }

        $tablet = (int) $breakpoints[1];
        $laptop = (int) $breakpoints[2];
        $desktop = (int) $breakpoints[3];

        // Every statement ends with a semicolon: the admin preview's srcdoc can collapse the newlines ASI needs
        return "var ms_msdownloads_truncate = function (text, max) {
            return max && text.length > max ? text.substring(0, max).trim() + '…' : text;
        };
        var ms_msdownloads_titles = function () {
            var w = $(window).width();
            $('.metaslider .caption .ms-msdownloads-title').each(function () {
                var el = $(this);
                var original = el.attr('data-title') || el.text();
                var max;
                if (w < {$tablet}) {
                    max = el.data('smartphone-length');
                } else if (w < {$laptop}) {
                    max = el.data('tablet-length');
                } else if (w < {$desktop}) {
                    max = el.data('laptop-length');
                } else {
                    max = el.data('desktop-length');
                }
                el.text(ms_msdownloads_truncate(original, parseInt(max, 10)));
            });
        };
        ms_msdownloads_titles();
        var ms_msdownloads_resize_timer;
        $(window).on('resize', function () {
            clearTimeout(ms_msdownloads_resize_timer);
            ms_msdownloads_resize_timer = setTimeout(ms_msdownloads_titles, 200);
        });";
    }
}
