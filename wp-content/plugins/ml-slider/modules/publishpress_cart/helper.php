<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Helpers for the PublishPress Cart slide type: reading products, prices and plans
 * through PublishPress Cart's own functions, plus slide images and responsive titles.
 *
 * @since 3.115.0
 */
class MetaPPCartHelper
{
    /**
     * The product post type registered by PublishPress Cart
     */
    const POST_TYPE = 'ppcart_product';

    /**
     * Plugin name, kept out of translatable strings
     */
    const PLUGIN_NAME = 'PublishPress Cart';

    /**
     * Whether PublishPress Cart is active and its product functions are loaded.
     *
     * @return bool
     */
    public function is_cart_active()
    {
        return function_exists('ppcart_setup_product') && post_type_exists(self::POST_TYPE);
    }

    /**
     * Names of the taxonomies shown in the admin for products: PublishPress Cart's categories
     * and tags, plus any a site adds.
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
     * Install or activate link for PublishPress Cart, like the MetaSlider Gallery ad.
     *
     * @return array url, label and dashicon class
     */
    public function install_action()
    {
        $path = false;

        if (function_exists('metaslider_plugin_is_installed')) {
            // Cart Pro bundles Cart, so it's enough on its own
            $path = metaslider_plugin_is_installed('publishpress-cart-pro') ?: metaslider_plugin_is_installed('publishpress-cart');
        }

        if ($path) {
            $name = strpos($path, 'publishpress-cart-pro') === 0 ? 'PublishPress Cart Pro' : 'PublishPress Cart';

            return array(
                'url' => wp_nonce_url(
                    self_admin_url('plugins.php?action=activate&plugin=' . rawurlencode($path)),
                    'activate-plugin_' . $path
                ),
                /* translators: %s: the plugin name, PublishPress Cart or PublishPress Cart Pro */
                'label' => sprintf(__('Activate %s', 'ml-slider'), $name),
                'icon' => 'dashicons-admin-plugins',
            );
        }

        return array(
            'url' => wp_nonce_url(
                self_admin_url('update.php?action=install-plugin&plugin=publishpress-cart'),
                'install-plugin_publishpress-cart'
            ),
            /* translators: %s: PublishPress Cart, the plugin name */
            'label' => sprintf(__('Install %s', 'ml-slider'), self::PLUGIN_NAME),
            'icon' => 'dashicons-download',
        );
    }

    /**
     * The plans of a product that buyers can see, in the order they were set up.
     *
     * @param int $product_id Product ID
     * @return array
     */
    public function get_visible_plans($product_id)
    {
        $plans = $this->get_meta($product_id, 'pay_options');

        if (! is_array($plans)) {
            return array();
        }

        return array_values(array_filter($plans, function ($plan) {
            return is_array($plan) && ! empty($plan['option_id']) && empty($plan['is_hidden']);
        }));
    }

    /**
     * Stock status, the same way PublishPress Cart decides a product is sold out.
     *
     * @param int $product_id Product ID
     * @return string instock or outofstock
     */
    public function get_stock_status($product_id)
    {
        if (! $this->manages_stock($product_id)) {
            return 'instock';
        }

        // PublishPress Cart closes checkout below 1
        return (int) $this->get_meta($product_id, 'limit') < 1 ? 'outofstock' : 'instock';
    }

    /**
     * Whether the product limits its sales.
     *
     * @since 3.116.0
     * @param int $product_id Product ID
     * @return bool
     */
    public function manages_stock($product_id)
    {
        // PublishPress Cart checks that the meta is set, so even a stored 0 counts
        return metadata_exists('post', $product_id, '_ppcart_manage_stock');
    }

    /**
     * Whether the product is on sale right now.
     *
     * @param int $product_id Product ID
     * @return bool
     */
    public function is_on_sale($product_id)
    {
        return function_exists('ppcart_is_prod_on_sale') && (bool) ppcart_is_prod_on_sale($product_id);
    }

    /**
     * Whether the product can't be bought right now: outside its sales window or out of stock.
     *
     * @param int $product_id Product ID
     * @return bool
     */
    public function is_closed($product_id)
    {
        return function_exists('ppcart_is_cart_closed') && (bool) ppcart_is_cart_closed($product_id);
    }

    /**
     * Prices of the cheapest visible plan right now: what it costs today and its regular price.
     *
     * @param int $product_id Product ID
     * @return array|null array with 'current', 'regular' and 'free' keys, or null when no plan has a price
     */
    public function get_price_info($product_id)
    {
        $on_sale = $this->is_on_sale($product_id);
        $cheapest = null;

        foreach ($this->get_visible_plans($product_id) as $plan) {
            $type = isset($plan['product_type']) ? $plan['product_type'] : '';

            if ('free' === $type) {
                $regular = 0.0;
                $current = 0.0;
            } elseif (isset($plan['price']) && is_numeric($plan['price'])) {
                $regular = (float) $plan['price'];
                $current = $on_sale && isset($plan['sale_price']) && is_numeric($plan['sale_price'])
                    ? (float) $plan['sale_price']
                    : $regular;
            } else {
                continue;
            }

            if (null === $cheapest || $current < $cheapest['current']) {
                $cheapest = array(
                    'current' => $current,
                    'regular' => $regular,
                    'free' => 'free' === $type,
                );
            }
        }

        return $cheapest;
    }

    /**
     * Price HTML: the cheapest plan's price today, with its regular price crossed out during a
     * sale when the product is set to show it.
     *
     * @param int $product_id Product ID
     * @return string
     */
    public function get_price_html($product_id)
    {
        $price = $this->get_price_info($product_id);

        if (null === $price) {
            return '';
        }

        if ($price['free']) {
            return esc_html__('Free', 'ml-slider');
        }

        $html = $this->format_price($price['current']);

        if ($price['current'] < $price['regular'] && $this->get_meta($product_id, 'show_full_price')) {
            $html = '<del>' . $this->format_price($price['regular']) . '</del> ' . $html;
        }

        return $html;
    }

    /**
     * The visible plans as a list with each plan's name and current price.
     *
     * @param int $product_id Product ID
     * @return string
     */
    public function get_plans_html($product_id)
    {
        $plans = $this->get_visible_plans($product_id);

        if (! count($plans)) {
            return '';
        }

        $items = array();

        foreach ($plans as $plan) {
            $resolved = function_exists('ppcart_plan')
                ? ppcart_plan($plan['option_id'], 'current', $product_id)
                : null;

            $name = is_object($resolved) && ! empty($resolved->name)
                ? $resolved->name
                : (isset($plan['option_name']) ? $plan['option_name'] : '');

            if (is_object($resolved) && ! empty($resolved->text)) {
                $price = $resolved->text;
            } elseif (is_object($resolved) && isset($resolved->price) && 'free' === $resolved->price) {
                $price = __('Free', 'ml-slider');
            } elseif (is_object($resolved) && isset($resolved->price) && is_numeric($resolved->price)) {
                $price = $this->format_price($resolved->price);
            } else {
                $price = '';
            }

            $items[] = '<li><span class="ms-ppcart-plan-name">' . esc_html($name) . '</span>'
                . ($price ? ' <span class="ms-ppcart-plan-price">' . wp_kses_post($price) . '</span>' : '')
                . '</li>';
        }

        return '<ul class="ms-ppcart-plans">' . implode('', $items) . '</ul>';
    }

    /**
     * The "buy" button: a link to the product's checkout page.
     *
     * @param int    $product_id Product ID
     * @param string $class      Extra CSS class, for button colors set in the caption
     * @return string
     */
    public function get_buy_button_html($product_id, $class = '')
    {
        $text = $this->get_meta($product_id, 'button_text');

        if (! is_string($text) || '' === trim($text)) {
            $text = __('Order Now', 'ml-slider');
        }

        $classes = trim('ms-ppcart-buy-button ' . $class);

        return '<a class="' . esc_attr($classes) . '" href="' . esc_url(get_permalink($product_id)) . '">' . esc_html($text) . '</a>';
    }

    /**
     * The valid colors among the buy button shortcode's options; anything that isn't a color is dropped.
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
     * CSS for one set of buy button colors, scoped to a class.
     *
     * @param string $class  CSS class of the buttons
     * @param array  $colors Colors from sanitize_button_colors()
     * @return string
     */
    public function button_colors_css($class, $colors)
    {
        $selector = '.metaslider .flexslider .slides .ms-ppcart .caption .' . $class;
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
     * How many are left when the product tracks stock, or an empty string.
     *
     * @param int $product_id Product ID
     * @return string
     */
    public function get_stock($product_id)
    {
        if (! $this->manages_stock($product_id)) {
            return '';
        }

        return (string) max(0, (int) $this->get_meta($product_id, 'limit'));
    }

    /**
     * Format an amount with the store's currency settings.
     *
     * @param float|string $amount Amount
     * @return string
     */
    public function format_price($amount)
    {
        if (function_exists('ppcart_format_price')) {
            return (string) ppcart_format_price($amount);
        }

        return esc_html(number_format_i18n((float) $amount, 2));
    }

    /**
     * Read a PublishPress Cart product setting.
     *
     * @param int    $product_id Product ID
     * @param string $name       Setting name without the _ppcart_ prefix
     * @return mixed
     */
    public function get_meta($product_id, $name)
    {
        if (function_exists('ppcart_get_post_meta')) {
            return ppcart_get_post_meta($product_id, $name, true);
        }

        return get_post_meta($product_id, '_ppcart_' . $name, true);
    }

    /**
     * URL of a product's featured image, cropped to the slideshow size.
     *
     * @param int $product_id   Product ID
     * @param int $slideshow_id Slideshow ID
     * @return string|false
     */
    public function get_thumb_url($product_id, $slideshow_id)
    {
        $image_id = $this->get_thumb_id($product_id);

        if (! $image_id) {
            return false;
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

        return $image_helper->get_image_url();
    }

    /**
     * ID of a product's featured image.
     *
     * @param int $product_id Product ID
     * @return int
     */
    public function get_thumb_id($product_id)
    {
        return (int) get_post_thumbnail_id($product_id);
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
     * The product title, wrapped so it can be shortened per device.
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

        $attributes = ' class="ms-ppcart-title" data-title="' . esc_attr(wp_strip_all_tags($title)) . '"';

        foreach (array('smartphone', 'tablet', 'laptop', 'desktop') as $device) {
            $length = isset($slide_settings['title_length_' . $device]) ? (int) $slide_settings['title_length_' . $device] : 100;
            $attributes .= ' data-' . $device . '-length="' . esc_attr($length) . '"';
        }

        return '<span' . $attributes . '>' . $title . '</span>';
    }

    /**
     * JavaScript that shortens product titles to each device's length on load and on resize.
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
        return "var ms_ppcart_truncate = function (text, max) {
            return max && text.length > max ? text.substring(0, max).trim() + '…' : text;
        };
        var ms_ppcart_titles = function () {
            var w = $(window).width();
            $('.metaslider .caption .ms-ppcart-title').each(function () {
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
                el.text(ms_ppcart_truncate(original, parseInt(max, 10)));
            });
        };
        ms_ppcart_titles();
        var ms_ppcart_resize_timer;
        $(window).on('resize', function () {
            clearTimeout(ms_ppcart_resize_timer);
            ms_ppcart_resize_timer = setTimeout(ms_ppcart_titles, 200);
        });";
    }
}
