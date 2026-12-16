<?php

if (!defined('ABSPATH')) {
die('No direct access.');
}

/**
 * Flex Slider specific markup, javascript, css and settings.
 */
class MetaFlexSlider extends MetaSlider
{
    protected $js_function = 'flexslider';
    protected $js_path = 'sliders/flexslider/jquery.flexslider.min.js';
    protected $css_path = 'sliders/flexslider/flexslider.css';

    /**
     * Constructor
     *
     * @param integer $id slideshow ID
     */
    /**
     * Constructor
     *
     * @param int   $id                 ID
     * @param array $shortcode_settings Short code settings
     */
    public function __construct($id, $shortcode_settings)
    {
        parent::__construct($id, $shortcode_settings);

        add_filter('metaslider_flex_slider_parameters', array( $this, 'enable_carousel_mode' ), 10, 2);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'manage_easing' ), 10, 2);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'manage_tabindex' ), 99, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'manage_aria_hidden_accessibility' ), 99, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'manage_aria_current' ), 99, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'manage_slide_accessibility' ), 99, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'arrows_accessibility' ), 10, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'manage_progress_bar' ), 99, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'manage_tabbed_slider' ), 99, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'manage_pausePlay_button' ), 99, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'manage_dots_onhover' ), 10, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'loading_status' ), 10, 3);
        add_filter('metaslider_flex_slider_parameters', array( $this, 'lazy_load' ), 10, 3);
        add_filter('metaslider_flex_slider_parameters', array($this, 'fix_touch_swipe'), 10, 3);
        add_filter('metaslider_flex_slider_parameters', array($this, 'force_full_width'), 10, 3);

        if(metaslider_pro_is_active() == false) {
            add_filter('metaslider_flex_slider_parameters', array( $this, 'metaslider_flex_loop'), 99, 3);
        }

        if( metaslider_pro_is_active() ) {
            add_filter( 'metaslider_flex_slider_parameters', array( $this, 'custom_delay_per_slide' ), 99, 3 );
        }

        add_filter('metaslider_css', array( $this, 'get_carousel_css' ), 11, 3);
        add_filter('metaslider_css', array( $this, 'hide_for_mobile' ), 11, 3);
        add_filter('metaslider_css', array( $this, 'show_hide_play_text' ), 11, 3);
        add_filter('metaslider_css', array( $this, 'show_hide_play_button' ), 11, 3);
        add_filter('metaslider_css_classes', array( $this, 'remove_bottom_margin' ), 11, 3);
        add_filter( 'metaslider_flex_slider_parameters', array( $this, 'modify_carousel_css' ), 10, 3 );

        $global_settings = get_option( 'metaslider_global_settings' );
        if (
            !isset($global_settings['mobileSettings']) ||
            (isset($global_settings['mobileSettings']) && true == $global_settings['mobileSettings'])
        ) {
            if ($this->needs_responsive_js()) {
                add_filter("metaslider_flex_slider_javascript_before", array( $this, 'manage_responsive' ), 10, 3);
            }
        }
    }

    /**
     * Whether an exact per-device carousel slide count has been configured
     *
     * @since 3.112
     * 
     * @return bool
     */
    private function has_carousel_device_items()
    {
        if ($this->get_setting('carouselMode') != 'true') {
            return false;
        }

        foreach (array('smartphone', 'tablet', 'laptop', 'desktop') as $device) {
            if ((int) $this->get_setting('carouselItems_' . $device) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether this slideshow needs the per-device responsive reinit JS at all -
     * either slides are hidden on some device, or an exact per-device slide count is set.
     *
     * @since 3.112
     *
     * @return bool
     */
    private function needs_responsive_js()
    {
        return $this->check_mobile_settings() == true || $this->has_carousel_device_items() == true;
    }

    /**
     * Adjust the slider parameters so they're comparible with the carousel mode
     *
     * @since 3.114.1 Copied slides for the continuous loop are hidden from screen readers
     *
     * @param array   $options   Slider options
     * @param integer $slider_id Slider ID
     * @return array $options
     */
    public function enable_carousel_mode($options, $slider_id)
    {
        if (isset($options["carouselMode"])) {  
            if ($options["carouselMode"] == "true") {
                $options["itemWidth"] = $this->to_js_int($this->get_setting('width'));
                $options["animation"] = "'slide'";
                $options["direction"] = "'horizontal'";
                $options["minItems"] = $this->to_js_int($this->get_setting('minItems'));
                $options["maxItems"] = $this->to_js_int($this->get_setting('maxItems'));
                $options["move"] = 1;
                $options["itemMargin"] = $this->to_js_int(apply_filters('metaslider_carousel_margin', $this->get_setting('carouselMargin'), $slider_id));
                //activate infinite loop when carousel is set to 'continously' and 'autoplay'
                if($this->get_setting('infiniteLoop') == 'true'){
                    $options["controlNav"] = "false";
                    $options["directionNav"] = "false";
                    $options["slideshow"] = "false";
                    $options['start'] = isset($options['start']) ? $options['start'] : array();
                    $options['start'] = array_merge($options['start'], array("
                        var ul = $('#metaslider_" . $slider_id . " .slides');
                        ul.find('li').clone(true).addClass('clone').attr('aria-hidden', 'true').appendTo(ul);
                    "));
                }
                
                if ( (int) $options['minItems'] > 1 && $this->get_setting('forceHeight') == 'true' ) {
                    $options['init'] = isset( $options['init'] ) ? $options['init'] : array();
                    $options['init'] = array_merge( $options['init'], array("
                        var container = $('#metaslider-id-" . $slider_id . "');
                        var height = container.attr('data-height') || false;

                        if (height) {
                            container.addClass('ms-carousel-force-height');
                            container.find('.slides > li').each(function () {
                                $(this).css({height: height + 'px'});
                            });
                        }
                    "));
                }
            }
            unset($options["carouselMode"]);
        }

        // we don't want this filter hanging around if there's more than one slideshow on the page
        remove_filter('metaslider_flex_slider_parameters', array( $this, 'enable_carousel_mode' ), 10, 2);
        return $options;
    }

    /**
     * Ensure CSS transitions are disabled when easing is enabled.
     *
     * @param array   $options   Slider options
     * @param integer $slider_id Slider ID
     * @return array $options
     */
    public function manage_easing($options, $slider_id)
    {
        if ($options["animation"] == '"fade"') {
            unset($options['easing']);
        }

        if (isset($options["easing"]) && $options["easing"] != '"linear"') {
            $options['useCSS'] = 'false';
        }
        remove_filter('metaslider_flex_slider_parameters', array( $this, 'manage_easing' ), 10, 2);

        return $options;
    }

    /**
     * Add optional custom delay per slide
     * 
     * @since 3.61
     */
    public function custom_delay_per_slide( $options, $slider_id, $settings )
    {
        if ( class_exists( 'MetaSliderAdvancedSettings' ) ) {
            $get_slides = $this->get_slides();
            $advancedSettings = new MetaSliderAdvancedSettings;

            $options = $advancedSettings->build_custom_delay_js(
                $options,
                $settings,
                $get_slides->posts,
                $slider_id
            );
        }

        remove_filter('metaslider_flex_slider_parameters', array($this, 'custom_delay_per_slide'));
        return $options;
    }

     /**
     * Add JavaScript to stop slideshow
     *
     * @param array $options SLide options
     * @param integer $slider_id Slider ID
     * @param array $settings Slide settings
     * @return array
     */
    public function metaslider_flex_loop($options, $slider_id, $settings)
    {
        if (isset($settings['loop']) && 'stopOnFirst' === $settings['loop']) {
            $options['after'] = isset($options['after']) ? $options['after'] : array();
            $options['after'] = array_merge(
                $options['after'],
                array("if (slider.currentSlide == 0) { slider.pause(); }")
            );
        }

        if (isset($settings['loop']) && 'stopOnLast' === $settings['loop']) {
            $options['animationLoop'] = "false";
        }

        return $options;
    }

    /**
     * Add a 'nav-hidden' class to slideshows where the navigation is hidde
     *
     * @param  string $class    Slider class
     * @param  int    $id       Slider ID
     * @param  array  $settings Slider Settings
     * @return string
     */
    public function remove_bottom_margin($class, $id, $settings)
    {
        if (isset($settings["navigation"]) && 'false' == $settings['navigation']) {
            return $class .= " nav-hidden";
        }

        // We don't want this filter hanging around if there's more than one slideshow on the page
        remove_filter('metaslider_css_classes', array($this, 'remove_bottom_margin' ), 12);
        return $class;
    }

    /**
     * Return css to ensure our slides are rendered correctly in the carousel
     *
     * @since 3.114.1 The continuous loop pauses while keyboard focus is inside it
     *
     * @param string  $css       Css
     * @param array   $settings  Css settings
     * @param integer $slider_id SliderID
     * @return string $css
     */
    public function get_carousel_css($css, $settings, $slider_id)
    {
        if (isset($settings['carouselMode']) && $settings['carouselMode'] == 'true') {
            $margin = (int) apply_filters('metaslider_carousel_margin', $this->get_setting('carouselMargin'), $slider_id);
            $css .= "\n        #metaslider_{$slider_id}.flexslider .slides li {margin-right: {$margin}px !important;}";
            if(isset($settings['infiniteLoop']) && $settings['infiniteLoop'] == 'true'){

                $pause_on_hover = "";

                if ( isset( $settings['hoverPause'] ) && $settings['hoverPause'] == 'true' ) {
                    $pause_on_hover = "#metaslider_{$slider_id}.flexslider .slides:hover {
                        animation-play-state: paused;
                    }";
                }

                //check if theres mobile setting to subtract from the slide count
                if($this->check_mobile_settings() == true) {
                    $slides = count($this->slides) - 1;
                } else {
                    $slides = count($this->slides);
                }
                $double = $slides * 2;
                $animationtime = ((int) $settings['animationSpeed'] * $slides) + ((int) $settings['delay'] * $slides);
                $transform_width = $margin + (int) $settings["width"];
                $reverse = ( isset( $settings['reverse'] ) && $settings['reverse'] == 'true' ) ? true : false;
                $start_position = $reverse ? "calc(var(--ms-slide-width) * -" . $slides . ")" : "0";
                $end_position = $reverse ? "0" : "calc(var(--ms-slide-width) * -" . $slides . ")";

                $css .= "
                    :root {
                        --ms-slide-width: {$transform_width}px;
                    }
                    @keyframes infiniteloop_" . $slider_id . " {
                        0% {
                            transform: translateX({$start_position});
                            visibility: visible;
                        }
                        100% {
                            transform: translateX({$end_position});
                            visibility: visible;
                        }
                    }
                    #metaslider_{$slider_id}.flexslider .slides {
                        -webkit-animation: infiniteloop_" . $slider_id . " " . $animationtime . "ms linear infinite;
                                animation: infiniteloop_" . $slider_id . " " . $animationtime . "ms linear infinite;
                        display: flex;
                        width: calc(var(--ms-slide-width) * " . $double . ") !important;
                    }
                    {$pause_on_hover}
                    #metaslider_{$slider_id}.flexslider .slides:has(:focus-visible) {
                        animation-play-state: paused;
                    }
                ";
            }
        }

        // we don't want this filter hanging around if there's more than one slideshow on the page
        remove_filter('metaslider_css', array( $this, 'get_carousel_css' ), 11, 3);

        return $css;
    }

    /**
     * Hide slideshow with mobile settings on first load
     */
    public function hide_for_mobile($css, $settings, $slider_id)
    {
        $global_settings = get_option( 'metaslider_global_settings' );
        if ( isset($global_settings['mobileSettings']) && true == $global_settings['mobileSettings']
        ){
            if($this->check_mobile_settings() == true) {
                $css .= "\n        #metaslider_{$slider_id}.flexslider {display: none;}";
            }
        }
        remove_filter('metaslider_css', array( $this, 'hide_for_mobile' ), 11, 3);
        return $css;
    }

    /**
     * Show/Hide Play Button Text
     */
    public function show_hide_play_text($css, $settings, $slider_id)
    {
        if (isset($settings['showPlayText']) && $settings['showPlayText'] == 'true') {
            $css .= "\n 
            #metaslider_{$slider_id}.flexslider .flex-pauseplay .flex-play,
            #metaslider_{$slider_id}.flexslider .flex-pauseplay .flex-pause {
               width: auto;
               height: auto;
            }
            #metaslider_{$slider_id}.flexslider .flex-pauseplay .flex-play::before,
            #metaslider_{$slider_id}.flexslider .flex-pauseplay .flex-pause::before {
                margin-right: 5px;
            }";
            
        }
        remove_filter('metaslider_css', array( $this, 'show_hide_play_text' ), 11, 3);
        return $css;
    }

    /**
     * Show/Hide Play Button When Infinite Loop is enabled
     */
    public function show_hide_play_button($css, $settings, $slider_id)
    {
        if (isset($settings['infiniteLoop']) && $settings['infiniteLoop'] == 'true') {
            $css .= "\n 
            #metaslider_{$slider_id}.flexslider .flex-pauseplay {
               display: none;
            }"; 
        }
        remove_filter('metaslider_css', array( $this, 'show_hide_play_text' ), 11, 3);
        return $css;
    }

    /**
     * Enable the parameters that are accepted by the slider
     *
     * @param  string $param Parameters
     * @return array|boolean enabled parameters (false if parameter doesn't exist)
     */
    protected function get_param($param)
    {
        $params = array(
            'effect' => 'animation',
            'direction' => 'direction',
            'prevText' => 'prevText',
            'nextText' => 'nextText',
            'delay' => 'slideshowSpeed',
            'animationSpeed' => 'animationSpeed',
            'hoverPause' => 'pauseOnHover',
            'reverse' => 'reverse',
            'keyboard' => 'keyboard',
            'touch' => 'touch',
            'navigation' => 'controlNav',
            'links' => 'directionNav',
            'carouselMode' => 'carouselMode',
            'easing' => 'easing',
            'autoPlay' => 'slideshow',
            'firstSlideFadeIn' => 'fadeFirstSlide',
            'smoothHeight' => 'smoothHeight',
            'pausePlay' => 'pausePlay',
            'showPlayText' => 'showPlayText',
            'playText' => 'playText',
            'pauseText' => 'pauseText'
        );
        return isset($params[$param]) ? $params[$param] : false;
    }

    /**
     * Include slider assets
     */
    public function enqueue_scripts()
    {
        parent::enqueue_scripts();

        if ($this->get_setting('printJs') == 'true' && ( $this->get_setting('effect') == 'slide' || $this->get_setting('carouselMode') == 'true' )) {
            wp_enqueue_script('metaslider-easing', METASLIDER_ASSETS_URL . 'easing/jQuery.easing.min.js', array( 'jquery' ), METASLIDER_ASSETS_VERSION);
        }
    }

    /**
     * Build the HTML for a slider.
     *
     * @return string slider markup.
     */
    protected function get_html()
    {
        $check_mobile_settings = $this->needs_responsive_js();
        $class = $this->get_setting('noConflict') == 'true' ? "" : ' class="flexslider"';

        //accessibility option
        if ($this->get_setting('ariaLive') == 'true' && $this->get_setting('autoPlay') == 'false') {
            $aria_live = " aria-live='polite'";
        } elseif ($this->get_setting('ariaLive') == 'true' && $this->get_setting('autoPlay') == 'true') {
            $aria_live = " aria-live='off'";
        } else {
            $aria_live = '';
        }
        
        $return_value = '';
        if($check_mobile_settings == true) {
            $return_value .= '<div id="temp_' . $this->get_identifier() . '" class="flexslider">';
            $return_value .= "<ul" . $aria_live . " class='slides'></ul></div>";
        }
        $return_value .= '<div id="' . $this->get_identifier() . '"' . $class . '>';
        $return_value .= "\n            <ul" . $aria_live . " class='slides'>";

        foreach ($this->slides as $slide) {
            // backwards compatibility with older versions of MetaSlider Slideshow Pro (< v2.0)
            // MS Pro < 2.0 does not include the <li>
            // MS Pro 2.0+ returns the <li>
            if (strpos($slide, '<li') === 0) {
                $return_value .= "\n                " . $slide;
            } else {
                $return_value .= "\n                <li style=\"display: none;\">" . $slide . "</li>";
            }
        }

        $return_value .= "\n            </ul>";

        if ($this->get_setting('loading') == 'true') {
            $return_value .= "\n        <div class='ms-slider-loading'><img src='" . 
                admin_url('images/spinner.gif') . "' alt='" . 
                esc_attr__('Loading...', 'ml-slider') . "'></div>";
        }

        if ( ( $this->get_setting( 'autoPlay' ) == 'true' 
                && $this->get_setting( 'progressBar' ) == 'true' 
                && ( $this->get_setting( 'infiniteLoop' ) == 'false' || $this->get_setting( 'carouselMode' ) == 'false' ) 
            ) || apply_filters( 'metaslider_flex_slider_force_progressbar', false )
        ) {
            $return_value .= "\n        <div class='flex-progress-bar'></div>";
        }

        $return_value .= "\n        </div>";

        // show the first slide if device settings is not available 
        // for any slide (to skip blink on load for first slide)
        if ($this->get_setting('carouselMode') != 'true' && !$check_mobile_settings) {
            $return_value =  preg_replace('/none/', 'block', $return_value, 1);
        }

        return apply_filters('metaslider_flex_slider_get_html', $return_value, $this->id, $this->settings);
    }

    /**
     * Function to show/hide slides per device on FlexSlider
     */
    public function manage_responsive($javascript)
    {
        $js = $javascript;
        $identifier = $this->get_identifier();
        $global_settings = get_option( 'metaslider_global_settings' );
        if (
            !isset($global_settings['mobileSettings']) ||
            (isset($global_settings['mobileSettings']) && true == $global_settings['mobileSettings'])
        ) {
            $has_carousel_device_items = $this->has_carousel_device_items();
            if ($this->check_mobile_settings() == true || $has_carousel_device_items) {
                $breakpoints = $this->get_breakpoints();
                $smartphone = $breakpoints[0];
                $tablet = $breakpoints[1];
                $laptop = $breakpoints[2];
                $desktop = $breakpoints[3];

                $carousel_items_js = '';
                if ($has_carousel_device_items) {
                    $carousel_items = array(
                        'smartphone' => (int) $this->get_setting('carouselItems_smartphone'),
                        'tablet' => (int) $this->get_setting('carouselItems_tablet'),
                        'laptop' => (int) $this->get_setting('carouselItems_laptop'),
                        'desktop' => (int) $this->get_setting('carouselItems_desktop'),
                    );
                    $carousel_items_js = "
                        var msCarouselItems = " . wp_json_encode($carousel_items) . ";
                        if (newBreakpoint && msCarouselItems[newBreakpoint] > 0) {
                            msFlexParams.minItems = msCarouselItems[newBreakpoint];
                            msFlexParams.maxItems = msCarouselItems[newBreakpoint];
                        }";
                }

                $this->initialized_by_custom_js = true;
                $js .= "
                var ms_deviceType = function () {
                    let device = '';
                    if (window.matchMedia('(max-width: " . ($tablet - 1) . "px)').matches) {
                        device = 'smartphone';
                    } else if (window.matchMedia('(min-width: " . $tablet . "px) and (max-width: " . ($laptop - 1) . "px)').matches) {
                        device = 'tablet';
                    } else if (window.matchMedia('(min-width: " . $laptop . "px) and (max-width: " . ($desktop - 1) . "px)').matches) {
                        device = 'laptop';
                    } else if (window.matchMedia('(min-width: " . $desktop . "px)').matches) {
                        device = 'desktop';
                    }
                    $('body').attr('data-msdevice', device);
                    return device;
                };
                $(document).ready(function($){
                    var ms_initDeviceType = function (callback) {
                        var device = ms_deviceType() || null;
                        if (typeof callback === 'function') {
                            callback(device);
                        }
                    };
                    $(window).on('resize', function () {
                        ms_deviceType();
                    });
                    ms_initDeviceType(function (result) {
                        var newBreakpoint = result || null;
                        var excludeHidden = newBreakpoint ? ', .hidden_' + newBreakpoint : '';";
                    $js .= "
                        var liHTML = $('#" . $identifier . " .slides li:not(.clone' + excludeHidden + ')').removeAttr('style').toArray();
                        $('#temp_" . $identifier . " .slides').append(liHTML);
                        $('#" . $identifier . "').remove();
                        var msFlexParams = {" . $this->_get_javascript_parameters() . "};" . $carousel_items_js . ";
                        $('#temp_" . $identifier . "')." . $this->js_function . "(msFlexParams);
                        $('#temp_" . $identifier . "').attr('id', '" . $identifier . "');
                        $(document).trigger('metaslider/initialized', '#" . $identifier . "');
                        $('#" . $identifier . "').show();
                    });
                });";
            }
        }
        remove_filter('metaslider_flex_slider_javascript_before', array( $this, 'manage_responsive' ), 10, 3);
        return $js;
    }

    /**
     * Add JavaScript for tabindex
     *
     * @since 3.114.1 Carousel links in view stay reachable, and controls get their tabindex back when a hidden slideshow shows
     *
     * @param array $options SLide options
     * @param integer $slider_id Slider ID
     * @param array $settings Slide settings
     * @return array
     */
    public function manage_tabindex($options, $slider_id, $settings)
    {
        if ( isset( $_REQUEST['action'] ) && 'ms_get_preview' == $_REQUEST['action'] ) {
            return $options;
        }

        if (isset($settings['tabIndex']) && 'true' == $settings['tabIndex']) {
            // A continuous loop keeps moving, so its slide links are left alone
            $is_loop = isset($settings['carouselMode'], $settings['infiniteLoop'])
                && 'true' == $settings['carouselMode'] && 'true' == $settings['infiniteLoop'];

            $options['start'] = isset($options['start']) ? $options['start'] : array();
            $options['start'] = array_merge(
                $options['start'],
                array(
                    "
                    // Wait for DOM to be ready and FlexSlider to render controls
                    setTimeout(function() {
                        var nav = slider.find('.flex-control-nav');
                        if (nav.length) {
                            nav.attr('role', 'tablist');
                        }

                        function updateSliderTabindex() {
                            var isSliderHidden = slider.closest('[aria-hidden=\"true\"]').length > 0 || 
                                                !slider.is(':visible');
                            
                            if (isSliderHidden) {
                                // Remember each tabindex so it can be put back when the slideshow shows
                                slider.find('a, button, [tabindex]').each(function() {
                                    var el = $(this);
                                    if (el.attr('data-ms-hidden-tabindex') === undefined) {
                                        el.attr('data-ms-hidden-tabindex', el.attr('tabindex') || '');
                                    }
                                }).attr('tabindex', '-1');
                                return;
                            }

                            slider.find('[data-ms-hidden-tabindex]').each(function() {
                                var el = $(this);
                                var tabindex = el.attr('data-ms-hidden-tabindex');
                                el.removeAttr('data-ms-hidden-tabindex');
                                if (tabindex === '') {
                                    el.removeAttr('tabindex');
                                } else {
                                    el.attr('tabindex', tabindex);
                                }
                            });
                            slider.find('.slides li[aria-hidden=\"true\"] a, .slides li[aria-hidden=\"true\"] button, .slides li[aria-hidden=\"true\"] [tabindex]').attr('tabindex', '-1');
                            slider.find('.slides li.clone a, .slides li.clone button, .slides li.clone [tabindex]').attr('tabindex', '-1');
                            slider.find('.flex-control-nav a:not(.flex-active)').attr('tabindex', '-1');
                            slider.find('.flex-control-nav a.flex-active').removeAttr('tabindex');

                            if (" . ( $is_loop ? 'true' : 'false' ) . ") {
                                return;
                            }

                            // A one-slide slideshow gets the plain element here, with no vars
                            if ((slider.vars || {}).itemWidth > 0) {
                                // Carousels show several slides at once, so use what is inside the visible area
                                var area = (slider.viewport && slider.viewport.length ? slider.viewport : slider)[0].getBoundingClientRect();
                                slider.find('.slides > li:not(.clone)').each(function() {
                                    var box = this.getBoundingClientRect();
                                    var inView = box.right > area.left + 1 && box.left < area.right - 1;
                                    $(this).find('a').attr('tabindex', inView ? null : '-1');
                                });
                                return;
                            }

                            slider.find('.slides li:not(.flex-active-slide):not([aria-hidden=\"true\"]):not(.clone) a').attr('tabindex', '-1');
                            slider.find('.slides li.flex-active-slide:not([aria-hidden=\"true\"]):not(.clone) a').removeAttr('tabindex');
                        }

                        slider.msUpdateTabindex = updateSliderTabindex;
                        updateSliderTabindex();

                        if (typeof MutationObserver !== 'undefined') {
                            var observer = new MutationObserver(function(mutations) {
                                var shouldUpdate = false;
                                mutations.forEach(function(mutation) {
                                    if (mutation.type === 'attributes' &&
                                        (mutation.attributeName === 'aria-hidden' || mutation.attributeName === 'style' || mutation.attributeName === 'class')) {
                                        shouldUpdate = true;
                                    }
                                    if (mutation.type === 'childList') {
                                        shouldUpdate = true;
                                    }
                                });
                                if (shouldUpdate) {
                                    updateSliderTabindex();
                                }
                            });

                            var targetNode = slider[0];
                            if (targetNode) {
                                observer.observe(targetNode, { 
                                    attributes: true, 
                                    attributeFilter: ['aria-hidden', 'style', 'class'],
                                    childList: true,
                                    subtree: true
                                });

                                var parent = targetNode.parentNode;
                                while (parent && parent !== document.body) {
                                    observer.observe(parent, { attributes: true, attributeFilter: ['aria-hidden', 'style'] });
                                    parent = parent.parentNode;
                                }
                            }
                        }
                    }, 0);
                    "
                )
            );

            $options['after'] = isset($options['after']) ? $options['after'] : array();
            $options['after'] = array_merge(
                $options['after'],
                array(
                    "
                    // Update tabindex after slide change, respecting aria-hidden state
                    if (typeof slider.msUpdateTabindex === 'function') {
                        slider.msUpdateTabindex();
                    }
                    "
                )
            );
        }

        return $options;
    }

    /**
     * Fix accessibility issues with aria-hidden elements containing focusable descendants
     *
     * @since 3.114.1 Links get their tabindex back when their slide is shown again
     *
     * @param array $options SLide options
     * @param integer $slider_id Slider ID
     * @param array $settings Slide settings
     * @return array
     */
    public function manage_aria_hidden_accessibility($options, $slider_id, $settings)
    {
        if ( isset( $_REQUEST['action'] ) && 'ms_get_preview' == $_REQUEST['action'] ) {
            return $options;
        }

        $options['start'] = isset($options['start']) ? $options['start'] : array();
        $options['start'] = array_merge(
            $options['start'],
            array(
                "
                // Function to disable focusable elements in aria-hidden slides
                function disableAriaHiddenFocusableElements() {
                    // Give back the tabindex we took away once a slide is shown again, unless the whole slideshow is hidden
                    var sliderHidden = slider.closest('[aria-hidden=\"true\"]').length > 0 || !slider.is(':visible');
                    !sliderHidden && slider.find('.slides li:not([aria-hidden=\"true\"]):not(.clone) [data-ms-aria-tabindex]').each(function() {
                        var el = $(this);
                        var tabindex = el.attr('data-ms-aria-tabindex');
                        el.removeAttr('data-ms-aria-tabindex');
                        if (tabindex === '') {
                            el.removeAttr('tabindex');
                        } else {
                            el.attr('tabindex', tabindex);
                        }
                    });

                    // Disable focusable elements in hidden and cloned slides
                    slider.find('.slides li[aria-hidden=\"true\"], .slides li.clone').find('a, button, input, select, textarea, [tabindex]').not('[tabindex=\"-1\"]').each(function() {
                        var el = $(this);
                        el.attr('data-ms-aria-tabindex', el.attr('tabindex') || '').attr('tabindex', '-1');
                    });
                }

                slider.msDisableHiddenFocus = disableAriaHiddenFocusableElements;
                
                // Initial setup
                disableAriaHiddenFocusableElements();
                
                // Observer for aria-hidden and clone changes
                if (typeof MutationObserver !== 'undefined') {
                    var ariaObserver = new MutationObserver(function(mutations) {
                        var shouldUpdate = false;
                        mutations.forEach(function(mutation) {
                            if (mutation.type === 'attributes' && mutation.attributeName === 'aria-hidden') {
                                shouldUpdate = true;
                            }
                            if (mutation.type === 'childList') {
                                // Check if cloned slides were added/removed
                                for (var i = 0; i < mutation.addedNodes.length; i++) {
                                    if (mutation.addedNodes[i].nodeType === 1 && 
                                        (mutation.addedNodes[i].classList.contains('clone') || 
                                         mutation.addedNodes[i].querySelector && mutation.addedNodes[i].querySelector('.clone'))) {
                                        shouldUpdate = true;
                                        break;
                                    }
                                }
                            }
                        });
                        if (shouldUpdate) {
                            setTimeout(disableAriaHiddenFocusableElements, 10);
                        }
                    });
                    
                    var targetNode = slider[0];
                    if (targetNode) {
                        ariaObserver.observe(targetNode, { 
                            attributes: true, 
                            attributeFilter: ['aria-hidden'],
                            childList: true,
                            subtree: true
                        });
                    }
                }
                "
            )
        );

        $options['after'] = isset($options['after']) ? $options['after'] : array();
        $options['after'] = array_merge(
            $options['after'],
            array(
                "
                // Re-disable focusable elements after slide transitions
                if (typeof slider.msDisableHiddenFocus === 'function') {
                    slider.msDisableHiddenFocus();
                }
                "
            )
        );

        return $options;
    }

    /**
     * Add aria-current attribute to active navigation
     *
     * @param array $options SLide options
     * @param integer $slider_id Slider ID
     * @param array $settings Slide settings
     * @return array
     * @since 3.90
     */
    public function manage_aria_current($options, $slider_id, $settings)
    {
        if (isset($settings['ariaCurrent']) && 'true' == $settings['ariaCurrent']) {
            $options['start'] = isset($options['start']) ? $options['start'] : array();
            $options['start'] = array_merge(
                $options['start'],
                array(
                    "
                    slider.find('.flex-control-nav a.flex-active').attr('aria-current', 'true');
                    slider.find('.flex-control-nav a:not(.flex-active)').removeAttr('aria-current');
                    "
                )
            );
            $options['after'] = isset($options['after']) ? $options['after'] : array();
            $options['after'] = array_merge(
                $options['after'],
                array(
                    "
                    slider.find('.flex-control-nav a.flex-active').attr('aria-current', 'true');
                    slider.find('.flex-control-nav a:not(.flex-active)').removeAttr('aria-current');
                    "
                )
            );
        }
        return $options;
    }

    /**
     * Name each slide for screen readers, and give the dots the right role and state
     *
     * @since 3.114.1
     *
     * @param array   $options   Slide options
     * @param integer $slider_id Slider ID
     * @param array   $settings  Slide settings
     * @return array
     */
    public function manage_slide_accessibility($options, $slider_id, $settings)
    {
        // "Tabindex For Navigation" makes the dots a tab list, otherwise they are plain links
        $dots_are_tabs = isset($settings['tabIndex']) && 'true' == $settings['tabIndex'];
        $aria_live = isset($settings['ariaLive']) && 'true' == $settings['ariaLive'];
        /* translators: 1: slide number, 2: number of slides */
        $slide_label = __('%1$s of %2$s', 'ml-slider');

        $options['start'] = isset($options['start']) ? $options['start'] : array();
        $options['start'] = array_merge(
            $options['start'],
            array(
                "
                var ms_slides = slider.find('.slides > li:not(.clone)');
                ms_slides.each(function(index) {
                    var li = $(this);
                    if (!li.attr('role')) {
                        li.attr('role', 'group');
                    }
                    if (!li.attr('aria-label') && !li.attr('aria-labelledby')) {
                        li.attr('aria-label', '" . esc_js($slide_label) . "'.replace('%1\$s', index + 1).replace('%2\$s', ms_slides.length));
                    }
                });

                slider.msSyncDots = function() {
                    var dots = slider.find('.flex-control-nav li > a');
                    if (" . ($dots_are_tabs ? 'true' : 'false') . ") {
                        dots.each(function() {
                            $(this).attr('aria-selected', $(this).hasClass('flex-active') ? 'true' : 'false');
                        });
                    } else {
                        dots.removeAttr('role').parent('li').removeAttr('role');
                        dots.filter('.flex-active').attr('aria-current', 'true');
                        dots.not('.flex-active').removeAttr('aria-current');
                    }
                    " . ($aria_live ? "slider.find('ul.slides').attr('aria-live', slider.playing ? 'off' : 'polite');" : '') . "
                };
                slider.msSyncDots();
                "
                . ($dots_are_tabs ? "
                /* Arrow keys move between the tabs, keyup is stopped so the slideshow's own key handler does not move it twice */
                slider.find('.flex-control-nav').on('keydown keyup', 'li > a', function(e) {
                    var keys = {35: 'end', 36: 'home', 37: 'prev', 39: 'next'};
                    if (!keys[e.keyCode]) {
                        return;
                    }
                    e.preventDefault();
                    e.stopPropagation();
                    if (e.type === 'keyup') {
                        return;
                    }
                    var dots = slider.find('.flex-control-nav li > a');
                    var index = dots.index(this);
                    var target = keys[e.keyCode] === 'home' ? 0 : keys[e.keyCode] === 'end' ? dots.length - 1 : index + (keys[e.keyCode] === 'next' ? 1 : -1);
                    target = (target + dots.length) % dots.length;
                    dots.eq(target).removeAttr('tabindex').trigger('focus').trigger('click');
                });
                " : '')
            )
        );

        $options['after'] = isset($options['after']) ? $options['after'] : array();
        $options['after'] = array_merge(
            $options['after'],
            array(
                "
                if (typeof slider.msSyncDots === 'function') {
                    slider.msSyncDots();
                }
                "
            )
        );

        return $options;
    }

    /**
     * Add aria-label accessibility attributes to arrows
     * 
     * @since 3.102
     */
    public function arrows_accessibility( $options, $slider_id, $settings )
    {
        if ( isset( $settings['links'] ) && ( 'true' == $settings['links'] || 'onhover' == $settings['links'] ) ) {
            $options['start'] = isset($options['start']) ? $options['start'] : array();
            $options['start'] = array_merge(
                $options['start'],
                array(
                    "slider.find('.flex-prev').attr('aria-label', '" . esc_html__( 'Previous', 'ml-slider' ) . "');
                    slider.find('.flex-next').attr('aria-label', '" . esc_html__( 'Next', 'ml-slider' ) . "');"
                )
            );
        }

        return $options;
    }

    /**
     * Add JavaScript for progressBar
     *
     * @param array $options SLide options
     * @param integer $slider_id Slider ID
     * @param array $settings Slide settings
     * @return array
     */
    public function manage_progress_bar($options, $slider_id, $settings)
    {
        if ( ( isset( $settings['progressBar'] ) 
                && $settings['progressBar'] == 'true'
                && $settings['autoPlay'] == 'true' 
                && ( $settings['infiniteLoop'] == 'false' || $settings['carouselMode'] == 'false' ) 
            ) || apply_filters( 'metaslider_flex_slider_force_progressbar', false )
        ) {
            $options['start'] = isset($options['start']) ? $options['start'] : array();
            $totalTime = $settings['delay'] - $settings['animationSpeed'];
            $options['start'] = array_merge(
                $options['start'],
                array(
                    "
                    $('#metaslider_" . $slider_id . " .flex-progress-bar')[0].offsetWidth;
                    $('#metaslider_" . $slider_id . " .flex-progress-bar').css({
                        width: '100%',
                        transition: `width " . $totalTime . "ms linear`
                    });
                    "
                )
                
            );
            $options['before'] = isset($options['before']) ? $options['before'] : array();
            $options['before'] = array_merge(
                $options['before'],
                array(
                    "
                    $('#metaslider_" . $slider_id . " .flex-progress-bar').css({width: '0%',transition: 'none'});
                    "
                )
            );
            $options['after'] = isset($options['after']) ? $options['after'] : array();
            $options['after'] = array_merge(
                $options['after'],
                array(
                    "
                    $('#metaslider_" . $slider_id . " .flex-progress-bar')[0].offsetWidth;
                    $('#metaslider_" . $slider_id . " .flex-progress-bar').css({
                        width: '100%',
                        transition: `width " . $totalTime . "ms linear`
                    });
                    "
                )
            );
        }

        return $options;
    }

    /**
     * Trigger resize when slideshow is inside a tab
     */
    public function manage_tabbed_slider($options, $slider_id, $settings)
    {
        if ($settings['effect'] == 'slide') {
            $options['start'] = isset( $options['start'] ) ? $options['start'] : array();
            $options['start'] = array_merge(
                $options['start'],
                array(
                    "document.addEventListener('click', function (event) {
                        if (event.target.closest('[role=\'tab\']')) {
                            $('#metaslider_" . $slider_id . "').resize();
                        }
                    });"
                )  
            );
        }
        return $options;
    }

    /**
     * Change button to play icon when autoplay is disabled
     *
     * @since 3.114.1 The button's label follows its state after any pause, and only this slideshow's button is changed
     */
    public function manage_pausePlay_button($options, $slider_id, $settings)
    {
        // Don't show the pause/play button when there's only one slide
        if (count($this->slides) <= 1) {
            $options['pausePlay'] = 'false';
            remove_filter('metaslider_flex_slider_parameters', array($this, 'manage_pausePlay_button'));
            return $options;
        }

        if (isset($settings['pausePlay']) && $settings['pausePlay'] === 'true') {
            /* @since 3.97 - disable hover on pause when play button is enabled */
            unset($options['pauseOnHover']);
            
            $showPlayText = isset($settings['showPlayText']) && $settings['showPlayText'] === 'true' 
                ? true : false;
            $playText = $showPlayText && isset($settings['playText']) && !empty($settings['playText'])
                ? $settings['playText'] : esc_html__('Play', 'ml-slider');
            $pauseText = $showPlayText && isset($settings['pauseText']) && !empty($settings['pauseText'])
                ? $settings['pauseText'] : esc_html__('Pause', 'ml-slider');

            $options['start'] = isset($options['start']) ? $options['start'] : array();

            // Autoplay is enabled
            if ($settings['autoPlay'] === 'false') {
                $script = "slider.find('.flex-pauseplay a').removeClass('flex-pause').addClass('flex-play');";
        
                if ($showPlayText && !empty($settings['playText'])) {
                    $script .= "slider.find('.flex-pauseplay a').text('" . esc_js($settings['playText']) . "');";
                }
            
                $options['start'] = array_merge($options['start'], [$script]);
            }

            // aria-live management
            $ariaLive    = isset( $settings['ariaLive'] ) && $settings['ariaLive'] == 'true' ? true : false;
            $ariaLiveOn  = $ariaLive ? "slider.find('ul.slides').attr('aria-live', 'polite');" : "";
            $ariaLiveOff = $ariaLive ? "slider.find('ul.slides').attr('aria-live', 'off');" : "";

            // Add aria-label attribute
            $options['start'] = array_merge($options['start'], array(
                "var ms_pause_play_sync = function() {
                    var pausePlayBtn = slider.find('.flex-pauseplay a');
                    if (pausePlayBtn.hasClass('flex-pause')) {
                        pausePlayBtn.attr('aria-label', '" . esc_js($pauseText) . "');
                        {$ariaLiveOff}
                    } else {
                        pausePlayBtn.attr('aria-label', '" . esc_js($playText) . "');
                        {$ariaLiveOn}
                    }
                };
                ms_pause_play_sync();

                /* Arrows, dots and keys also pause the slideshow, so follow the button's own state */
                var ms_pause_play_btn = slider.find('.flex-pauseplay a');
                if (ms_pause_play_btn.length && typeof MutationObserver !== 'undefined') {
                    new MutationObserver(ms_pause_play_sync).observe(ms_pause_play_btn[0], { attributes: true, attributeFilter: ['class'] });
                } else {
                    ms_pause_play_btn.on('click', function() {
                        setTimeout(function() {
                            ms_pause_play_sync();
                        }, 100);
                    });
                }"
            ));
        }
        
        // We don't want this filter hanging around if there's more than one slideshow on the page
        remove_filter('metaslider_flex_slider_parameters', array($this, 'manage_pausePlay_button'));

        return $options;
    }

    /**
     * Modify the JavaScript parameters to delay the navigation fade out
     *
     * @since 2.46
     * 
     * @param array $options - javascript parameters
     * @param integer $slider_id - slideshow ID
     * @param array $settings - slideshow settings
     *
     * @return array modified javascript parameters
     */
    public function manage_dots_onhover( $options, $slider_id, $settings )
    {
        if ( 'dots_onhover' === $settings['navigation'] ) {
            $options['start'] = isset( $options['start'] ) ? $options['start'] : array();
            $options['start'] = array_merge( $options['start'], array(
                "setTimeout(function() {
                    slider.find('.flex-control-paging').css('opacity', '0');
                }, 2000);"
            ));
        }

        return $options;
    }

    /**
     * Add loading status gif
     * 
     * @since 3.101
     */
    public function loading_status($options, $slider_id, $settings)
    {
        if (isset($settings['loading']) && $settings['loading'] == 'true') {
            $options['start'] = isset( $options['start'] ) ? $options['start'] : array();
            $options['start'] = array_merge( $options['start'], array(
                "$('#metaslider-id-{$slider_id}').find('.ms-slider-loading').fadeOut();"
            ));
        }

        remove_filter('metaslider_flex_slider_parameters', array($this, 'loading_status'));
        return $options;
    }

    /**
     * If enabled, add lazy load JS logic
     * 
     * @since 3.101
     * @since 3.114.0 Skips cloned slides that have no lazy-loaded image
     */
    public function lazy_load($options, $slider_id, $settings)
    {
        if ( isset( $settings['lazyLoad'] ) && $settings['lazyLoad'] == 'true' ) {

            // Shortcircuit if both Carousel and Loop Carousel Continuously are enabled
            if ( isset( $settings['carouselMode'] ) 
                && $settings['carouselMode'] == 'true' 
                && isset( $settings['infiniteLoop'] ) 
                && $settings['infiniteLoop'] == 'true'
            ) {
                return $options;
            }

            $handle_clones = <<<'HTML'
            slider.cloneCount && jQuery('.flexslider .slides .clone').each(function() {
                var _this = jQuery(this);
                var _img = _this.find('img:first');
                var imgSrc = _img.data('ms-src');
                imgSrc && imgSrc.length && _img.attr('src', imgSrc).removeAttr('data-ms-src');
            });
HTML;

            $threshold = 1;
            // phpcs:ignore PluginCheck.CodeAnalysis.Heredoc.NotAllowed -- needs {$threshold} interpolation.
            $load_images = <<<HTML
            var load_images = function() {
                var next = slider.animatingTo;
                var carouselCount = Math.ceil(slider.w / slider.computedW);
                for (var i = next; i < (next + carouselCount + {$threshold}); i++) {
                    if (!slider.slides[i]) break;
                    var img = slider.slides[i].querySelector('img.msDefaultImage') || null;
                    if (!img) break;
                    var _img = $(img);
                    var imgSrc = _img.data('ms-src') || null;
                    if (!imgSrc) break;
                    var imgSrcset = _img.data('ms-srcset');
                    imgSrc.length && _img.attr('src', imgSrc).removeAttr('data-ms-src');
                    imgSrcset && imgSrcset.length && _img.attr('srcset', imgSrcset).removeAttr('data-ms-srcset');
                }
            };
            load_images();
            var lastTime = 0;
            $(window).resize(function() {
                if (lastTime + 1000 < +new Date) {
                    load_images();
                    lastTime = +new Date;
                }
            });
HTML;

            $options['before'] = isset( $options['before'] ) ? $options['before'] : array();
            $options['before'] = array_merge( $options['before'], array(
                $load_images
            ));

            $options['start'] = isset( $options['start'] ) ? $options['start'] : array();
            $options['start'] = array_merge( $options['start'], array(
                $handle_clones . $load_images
            ));
        }

        remove_filter('metaslider_flex_slider_parameters', array($this, 'lazy_load'));
        return $options;
    }

    /**
     * Fix touch swipe issues by preventing website horizontal scrolling
     * 
     * @since 3.100
     */
    public function fix_touch_swipe( $options, $slider_id, $settings )
    {
        $global_settings = metaslider_global_settings();
        $fix_touch_swipe = isset($global_settings['fixTouchSwipe']) ? (bool) $global_settings['fixTouchSwipe'] : false;

        if ( $fix_touch_swipe ) {
            $options['start'] = isset( $options['start'] ) ? $options['start'] : array();
            $options['start'] = array_merge( $options['start'], array(
                "$('html, body').css('overflow-x', 'hidden');"
            ) );
        }

        remove_filter( 'metaslider_flex_slider_parameters', array( $this, 'fix_touch_swipe' ) );
        return $options;
    }

    /**
     * Modify carousel when Loop Carousel Continuously is enabled
     * 
     * @since 3.101
     */
    public function modify_carousel_css( $options, $slider_id, $settings )
    {
        if ( isset( $settings['carouselMode'] ) && $settings['carouselMode'] == 'true' 
            && isset( $settings['infiniteLoop'] ) && $settings['infiniteLoop'] == 'true' 
        ) {
            $options['start'] = isset($options['start']) ? $options['start'] : array();
            $options['start'] = array_merge($options['start'], array("
                var ms_loop_carousel_continuously_adjust = function () {
                    var li_width = parseFloat($('#metaslider_" . $slider_id . " .slides > li').first().css('width'));

                    if (!isFinite(li_width)) {
                        console.log('li_width is not valid');
                        return;
                    }
                    
                    var slide_width = li_width + " . (int) $this->get_setting( 'carouselMargin' ) . " + 'px';
                    $(':root').css('--ms-slide-width', slide_width);
                };
                ms_loop_carousel_continuously_adjust();
            "));
        }

        remove_filter( 'metaslider_flex_slider_parameters', array( $this, 'modify_carousel_css' ) );
        return $options;
    }

    /**
     * Force actual full width
     * 
     * @since 3.105
     */
    public function force_full_width( $options, $slider_id, $settings )
    {
        if ( $this->get_setting('fullWidth') == 'true' 
            && $this->get_setting('forceFullWidth') == 'true'
        ) {
            $center = $this->get_setting('center') === 'true' ? true : false;
            $fullWidthTarget = sanitize_text_field( $this->get_setting('fullWidthTarget') ) ?? 'body';

            $options['init'] = isset( $options['init'] ) ? $options['init'] : array();
            $options['init'] = array_merge( $options['init'], array(
                "var ms_target_width = function() {
                    return $('" . esc_js( $fullWidthTarget ) . "').width();
                };

                var ms_full_width_slideshow = function() {
                    var has_container = $('#metaslider_container_box_{$slider_id}').length ? true : false;

                    if (has_container) {
                        var left_edge = $('#metaslider_container_box_{$slider_id}').parent().offset().left;

                        $('#metaslider_container_box_{$slider_id}').css({
                            'max-width': '',
                            width: ms_target_width() + 'px',
                            transform: 'translate(-' + left_edge + 'px)'
                        });
                    } else {
                        var parent = $('#metaslider-id-{$slider_id}').parent();
                        var left_edge = parent.offset().left;
                        
                        var padding_left = parseFloat(parent.css('padding-left'));
                        var padding_right = parseFloat(parent.css('padding-right'));

                        if (left_edge > 0) {
                             $('#metaslider-id-{$slider_id}').css({
                                'max-width': '',
                                " . ( $center ? "'max-width'" : "width" ) . ": ms_target_width() + 'px',
                                " . ( ! $center ? "transform: 'translate(-' + left_edge + 'px)'" : "" ) . "
                            });
                        } else {
                            $('#metaslider-id-{$slider_id}').attr(
                                'style',
                                'margin-right:' + (- padding_right - padding_left) + 'px !important'
                            );
                            $('#metaslider-id-{$slider_id}').css({
                                width: '',
                                'max-width': ms_target_width() + 'px',
                                transform: 'translate(-' + padding_left + 'px)'
                            });
                        }
                    }
                };
                
                ms_full_width_slideshow();
                setTimeout(function() {
                    $(window).trigger('resize');
                }, 200);
                $(window).on('resize', function() {
                    ms_full_width_slideshow();
                });"
            ) );
        }

        remove_filter( 'metaslider_flex_slider_parameters', array( $this, 'force_full_width' ) );
        return $options;
    }
}

