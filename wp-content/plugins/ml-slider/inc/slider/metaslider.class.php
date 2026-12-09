<?php

if (!defined('ABSPATH')) {
die('No direct access.');
}

/**
 * Generic Slider super class. Extended by library specific classes.
 *
 * This class handles all slider related functionality, including saving settings and outputting
 * the slider HTML (front end and back end)
 */
class MetaSlider
{
    public $id = 0; // slider ID
    public $identifier = 0; // unique identifier
    public $slides = array(); // slides belonging to this slider
    public $settings = array(); // slider settings
    protected $initialized_by_custom_js = false; // true when custom JS fires metaslider/initialized itself

    // Memoized result of get_javascript_parameters() - some of its filters remove
    // themselves after running, so a second call would silently lose their output.
    private $javascript_parameters = null;

    // Random per-render value tying the inline initializer to the wrapper this object printed.
    private $render_token = '';

    /**
     * Constructor
     *
     * @param int   $id                 Slider ID
     * @param array $shortcode_settings Short code settings
     */
    public function __construct($id, $shortcode_settings)
    {
        $this->id = $id;
        $this->settings = array_merge($shortcode_settings, $this->get_settings());
        $this->identifier = 'metaslider_' . $this->id;
        $this->populate_slides();

        add_action('metaslider_admin_table_before', array($this, 'admin_table_before'));
        add_action('metaslider_admin_table_after', array($this, 'admin_table_after'));
    }

    /**
     * Return the unique identifier for the slider (used to avoid javascript conflicts)
     *
     * @return string unique identifier for slider
     */
    protected function get_identifier()
    {
        return $this->identifier;
    }

    /**
     * Whether this slider scopes its init to the wrapper it printed, via a
     * per-render token. Only Nivo needs it (it writes captions as HTML), so the
     * base returns false and other libraries keep the plain id selector.
     *
     * @since 3.115.0
     *
     * @return bool
     */
    protected function scope_init_to_wrapper()
    {
        return false;
    }

    /**
     * Return a random token marking the wrapper this slider printed, so the
     * initializer can't bind to a look-alike element elsewhere on the page.
     *
     * @since 3.115.0
     *
     * @return string Token made of letters and digits
     */
    protected function get_render_token()
    {
        if ('' === $this->render_token) {
            $this->render_token = wp_generate_password(16, false);
        }

        return $this->render_token;
    }

    /**
     * Return the jQuery selector for this slider's root. For sliders that scope
     * to their wrapper, it requires the per-render token so a look-alike element
     * elsewhere on the page can't be initialised; others use the plain id.
     *
     * @since 3.115.0
     *
     * @return string CSS selector
     */
    protected function get_root_selector()
    {
        if (! $this->scope_init_to_wrapper()) {
            return '#' . $this->get_identifier();
        }

        return '#metaslider-id-' . (int) $this->id . '[data-ms-render="' . $this->get_render_token() . '"] #' . $this->get_identifier();
    }

    /**
     * Get settings for the current slider
     *
     * @return array slider settings
     */
    private function get_settings()
    {
        $settings = get_post_meta($this->id, 'ml-slider_settings', true);

        if (
            is_array($settings) &&
            isset($settings['type']) &&
            in_array($settings['type'], array( 'flex', 'coin', 'nivo', 'responsive' ))
        ) {
            // Only trust keys we actually recognise
            $trusted = array_intersect_key($settings, $this->get_default_parameters());

            /* theme_customize doesn't have a fixed scalar default like the other
             * parameters above (its valid keys come from each theme's own
             * customize.php manifest), so it can't live in get_default_parameters().
             * Validate each value against its own field's declared type (color/
             * select/range/font) from that manifest before it can reach render. */
            if (isset($settings['theme_customize']) && is_array($settings['theme_customize'])) {
                $trusted['theme_customize'] = $this->sanitize_theme_customize($settings['theme_customize']);
            }

            return $trusted;
        } else {
            return $this->get_default_parameters();
        }
    }

    /**
     * Validate a slideshow's theme_customize values against the active theme's own
     * customize.php manifest (color/select/range/font types), dropping anything
     * unrecognized or out of bounds before it can reach inline CSS output.
     *
     * @since 3.111.2
     * 
     * @param array $stored Raw theme_customize values from postmeta
     * @return array
     */
    private function sanitize_theme_customize($stored)
    {
        if (!class_exists('MetaSlider_Themes')) {
            return array();
        }

        $themes_class   = MetaSlider_Themes::get_instance();
        $theme_settings = get_post_meta($this->id, 'metaslider_slideshow_theme', true);

        /* The 'theme' key inside ml-slider_settings is deliberately blanked to ''
         * for regular (non-custom) themes - see MetaSlider_Themes::set(). The real
         * slug lives in the 'metaslider_slideshow_theme' postmeta's 'folder' key. */
        $theme = isset($theme_settings['folder']) ? $theme_settings['folder'] : '';
        $type  = isset($theme_settings['type']) ? $theme_settings['type'] : 'free';

        /* For a v2 custom theme (folder starting with '_theme_v2'), this slug won't
         * match any real theme folder, so the manifest - and therefore the validated
         * result below - comes back empty. That's fine: v2 custom themes never read
         * this 'theme_customize' array for CSS output anyway (ms-theme-base.php's
         * theme_customize_css() pulls their data from the 'metaslider-themes' option
         * instead), so there's nothing here for them to lose. */
        $manifest = $themes_class->get_theme_manifest($theme, $type);

        return $themes_class->validate_theme_stored($manifest, $stored);
    }

    /**
     * Return an individual setting
     *
     * @param string $name Name of the setting
     * @return string setting value or 'false'
     */
    public function get_setting($name)
    {
        if (!isset($this->settings[$name])) {
            $defaults = $this->get_default_parameters();

            if (isset($defaults[$name])) {
                // Make sure to return a string, even if the default is boolean
                if (gettype($defaults[$name]) == 'boolean') {
                    return $defaults[$name] ? 'true' : 'false';
                }

                // strlen(), not a truthy check - a legitimate zero default
                // (e.g. corner_radius, border_width) is falsy in PHP and
                // would otherwise collapse to the string 'false'.
                return strlen($defaults[$name]) > 0 ? $defaults[$name] : 'false';
            }
        } else {
            if (strlen($this->settings[$name]) > 0) {
                // @since 3.92 - Make sure to return a string, even if is boolean
                if(gettype($this->settings[$name]) == 'boolean') {
                    return $this->settings[$name] ? 'true' : 'false';
                } else {
                    return $this->settings[$name];
                }
            }
        }

        return 'false';
    }

    /**
     * Get the slider libary parameters, this lists all possible parameters and their
     * default values. Slider subclasses override this and disable/rename parameters
     * appropriately.
     *
     * @return string javascript options
     */
    public function get_default_parameters()
    {
        $params = array(
            'title' => __('New Slideshow', 'ml-slider'),
            'type' => 'flex',
            'random' => false,
            'cssClass' => '',
            'printCss' => true,
            'printJs' => true,
            'width' => 700,
            'height' => 300,
            'spw' => 7,
            'sph' => 5,
            'delay' => 3000,
            'sDelay' => 30,
            'opacity' => 0.7,
            'titleSpeed' => 500,
            'effect' => 'random',
            'extra_effect' => 'none',
            'navigation' => true,
            'filmstrip_delay' => 7000,
            'filmstrip_animationSpeed' => 600,
            'links' => true,
            'hoverPause' => true,
            'theme' => 'default',
            'direction' => 'horizontal',
            'reverse' => false,
            'keyboard' => true,
            'touch' => true,
            'animationSpeed' => 600,
            'prevText' => __('Previous', 'ml-slider'),
            'nextText' => __('Next', 'ml-slider'),
            'slices' => 15,
            'center' => false,
            'smartCrop' => true,
            'smartCropSource' => 'slideshow',
            'imageWidth' => 400,
            'imageHeight' => 400,
            'cropMultiply' => 1,
            'smoothHeight' => false,
            'carouselMode' => false,
            'infiniteLoop' => false,
            'carouselMargin' => 5,
            'minItems' => 2,
            'maxItems' => 0,
            'carouselItems_smartphone' => 0,
            'carouselItems_tablet' => 0,
            'carouselItems_laptop' => 0,
            'carouselItems_desktop' => 0,
            // @since 3.111.2 - MetaSlider Pro - Layer slide type
            // @TODO - Remove 'layer_scaling' as was added through Pro plugin's own 'metaslider_default_parameters' filter at 2.60
            'layer_scaling' => 'up_and_down',
            'forceHeight' => false,
            'firstSlideFadeIn' => false,
            'easing' => 'linear',
            'autoPlay' => true,
            'loop' => 'continuously',
            'thumb_width' => 150,
            'thumb_height' => 100,
            'responsive_thumbs' => true,
            'thumb_min_width' => 100,
            'thumb_layout' => 'grid',
            'fullWidth' => true,
            'forceFullWidth' => false,
            'fullWidthTarget' => 'body',
            'noConflict' => true,
            'mobileArrows_smartphone' => false,
            'mobileArrows_tablet' => false,
            'mobileArrows_laptop' => false,
            'mobileArrows_desktop' => false,
            'mobileNavigation_smartphone' => false,
            'mobileNavigation_tablet' => false,
            'mobileNavigation_laptop' => false,
            'mobileNavigation_desktop' => false,
            'mobileCaption_smartphone' => false,
            'mobileCaption_tablet' => false,
            'mobileCaption_laptop' => false,
            'mobileCaption_desktop' => false,
            'mobileSlideshow_smartphone' => false,
            'mobileSlideshow_tablet' => false,
            'mobileSlideshow_laptop' => false,
            'mobileSlideshow_desktop' => false,
            'ariaLive' => false,
            'tabIndex' => false,
            'pausePlay' => false,
            'ariaCurrent' => false,
            'progressBar' => false,
            'showPlayText' => false,
            'playText' => '',
            'pauseText' => '',
            'loading' => false,
            'lazyLoad' => false,
            'container' => false,
            'container_background' => 'rgba(255,255,255,0)',
            'containerPadding_top' => 10,
            'containerPadding_right' => 10,
            'containerPadding_bottom' => 10,
            'containerPadding_left' => 10,
            'containerMargin_top' => 10,
            'containerMargin_bottom' => 30,
            'navStep' => 1,
            // @since 3.111.2 - Responsive breakpoints
            'smartphone' => 480,
            'tablet' => 768,
            'laptop' => 1024,
            'desktop' => 1440,
            // @since 3.111.2 - MetaSlider Lightbox addon
            // @TODO - Handle through Gallery Free plugin 'metaslider_default_parameters' filter
            'lightbox' => false,
            'lightbox_captions' => 'global',
            'lightbox_navigation' => 'global',
            'lightbox_open_with' => 'global',
            // @since 3.111.2 - MetaSlider Lightbox Pro addon
            // @TODO - Handle through Gallery Pro plugin 'metaslider_default_parameters' filter
            'lightbox_pro_zoom' => 'global',
            'lightbox_pro_fullscreen' => 'global',
            'lightbox_pro_autoplay' => 'global',
            'lightbox_pro_autoplay_interval' => 4000,
            'lightbox_pro_pager' => 'global'
        );
        return apply_filters('metaslider_default_parameters', $params);
    }

    /**
     * The main query for extracting the slides for the slideshow
     *
     * @return WP_Query
     */
    public function get_slides()
    {
        $slideshow_id = $this->id;
        $slideshow_settings = $this->settings;
        $page = is_admin() && isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
        $args = array(
            'force_no_custom_order' => true,
            'orderby' => 'menu_order',
            'order' => 'ASC',
            'post_type' => array('attachment', 'ml-slide'),
            'post_status' => array('inherit', 'publish'),
            'lang' => '', // polylang, ingore language filter
            'suppress_filters' => 1, // wpml, ignore language filter
            // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page
            'posts_per_page' => -1,
            'tax_query' => array(
                array(
                    'taxonomy' => 'ml-slider',
                    'field' => 'slug',
                    'terms' => $slideshow_id
                )
            )
        );

        // If there is a var set to include the trashed slides, then include it
        if (metaslider_viewing_trashed_slides($slideshow_id)) {
            $args['post_status'] = array('trash');
        }

        // Skip invisible slides in frontend and theme editor page in admin
        if ( ! is_admin() || $page === 'metaslider-theme-editor' ) {
            $args['meta_query'] = array(
                'relation' => 'OR',
                array(
                    'key'     => '_meta_slider_slide_is_hidden',
                    'value'   => '1',
                    'compare' => '!=',
                ),
                array(
                    'key'     => '_meta_slider_slide_is_hidden',
                    'compare' => 'NOT EXISTS',
                ),
            );
        }

        // Filter to update the args before the query is built
        $args = apply_filters('metaslider_populate_slides_args', $args, $slideshow_id, $slideshow_settings);

        $the_query = new WP_Query($args);

        // Filter to alter the query itself if needed
        return apply_filters('metaslider_get_slides_query', $the_query, $slideshow_id, $slideshow_settings);
    }

    /**
     * Return slides for the current slider
     *
     * @return array collection of slides belonging to the current slider
     */
    private function populate_slides()
    {
        $slides = array();
        $slideshow_id = $this->id;

        // Filter to alter the slides query before they are "built"
        $query = apply_filters('metaslider_populate_slides_query', $this->get_slides(), $slideshow_id);

        while ($query->have_posts()) {
            $query->next_post();
            $slide_id = $query->post->ID;

            $type = get_post_meta($slide_id, 'ml-slider_type', true);
            $type = $type ? $type : 'image'; // backwards compatibility, fall back to 'image'

            // Skip over deleted media files — on the frontend only; in admin, show them so they can be deleted
            if ( ! is_admin() && 'image' === $type && 'ml-slide' === get_post_type($slide_id) && ! get_post_thumbnail_id($slide_id)) {
                continue;
            }

            // As far as I can tell this filter is the "meat" of this plugin, so this check should always pass
            // for image slides, but handles showing only pro slides when the filter is available
            if (has_filter("metaslider_get_{$type}_slide")) {
                // Note: Extra $slide_id parameter added v3.10.0 as this filter is useless without it.
                $slide = apply_filters("metaslider_get_{$type}_slide", $slide_id, $slideshow_id, $slide_id);

                // The filter above can handle an array or a string, but it should be an array after this
                $slides = array_merge($slides, (array) $slide);
            }
        }

        // Shuffle slides as needed
        if (!is_admin()) {
            $sort_setting = $this->get_setting('random');
            if ($sort_setting === 'true') {
                shuffle($slides); 
            } elseif ($sort_setting === 'newest' || $sort_setting === 'oldest') {
                usort($slides, function ($a, $b) use ($sort_setting) {
                    preg_match('/data-date="([^"]+)"/', $a, $matchesA);
                    preg_match('/data-date="([^"]+)"/', $b, $matchesB);
        
                    $dateA = isset($matchesA[1]) ? strtotime($matchesA[1]) : 0;
                    $dateB = isset($matchesB[1]) ? strtotime($matchesB[1]) : 0;
        
                    return ($sort_setting === 'newest') ? ($dateB - $dateA) : ($dateA - $dateB);
                });
            } elseif ($sort_setting === 'atoz' || $sort_setting === 'ztoa') {
                usort($slides, function ($a, $b) use ($sort_setting) {
                    // Extract filename from each slide
                    preg_match('/data-filename="([^"]+)"/', $a, $matchesA);
                    preg_match('/data-filename="([^"]+)"/', $b, $matchesB);

                    $nameA = isset($matchesA[1]) ? strtolower($matchesA[1]) : '';
                    $nameB = isset($matchesB[1]) ? strtolower($matchesB[1]) : '';

                    // Compare alphabetically
                    if ($sort_setting === 'atoz') {
                        return strcmp($nameA, $nameB);   // A → Z
                    } else {
                        return strcmp($nameB, $nameA);   // Z → A
                    }
                });
            }
            //else - drag-and-drop (false) (default)
        }

        // Last chance to add/remove/manipulate slide output (Added 3.10.0)
        $this->slides = apply_filters("metaslider_filter_available_slides", $slides, $slideshow_id);

        return $this->slides;
    }

    /**
     * Render each slide belonging to the slider out to the screen
     */
    public function render_admin_slides()
    {
        foreach ($this->slides as $slide) {
            echo $slide; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }

    /**
     * Output the HTML and Javascript for this slider
     *
     * @since 3.114.1 The container says it is a carousel to screen readers
     *
     * @return string HTML & Javascrpt
     */
    public function render_public_slides()
    {
        $slideshow = new MetaSlider_Slideshows;
        $slideshowDetails = $slideshow->get_single($this->id);
        if ($slideshowDetails[0]['title']) {
            $slideshow_title = htmlspecialchars( $slideshowDetails[0]['title'], ENT_QUOTES, 'UTF-8' );
        } else {
            $slideshow_title = 'Slideshow';
        }

        $render_attr = $this->scope_init_to_wrapper() ? ' data-ms-render="' . esc_attr($this->get_render_token()) . '"' : '';
        $html[] = '<div id="metaslider-id-' . esc_attr($this->id) . '" style="' . esc_attr($this->get_container_style()) . '" class="' . esc_attr($this->get_container_class()) . '" role="region" aria-roledescription="' . esc_attr__('carousel', 'ml-slider') . '" aria-label="' . esc_attr($slideshow_title) . '"' . $render_attr . $this->extra_container_attributes() . '>';
        $html[] = '    <div id="' . esc_attr($this->get_container_id()) . '">';
        $html[] = '        ' . $this->get_html();
        $html[] = '        ' . $this->get_html_after();
        $html[] = '    </div>';
        $html[] = '</div>';

        $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);

        $global_settings = get_option( 'metaslider_global_settings' );

        if (current_user_can($capability) && ! is_admin()) {
            if (isset( $global_settings['editLink'])) {
                if (!empty($global_settings['editLink'])) {
                    $editUrl = admin_url("admin.php?page=metaslider&id={$this->id}");
                    $html[] = '<div><a href="' . esc_url($editUrl) . '" target="_blank" class="ms-edit-frontend">' . esc_html__('Edit Slideshow', 'ml-slider') . ' <span class="dashicons dashicons-external"></span></a></div>';
                }
            }
        }

        $slideshow = implode("\n", $html);

        $slideshow = apply_filters('metaslider_slideshow_output', $slideshow, $this->id, $this->settings);

        return $slideshow;
    }

    /**
     * Return the ID to use for the container
     */
    private function get_container_id()
    {
        $container_id = 'metaslider_container_' . $this->id;

        $id = apply_filters('metaslider_container_id', $container_id, $this->id, $this->settings);

        return $id;
    }

    /**
     * Return the classes to use for the slidehsow container
     */
    private function get_container_class()
    {

        // Add the version to the class name (if possible)
        $version_string = str_replace('.', '-', rawurlencode(METASLIDER_VERSION));
        $version_string .= defined('METASLIDERPRO_VERSION') ? ' ml-slider-pro-' . str_replace('.', '-', rawurlencode(METASLIDERPRO_VERSION)) : '';
        $class = "ml-slider-{$version_string} metaslider metaslider-{$this->get_setting('type')} metaslider-{$this->id} ml-slider";

        // apply the css class setting
        if ('false' != $this->get_setting('cssClass')) {
            $class .= " " . $this->get_setting('cssClass');
        }
        // when passed in the shortcode, the attribute names are lowercased.
        if ('false' != $this->get_setting('cssclass')) {
            $class .= " " . $this->get_setting('cssclass');
        }

        //add mobile settings class
        $devices = ['smartphone', 'tablet', 'laptop', 'desktop'];
        $features = ['mobileSlideshow' => 'hide-slideshow', 'mobileArrows' => 'hide-arrows', 'mobileNavigation' => 'hide-navigation', 'mobileCaption' => 'hide-caption'];
        
        foreach ($features as $setting_prefix => $css_prefix) {
            foreach ($devices as $device) {
                if ('false' != $this->get_setting("{$setting_prefix}_{$device}")) {
                    $class .= " {$css_prefix}-{$device}";
                }
            }
        }

        if (!empty($this->settings['hide_on'])) {
            $hide_on = explode(',', $this->settings['hide_on']);
            foreach ($hide_on as $device) {
                $device = trim($device);
                if (in_array($device, $devices)) {
                    $class .= " hide-slideshow-{$device}";
                }
            }
        }

        //arrows class
        if ('onhover' == $this->get_setting('links')) {
            $class .= ' has-onhover-arrows';
        }

        // Navigation classes
        if ( 'dots_onhover' == $this->get_setting( 'navigation' ) ) {
            $class .= ' has-dots-onhover-navigation';
        }
        if ( 'true' == $this->get_setting( 'navigation' ) ) {
            $class .= ' has-dots-nav';
        }

        // Carousel class
        if ( 'true' === $this->get_setting( 'carouselMode' ) ) {
            $class .= ' has-carousel-mode';
        }

        // Loading class
        if ( 'true' === $this->get_setting( 'loading' ) ) {
            $class .= ' has-loading';
        }

        // handle any custom classes
        $class = apply_filters('metaslider_css_classes', $class, $this->id, $this->settings);
        return $class;
    }

    /**
     * Generate container data attributes
     * 
     * @since 3.97
     * 
     * @return string attributes with values
     */
    public function extra_container_attributes()
    {
        $attrs = array();

        // Height
        if ( isset( $this->settings['height'] ) && (int) $this->settings['height'] > 0 ) {
            $attrs['data-height'] = (int) $this->settings['height'];
        }

        // Width
        if ( isset( $this->settings['width'] ) && (int) $this->settings['width'] > 0 ) {
            $attrs['data-width'] = (int) $this->settings['width'];
        }

        $html = "";
        foreach ( $attrs as $att => $val ) {
            $html .= " " . $att . '="' . esc_attr( $val ) . '"';
        }

        return $html;
    }

    /**
     * Return the inline CSS style for the slideshow container.
     */
    private function get_container_style()
    {
        $style = "";
        $container = metaslider_pro_is_active() && $this->get_setting( 'container' ) === 'true' 
            ? true : false;

        // @since 3.104 - Move max-width to actual container div if enabled
        if ( ! $container ) {
            $style = "max-width: {$this->get_setting( 'width' )}px;";
        }

        // carousels are always 100% wide
        if ($this->get_setting('carouselMode') == 'true' || ( $this->get_setting('fullWidth') == 'true' ) && $this->get_setting('type') != 'coin') {
            $style = "width: 100%;";
        }

        // percentWidth showcode parameter takes precedence
        if ($this->get_setting('percentwidth') != 'false' && $this->get_setting('percentwidth') > 0) {
            $style = "width: {$this->get_setting( 'percentwidth' )}%;";
        }

        // center align the slideshow
        if ($this->get_setting('center') != 'false') {
            $style .= " margin: 0 auto;";
        }

        // handle any custom container styles
        $style = apply_filters('metaslider_container_style', $style, $this->id, $this->settings);

        return $style;
    }

    /**
     * Return the Javascript to kick off the slider. Code is wrapped in a timer
     * to allow for themes that load jQuery at the bottom of the page.
     *
     * Delay execution of slider code until jQuery is ready (supports themes where
     * jQuery is loaded at the bottom of the page)
     *
     * @since 3.114.0 Init with WordPress's own jQuery when the slider plugin is attached to it, not whatever window.jQuery is at ready time
     * @since 3.115.0 Init only the root inside the wrapper this slider printed, not the first matching id on the page
     *
     * @return string javascript
     */
    private function get_inline_javascript()
    {   
        $custom_js_before = $this->get_custom_javascript_before();
        $custom_js_after = $this->get_custom_javascript_after();

        $identifier = $this->get_identifier();

        $type = $this->get_setting('type');
        $keyboard = $this->get_setting('keyboard');

        $script = "var " . $identifier . " = function($) {";
        $script .= $custom_js_before;
        $script .= "\n            $('" . $this->get_root_selector() . "')." . $this->js_function . "({ ";
        $script .= "\n                " . $this->get_javascript_parameters();
        $script .= "\n            });";
        $script .= $custom_js_after;
        // Skip when the slider type rebuilds itself and fires the event after
        if (empty($this->initialized_by_custom_js)) {
            $script .= "\n            $(document).trigger('metaslider/initialized', '#$identifier');";
        }
        $script .= "\n        };";

        if($keyboard == "on") {
            $script .= "\n jQuery(document).ready(function($) {";
            $script .= "\n $('.metaslider').attr('tabindex', '0');";
            $script .= "\n $(document).on('keyup.slider', function(e) {";
            if($type == "responsive") {          
                $script .= "\n      if (e.keyCode == 37) {";
                $script .= "\n          $('.prev').trigger('click');";
                $script .= "\n      } else if (e.keyCode == 39) {";
                $script .= "\n          $('.next').trigger('click');";
                $script .= "\n      }";
            } elseif ($type == "nivo") {
                $script .= "\n      if (e.keyCode == 37) {";
                $script .= "\n          $('a.nivo-prevNav').click();";
                $script .= "\n      } else if (e.keyCode == 39) {";
                $script .= "\n          $('a.nivo-nextNav').click();";
                $script .= "\n      }";
            } elseif ($type == "coin") {
                $script .= "\n      if (e.keyCode == 37) {";
                $script .= "\n          $('a.cs-prev').trigger('click');";
                $script .= "\n      } else if (e.keyCode == 39) {";
                $script .= "\n          $('a.cs-next').trigger('click');";
                $script .= "\n      }";
            }
            $script .= "\n  });"; 
            $script .= "\n });";
        }

        
        // Counts down only while waiting for the carousel library, and uses no comparison so the inline script stays safe
        $timer = "\n        var tries_" . $identifier . " = 100;";
        $timer .= "\n        var timer_" . $identifier . " = function() {";
        // this would be the sensible way to do it, but WordPress sometimes converts && to &#038;&
        // window.jQuery && jQuery.isReady ? {$identifier}(window.jQuery) : window.setTimeout(timer_{$identifier}, 1);";
        // WordPress's own jQuery (see MetaSliderPlugin::remember_core_jquery()), unless the slider plugin attached to a theme's copy instead
        $timer .= "\n            var core = window.metaslider_jQuery;";
        $timer .= "\n            var jq = !core ? window.jQuery : core.fn." . $this->js_function . " ? core : window.jQuery;";
        // Wait for the carousel library too, but give up after about 10 seconds with a warning
        $timer .= "\n            var ready = jq ? jq.isReady : false;";
        $timer .= "\n            var loaded = ready ? !!jq.fn." . $this->js_function . " : false;";
        $timer .= "\n            var slider = !jq ? window.setTimeout(timer_{$this->identifier}, 100) : !ready ? window.setTimeout(timer_{$this->identifier}, 1) : loaded ? {$this->identifier}(jq) : --tries_" . $identifier . " ? window.setTimeout(timer_{$this->identifier}, 100) : window.console.warn('MetaSlider: " . $this->js_function . " was not found, so the slideshow was not started.');";
        $timer .= "\n        };";
        $timer .= "\n        timer_" . $identifier . "();";

        $init = apply_filters("metaslider_timer", $timer, $this->identifier);
        
        return $script . $init;
    }

    /**
     * Custom HTML to add immediately below the markup
     */
    private function get_html_after()
    {
        $type = $this->get_setting('type');

        $html = apply_filters("metaslider_{$type}_slider_html_after", "", $this->id, $this->settings);

        if (strlen($html)) {
            return "        {$html}";
        }

        return "";
    }

    /**
     * Custom JavaScript to execute immediately before the slideshow is initialized
     */
    private function get_custom_javascript_before()
    {
        $type = $this->get_setting('type');
        $javascript = "";

        // theme/plugin conflict avoidance
        if ('true' === $this->get_setting('noConflict') && 'flex' === $type) {
            $javascript = "$('" . $this->get_root_selector() . "').addClass('flexslider');";
        }

        $custom_js = apply_filters("metaslider_{$type}_slider_javascript_before", $javascript, $this->id);
        $custom_js .= apply_filters("metaslider_slider_javascript", "", $this->id, $this->identifier);

        return $custom_js;
    }

    /**
     * Custom Javascript to execute immediately after the slideshow is initialized
     *
     * @return string
     */
    private function get_custom_javascript_after()
    {
        $type = $this->get_setting('type');
        $custom_js = apply_filters("metaslider_{$type}_slider_javascript", "", $this->id);
        $custom_js .= apply_filters("metaslider_slider_javascript", "", $this->id, $this->identifier);
        return $custom_js;
    }

    /**
     * Coerce a setting into a JS-safe integer token, without turning an empty/disabled
     * setting (e.g. an unset width/height, normalised by get_setting() to the string
     * 'false') into 0. Anything that's neither numeric nor the 'true'/'false' sentinel
     * is untrusted and is coerced to 0 rather than ever being output raw.
     *
     * @since 3.111.1
     * 
     * @param mixed $val
     * @return int|string
     */
    protected function to_js_int($val)
    {
        if (is_numeric($val)) {
            return (int) $val;
        }

        return ($val === 'true' || $val === 'false') ? $val : 0;
    }

    /**
     * Build the javascript parameter arguments for the slider.
     *
     * @return string parameters
     */
    private function get_javascript_parameters()
    {
        if (null !== $this->javascript_parameters) {
            return $this->javascript_parameters;
        }

        $options = array();

        // construct an array of all parameters
        foreach ($this->get_default_parameters() as $name => $default) {
            if ($param = $this->get_param($name)) {
                $val = $this->get_setting($name);

                if (is_int($default)) {
                    $options[$param] = $this->to_js_int($val);
                } elseif ($val === 'true' || $val === 'false') {
                    $options[$param] = $val;
                } else {
                    $options[$param] = '"' . esc_js($val) . '"';
                }
            }
        }

        // deal with any customised parameters
        $type = $this->get_setting('type');
        $options = apply_filters("metaslider_{$type}_slider_parameters", $options, $this->id, $this->settings);
        $arg = $type == 'flex' ? 'slider' : '';

        // create key:value strings
        foreach ($options as $key => $value) {
            if (is_array($value)) {
                $pairs[] = "{$key}: function($arg) {\n                "
                    . implode("\n                ", $value)
                    . "\n                }";
            } else {
                $pairs[] = "{$key}:{$value}";
            }
        }

        $this->javascript_parameters = implode(",\n                ", $pairs);

        return $this->javascript_parameters;
    }


    public function _get_javascript_parameters()
    {
        return $this->get_javascript_parameters();
    }

    /**
     * Polyfill to handle the wp_add_inline_script() function.
     *
     * @param  string $handle   [description]
     * @param  array  $data     [description]
     * @param  string $position [description]
     * @return array
     */
    public function wp_add_inline_script($handle, $data, $position = 'after')
    {
        if (function_exists('wp_add_inline_script')) {
            return wp_add_inline_script($handle, $data, $position);
        }
        global $wp_scripts;
        if (! $data) {
            return false;
        }

        // First fetch any existing scripts
        $script = $wp_scripts->get_data($handle, 'data');

        // Append to the end
        $script .= $data;

        return $wp_scripts->add_data($handle, 'data', $script);
    }

    /**
     * Get device breakpoints
     * 
     * @deprecated 3.104 - Use metaslider_breakpoints() instead
     * 
     * @return array
     */
    public function get_breakpoints()
    {
        return metaslider_breakpoints();
    }

    public function build_mobile_css($device)
    {
        $get_slides = $this->get_slides();
        $slides = $get_slides->posts;
        $class = '';
        foreach ($slides as $slide) {
            $hidden_caption = get_post_meta( $slide->ID , 'ml-slider_hide_caption_' . $device );
            if($hidden_caption != false) {
                $class .= '.slide-' . $slide->ID . ' .caption-wrap,';
            }

            $hidden_arrows = get_post_meta( $slide->ID , 'ml-slider_hide_arrows_' . $device );
            if($hidden_arrows != false) {
                $class .= '.slide-' . $slide->ID . ' .caption-wrap,';
            }
        };

        //navigation and arrows
        $class .= ' .hide-arrows-' . $device . ' .flex-direction-nav,';
        $class .= ' .hide-navigation-' . $device . ' .flex-control-paging,';
        $class .= ' .hide-navigation-' . $device . ' .flex-control-nav,';
        $class .= ' .hide-navigation-' . $device . ' .filmstrip,';

        // @since 3.107 - Hide caption
        $class .= ' .hide-caption-' . $device . ' .caption-wrap,';

        //hide slideshow @since 3.97
        $class .= ' .hide-slideshow-' . $device . ',';

        //hide elements @since 3.97
        $class .= ' .metaslider-hidden-content.hide-' . $device . ',';
        
        if(!empty($class)) {
            $class = rtrim($class, ',');
            $class .= '{ display: none!important; }';
        }

        return $class;
    }

    public function get_mobile_css()
    {
        $css = '';
        $global_settings = metaslider_global_settings();
        if (
            !isset($global_settings['mobileSettings']) ||
            (isset($global_settings['mobileSettings']) && true == $global_settings['mobileSettings'])
        ) {
            $breakpoints = $this->get_breakpoints();
            $smartphone = $breakpoints[0];
            $tablet = $breakpoints[1];
            $laptop = $breakpoints[2];
            $desktop = $breakpoints[3];

            $css .= '@media only screen and (max-width: ' . ($tablet - 1) . 'px) {'; 
            $css .= $this->build_mobile_css('smartphone');
            $css .= '}';

            $css .= '@media only screen and (min-width : ' . $tablet . 'px) and (max-width: ' .( $laptop - 1) . 'px) {';
            $css .= $this->build_mobile_css('tablet');
            $css .= '}';

            $css .= '@media only screen and (min-width : ' . $laptop . 'px) and (max-width: ' . ($desktop - 1) . 'px) {';
            $css .= $this->build_mobile_css('laptop');
            $css .= '}';

            $css .= '@media only screen and (min-width : ' . $desktop . 'px) {';
            $css .= $this->build_mobile_css('desktop');
            $css .= '}';
        }
        return $css;
    }

    public function get_mobile_slide($device)
    {
        $get_slides = $this->get_slides();
        $slides = $get_slides->posts;
        $slide_list = array();
        foreach ($slides as $key => $slide) {
            $hidden_slide = get_post_meta( $slide->ID , 'ml-slider_hide_slide_' . $device, true );
            if(!empty($hidden_slide)) {
                array_push($slide_list, $key);
            }
        }; 
        return $slide_list;
    }

    /**
     * Check if there are mobile settings for slideshows
     */
    public function check_mobile_settings()
    {
        $screens = array('smartphone', 'tablet', 'laptop', 'desktop');
        $with_setting = false;
        foreach ($screens as $screen) {
            $get_slides = $this->get_slides();
            $slides = $get_slides->posts;
            $slide_list = array();
            foreach ($slides as $slide) {
                $hide_slide = get_post_meta( $slide->ID , 'ml-slider_hide_slide_' . $screen, true );
                if(!empty($hide_slide)) {
                    $with_setting = true;
                }
            };
        }
        return $with_setting;
    }

    /**
     * Check if any of this slideshow's slides have a Font Awesome icon in their caption,
     * so the icon stylesheet is only loaded on the front end when it's actually needed.
     *
     * Note: the inserted <i class="fa-solid"> markup only survives to the front end because
     * the default `metaslider_html_purifier_config` permits the `class` attribute on inline
     * elements (see metaslider_filter_unsafe_html() / inc/slide/metaslide.image.class.php).
     * A site that narrows that filter to strip `class` would silently lose icon rendering.
     *
     * @since 3.111
     * @since 3.115.0 Also checks the caption in slide meta and adds the `metaslider_has_font_awesome_icons` filter
     */
    public function has_font_awesome_icons()
    {
        $slides = $this->get_slides()->posts;
        foreach ($slides as $slide) {
            $has_icon = false !== strpos($slide->post_excerpt, 'fa-solid');

            if (!$has_icon) {
                // Some slide types keep the caption in post meta, not the excerpt
                $slide_settings = get_post_meta($slide->ID, 'ml-slider_settings', true);
                if (is_array($slide_settings) && isset($slide_settings['custom_template']) && is_string($slide_settings['custom_template'])) {
                    $has_icon = false !== strpos($slide_settings['custom_template'], 'fa-solid');
                }
            }

            /**
             * Lets a slide type report a Font Awesome icon stored outside the excerpt.
             *
             * @since 3.115.0
             *
             * @param bool    $has_icon Whether the slide's caption has an icon.
             * @param WP_Post $slide    The slide post.
             * @param int     $id       The slideshow ID.
             */
            if (apply_filters('metaslider_has_font_awesome_icons', $has_icon, $slide, $this->id)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Include slider assets, JS and CSS paths are specified by child classes.
     */
    public function enqueue_scripts()
    {
        if (filter_var($this->get_setting('printJs'), FILTER_VALIDATE_BOOLEAN)) {
            $handle = 'metaslider-' . $this->get_setting('type') . '-slider';
            wp_enqueue_script($handle, METASLIDER_ASSETS_URL . $this->js_path, array('jquery'), METASLIDER_ASSETS_VERSION);
            $this->wp_add_inline_script($handle, $this->get_inline_javascript());
        }

        if (filter_var($this->get_setting('printCss'), FILTER_VALIDATE_BOOLEAN)) {
            wp_enqueue_style('metaslider-' . $this->get_setting('type') . '-slider', METASLIDER_ASSETS_URL . $this->css_path, false, METASLIDER_ASSETS_VERSION);
            wp_enqueue_style('metaslider-public', METASLIDER_ASSETS_URL . 'metaslider/public' . metaslider_asset_suffix() . '.css', false, METASLIDER_ASSETS_VERSION);

            if ($this->has_font_awesome_icons()) {
                wp_enqueue_style('metaslider-fontawesome', METASLIDER_ADMIN_ASSETS_URL . 'vendor/fontawesome/css/fontawesome.min.css', false, METASLIDER_ASSETS_VERSION);
                wp_enqueue_style('metaslider-fontawesome-solid', METASLIDER_ADMIN_ASSETS_URL . 'vendor/fontawesome/css/solid.min.css', array('metaslider-fontawesome'), METASLIDER_ASSETS_VERSION);
            }

            $extra_css = apply_filters("metaslider_css", "", $this->settings, $this->id);
            $extra_css .= apply_filters("metaslider_theme_css", "", $this->settings, $this->id);
            $extra_css .= $this->get_mobile_css();
            wp_add_inline_style('metaslider-public', $extra_css);
        }

        wp_enqueue_script('metaslider-script', METASLIDER_ASSETS_URL . 'metaslider/script.min.js', array('jquery'), METASLIDER_ASSETS_VERSION);
        
        wp_localize_script('metaslider-script', 'wpData',
            array(
                'baseUrl' => esc_url(home_url()),
            )
        );

        do_action('metaslider_register_public_styles');
    }

    /**
     * Check if "Add slide" wide button is configured to be displayed before slides list
     *  
     * @since 3.101 
     */
    public function admin_table_before($slider_id)
    {
        $global_settings = metaslider_global_settings();
        $pos = $global_settings['newSlideOrder'] ?? 'last';
        if ($pos === 'first') {
            $this->add_slide_button_wide('first', $slider_id);
        }
    }

    /**
     * Check if "Add slide" wide button is configured to be displayed after slides list
     *  
     * @since 3.101 
     */
    public function admin_table_after($slider_id)
    {
        $global_settings = metaslider_global_settings();
        $pos = $global_settings['newSlideOrder'] ?? 'last';
        if ($pos === 'last') {
            $this->add_slide_button_wide('last', $slider_id);
        }
    }

    /**
     * Output "Add slide" wide button
     * 
     * @since 3.101
     * 
     * @param string $pos 'last' or 'first'
     * @param int $slider_id
     * 
     * @return html
     */
    public function add_slide_button_wide($pos, $slider_id)
    {
        if (!metaslider_viewing_trashed_slides($slider_id)) {
            $class = 'ms-add-new-' .  $pos;
            ?>
            <div id="add-new-slide-wide" class="<?php echo esc_attr($class) ?>">
                <a href="javascript:void(0)" onClick="window.create_slides.open()">
                    <span>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="w-6 p-0.5 text-gray-dark"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                    </span>
                    <span>
                        <?php esc_html_e( 'Add Slide', 'ml-slider' ) ?>
                    </span>
                </a>
            </div>
            <?php
        }
    }
}
