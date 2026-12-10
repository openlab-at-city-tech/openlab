<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Settings and theme abilities: the settings reference, slideshow settings, defaults for new
 * slideshows, global settings, themes and theme colors
 *
 * @since 3.115.0
 */
class MetaSlider_Abilities_Settings
{
    /**
     * Slideshow settings that are on/off. Stored as 'true'/'false', sent to the sanitizer as 'on'/'off'.
     *
     * @var array
     */
    const CHECKBOXES = array(
        'noConflict', 'fullWidth', 'forceFullWidth', 'hoverPause', 'reverse', 'printCss', 'printJs', 'smoothHeight',
        'center', 'carouselMode', 'autoPlay', 'firstSlideFadeIn', 'responsive_thumbs', 'keyboard', 'touch',
        'infiniteLoop', 'mobileArrows_smartphone', 'mobileArrows_tablet', 'mobileArrows_laptop', 'mobileArrows_desktop',
        'mobileNavigation_smartphone', 'mobileNavigation_tablet', 'mobileNavigation_laptop', 'mobileNavigation_desktop',
        'mobileCaption_smartphone', 'mobileCaption_tablet', 'mobileCaption_laptop', 'mobileCaption_desktop',
        'mobileSlideshow_smartphone', 'mobileSlideshow_tablet', 'mobileSlideshow_laptop', 'mobileSlideshow_desktop',
        'ariaLive', 'tabIndex', 'pausePlay', 'showPlayText', 'ariaCurrent', 'progressBar', 'loading', 'lazyLoad',
        'forceHeight', 'lightbox', 'container',
    );

    /**
     * Global settings an AI may change. The license key and email sign-up are left to the settings page.
     *
     * @var array
     */
    const GLOBAL_SETTINGS = array(
        'adminBar' => 'boolean',
        'editLink' => 'boolean',
        'legacy' => 'boolean',
        'newSlideOrder' => 'string',
        'mobileSettings' => 'boolean',
        'legacyWidget' => 'boolean',
        'tinyMce' => 'boolean',
        'fixTouchSwipe' => 'boolean',
        'autoThemeConfig' => 'boolean',
        'dashboardUsageOnClick' => 'boolean',
        'dashboardSort' => 'string',
        'dashboardOrder' => 'string',
        'dashboardItems' => 'integer',
        'unsplashImageQuality' => 'string',
        'pixabayImageQuality' => 'string',
        'pixabayVideoQuality' => 'string',
    );

    /**
     * Ability: describe every slideshow setting
     *
     * @return array
     */
    public function settings_schema()
    {
        $pro = metaslider_pro_is_active();
        $choices = $this->choices();
        $settings = array();

        foreach (MetaSlider_Slideshow_Settings::defaults() as $key => $default) {
            if ('title' === $key) {
                continue;
            }

            $setting = array(
                'type' => isset($choices[$key]) ? $this->type_of_choices($choices[$key]['choices']) : $this->type_of_setting($key, $default),
                'default' => $this->readable($default),
            );
            if (isset($choices[$key])) {
                $setting['choices'] = $choices[$key]['choices'];
                if (! empty($choices[$key]['pro']) && ! $pro) {
                    $setting['needs_pro'] = $choices[$key]['pro'];
                }
            }
            $settings[$key] = $setting;
        }

        return array(
            'pro_active' => $pro,
            'notes' => __('Settings ending in _smartphone, _tablet, _laptop or _desktop apply to that screen size. width and height are in pixels, delay and animationSpeed in milliseconds. Choices listed in needs_pro only work with MetaSlider Slideshow Pro.', 'ml-slider'),
            'settings' => $settings,
        );
    }

    /**
     * Change some settings of a slideshow, keeping the rest
     *
     * @param int   $id      Slideshow ID
     * @param array $changes Setting name => new value
     * @return true|WP_Error
     */
    public function patch_slideshow($id, array $changes)
    {
        $current = get_post_meta($id, 'ml-slider_settings', true);
        $current = is_array($current) ? $current : array();

        $error = $this->check_names($changes, $current);
        if (is_wp_error($error)) {
            return $error;
        }

        // The sanitizer turns every checkbox it doesn't get into false, so send them all back, with defaults for ones never saved
        $known = array_merge(MetaSlider_Slideshow_Settings::defaults(), $current);
        $settings = array();
        foreach (self::CHECKBOXES as $key) {
            if (array_key_exists($key, $known)) {
                $settings[$key] = $this->is_true($known[$key]) ? 'on' : 'off';
            }
        }

        foreach ($changes as $key => $value) {
            if (in_array($key, self::CHECKBOXES, true)) {
                $value = $this->is_true($value) ? 'on' : 'off';
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            $settings[$key] = $value;
        }

        MetaSlider_Slideshows::get_instance()->save($id, $settings);

        return true;
    }

    /**
     * Check that every setting name exists
     *
     * @param array $changes Setting name => new value
     * @param array $current Settings already saved for the slideshow, if any
     * @return true|WP_Error
     */
    public function check_names(array $changes, array $current = array())
    {
        $unknown = array_diff(array_keys($changes), array_keys(array_merge(MetaSlider_Slideshow_Settings::defaults(), $current)));

        return $unknown ? $this->unknown_error($unknown) : true;
    }

    /**
     * Ability: read the settings new slideshows start with
     *
     * @return array
     */
    public function get_default_settings()
    {
        return array('settings' => $this->readable_all(MetaSlider_Slideshow_Settings::defaults()));
    }

    /**
     * Ability: change the settings new slideshows start with
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function update_default_settings($input)
    {
        $known = array_merge(MetaSlider_Slideshow_Settings::defaults(), array_fill_keys(MetaSlider_Abilities_Slides::DEVICES, 0));
        $unknown = array_diff(array_keys($input['settings']), array_keys($known));
        if ($unknown) {
            return $this->unknown_error($unknown);
        }

        $stored = get_option('metaslider_default_settings');
        $stored = is_array($stored) ? $stored : array();

        foreach ($input['settings'] as $key => $value) {
            if ('' === $value) {
                /* translators: %s: setting name */
                return new WP_Error('metaslider_empty_setting', sprintf(__('The field (%s) cannot be empty', 'ml-slider'), sanitize_key($key)));
            }
            // Breakpoints are whole pixel widths, as the settings page saves them
            $stored[$key] = in_array($key, MetaSlider_Abilities_Slides::DEVICES, true) ? (int) $value : (is_string($value) ? sanitize_text_field($value) : $value);
        }

        if (empty($stored['title'])) {
            $stored['title'] = MetaSlider_Slideshow_Settings::defaults()['title'];
        }

        update_option('metaslider_default_settings', $stored);

        return $this->get_default_settings();
    }

    /**
     * Ability: read the global settings
     *
     * @return array
     */
    public function get_global_settings()
    {
        return array('settings' => array_intersect_key(
            MetaSlider_Api::sanitize_global_settings(metaslider_global_settings()),
            self::GLOBAL_SETTINGS
        ));
    }

    /**
     * Ability: change some global settings
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function update_global_settings($input)
    {
        $unknown = array_diff(array_keys($input['settings']), array_keys(self::GLOBAL_SETTINGS));
        if ($unknown) {
            return $this->unknown_error($unknown);
        }

        // Start from what is saved, so the license and email sign-up stay as they are
        $settings = MetaSlider_Api::sanitize_global_settings(array_merge(metaslider_global_settings(), $input['settings']));
        update_option('metaslider_global_settings', $settings, true);
        // The settings page sets this on every save, for the legacy themes
        update_option('metaslider_new_user', 'old');

        return $this->get_global_settings();
    }

    /**
     * Ability: list the themes a slideshow can use
     *
     * @return array|WP_Error
     */
    public function list_themes()
    {
        $themes_class = MetaSlider_Themes::get_instance();
        $free = $themes_class->get_all_free_themes();
        if (is_wp_error($free)) {
            return $free;
        }

        $pro = metaslider_pro_is_active();
        $themes = array();
        foreach (array_merge($free, $themes_class->get_custom_themes()) as $theme) {
            $type = isset($theme['type']) ? $theme['type'] : 'free';
            $themes[] = array(
                'folder' => $theme['folder'],
                'title' => isset($theme['title']) ? $theme['title'] : $theme['folder'],
                'description' => isset($theme['description']) ? wp_strip_all_tags($theme['description']) : '',
                'type' => $type,
                'needs_pro' => 'premium' === $type && ! $pro,
                'has_colors' => ! empty($theme['customize']),
            );
        }

        return array('themes' => $themes);
    }

    /**
     * Ability: set or remove the theme of a slideshow
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function set_theme($input)
    {
        $id = (int) $input['id'];
        $themes_class = MetaSlider_Themes::get_instance();

        if ('none' === $input['theme']) {
            $themes_class->set($id, array());
        } else {
            $theme = $themes_class->get_theme_object($id, $input['theme']);
            if (! $theme) {
                return new WP_Error('metaslider_unknown_theme', __('This theme was not found. Use list-themes to see the themes you can use.', 'ml-slider'));
            }
            if (isset($theme['type']) && 'premium' === $theme['type'] && ! metaslider_pro_is_active()) {
                return new WP_Error('metaslider_theme_needs_pro', __('This theme needs MetaSlider Slideshow Pro.', 'ml-slider'));
            }
            $themes_class->set($id, $theme);
        }
        MetaSlider_Abilities::changed($id);

        return $this->get_theme_customization(array('id' => $id));
    }

    /**
     * Ability: read the color and style options of a slideshow's theme
     *
     * @param array $input Ability input
     * @return array
     */
    public function get_theme_customization($input)
    {
        $id = (int) $input['id'];
        list($folder, $manifest) = $this->theme_manifest($id);
        $settings = get_post_meta($id, 'ml-slider_settings', true);
        $stored = is_array($settings) && isset($settings['theme_customize']) && is_array($settings['theme_customize']) ? $settings['theme_customize'] : array();

        $options = array();
        foreach ($this->manifest_fields($manifest) as $field) {
            $option = array(
                'label' => isset($field['label']) ? $field['label'] : $field['name'],
                'type' => $field['type'],
                'default' => isset($field['default']) ? $field['default'] : '',
                'value' => isset($stored[$field['name']]) ? $stored[$field['name']] : (isset($field['default']) ? $field['default'] : ''),
            );
            foreach (array('min', 'max', 'options') as $extra) {
                if (isset($field[$extra])) {
                    $option[$extra] = $field[$extra];
                }
            }
            $options[$field['name']] = $option;
        }

        return array('id' => $id, 'theme' => $folder, 'options' => $options);
    }

    /**
     * Ability: change color and style options of a slideshow's theme
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function update_theme_customization($input)
    {
        $id = (int) $input['id'];
        list($folder, $manifest) = $this->theme_manifest($id);
        if (! $manifest) {
            return new WP_Error('metaslider_no_theme_options', __('The theme of this slideshow has no color or style options.', 'ml-slider'));
        }

        $names = wp_list_pluck($this->manifest_fields($manifest), 'name');
        $unknown = array_diff(array_keys($input['values']), $names);
        if ($unknown) {
            return $this->unknown_error($unknown);
        }

        $themes_class = MetaSlider_Themes::get_instance();
        $valid = $themes_class->validate_theme_stored($manifest, $input['values']);
        $invalid = array_diff(array_keys($input['values']), array_keys($valid));
        if ($invalid) {
            return new WP_Error(
                'metaslider_invalid_theme_value',
                /* translators: %s: comma-separated list of option names */
                sprintf(__('These values are not valid for their option: %s', 'ml-slider'), implode(', ', array_map('sanitize_key', $invalid)))
            );
        }

        $settings = get_post_meta($id, 'ml-slider_settings', true);
        $settings = is_array($settings) ? $settings : array();
        $current = isset($settings['theme_customize']) && is_array($settings['theme_customize']) ? $settings['theme_customize'] : array();
        $settings['theme_customize'] = array_merge($current, $valid);
        update_post_meta($id, 'ml-slider_settings', $settings);
        MetaSlider_Abilities::changed($id);

        return $this->get_theme_customization(array('id' => $id));
    }

    /**
     * Turn stored 'true'/'false' strings into real booleans
     *
     * @param array $settings Settings
     * @return array
     */
    public function readable_all(array $settings)
    {
        return array_map(array($this, 'readable'), $settings);
    }

    /**
     * Turn a stored 'true'/'false' string into a real boolean
     *
     * @param mixed $value Setting value
     * @return mixed
     */
    public function readable($value)
    {
        if ('true' === $value || 'false' === $value) {
            return 'true' === $value;
        }

        return $value;
    }

    /**
     * The folder and customization manifest of a slideshow's current theme
     *
     * @param int $id Slideshow ID
     * @return array Folder and manifest; both empty when there is no theme
     */
    private function theme_manifest($id)
    {
        $theme = get_post_meta($id, 'metaslider_slideshow_theme', true);
        if (! is_array($theme) || empty($theme['folder'])) {
            return array('', array());
        }

        $type = isset($theme['type']) ? $theme['type'] : 'free';
        $manifest = MetaSlider_Themes::get_instance()->get_theme_manifest($theme['folder'], $type);

        return array($theme['folder'], is_array($manifest) ? $manifest : array());
    }

    /**
     * Every editable field in a customization manifest, flattening grouped fields
     *
     * @param array $manifest Customization manifest
     * @return array
     */
    private function manifest_fields(array $manifest)
    {
        $fields = array();
        foreach ($manifest as $section) {
            foreach (isset($section['settings']) ? $section['settings'] : array() as $item) {
                if ('fields' === $item['type']) {
                    $fields = array_merge($fields, $item['fields']);
                } elseif ('message' !== $item['type'] && isset($item['name'])) {
                    $fields[] = $item;
                }
            }
        }

        return $fields;
    }

    /**
     * The JSON type of a slideshow setting
     *
     * @param string $key     Setting name
     * @param mixed  $default Default value
     * @return string
     */
    private function type_of_setting($key, $default)
    {
        if (in_array($key, self::CHECKBOXES, true) || is_bool($default)) {
            return 'boolean';
        }

        if (is_int($default)) {
            return 'integer';
        }

        return is_float($default) ? 'number' : 'string';
    }

    /**
     * The JSON type, or types, of a list setting's choices
     *
     * @param array $choices Allowed values
     * @return string|array
     */
    private function type_of_choices(array $choices)
    {
        $types = array();
        foreach ($choices as $choice) {
            $types[] = is_bool($choice) ? 'boolean' : (is_int($choice) ? 'integer' : 'string');
        }
        $types = array_values(array_unique($types));

        return 1 === count($types) ? $types[0] : $types;
    }

    /**
     * Choices for the settings that are a list in the settings panel
     *
     * @return array Setting name => choices, plus the choices that need Pro
     */
    private function choices()
    {
        return array(
            'type' => array('choices' => array('flex', 'responsive', 'nivo', 'coin')),
            'links' => array('choices' => array(false, true, 'onhover')),
            'navigation' => array(
                'choices' => array(false, true, 'dots_onhover', 'thumbs', 'thumbs_onhover', 'filmstrip', 'filmstrip_onhover'),
                'pro' => array('thumbs', 'thumbs_onhover', 'filmstrip', 'filmstrip_onhover'),
            ),
            'effect' => array('choices' => array('fade', 'slide', 'zooming', 'flip', 'random', 'swirl', 'rain', 'straight', 'sliceDown', 'sliceUp', 'sliceUpLeft', 'sliceUpDown')),
            'extra_effect' => array('choices' => array('none', 'kenburns'), 'pro' => array('kenburns')),
            'direction' => array('choices' => array('horizontal', 'vertical')),
            'loop' => array('choices' => array('continuously', 'stopOnLast', 'stopOnFirst')),
            'random' => array('choices' => array(false, true, 'newest', 'oldest', 'atoz', 'ztoa')),
            'smartCrop' => array('choices' => array(true, false, 'disabled', 'disabled_pad')),
            'smartCropSource' => array('choices' => array('slideshow', 'image'), 'pro' => array('image')),
            'cropMultiply' => array('choices' => array(1, 2, 3, 4)),
        );
    }

    /**
     * Whether a setting value means "on"
     *
     * @param mixed $value Setting value
     * @return bool
     */
    private function is_true($value)
    {
        return true === $value || 'true' === $value || 'on' === $value || 1 === $value || '1' === $value;
    }

    /**
     * The error for setting names that don't exist
     *
     * @param array $unknown Setting names
     * @return WP_Error
     */
    private function unknown_error(array $unknown)
    {
        return new WP_Error(
            'metaslider_unknown_setting',
            /* translators: %s: comma-separated list of setting names */
            sprintf(__('These settings do not exist: %s', 'ml-slider'), implode(', ', array_map('sanitize_key', $unknown)))
        );
    }
}
