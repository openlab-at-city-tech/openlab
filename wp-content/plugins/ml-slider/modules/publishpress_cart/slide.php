<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * PublishPress Cart slide. Builds one slide per PublishPress Cart product, picked by
 * category/tag or one by one, with a caption template filled from each product.
 *
 * Modelled on the WooCommerce slide in MetaSlider Slideshow Pro.
 *
 * @since 3.115.0
 */
class MetaPPCartSlide extends MetaSlide
{
    public $identifier = 'ppcart'; // should be lowercase, one word (use underscores if needed)
    public $name = 'PublishPress Cart';

    /**
     * Saved settings of the current slide
     *
     * @var array
     */
    private $slide_settings = array();

    /**
     * @var MetaPPCartHelper
     */
    public $helper;

    /**
     * Highest number of products one slide can show
     */
    const MAX_PRODUCTS = 30;

    /**
     * Option whose value changes when products change, so cached price orders are rebuilt
     */
    const PRICE_CACHE_OPTION = 'metaslider_ppcart_price_cache';

    /**
     * Placeholders for [ ] { } in product data, see protect()
     */
    const BRACKET_MARKERS = array(
        '[' => 'msppcartlsq',
        ']' => 'msppcartrsq',
        '{' => 'msppcartlcb',
        '}' => 'msppcartrcb',
    );

    /**
     * Most products read when sorting by price, which happens after the query
     */
    const MAX_PRICE_SORTED = 500;

    /**
     * Highest number of custom fields offered as template tags and link targets
     */
    const MAX_CUSTOM_FIELDS = 100;

    /**
     * The buy button shortcode with its default colors, as the caption editor inserts it
     */
    const BUY_BUTTON_SHORTCODE = '[metaslider_ppcart_buy_button id="{id}" background="#111111" color="#ffffff" background-hover="#404040" color-hover="#ffffff"]';

    /**
     * Button color CSS waiting to be printed, by CSS class
     *
     * @var array
     */
    private $button_css = array();

    /**
     * Button color CSS already printed, by CSS class
     *
     * @var array
     */
    private $printed_button_css = array();

    /**
     * Whether an instance already registered the hooks; a second set would run the slide filter twice
     *
     * @var bool
     */
    private static $hooks_registered = false;

    /**
     * Register slide type
     */
    public function __construct()
    {
        $this->helper = new MetaPPCartHelper();

        if (self::$hooks_registered) {
            return;
        }
        self::$hooks_registered = true;

        add_action('init', array($this, 'set_name'));

        if (is_admin()) {
            // Before ml-slider.php's custom_media_upload_tab_name() (998), so this tab comes before the Pro upsell tabs
            add_filter('media_upload_tabs', array($this, 'custom_media_upload_tab_name'), 21, 1);
            add_action("media_upload_{$this->identifier}", array($this, 'get_iframe'));
            add_action("wp_ajax_create_{$this->identifier}_slide", array($this, 'ajax_create_slide'));
            add_action("wp_ajax_duplicate_{$this->identifier}_slide", array($this, 'ajax_duplicate_slide'));
            add_action("wp_ajax_search_posts_{$this->identifier}", array($this, 'ajax_search_posts'));
            // After Pro's Post Feed slide (priority 10), so its select2 can be reused instead of loading a second copy
            add_action('metaslider_register_admin_scripts', array($this, 'register_admin_scripts'), 20, 1);
            add_action('metaslider_register_admin_styles', array($this, 'register_admin_styles'), 20, 1);
        }

        // Late on init: PublishPress Cart registers its product type on init
        add_action('init', array($this, 'register_slide_hooks'), 99);
        add_filter('metaslider_html_purifier_config', array($this, 'html_purifier_config'), 10, 2);
        add_action('init', array($this, 'register_shortcodes'));
        // After Pro's Advanced tab (priority 10), which it adds to every slide type
        add_filter('metaslider_slide_tabs', array($this, 'remove_advanced_tab'), 20, 2);
        add_action('save_post_' . MetaPPCartHelper::POST_TYPE, array($this, 'clear_price_cache'));
        add_action('deleted_post', array($this, 'clear_price_cache'));
    }

    /**
     * Without PublishPress Cart, the editor and the front end skip these slides and never save
     * them, so their settings stay as they are, like the WooCommerce slide in Pro.
     *
     * @return void
     */
    public function register_slide_hooks()
    {
        if (! $this->helper->is_cart_active()) {
            return;
        }

        add_action("metaslider_save_{$this->identifier}_slide", array($this, 'save_slide'), 5, 3);
        add_filter("metaslider_get_{$this->identifier}_slide", array($this, 'get_slide'), 10, 2);
    }

    /**
     * Start a new price order cache after a product changes.
     *
     * @return void
     */
    public function clear_price_cache()
    {
        update_option(self::PRICE_CACHE_OPTION, time(), false);
    }

    /**
     * None of the Advanced tab's settings apply to a product slide.
     *
     * @param array   $tabs  Slide tabs
     * @param WP_Post $slide Slide
     * @return array
     */
    public function remove_advanced_tab($tabs, $slide)
    {
        if ($slide && $this->identifier === get_post_meta($slide->ID, 'ml-slider_type', true)) {
            unset($tabs['advanced']);
        }

        return $tabs;
    }

    /**
     * Shortcodes for the caption, named like the WooCommerce ones in Pro.
     *
     * @return void
     */
    public function register_shortcodes()
    {
        add_shortcode('metaslider_ppcart_buy_button', array($this, 'buy_button_shortcode'));
    }

    /**
     * [metaslider_ppcart_buy_button id="{id}" background="" color="" background-hover="" color-hover=""]
     *
     * @param array|string $atts Shortcode options
     * @return string
     */
    public function buy_button_shortcode($atts)
    {
        $atts = shortcode_atts(array(
            'id' => 0,
            'background' => '',
            'color' => '',
            'background-hover' => '',
            'color-hover' => '',
        ), $atts);

        $product_id = $this->shortcode_product_id($atts['id']);

        if (! $product_id) {
            return '';
        }

        $colors = $this->helper->sanitize_button_colors($atts);

        if (! count($colors)) {
            return $this->helper->get_buy_button_html($product_id);
        }

        // One class per color set, so its CSS is printed once however many products use it
        $class = 'ms-ppcart-button-' . substr(md5(wp_json_encode($colors)), 0, 8);
        $this->button_css[$class] = $this->helper->button_colors_css($class, $colors);

        return $this->helper->get_buy_button_html($product_id, $class);
    }

    /**
     * The product ID from a shortcode, or 0 when it isn't a PublishPress Cart product.
     *
     * @param mixed $id Shortcode id option
     * @return int
     */
    private function shortcode_product_id($id)
    {
        $product_id = absint($id);

        if (! $product_id || ! $this->helper->is_cart_active() || MetaPPCartHelper::POST_TYPE !== get_post_type($product_id)) {
            return 0;
        }

        return $product_id;
    }

    /**
     * Set the translated slide type name, once translations are loaded.
     *
     * @return void
     */
    public function set_name()
    {
        /* translators: PublishPress Cart is a plugin name - keep it as-is. */
        $this->name = MetaPPCartHelper::PLUGIN_NAME;
    }

    /**
     * Registers and enqueues admin JavaScript
     *
     * @return void
     */
    public function register_admin_scripts()
    {
        // Don't load in Quickstart page
        if (! isset($_REQUEST['page']) || 'metaslider-start' === $_REQUEST['page']) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page check
            return;
        }

        wp_enqueue_script(
            "metaslider-{$this->identifier}-script",
            plugins_url('assets/ppcart' . metaslider_asset_suffix() . '.js', __FILE__),
            array('metaslider-admin-script', $this->select2_handle('script')),
            METASLIDER_VERSION,
            true
        );

        wp_localize_script(
            "metaslider-{$this->identifier}-script",
            "metaslider_{$this->identifier}",
            array(
                'search_placeholder' => esc_html__('Search', 'ml-slider'),
                'search_posts_nonce' => wp_create_nonce("metaslider_search_posts_{$this->identifier}_nonce"),
                'duplicate_slide_nonce' => wp_create_nonce("metaslider_duplicate_{$this->identifier}_nonce"),
                'insert_tag' => esc_html__('Insert Product Details', 'ml-slider'),
                'tag_dialog' => array(
                    'title' => esc_html__('Select Tag', 'ml-slider'),
                    'insert' => esc_html__('Insert', 'ml-slider'),
                    'continue' => esc_html__('Continue', 'ml-slider'),
                    'cancel' => esc_html__('Cancel', 'ml-slider'),
                    'search' => esc_html__('Type the name of a custom field or meta key to search', 'ml-slider'),
                    /* translators: %s: a product detail, e.g. Product Categories */
                    'configuration' => esc_html__('Configuration for %s', 'ml-slider'),
                    'enable_links' => esc_html__('Enable links', 'ml-slider'),
                    'enter_number' => esc_html__('Please enter a number', 'ml-slider'),
                    'limits' => array(
                        'cats' => array(
                            'option' => esc_html__('Product Categories', 'ml-slider'),
                            'all' => esc_html__('Display all the categories', 'ml-slider'),
                            'limited' => esc_html__('Custom number of categories', 'ml-slider'),
                            'instructions' => esc_html__('Type the maximum number of categories to display', 'ml-slider'),
                        ),
                        'tags' => array(
                            'option' => esc_html__('Product Tags', 'ml-slider'),
                            'all' => esc_html__('Display all the tags', 'ml-slider'),
                            'limited' => esc_html__('Custom number of tags', 'ml-slider'),
                            'instructions' => esc_html__('Type the maximum number of tags to display', 'ml-slider'),
                        ),
                        'content' => array(
                            'option' => esc_html__('Content', 'ml-slider'),
                            'all' => esc_html__('Display default words length', 'ml-slider'),
                            'limited' => esc_html__('Custom words length', 'ml-slider'),
                            'instructions' => esc_html__('Type the maximum words length to display', 'ml-slider'),
                        ),
                        'content_with_formatting' => array(
                            'option' => esc_html__('Content with formatting', 'ml-slider'),
                            'all' => esc_html__('Display default length', 'ml-slider'),
                            'limited' => esc_html__('Custom blocks length (paragraph, div, etc.)', 'ml-slider'),
                            'instructions' => esc_html__('Type the maximum blocks length to display (paragraph, div, etc.)', 'ml-slider'),
                        ),
                    ),
                ),
                'shortcodes' => array(
                    'buy_button' => esc_html(sprintf(/* translators: %s: PublishPress Cart, the plugin name */ __('%s Buy Button', 'ml-slider'), MetaPPCartHelper::PLUGIN_NAME)),
                ),
                'button_dialog' => array(
                    'title' => esc_html__('Configuration for Buy Button', 'ml-slider'),
                    'background' => esc_html__('Background Color (default)', 'ml-slider'),
                    'color' => esc_html__('Text Color (default)', 'ml-slider'),
                    'background_hover' => esc_html__('Background Color (hover)', 'ml-slider'),
                    'color_hover' => esc_html__('Text Color (hover)', 'ml-slider'),
                    'insert' => esc_html__('Insert', 'ml-slider'),
                    'cancel' => esc_html__('Cancel', 'ml-slider'),
                ),
                'duplicate_failed' => esc_html__('Duplicating the slide failed.', 'ml-slider'),
                // Pro has its own caption editors and doesn't know this slide type, so ours always runs
                'caption_editor' => 1,
            )
        );
    }

    /**
     * Register admin styles
     *
     * @return void
     */
    public function register_admin_styles()
    {
        if (! isset($_REQUEST['page']) || 'metaslider-start' === $_REQUEST['page']) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page check
            return;
        }

        wp_enqueue_style($this->select2_handle('style'));

        wp_enqueue_style(
            "metaslider-{$this->identifier}-style",
            plugins_url('assets/style' . metaslider_asset_suffix() . '.css', __FILE__),
            false,
            METASLIDER_VERSION
        );
    }

    /**
     * The select2 script or style handle to use: Pro versions that still bundle their own copy
     * queue it first, so reuse it rather than load a second one.
     *
     * @param string $type 'script' or 'style'
     * @return string
     */
    private function select2_handle($type)
    {
        $pro_handle = 'script' === $type ? 'metasliderpro-select2-script' : 'metasliderpro-select2-style';
        $queued = 'script' === $type ? wp_script_is($pro_handle, 'enqueued') : wp_style_is($pro_handle, 'enqueued');

        return $queued ? $pro_handle : 'metaslider-select2';
    }

    /**
     * Add the "PublishPress Cart" tab to the "Add Slide" window
     *
     * @param array $tabs existing media manager tabs
     * @return array new media manager tabs
     */
    public function custom_media_upload_tab_name($tabs)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only page routing
        if (
            (isset($_GET['page']) && 'metaslider' === $_GET['page'])
            || (isset($_GET['tab']) && $this->identifier === $_GET['tab'])
        ) {
            return array_merge((array) $tabs, array($this->identifier => $this->name));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return $tabs;
    }

    /**
     * Create a new PublishPress Cart slide from the "Add Slide" window
     *
     * @return void
     */
    public function ajax_create_slide()
    {
        if (! isset($_POST['nonce']) || ! wp_verify_nonce(sanitize_key($_POST['nonce']), "metaslider_create_{$this->identifier}_slide")) {
            wp_send_json_error(array('message' => esc_html__('Invalid nonce', 'ml-slider')), 403);
        }

        $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
        if (! current_user_can($capability)) {
            wp_send_json_error(array('message' => __('Access denied', 'ml-slider')), 403);
        }

        if (! isset($_POST['slider_id']) || ! isset($_POST['approach'])) {
            wp_send_json_error(array('message' => __('Bad request', 'ml-slider')), 400);
        }

        if (! $this->helper->is_cart_active()) {
            wp_send_json_error(array('message' => sprintf(/* translators: %s: PublishPress Cart, the plugin name */ __('Please activate %s first.', 'ml-slider'), MetaPPCartHelper::PLUGIN_NAME)), 409);
        }

        $slider_id = absint($_POST['slider_id']);
        metaslider_verify_slideshow_for_ajax($slider_id);

        $slide_id = $this->create_slide($slider_id, array(
            'approach' => sanitize_text_field(wp_unslash($_POST['approach'])),
        ));

        wp_send_json_success(array(
            'slide_id' => $slide_id,
            'html' => $this->get_admin_slide(),
        ), 200);
    }

    /**
     * Extract the slide settings
     *
     * @param integer $id Slide ID
     * @return void
     */
    public function set_slide($id)
    {
        parent::set_slide($id);
        $settings = get_post_meta($id, 'ml-slider_settings', true);
        $this->slide_settings = is_array($settings) ? $settings : array();
    }

    /**
     * Admin slide html
     *
     * @return string|bool html
     */
    public function get_admin_slide()
    {
        if (! is_admin() && ! defined('REST_REQUEST') && ! defined('DOING_AJAX')) {
            return false;
        }

        ob_start();
        echo $this->get_delete_button_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $this->get_duplicate_slide_button_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $this->get_hide_slide_button_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        do_action('metaslider-slide-edit-buttons', $this->identifier, $this->slide->ID);
        $edit_buttons = ob_get_clean();

        $row = "<tr id='slide-" . esc_attr($this->slide->ID) . "' class='slide {$this->identifier} flex' data-slide-type='" . esc_attr($this->identifier) . "'>";
        $row .= "    <td class='col-1'>";
        $row .= "       <div class='metaslider-ui-controls ui-sortable-handle'>";
        $row .= "           <h4 class='slide-details'>";
        $row .= apply_filters('metaslider_slide_details', '', $this->slide->ID);
        /* translators: PublishPress Cart is a plugin name - keep it as-is. */
        $row .= esc_html(sprintf(/* translators: %s: PublishPress Cart, the plugin name */ __('%s Slide', 'ml-slider'), MetaPPCartHelper::PLUGIN_NAME)) . ' | ID: ' . esc_html($this->slide->ID);
        $row .= "           </h4>";
        if (metaslider_this_is_trash($this->slide)) {
            $row .= '<div class="row-actions trash-btns">';
            $row .= "<span class='untrash'>{$this->get_undelete_button_html()}</span>";
            $row .= ' | ';
            $row .= "<span class='delete'>{$this->get_permanent_delete_button_html()}</span>";
            $row .= '</div>';
        } else {
            $row .= $edit_buttons;
        }
        $row .= "       </div>";
        $row .= "    </td>";
        $row .= "    <td class='col-2'>";
        $row .= "       <div class='metaslider-ui-inner flex flex-col h-full'>";

        $row .= $this->get_admin_slide_tabs_html();

        $row .= "        <input type='hidden' name='attachment[" . esc_attr($this->slide->ID) . "][type]' value='" . esc_attr($this->identifier) . "' />";
        $row .= "        <input type='hidden' class='menu_order' name='attachment[" . esc_attr($this->slide->ID) . "][menu_order]' value='" . esc_attr($this->slide->menu_order) . "' />";
        $row .= "       </div>";
        $row .= "    </td>";
        $row .= "</tr>";

        return $row;
    }

    /**
     * Build an array of tabs and their titles to use for the admin slide.
     *
     * @return array
     */
    public function get_admin_tabs()
    {
        $path = trailingslashit(plugin_dir_path(__FILE__)) . 'tabs/';

        ob_start();
        include $path . 'template.php';
        $template_tab = ob_get_clean();

        ob_start();
        include $path . 'filters.php';
        $filters_tab = ob_get_clean();

        ob_start();
        include $path . 'display.php';
        $display_tab = ob_get_clean();

        $tabs = array(
            'caption_template' => array(
                'title' => __('Caption Template', 'ml-slider'),
                'content' => $template_tab,
            ),
            'product_filters' => array(
                'title' => __('Product Filters', 'ml-slider'),
                'content' => $filters_tab,
            ),
            'display_settings' => array(
                'title' => __('Display Settings', 'ml-slider'),
                'content' => $display_tab,
            ),
        );

        if ($this->helper->mobile_settings_enabled()) {
            ob_start();
            include $path . 'mobile.php';
            $mobile_tab = ob_get_clean();

            $tabs['mobile'] = array(
                'title' => __('Device', 'ml-slider'),
                'content' => $mobile_tab,
            );
        }

        $tabs = $this->add_pro_upsell_tabs($tabs);

        return apply_filters("metaslider_{$this->identifier}_slide_tabs", $tabs, $this->slide, $this->slider, $this->settings);
    }

    /**
     * Term pickers for the "by category, tag or other term" approach, one per product taxonomy.
     *
     * @return string html
     */
    private function get_taxonomy_filters()
    {
        $html = "<div class='ms-ppcart-taxonomy-filters taxonomy_filters_" . esc_attr($this->slide->ID) . "'"
            . ('taxonomies' !== $this->get_selected_approach() ? " style='display:none;'" : '') . '>';
        $html .= '<p>' . esc_html__('All products will be included unless specific terms are chosen below.', 'ml-slider') . '</p>';

        foreach ($this->helper->get_taxonomies() as $taxonomy_name) {
            $taxonomy = get_taxonomy($taxonomy_name);

            if (! $taxonomy) {
                continue;
            }

            $terms = get_terms(array(
                'taxonomy' => $taxonomy_name,
                'hide_empty' => false,
            ));

            if (empty($terms) || is_wp_error($terms)) {
                continue;
            }

            $selected_terms = $this->get_selected_terms($taxonomy_name);

            $html .= "<div class='ms-select-box'>";
            $html .= "<label class='block mb-1'>" . esc_html($taxonomy->label) . '</label>';
            $html .= "<div><select name='attachment[" . esc_attr($this->slide->ID) . "][settings][taxonomies][" . esc_attr($taxonomy_name) . "][]' class='ms-ppcart-select-multiple mr-0' multiple='multiple'>";

            foreach ($terms as $term) {
                $html .= "<option value='" . esc_attr($term->term_id) . "'" . selected(in_array((int) $term->term_id, $selected_terms, true), true, false) . '>' . esc_html($term->name) . '</option>';
            }

            $html .= '</select></div></div>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Product picker for the "pick products" approach.
     *
     * @return string html
     */
    private function get_product_filters()
    {
        $html = "<div class='ms-select-box selected_posts_filters_" . esc_attr($this->slide->ID) . "'"
            . ('selected_posts' !== $this->get_selected_approach() ? " style='display:none;'" : '') . '>';
        $html .= '<p>' . esc_html__('All products will be included unless specific products are chosen below.', 'ml-slider') . '</p>';
        $html .= "<label class='block mb-1'>" . esc_html__('Select products', 'ml-slider') . '</label>';
        $html .= "<div><select name='attachment[" . esc_attr($this->slide->ID) . "][settings][posts][]' class='ms-ppcart-search-products mr-0' multiple='multiple'>";

        foreach ($this->get_selected_posts() as $id) {
            $html .= "<option value='" . esc_attr($id) . "' selected='selected'>" . esc_html(get_the_title($id)) . '</option>';
        }

        $html .= '</select></div></div>';

        return $html;
    }

    /**
     * The "source products" select, which shows the matching pickers below it.
     *
     * @return string html
     */
    private function get_approach_filter()
    {
        $dependencies = wp_json_encode(array(
            array(
                'show' => ".taxonomy_filters_{$this->slide->ID}",
                'when' => array('taxonomies'),
            ),
            array(
                'show' => ".selected_posts_filters_{$this->slide->ID}",
                'when' => array('selected_posts'),
            ),
        ));

        $html = "<div class='ms-select-box'>";
        $html .= "<label class='block mb-1'>" . esc_html__('Source products', 'ml-slider') . '</label>';
        $html .= "<select name='attachment[" . esc_attr($this->slide->ID) . "][settings][approach]' class='mr-0 ppcart-approach' data-dependencies='" . esc_attr($dependencies) . "'>";

        foreach ($this->get_setup_select_options() as $option) {
            $html .= "<option value='" . esc_attr($option['value']) . "'" . selected($this->get_selected_approach(), $option['value'], false) . '>' . esc_html($option['label']) . '</option>';
        }

        $html .= '</select></div>';

        return $html;
    }

    /**
     * Stock filter.
     *
     * @return string html
     */
    private function get_extra_filters()
    {
        $stock_options = array();
        foreach ($this->stock_options() as $value => $label) {
            $stock_options[] = array('label' => $label, 'value' => $value);
        }

        $html = '<hr><p>' . esc_html__('Optional product filters.', 'ml-slider') . '</p>';

        $html .= "<div class='row has-right-field'>";
        $html .= '<label>' . esc_html__('Stock Status', 'ml-slider')
            . $this->info_tooltip(__('Products that don\'t limit sales count as in stock.', 'ml-slider'), array('line-height' => '20px'))
            . '</label>';
        $html .= $this->dropdown_field(
            'attachment[' . esc_attr($this->slide->ID) . '][settings][filters][stock]',
            $stock_options,
            $this->get_filter_value('stock', $this->stock_options())
        );
        $html .= '</div>';

        return $html;
    }

    /**
     * @return array stock filter values and labels
     */
    private function stock_options()
    {
        return array(
            'all' => __('Select an option', 'ml-slider'),
            'instock' => __('In stock', 'ml-slider'),
            'outofstock' => __('Out of stock', 'ml-slider'),
        );
    }

    /**
     * A saved filter value, or 'all' when it isn't one of the options.
     *
     * @param string $name    Filter name, e.g. stock
     * @param array  $options Allowed values as keys
     * @return string
     */
    private function get_filter_value($name, $options)
    {
        $value = isset($this->slide_settings['filters'][$name]) ? $this->slide_settings['filters'][$name] : 'all';

        return is_string($value) && isset($options[$value]) ? $value : 'all';
    }

    /**
     * Everything in the Product Filters tab.
     *
     * @return string html
     */
    public function get_filter_options()
    {
        return $this->get_approach_filter()
            . "<div class='ppcart-filters' id='ppcart_filters_" . esc_attr($this->slide->ID) . "'>"
            . $this->get_taxonomy_filters()
            . $this->get_product_filters()
            . $this->get_extra_filters()
            . '</div>';
    }

    /**
     * The template tags that the caption template can use, as label => tag.
     *
     * @return array
     */
    public function get_template_tag_options()
    {
        $options = array(
            __('Product Title', 'ml-slider') => '{title}',
            __('Product ID', 'ml-slider') => '{id}',
            __('Product Link', 'ml-slider') => '{link}',
            __('Product Date', 'ml-slider') => '{date}',
            __('Product Content', 'ml-slider') => '{content}',
            __('Product Content (with formatting)', 'ml-slider') => '{content_with_formatting}',
            __('Product Image URL', 'ml-slider') => '{thumb}',
            __('Product Categories', 'ml-slider') => '{cats}',
            __('Product Tags', 'ml-slider') => '{tags}',
            __('Price', 'ml-slider') => '{price}',
            __('Payment Plans', 'ml-slider') => '{plans}',
            __('Buy URL', 'ml-slider') => '{buy_url}',
            __('Stock Left', 'ml-slider') => '{stock}',
            __('Availability', 'ml-slider') => '{availability}',
        );

        return apply_filters("metaslider_{$this->identifier}_template_tags", $options);
    }

    /**
     * Generate the template tag drop down list
     *
     * @return string drop down list HTML
     */
    private function get_template_tags()
    {
        $html = "<select name='template_tags' class='mb-2 ms-ppcart-template-tags' style='display:none;'>";
        $html .= "<option disabled='disabled' selected='selected'>" . esc_html__('Insert Product Details', 'ml-slider') . '</option>';

        foreach ($this->get_template_tag_options() as $title => $value) {
            $html .= "<option value='" . esc_attr($value) . "'>" . esc_html($title) . '</option>';
        }

        $custom_fields = $this->get_custom_fields();
        if (! empty($custom_fields)) {
            $html .= "<optgroup label='" . esc_attr__('Custom Fields', 'ml-slider') . "'>";
            foreach ($custom_fields as $key) {
                $html .= "<option value='" . esc_attr('{' . $key . '}') . "'>" . esc_html($key) . '</option>';
            }
            $html .= '</optgroup>';
        }

        $html .= '</select>';

        return $html;
    }

    /**
     * Generate the order by drop down lists
     *
     * @return string drop down list HTML
     */
    private function get_order_by_options()
    {
        $selected_option = $this->get_order_by();

        $options = array(
            __('Publish Date', 'ml-slider') => 'date',
            __('Product ID', 'ml-slider') => 'ID',
            __('Author', 'ml-slider') => 'author',
            __('Product Title', 'ml-slider') => 'title',
            __('Product Slug', 'ml-slider') => 'name',
            __('Modified Date', 'ml-slider') => 'modified',
            __('Random', 'ml-slider') => 'rand',
            __('Price', 'ml-slider') => 'price',
            __('Stock Quantity', 'ml-slider') => 'stock',
        );

        $html = "<select name='attachment[" . esc_attr($this->slide->ID) . "][settings][order_by]' class='w-auto mr-2 ppcart-order-by'>";
        foreach ($options as $title => $value) {
            $html .= "<option value='" . esc_attr($value) . "'" . selected($selected_option, $value, false) . '>' . esc_html($title) . '</option>';
        }
        $html .= '</select>';

        return $html;
    }

    /**
     * Generate the limit field
     *
     * @return string html
     */
    private function get_limit_options()
    {
        return "<input value='" . esc_attr($this->get_number_of_posts()) . "' type='number' step='1' min='1' max='" . esc_attr(self::MAX_PRODUCTS) . "' name='attachment[" . esc_attr($this->slide->ID) . "][settings][number_of_posts]' style='width:65px'>";
    }

    /**
     * Custom fields (meta keys without a leading underscore) used on products.
     *
     * @return array
     */
    public function get_custom_fields()
    {
        static $keys = null;

        if (null !== $keys) {
            return $keys;
        }

        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery -- the LIKE pattern is a hardcoded literal, not user input
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-only list of meta keys, cached for the request
        $keys = $wpdb->get_col($wpdb->prepare(
            "SELECT pm.meta_key
            FROM $wpdb->postmeta pm
            INNER JOIN $wpdb->posts p ON p.ID = pm.post_id
            WHERE p.post_type = %s
            GROUP BY pm.meta_key
            HAVING pm.meta_key NOT LIKE '\_%'
            ORDER BY pm.meta_key
            LIMIT %d",
            MetaPPCartHelper::POST_TYPE,
            (int) apply_filters("metaslider_{$this->identifier}_custom_fields_limit", self::MAX_CUSTOM_FIELDS)
        ));
        // phpcs:enable WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery

        $keys = is_array($keys) ? $keys : array();
        natcasesort($keys);
        $keys = array_values($keys);

        return $keys;
    }

    /**
     * Generate the 'link to' drop down list
     *
     * @return string drop down list HTML
     */
    private function get_link_to_options()
    {
        $selected_option = isset($this->slide_settings['link_to']) ? $this->slide_settings['link_to'] : 'slug';
        $options = array(
            __('Disabled', 'ml-slider') => 'disabled',
            __('Product Page', 'ml-slider') => 'slug',
        );

        $html = "<select class='link_to' name='attachment[" . esc_attr($this->slide->ID) . "][settings][link_to]'>";
        foreach ($options as $title => $value) {
            $html .= "<option value='" . esc_attr($value) . "'" . selected($selected_option, $value, false) . '>' . esc_html($title) . '</option>';
        }

        $custom_fields = $this->get_custom_fields();
        if (! empty($custom_fields)) {
            $html .= "<optgroup label='" . esc_attr__('Custom Fields', 'ml-slider') . "'>";
            foreach ($custom_fields as $key) {
                $html .= "<option value='" . esc_attr($key) . "'" . selected($selected_option, $key, false) . '>' . esc_html($key) . '</option>';
            }
            $html .= '</optgroup>';
        }

        $html .= '</select>';

        return $html;
    }

    /**
     * Generate the sort direction drop down list
     *
     * @return string drop down list HTML
     */
    private function get_order_direction_options()
    {
        $options = array(
            __('DESC', 'ml-slider') => 'DESC',
            __('ASC', 'ml-slider') => 'ASC',
        );

        $style = 'rand' === $this->get_order_by() ? " style='display:none;'" : '';
        $html = "<select name='attachment[" . esc_attr($this->slide->ID) . "][settings][order]' class='w-auto ppcart-order'{$style}>";

        foreach ($options as $title => $value) {
            $html .= "<option value='" . esc_attr($value) . "'" . selected($this->get_order(), $value, false) . '>' . esc_html($title) . '</option>';
        }

        $html .= '</select>';

        return $html;
    }

    /**
     * Per-device title length fields
     *
     * @return string html
     */
    private function get_title_length_options()
    {
        $devices = array(
            'smartphone' => __('Smartphone', 'ml-slider'),
            'tablet' => __('Tablet', 'ml-slider'),
            'laptop' => __('Laptop', 'ml-slider'),
            'desktop' => __('Desktop', 'ml-slider'),
        );

        $html = "<div class='flex items-center justify-start'>";

        foreach ($devices as $device => $label) {
            $length = isset($this->slide_settings['title_length_' . $device]) ? $this->slide_settings['title_length_' . $device] : 100;

            $html .= "<span class='css-prop-wrap'><span>" . esc_html($label) . '</span><br>';
            $html .= "<input type='number' min='10' step='1' name='attachment[" . esc_attr($this->slide->ID) . "][settings][title_length_" . esc_attr($device) . "]' value='" . esc_attr($length) . "' class='mr-2' style='width: 80px;'>";
            $html .= '</span>';
        }

        $html .= "<span class='mt-4'>" . esc_html__('chars', 'ml-slider') . '</span>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Options for the "source products" select
     *
     * @return array
     */
    private function get_setup_select_options()
    {
        return array(
            array(
                'label' => __('Filter by categories and tags', 'ml-slider'),
                'value' => 'taxonomies',
            ),
            array(
                'label' => __('Filter by products', 'ml-slider'),
                'value' => 'selected_posts',
            ),
        );
    }

    /**
     * @return string ASC or DESC
     */
    private function get_order()
    {
        return isset($this->slide_settings['order']) && 'ASC' === $this->slide_settings['order'] ? 'ASC' : 'DESC';
    }

    /**
     * @return string the order by field
     */
    private function get_order_by()
    {
        $allowed = array('date', 'ID', 'author', 'title', 'name', 'modified', 'rand', 'price', 'stock');

        return isset($this->slide_settings['order_by']) && in_array($this->slide_settings['order_by'], $allowed, true)
            ? $this->slide_settings['order_by']
            : 'date';
    }

    /**
     * @return int number of products to show
     */
    private function get_number_of_posts()
    {
        $number = isset($this->slide_settings['number_of_posts']) ? (int) $this->slide_settings['number_of_posts'] : 3;

        return max(1, min(self::MAX_PRODUCTS, $number));
    }

    /**
     * @param string $taxonomy_name Taxonomy
     * @return array selected term IDs
     */
    private function get_selected_terms($taxonomy_name)
    {
        if (empty($this->slide_settings['taxonomies'][$taxonomy_name]) || ! is_array($this->slide_settings['taxonomies'][$taxonomy_name])) {
            return array();
        }

        return array_values(array_filter(array_map('intval', $this->slide_settings['taxonomies'][$taxonomy_name])));
    }

    /**
     * @return array selected product IDs
     */
    private function get_selected_posts()
    {
        if (empty($this->slide_settings['posts']) || ! is_array($this->slide_settings['posts'])) {
            return array();
        }

        return array_values(array_filter(array_map('intval', $this->slide_settings['posts'])));
    }

    /**
     * @return string taxonomies or selected_posts
     */
    private function get_selected_approach()
    {
        return isset($this->slide_settings['approach']) && 'selected_posts' === $this->slide_settings['approach']
            ? 'selected_posts'
            : 'taxonomies';
    }

    /**
     * Build the query arguments for the products to show
     *
     * @return array
     */
    public function get_post_args()
    {
        $order_by = $this->get_order_by();

        $args = array(
            'post_type' => MetaPPCartHelper::POST_TYPE,
            'post_status' => 'publish',
            'posts_per_page' => $this->get_number_of_posts(),
            'order' => $this->get_order(),
            'ignore_sticky_posts' => true,
            // Password-protected products are never shown
            'has_password' => false,
        );

        // Prices live inside each payment plan, so products are sorted by price after the query
        if ('price' === $order_by) {
            $args['posts_per_page'] = self::MAX_PRICE_SORTED;
        }

        if ('selected_posts' === $this->get_selected_approach()) {
            $selected_posts = $this->get_selected_posts();

            if (count($selected_posts)) {
                $args['post__in'] = $selected_posts;
            }
        } else {
            $tax_query = array();

            foreach ($this->helper->get_taxonomies() as $taxonomy_name) {
                $terms = $this->get_selected_terms($taxonomy_name);

                if (count($terms)) {
                    $tax_query[] = array(
                        'taxonomy' => $taxonomy_name,
                        'field' => 'term_id',
                        'terms' => $terms,
                    );
                }
            }

            if (count($tax_query)) {
                $args['tax_query'] = array_merge(array('relation' => 'OR'), $tax_query); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the user picks terms to filter by
            }
        }

        $meta_query = array();
        $slider_settings = get_post_meta($this->slider->ID, 'ml-slider_settings', true);
        $include_no_image = isset($this->slide_settings['posts_with_no_image']) && 'on' === $this->slide_settings['posts_with_no_image'];
        $is_flex = isset($slider_settings['type']) && 'flex' === $slider_settings['type'];

        // Only FlexSlider can show a product without an image, so otherwise ask only for products with one
        if (! $is_flex || ! $include_no_image) {
            $meta_query[] = array('key' => '_thumbnail_id', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC');
        }

        // PublishPress Cart sells out a product that manages stock once its limit is below 1
        $stock = $this->get_filter_value('stock', $this->stock_options());
        if ('outofstock' === $stock) {
            $meta_query[] = array(
                'relation' => 'AND',
                array('key' => '_ppcart_manage_stock', 'value' => '1'),
                array(
                    'relation' => 'OR',
                    array('key' => '_ppcart_limit', 'compare' => 'NOT EXISTS'),
                    array('key' => '_ppcart_limit', 'value' => 1, 'compare' => '<', 'type' => 'NUMERIC'),
                ),
            );
        } elseif ('instock' === $stock) {
            $meta_query[] = array(
                'relation' => 'OR',
                array('key' => '_ppcart_manage_stock', 'compare' => 'NOT EXISTS'),
                array('key' => '_ppcart_manage_stock', 'value' => '1', 'compare' => '!='),
                array('key' => '_ppcart_limit', 'value' => 1, 'compare' => '>=', 'type' => 'NUMERIC'),
            );
        }

        if ('stock' === $order_by) {
            // EXISTS or NOT EXISTS sorts by stock without dropping products that don't track it
            $meta_query[] = array(
                'relation' => 'OR',
                array(
                    'key' => '_ppcart_limit',
                    'compare' => 'EXISTS',
                ),
                // Sort by this clause: its join is on the limit key, so a product without a limit gets NULL instead of another meta value
                'ms_ppcart_sort' => array(
                    'key' => '_ppcart_limit',
                    'compare' => 'NOT EXISTS',
                    'type' => 'NUMERIC',
                ),
            );
            $args['orderby'] = array(
                'ms_ppcart_sort' => $args['order'],
                'date' => 'DESC',
            );
        } elseif ('price' === $order_by) {
            $args['orderby'] = 'date';
        } elseif (in_array($order_by, array('ID', 'rand'), true)) {
            $args['orderby'] = $order_by;
        } else {
            $args['orderby'] = 'post_' . $order_by;
        }

        if (count($meta_query)) {
            $args['meta_query'] = array_merge(array('relation' => 'AND'), $meta_query); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- image, stock filter and stock sort
        }

        return apply_filters("metaslider_{$this->identifier}_args", $args, $this->slide, $this->settings, $this->slide_settings, $this->slider);
    }

    /**
     * The products this slide shows, in order, after every filter.
     *
     * @return WP_Post[]
     */
    public function get_products()
    {
        if (! $this->helper->is_cart_active()) {
            return array();
        }

        $products = array();
        $limit = $this->get_number_of_posts();

        if ('price' === $this->get_order_by()) {
            // Posts are loaded one by one, so only the ones up to the limit are read
            $posts = $this->get_price_sorted_ids();
        } else {
            $query = new WP_Query($this->get_post_args());
            $posts = $query->posts;
        }

        foreach ($posts as $post) {
            if (count($products) >= $limit) {
                break;
            }

            $post = get_post($post);
            if (! $post) {
                continue;
            }

            if (! $this->should_skip_post($post, wp_list_pluck($products, 'ID'))) {
                $products[] = $post;
            }
        }

        return $products;
    }

    /**
     * Product IDs sorted by their lowest current price, products without a price last.
     * Cached for an hour, and until a product is saved or deleted.
     *
     * @return int[]
     */
    private function get_price_sorted_ids()
    {
        $args = array_merge($this->get_post_args(), array('fields' => 'ids'));
        $cache_key = 'ms_ppcart_price_' . md5(wp_json_encode($args) . $this->get_order() . get_option(self::PRICE_CACHE_OPTION, ''));
        $cached = get_transient($cache_key);

        if (is_array($cached)) {
            return $cached;
        }

        $query = new WP_Query($args);
        $ids = array_map('intval', $query->posts);
        $direction = 'ASC' === $this->get_order() ? 1 : -1;
        $prices = array();

        foreach ($ids as $id) {
            $info = $this->helper->get_price_info($id);
            $prices[$id] = null === $info ? null : $info['current'];
        }

        usort($ids, function ($a, $b) use ($prices, $direction) {
            if (null === $prices[$a] || null === $prices[$b]) {
                return (null === $prices[$a]) - (null === $prices[$b]);
            }

            return $direction * ($prices[$a] <=> $prices[$b]);
        });

        // An hour at most, since scheduled sales change prices without a product save
        set_transient($cache_key, $ids, HOUR_IN_SECONDS);

        return $ids;
    }

    /**
     * Whether a product should be left out of the slideshow.
     *
     * @param WP_Post $post         The product
     * @param array   $existing_ids Products already shown
     * @return bool true = skip the product
     */
    protected function should_skip_post($post, $existing_ids)
    {
        if (in_array($post->ID, $existing_ids, true)) {
            return true;
        }

        $slider_settings = get_post_meta($this->slider->ID, 'ml-slider_settings', true);

        if (apply_filters("metaslider_{$this->identifier}_hide_password_protected", post_password_required($post), $this->slider->ID, $slider_settings, $post)) {
            return true;
        }

        $stock = $this->get_filter_value('stock', $this->stock_options());
        if ('all' !== $stock && $stock !== $this->helper->get_stock_status($post->ID)) {
            return true;
        }

        $include_no_image = isset($this->slide_settings['posts_with_no_image']) && 'on' === $this->slide_settings['posts_with_no_image'];
        $is_flex = isset($slider_settings['type']) && 'flex' === $slider_settings['type'];

        // Only FlexSlider can show a product without an image, as a caption on a blank slide
        if ((! $is_flex || ! $include_no_image) && ! $this->helper->get_thumb_id($post->ID)) {
            return true;
        }

        return false;
    }

    /**
     * How many slides the current settings produce
     *
     * @return int
     */
    protected function get_slides_count()
    {
        return count($this->get_products());
    }

    /**
     * Build one slide per product.
     *
     * @return array slide HTML
     */
    protected function get_public_slide()
    {
        $slider_settings = get_post_meta($this->slider->ID, 'ml-slider_settings', true);

        // Only FlexSlider can show these slides, like the WooCommerce slide in Pro
        if (! isset($slider_settings['type']) || 'flex' !== $slider_settings['type']) {
            return array();
        }

        $products = $this->get_products();

        if (! count($products)) {
            return array();
        }

        add_filter('metaslider_flex_slider_parameters', array($this, 'get_flex_slider_parameters'), 10, 3);

        global $post;
        $original_post = $post;
        $slides = array();

        foreach ($products as $product) {
            $post = $product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- template tags read the current post, restored below
            setup_postdata($post);

            $slides[] = $this->get_flex_slider_markup($this->get_slide_data($product, $slider_settings), $product->ID);
        }

        $post = $original_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restore the original post
        wp_reset_postdata();

        // Enqueued while rendering: metaslider_register_public_styles has already fired by now
        $this->enqueue_public_styles();

        return $slides;
    }

    /**
     * The details of one product's slide.
     *
     * @param WP_Post $product         The product
     * @param array   $slider_settings Slideshow settings
     * @return array
     */
    public function get_slide_data($product, $slider_settings)
    {
        $link_to = isset($this->slide_settings['link_to']) ? $this->slide_settings['link_to'] : 'slug';

        switch ($link_to) {
            case 'slug':
                $url = get_permalink($product);
                break;
            case 'disabled':
                $url = '';
                break;
            default:
                $url = (string) get_post_meta($product->ID, $link_to, true);
        }

        $caption = apply_filters(
            "metaslider_{$this->identifier}_caption",
            $this->render_custom_template(),
            $this->slider->ID,
            $slider_settings,
            $product
        );
        $caption = $this->restore_brackets(do_shortcode($caption));

        $image_id = $this->helper->get_thumb_id($product->ID);

        $slide = array(
            'id' => $image_id ? $image_id : $product->ID,
            'width' => $this->image_cropped_size('width'),
            'height' => $this->image_cropped_size('height'),
            'url' => $url,
            'title' => '',
            'alt' => $image_id ? (string) get_post_meta($image_id, '_wp_attachment_image_alt', true) : '',
            'target' => '_self',
            // Already HTML: decoding entities here would turn product text like &lt;script&gt; into tags
            'caption' => $caption,
            'caption_raw' => $caption,
            'excerpt' => get_the_excerpt($product),
            'rel' => '',
            'thumb' => $image_id ? $this->helper->get_thumb_url($product->ID, $this->slider->ID) : '',
        );

        return apply_filters("metaslider_{$this->identifier}_slide_attributes", $slide, $this->slider->ID, $slider_settings);
    }

    /**
     * Front-end styles for the button, badge and prices, plus the button colors set in captions.
     *
     * @return void
     */
    private function enqueue_public_styles()
    {
        if (isset($this->settings['printCss']) && ! filter_var($this->settings['printCss'], FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        wp_enqueue_style(
            "metaslider-{$this->identifier}-public",
            plugins_url('assets/public' . metaslider_asset_suffix() . '.css', __FILE__),
            array(),
            METASLIDER_VERSION
        );

        $css = array_diff_key($this->button_css, $this->printed_button_css);

        if (count($css)) {
            wp_add_inline_style("metaslider-{$this->identifier}-public", implode('', $css));
            $this->printed_button_css += $css;
        }
    }

    /**
     * The default caption: title, price and buy button.
     *
     * @return string
     */
    public function get_default_caption_template()
    {
        return '<p>{price}</p><p>{title}</p><div>' . self::BUY_BUTTON_SHORTCODE . '</div>';
    }

    /**
     * Fill the caption template for the current product.
     *
     * @return string
     */
    public function render_custom_template()
    {
        $content = isset($this->slide_settings['custom_template']) && strlen($this->slide_settings['custom_template'])
            ? $this->slide_settings['custom_template']
            : $this->get_default_caption_template();

        // Only read by the metaslider_filter_unsafe_html filters, so shortcodes don't need to run here
        $slide = array(
            'id' => $this->slide->ID,
            'caption' => $content,
            'caption_raw' => $content,
        );

        // apply filters first, so we can override the default tags
        $content = apply_filters("metaslider_{$this->identifier}_template", $content);

        $product_id = get_the_ID();
        $separator = apply_filters("metaslider_{$this->identifier}_taxonomy_separator", ', ');

        // Tags that take options go first, so the plain replacements below can't break them
        $content = preg_replace_callback('/\{content(?: limit=(\d+))?\}/', function ($matches) {
            $limit = isset($matches[1]) ? (int) $matches[1] : -1;
            return $this->protect($limit > 0 ? $this->change_content_length(get_the_content(), $limit) : get_the_content());
        }, $content);

        $content = preg_replace_callback('/\{content_with_formatting(?: limit=(\d+))?\}/', function ($matches) {
            $formatted = str_replace(']]>', ']]&gt;', apply_filters('the_content', get_the_content()));
            $limit = isset($matches[1]) ? (int) $matches[1] : -1;
            return $this->protect($limit > 0 ? $this->change_content_length_by_block($formatted, $limit) : $formatted);
        }, $content);

        $content = preg_replace_callback('/\{cats(?:\s+limit=(\d+))?(?:\s+links=(true|false))?(?:\s+limit=(\d+))?\}/', function ($matches) use ($product_id, $separator) {
            $limit = ! empty($matches[1]) ? (int) $matches[1] : (! empty($matches[3]) ? (int) $matches[3] : -1);
            $links = ! empty($matches[2]) ? filter_var($matches[2], FILTER_VALIDATE_BOOLEAN) : true;
            return $this->protect($this->term_list($product_id, 'ppcart_product_cat', $separator, $limit, $links));
        }, $content);

        $content = preg_replace_callback('/\{tags(?:\s+limit=(\d+))?(?:\s+links=(true|false))?(?:\s+limit=(\d+))?\}/', function ($matches) use ($product_id, $separator) {
            $limit = ! empty($matches[1]) ? (int) $matches[1] : (! empty($matches[3]) ? (int) $matches[3] : -1);
            $links = ! empty($matches[2]) ? filter_var($matches[2], FILTER_VALIDATE_BOOLEAN) : true;
            return $this->protect($this->term_list($product_id, 'ppcart_product_tag', $separator, $limit, $links));
        }, $content);

        $replacements = array(
            '{title}' => $this->helper->responsive_title_tag($this->slide_settings),
            '{id}' => $product_id,
            '{author}' => get_the_author(),
            '{author_link}' => get_the_author_link(),
            '{date}' => get_the_date(),
            '{thumb}' => (string) wp_get_attachment_url(get_post_thumbnail_id($product_id)),
            '{link}' => get_permalink($product_id),
            '{permalink}' => get_permalink($product_id),
            '{price}' => $this->helper->get_price_html($product_id),
            '{plans}' => $this->helper->get_plans_html($product_id),
            '{buy_url}' => get_permalink($product_id),
            '{stock}' => $this->helper->get_stock($product_id),
            '{availability}' => $this->helper->is_closed($product_id)
                ? esc_html__('Not available', 'ml-slider')
                : esc_html__('Available', 'ml-slider'),
        );

        // Product data is never run as shortcodes or tags, only the template around it
        $content = strtr($content, array_map(array($this, 'protect'), $replacements));
        $content = $this->process_custom_tags($content);

        if (isset($this->slide_settings['nl2br']) && 'on' === $this->slide_settings['nl2br']) {
            $content = nl2br($content);
        }

        // Remove unsafe html but let users that rely on this to override
        if (apply_filters('metaslider_filter_unsafe_html', true, $slide, $this->slider->ID, $this->settings) && ! empty($content)) {
            $content = metaslider_filter_unsafe_html($content, $slide, $this->slider->ID, $this->settings);
        }

        return $content;
    }

    /**
     * A product's categories or tags as text, optionally linked and limited.
     *
     * @param int    $product_id Product ID
     * @param string $taxonomy   Taxonomy
     * @param string $separator  Text between terms
     * @param int    $limit      Most terms to show, -1 for all
     * @param bool   $links      Link each term to its archive
     * @return string
     */
    private function term_list($product_id, $taxonomy, $separator = ', ', $limit = -1, $links = true)
    {
        $terms = wp_get_post_terms($product_id, $taxonomy);

        if (! $terms || is_wp_error($terms)) {
            return '';
        }

        if ($limit > 0) {
            $terms = array_slice($terms, 0, $limit);
        }

        $items = array();

        foreach ($terms as $term) {
            $term_link = get_term_link($term, $taxonomy);

            $items[] = $links && ! is_wp_error($term_link)
                ? '<a href="' . esc_url($term_link) . '">' . esc_html($term->name) . '</a>'
                : esc_html($term->name);
        }

        return implode($separator, $items);
    }

    /**
     * Shorten text to a number of words, without HTML
     *
     * @param string  $content Raw content
     * @param integer $limit   Number of words to show
     * @return string
     */
    private function change_content_length($content, $limit)
    {
        $content = wp_strip_all_tags(str_replace(']]>', ']]&gt;', strip_shortcodes($content)));
        $words = preg_split('/\s+/', trim($content));
        $result = implode(' ', array_slice($words, 0, $limit));

        if (count($words) > $limit) {
            $result .= apply_filters("metaslider_{$this->identifier}_content_more", '...');
        }

        return $result;
    }

    /**
     * Keep only the first blocks (paragraph, div, heading, list) of formatted content
     *
     * @param string  $content Formatted content
     * @param integer $limit   Number of blocks to keep
     * @return string
     */
    private function change_content_length_by_block($content, $limit)
    {
        $content = str_replace(']]>', ']]&gt;', strip_shortcodes($content));
        $pattern = '/<\s*(p|div|h1|h2|h3|h4|h5|h6|ul|ol)(?=\s|>)(?:[^>=]|=\'[^\']*\'|="[^"]*"|=[^\'"\s]*)*>.*?<\/\s*\1\s*>/s';

        preg_match_all($pattern, $content, $matches);

        return implode('', array_slice($matches[0], 0, $limit));
    }

    /**
     * Replace any tag that's left with the custom field of the same name
     *
     * @param string $content Caption content
     * @return string
     */
    private function process_custom_tags($content)
    {
        return preg_replace_callback('/\{([A-Za-z0-9_\-]+)\}/', function ($matches) {
            // Private fields like _ppcart_* are never shown
            if (is_protected_meta($matches[1], 'post')) {
                return '';
            }

            $value = get_post_meta(get_the_ID(), $matches[1], true);
            return is_scalar($value) ? $this->protect((string) $value) : '';
        }, $content);
    }

    /**
     * Swap shortcode and tag brackets in product data for markers, so do_shortcode() and the tag
     * replacement skip them. The markers survive HTMLPurifier, unlike entities, which it decodes.
     *
     * @param string|int $value Product data
     * @return string
     */
    private function protect($value)
    {
        return strtr((string) $value, self::BRACKET_MARKERS);
    }

    /**
     * Turn the markers from protect() into entities, after do_shortcode() has run.
     *
     * @param string $content Caption
     * @return string
     */
    private function restore_brackets($content)
    {
        return strtr($content, array_combine(self::BRACKET_MARKERS, array('&#91;', '&#93;', '&#123;', '&#125;')));
    }

    /**
     * Generate flex slider markup
     *
     * @param array   $slide   Slide details
     * @param integer $post_id Product ID
     * @return string slide html
     */
    private function get_flex_slider_markup($slide, $post_id)
    {
        $has_image = ! empty($slide['thumb']);
        $html = '';

        if ($has_image) {
            $attributes = apply_filters('metaslider_flex_slider_image_attributes', array(
                'src' => $slide['thumb'],
                'height' => $slide['height'],
                'width' => $slide['width'],
                'alt' => $slide['alt'],
                'rel' => $slide['rel'],
                'title' => $slide['title'],
                'class' => 'msDefaultImage',
            ), $slide, $this->slider->ID);

            if (isset($this->settings['smartCrop']) && 'disabled_pad' === $this->settings['smartCrop']) {
                $attributes['style'] = $this->flex_smart_pad($slide);
            }

            $html = $this->build_image_tag($attributes);
        }

        $anchor_attributes = apply_filters('metaslider_flex_slider_anchor_attributes', array(
            'href' => $slide['url'],
            'target' => $slide['target'],
        ), $slide, $this->slider->ID);

        if ($has_image && strlen($anchor_attributes['href'])) {
            $html = $this->build_anchor_tag($anchor_attributes, $html);
        }

        if (strlen($slide['caption'])) {
            if (! $has_image) {
                $html .= "<div class='ms-slide-image-placeholder'></div>";
            }

            $html .= "<div class='caption-wrap" . ($has_image ? '' : ' ms-slide-no-image') . "'><div class='caption'>" . $slide['caption'] . '</div></div>';
        }

        $attributes = array(
            'class' => "slide-{$this->slide->ID} ms-ppcart post-{$post_id} {$this->get_mobile_css_class($this->slide->ID)}",
            'style' => 'display: none; width: 100%;',
            'data-slide-type' => $this->identifier,
            'data-date' => $this->slide->post_date,
        );

        $thumb_id = $has_image ? $this->helper->get_thumb_id($post_id) : $post_id;

        if ($has_image) {
            $attributes['data-filename'] = wp_basename((string) wp_get_attachment_url($thumb_id));
        }

        $attributes = apply_filters('metaslider_flex_slider_li_attributes', $attributes, $thumb_id, $this->slider->ID, $this->settings);

        $li = '<li';
        foreach ($attributes as $att => $val) {
            $li .= ' ' . $att . '="' . esc_attr($val) . '"';
        }
        $li .= '>' . $html . '</li>';

        return apply_filters('metaslider_image_flex_slider_markup', $li, $slide, $this->settings);
    }

    /**
     * Top margin or width that keeps a padded image from stretching past the slideshow height
     *
     * @param array $slide Slide details
     * @return string
     */
    private function flex_smart_pad($slide)
    {
        $meta = wp_get_attachment_metadata($slide['id']);

        if (! isset($meta['width'], $meta['height']) || ! $meta['width'] || empty($this->settings['width'])) {
            return '';
        }

        $container_width = (float) $this->settings['width'];
        $container_height = (float) $this->settings['height'];
        $new_image_height = $meta['height'] * ($container_width / $meta['width']);

        if ($new_image_height < $container_height) {
            return 'margin-top: ' . ((($container_height - $new_image_height) / 2) / $container_width) * 100 . '%';
        }

        return 'margin: 0 auto; width: ' . ($container_height / $new_image_height) * 100 . '%';
    }

    /**
     * Draw a blank image for products without one, and shorten titles per device.
     *
     * @param array $options   Slideshow options
     * @param int   $slider_id Slideshow ID
     * @param array $settings  Slideshow settings
     * @return array
     */
    public function get_flex_slider_parameters($options, $slider_id, $settings)
    {
        $width = $this->image_cropped_size('width');
        $height = $this->image_cropped_size('height');
        $slider_id = (int) $slider_id;

        if ((int) $width > 0 && (int) $height > 0) {
            $width = (int) $width;
            $height = (int) $height;

            // Every statement ends with a semicolon: the admin preview's srcdoc can collapse the newlines ASI needs
            $options['start'] = isset($options['start']) ? $options['start'] : array();
            $options['start'][] = "var ms_ppcart_placeholder = '#metaslider_{$slider_id} .ms-ppcart .ms-slide-image-placeholder';
                if ($(ms_ppcart_placeholder).length > 0) {
                    var ms_ppcart_canvas = document.createElement('canvas');
                    ms_ppcart_canvas.width = {$width};
                    ms_ppcart_canvas.height = {$height};
                    var ms_ppcart_blank = ms_ppcart_canvas.toDataURL('image/png');
                    $(ms_ppcart_placeholder).each(function () {
                        if ($(this).find('img').length === 0) {
                            $(this).append($('<img />').attr({ src: ms_ppcart_blank, width: {$width}, height: {$height}, alt: '', 'class': 'msDefaultImage' }));
                        }
                    });
                }";
        }

        $titles_js = $this->helper->responsive_titles_js();
        if ($titles_js) {
            $options['init'] = isset($options['init']) ? $options['init'] : array();
            $options['init'][] = $titles_js;
        }

        // we don't want this filter hanging around if there's more than one slideshow on the page
        remove_filter('metaslider_flex_slider_parameters', array($this, 'get_flex_slider_parameters'));

        return $options;
    }

    /**
     * Let the title span keep the data attributes that shorten it per device.
     *
     * @param object $config HTML Purifier config
     * @param array  $slide  Slide details
     * @return object
     */
    public function html_purifier_config($config, $slide)
    {
        $slide_type = isset($slide['id']) ? get_post_meta($slide['id'], 'ml-slider_type', true) : false;

        if ($this->identifier !== $slide_type || ! method_exists($config, 'getHTMLDefinition')) {
            return $config;
        }

        $definition = $config->getHTMLDefinition(true);

        if ($definition && method_exists($definition, 'addAttribute')) {
            foreach (array('data-title', 'data-smartphone-length', 'data-tablet-length', 'data-laptop-length', 'data-desktop-length') as $attribute) {
                $definition->addAttribute('span', $attribute, 'Text');
            }
        }

        return $config;
    }

    /**
     * Return wp_iframe
     *
     * @return void
     */
    public function get_iframe()
    {
        return wp_iframe(array($this, 'iframe'));
    }

    /**
     * Contents of the "PublishPress Cart" tab in the "Add Slide" window
     *
     * @return void
     */
    public function iframe()
    {
        wp_enqueue_style('media-views');
        wp_enqueue_style(
            "metaslider-{$this->identifier}-style",
            plugins_url('assets/style' . metaslider_asset_suffix() . '.css', __FILE__),
            false,
            METASLIDER_VERSION
        );

        $active = $this->helper->is_cart_active();

        if (! $active) {
            // Same layout as the Pro slide type landing tabs
            wp_enqueue_style('metaslider-upgrade-styles', METASLIDER_ADMIN_URL . 'assets/css/upgrade' . metaslider_asset_suffix() . '.css', false, METASLIDER_ASSETS_VERSION);
        }

        if ($active) {
            wp_enqueue_script(
                "metaslider-{$this->identifier}-iframe",
                plugins_url('assets/iframe' . metaslider_asset_suffix() . '.js', __FILE__),
                array('jquery'),
                METASLIDER_VERSION,
                true
            );
            wp_localize_script("metaslider-{$this->identifier}-iframe", "metaslider_{$this->identifier}_iframe", array(
                'nonce' => wp_create_nonce("metaslider_create_{$this->identifier}_slide"),
            ));
        }
        ?>
        <div class="metaslider">
            <div class="ppcart">
                <?php if ($active) : ?>
                    <h2 class="ms-slide-type-heading-desc"><?php echo esc_html(sprintf(/* translators: %s: PublishPress Cart, the plugin name */ __('Create slideshows with your %s products', 'ml-slider'), MetaPPCartHelper::PLUGIN_NAME)); ?></h2>
                    <div class="media-embed">
                        <div class="embed-form">
                            <label for="ms-ppcart-approach"><?php esc_html_e('Select the source products:', 'ml-slider'); ?></label>
                            <select id="ms-ppcart-approach" class="approach">
                                <?php foreach ($this->get_setup_select_options() as $option) : ?>
                                    <option value="<?php echo esc_attr($option['value']); ?>"><?php echo esc_html($option['label']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p><?php echo esc_html(sprintf(/* translators: %s: PublishPress Cart, the plugin name */ __('You can continue configuring your %s slide after clicking "Add to slideshow".', 'ml-slider'), MetaPPCartHelper::PLUGIN_NAME)); ?></p>
                        </div>
                    </div>
                <?php else : ?>
                    <?php $install = $this->helper->install_action(); ?>
                    <div class="ms-panel-container-ad ms-ppcart-landing">
                        <div class="left"><img src="<?php echo esc_url(plugins_url('assets/plugin-banner.png', __FILE__)); ?>" alt="" width="1544" height="500" /></div>
                        <div>
                            <h2><?php echo esc_html(sprintf(/* translators: %s: PublishPress Cart, the plugin name */ __('Create slideshows with your %s products', 'ml-slider'), MetaPPCartHelper::PLUGIN_NAME)); ?></h2>
                            <p><?php echo esc_html(sprintf(/* translators: %s: PublishPress Cart, the plugin name */ __('%s turns your WordPress site into a complete checkout for digital products, online courses, coaching, memberships, events, and services.', 'ml-slider'), MetaPPCartHelper::PLUGIN_NAME)); ?></p>
                            <ul class="ms-ppcart-features">
                                <li><?php esc_html_e('Take payments with Stripe and PayPal', 'ml-slider'); ?></li>
                                <li><?php esc_html_e('One-time payments, installments, subscriptions and free trials', 'ml-slider'); ?></li>
                                <li><?php esc_html_e('Sales with start and end dates, and limits on the number of sales', 'ml-slider'); ?></li>
                                <li><?php esc_html_e('Checkout pages that use your theme design, with a block and shortcodes', 'ml-slider'); ?></li>
                                <li><?php esc_html_e('Orders, customers and reports inside WordPress, with no monthly fee', 'ml-slider'); ?></li>
                            </ul>
                            <a class="probutton button button-primary button-hero" href="<?php echo esc_url($install['url']); ?>" target="_top"><?php echo esc_html($install['label']); ?><span class="dashicons <?php echo esc_attr($install['icon']); ?>"></span></a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($active) : ?>
        <div class="media-frame-toolbar">
            <div class="media-toolbar">
                <div class="media-toolbar-primary">
                    <a href="#" class="button media-button button-primary button-large"><?php esc_html_e('Add to slideshow', 'ml-slider'); ?></a>
                </div>
            </div>
        </div>
        <?php endif;
    }

    /**
     * Create a new PublishPress Cart slide
     *
     * @param int   $slider_id Slider ID
     * @param array $fields    Starting settings
     * @return int ID of the created slide
     */
    public function create_slide($slider_id, $fields = array())
    {
        $this->set_slider($slider_id);

        $slide_id = $this->insert_slide(false, $this->identifier, $slider_id);

        $this->add_or_update_or_delete_meta($slide_id, 'settings', array(
            'custom_template' => $this->get_default_caption_template(),
            'approach' => isset($fields['approach']) && 'selected_posts' === $fields['approach'] ? 'selected_posts' : 'taxonomies',
            'number_of_posts' => 3,
        ));

        $this->set_slide($slide_id);
        $this->tag_slide_to_slider();

        return $slide_id;
    }

    /**
     * Save
     *
     * @param array $fields Save fields
     * @return void
     */
    protected function save($fields)
    {
        wp_update_post(array(
            'ID' => $this->slide->ID,
            'menu_order' => isset($fields['menu_order']) ? (int) $fields['menu_order'] : 0,
        ));

        // Without PublishPress Cart the row has no settings fields, so keep what's saved
        if (! isset($fields['settings']) || ! is_array($fields['settings'])) {
            return;
        }

        $this->add_or_update_or_delete_meta($this->slide->ID, 'settings', $this->sanitize_settings($fields['settings']));

        foreach (array('slide', 'caption') as $part) {
            foreach (array('smartphone', 'tablet', 'laptop', 'desktop') as $device) {
                $key = "hide_{$part}_{$device}";
                $this->add_or_update_or_delete_meta(
                    $this->slide->ID,
                    $key,
                    isset($fields[$key]) && 'on' === $fields[$key]
                );
            }
        }
    }

    /**
     * Clean the settings of a slide, as sent by the slide editor
     *
     * @since 3.115.0
     *
     * @param array $settings Raw slide settings
     * @return array
     */
    public function sanitize_settings($settings)
    {
        $clean = array();

        $template = isset($settings['custom_template']) ? (string) $settings['custom_template'] : '';
        // Users who can't post unfiltered HTML get the same cleaning as in a post
        $clean['custom_template'] = current_user_can('unfiltered_html') ? $this->cleanup_content_kses($template) : wp_kses_post($template);

        foreach (array('approach', 'link_to', 'order_by', 'order') as $setting) {
            if (isset($settings[$setting])) {
                $clean[$setting] = sanitize_text_field($settings[$setting]);
            }
        }

        $clean['number_of_posts'] = isset($settings['number_of_posts'])
            ? max(1, min(self::MAX_PRODUCTS, (int) $settings['number_of_posts']))
            : 3;

        foreach (array('smartphone', 'tablet', 'laptop', 'desktop') as $device) {
            if (isset($settings['title_length_' . $device])) {
                $clean['title_length_' . $device] = max(10, (int) $settings['title_length_' . $device]);
            }
        }

        foreach (array('nl2br', 'posts_with_no_image') as $setting) {
            $clean[$setting] = isset($settings[$setting]) && 'on' === $settings[$setting] ? 'on' : 'off';
        }

        $stock = isset($settings['filters']['stock']) ? sanitize_key($settings['filters']['stock']) : 'all';

        $clean['filters'] = array(
            'stock' => array_key_exists($stock, $this->stock_options()) ? $stock : 'all',
        );

        $clean['posts'] = isset($settings['posts']) && is_array($settings['posts'])
            ? array_values(array_filter(array_map('absint', $settings['posts'])))
            : array();

        $clean['taxonomies'] = array();
        foreach ($this->helper->get_taxonomies() as $taxonomy_name) {
            if (isset($settings['taxonomies'][$taxonomy_name]) && is_array($settings['taxonomies'][$taxonomy_name])) {
                $clean['taxonomies'][$taxonomy_name] = array_values(array_filter(array_map('absint', $settings['taxonomies'][$taxonomy_name])));
            }
        }

        return $clean;
    }

    /**
     * Duplicate a slide into a slideshow
     *
     * @param int $slideshow_id Slideshow ID
     * @param int $slide_id     Slide ID
     * @return array|int
     */
    public function duplicate_slide($slideshow_id, $slide_id)
    {
        $old_slide = get_post($slide_id);
        if (! $old_slide) {
            return 0;
        }

        $new_slide_id = wp_insert_post(array(
            'post_title' => $old_slide->post_title,
            'post_name' => sanitize_title($old_slide->post_title),
            'post_status' => 'publish',
            'post_type' => $old_slide->post_type,
            'post_excerpt' => isset($old_slide->post_excerpt) ? $old_slide->post_excerpt : '',
        ));

        foreach (get_post_custom($slide_id) as $key => $values) {
            foreach ($values as $value) {
                add_post_meta($new_slide_id, $key, maybe_unserialize($value));
            }
        }

        foreach (get_post_taxonomies($slide_id) as $taxonomy) {
            wp_set_object_terms($new_slide_id, wp_get_object_terms($slide_id, $taxonomy, array('fields' => 'ids')), $taxonomy);
        }

        $this->set_slide($new_slide_id);
        $this->set_slider($slideshow_id);

        return array('slide_id' => $new_slide_id, 'html' => $this->get_admin_slide());
    }

    /**
     * Ajax handler to duplicate a slide
     *
     * @return void
     */
    public function ajax_duplicate_slide()
    {
        if (! isset($_POST['nonce']) || ! wp_verify_nonce(sanitize_key($_POST['nonce']), "metaslider_duplicate_{$this->identifier}_nonce")) {
            wp_send_json_error(esc_html__('Invalid nonce', 'ml-slider'), 403);
        }

        $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
        if (! current_user_can($capability)) {
            wp_send_json_error(array('message' => __('Access denied', 'ml-slider')), 403);
        }

        if (! isset($_POST['slide_id']) || ! isset($_POST['slider_id'])) {
            wp_send_json_error(array('message' => __('Bad request', 'ml-slider')), 400);
        }

        $slider_id = absint($_POST['slider_id']);
        $slide_id = absint($_POST['slide_id']);
        metaslider_verify_slideshow_for_ajax($slider_id);
        metaslider_verify_slide_for_ajax($slide_id);

        wp_send_json_success($this->duplicate_slide($slider_id, $slide_id), 200);
    }

    /**
     * Ajax search for the product picker
     *
     * @return void
     */
    public function ajax_search_posts()
    {
        if (! isset($_POST['nonce']) || ! wp_verify_nonce(sanitize_key($_POST['nonce']), "metaslider_search_posts_{$this->identifier}_nonce")) {
            wp_send_json_error(esc_html__('Invalid nonce', 'ml-slider'), 403);
        }

        $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
        if (! current_user_can($capability)) {
            wp_send_json_error(array('message' => __('Access denied', 'ml-slider')), 403);
        }

        $args = array(
            'post_type' => MetaPPCartHelper::POST_TYPE,
            'posts_per_page' => 20,
            'post_status' => 'publish',
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
        );

        $search = isset($_POST['search']) ? trim(sanitize_text_field(wp_unslash($_POST['search']))) : '';
        if ('' !== $search) {
            $args['s'] = $search;
        }

        $results = array();
        foreach (get_posts($args) as $product) {
            $results[] = array(
                'id' => $product->ID,
                'title' => get_the_title($product),
            );
        }

        wp_send_json($results, 200);
    }
}
