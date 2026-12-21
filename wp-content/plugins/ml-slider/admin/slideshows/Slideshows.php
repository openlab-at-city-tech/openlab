<?php

if (!defined('ABSPATH')) {
    die('No direct access.');
}

/**
 *  Class to handle slideshows
 */
class MetaSlider_Slideshows
{
    /**
     * Themes class
     *
     * @var object
     */
    private $themes;

    /**
     * Theme instance
     *
     * @var object
     * @see get_instance()
     */
    protected static $instance = null;

    /**
     * @var object|null
     */
    public $plugin;

    /**
     * Constructor
     */
    public function __construct()
    {
        if (!class_exists('MetaSlider_Themes')) {
            require_once plugin_dir_path(__FILE__) . 'Themes.php';
        }
        $this->themes = MetaSlider_Themes::get_instance();
        $this->plugin = MetaSliderPlugin::get_instance();
    }

    /**
     * Used to access the instance
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Method to add a slideshow
     *
     * @return int
     */
    public static function create()
    {
        $default_settings = MetaSlider_Slideshow_Settings::defaults();

        $new_id = wp_insert_post(array(
            'post_title' => $default_settings['title'],
            'post_status' => 'publish',
            'post_type' => 'ml-slider'
        ));

        if (false !== strpos($default_settings['title'], '{id}')) {
            wp_update_post(array(
                'ID' => $new_id,
                'post_title' => str_replace('{id}', $new_id, $default_settings['title'])
            ));
        }

        if (is_wp_error($new_id)) {
            return $new_id;
        }
        
        $overrides = get_option('metaslider_default_settings');
        $new_settings = is_array($overrides) ? array_merge($default_settings, $overrides) : $default_settings;

        /* Make sure we set a default theme if available - Pro set '_theme_default' 
         * to bypass $last_modified_settings['theme'] that takes the last saved theme configuration 
         * 
         * @TODO - Allow to set a regular theme, not just a custom theme
         * by using too MetaSlider_Themes::get_instance()->set($new_id, $theme_data_array);
         * 
         * @since 3.62 */
        $default_theme = apply_filters( 'metaslider_default_theme', '' );
        if ( $default_theme ) {
            $new_settings['theme'] = $default_theme;
        } elseif (!metaslider_pro_is_active()) {
            // @since 3.93 - Only in Free
            $themes_ = MetaSlider_Themes::get_instance();
            $themes_->set($new_id, $themes_->get_single_theme('default-base'));
        }

        add_post_meta($new_id, 'ml-slider_settings', $new_settings, true);

        // Lets users set their own default theme
        if ( $default_theme ) {
            $themes = MetaSlider_Themes::get_instance();
            $theme = $themes->get_theme_object( null, $default_theme );
        }
        
        // Set the theme if we found something
        if (isset($theme['folder'])) {
            update_post_meta($new_id, 'metaslider_slideshow_theme', $theme);
        }

        // Needed for creating a relationship with slides
        wp_insert_term($new_id, 'ml-slider');

        return $new_id;
    }

    /**
     * Method to save a slideshow
     *
     * @param int|string $slideshow_id - The id of the slideshow
     * @param array      $new_settings - The settings
     *
     * @return int - id of the slideshow
     */
    public function save($slideshow_id, $new_settings)
    {
        // Strip any HTML tags and sanitize the customize array
        if ( isset( $new_settings['theme_customize'] ) ) {
            $sanitized_customize = [];

            foreach ( $new_settings['theme_customize'] as $item => $value ) {
                $sanitized_item     = wp_strip_all_tags( $item );

                // Add to sanitized array only if both key and value are not empty and color is valid
                // @TODO - Check if setting exists in manifest files (customize.php)
                if ( ! empty( $sanitized_item ) 
                    && ( $sanitized_value = $this->themes->sanitize_color( $value ) ) !== false
                ) {
                    $sanitized_customize[$sanitized_item] = $sanitized_value;
                }
            }

            $new_settings['theme_customize'] = $sanitized_customize;
        }

        // TODO: This is old code copied over and should eventually be refactored to not require hard-coded values
        $old_settings = get_post_meta($slideshow_id, 'ml-slider_settings', true);

        // Sanitize data
        $new_settings = MetaSlider_Slideshow_Settings::adjust_settings($new_settings);

        $new_settings = array_merge((array) $old_settings, $new_settings);

        update_post_meta($slideshow_id, 'ml-slider_settings', $new_settings);

        // @since 3.103
        do_action( 'metaslider_save_slideshow', $slideshow_id, $new_settings );

        return $slideshow_id;
    }

    /**
     * Method to duplicate a slideshow
     *
     * @param int|string $slideshow_id - The id of the slideshow to duplicate
     *
     * @throws Exception - handled within method.
     * @return int|boolean - id of the new slideshow to show, or false
     */
    public function duplicate($slideshow_id)
    {
        $new_slideshow_id = 0;

        try {
            $new_slideshow_id = wp_insert_post(array(
                'post_title' => get_the_title($slideshow_id),
                'post_status' => 'publish',
                'post_type' => 'ml-slider'
            ), true);

            if (is_wp_error($new_slideshow_id)) {
                throw new Exception($new_slideshow_id->get_error_message());
            }

            foreach (get_post_meta($slideshow_id) as $key => $value) {
                update_post_meta($new_slideshow_id, $key, maybe_unserialize($value[0]));
            }

            // Not used at the moment, but indicates this is a copy
            update_post_meta($new_slideshow_id, 'metaslider_copy_of', $slideshow_id);

            // Slides are associated to a slideshow via post terms
            $term = wp_insert_term($new_slideshow_id, 'ml-slider');

            // Duplicate each slide
            foreach (self::active_slide_ids($slideshow_id) as $slide_id) {
                $type = get_post_meta($slide_id, 'ml-slider_type', true);
                $new_slide_id = wp_insert_post(array(
                    'post_title' => "Slider {$new_slideshow_id} - {$type}",
                    'post_status' => 'publish',
                    'post_type' => 'ml-slide',
                    'post_excerpt' => get_post_field('post_excerpt', $slide_id),
                    'menu_order' => get_post_field('menu_order', $slide_id)
                ), true);

                if (is_wp_error($new_slide_id)) {
                    throw new Exception($new_slideshow_id->get_error_message());
                }

                foreach (get_post_meta($slide_id) as $key => $value) {
                    add_post_meta($new_slide_id, $key, maybe_unserialize($value[0]));
                }

                wp_set_post_terms($new_slide_id, $term['term_id'], 'ml-slider', true);
            }
        } catch (Exception $e) {
            // If there was a failure somewhere, clean up
            wp_trash_post($new_slideshow_id);
            $this->delete_all_slides($new_slideshow_id);

            return new WP_Error('slide_duplication_failed', $e->getMessage());
        }

        // External modules manipulate data here
        do_action('metaslider_slideshow_duplicated', $slideshow_id, $new_slideshow_id);

        return $new_slideshow_id;
    }

    /**
     * Will return an array of information needed to import a slideshow
     *
     * @param array $slideshow_ids - The ids of the slideshow to export
     *
     * @return array
     */
    public function export($slideshow_ids)
    {
        $export = array();
        $args = array(
            'post_type' => 'ml-slider',
            'post_status' => array('inherit', 'publish'),
            'orderby' => 'modified',
            'suppress_filters' => 1, // wpml, ignore language filter
            'posts_per_page' => count($slideshow_ids),
            'post__in' => $slideshow_ids
        );
        $slideshows = get_posts($args);

        foreach ($slideshows as $slideshow) {
            $slideshow_export = array(
                'title' => $slideshow->post_title,
                'original_id' => $slideshow->ID,
                'meta' =>  array(),
                'slides' => array()
            );

            foreach (get_post_meta($slideshow->ID) as $metakey => $value) {
                $slideshow_export['meta'][$metakey] = $value[0];
            }

            if (isset($slideshow_export['meta']['metaslider_extra_slideshow_css'])) {
                $slideshow_export['meta']['metaslider_extra_slideshow_css'] = str_replace(
                    'metaslider-id-' . $slideshow->ID,
                    'metaslider-id-{#ID#}', // Replace with correct ID during import
                    $slideshow_export['meta']['metaslider_extra_slideshow_css']
                );
            }

            // Unset unneeded meta
            unset($slideshow_export['meta']['metaslider_copy_of']);

            $slides = get_posts(array(
                'post_type' => array('ml-slide'),
                'post_status' => array('publish'),
                'lang' => '', // polylang, ignore language filter
                'suppress_filters' => 1,
                // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page
                'posts_per_page' => -1,
                'orderby' => 'menu_order',
                'order' => 'ASC',
                'tax_query' => array(
                    array(
                        'taxonomy' => 'ml-slider',
                        'field' => 'slug',
                        'terms' => $slideshow->ID
                    )
                )
            ));

            $slides_export = array();
            foreach ($slides as $key => $slide) {
                // Default thumbnail
                $image = get_post(get_post_meta($slide->ID, '_thumbnail_id', true));
                $image_name = isset($image->post_name) ? $image->post_name : '';
                $image_alt_name = isset($image->post_title) ? $image->post_title : '';

                // Youtube and Vimeo prepend text to the file name, but not post_name
                $slide_type = get_post_meta($slide->ID, 'ml-slider_type', true);
                if ($image_name && in_array($slide_type, array('youtube', 'vimeo'))) {
                    $image_alt_name = $image_name;
                    $image_name = $slide_type . '_' . $image_name;
                }

                $slides_export[$key] = array(
                    'original_id' => $slide->ID,
                    'order' => $slide->menu_order,
                    'post_excerpt' => $slide->post_excerpt, //$this->stub_image_urls_from_string($slide->post_excerpt)
                    'image' => $image_name,
                    'image_alt' => $image_alt_name,
                    'meta' =>  array()
                );

                // Replace content url with placeholder for easier importing
                foreach (get_post_meta($slide->ID) as $metakey => $value) {
                    $slides_export[$key]['meta'][$metakey] = $value[0]; //$this->stub_image_urls_from_string($value[0])
                }

                // @since 3.115 - PublishPress Cart and MetaSlider Downloads IDs are site specific, so also export slugs
                if ( in_array( $slide_type, array( 'ppcart', 'msdownloads' ), true ) ) {
                    $slides_export[$key][$slide_type . '_slugs'] = $this->get_picked_item_slugs( $slide->ID );
                }

                // Local videos - uses duplicated meta keys,
                // so we need to make them unique for json by renaming the meta keys to video_id_1_, video_id_2_, video_id_3_
                if ( in_array( $slide_type, array( 'local_video', 'html_overlay' ) ) ) {
                    // Remove meta video id - we'll add it next with unique names if multiple
                    unset( $slides_export[$key]['meta']['ml-slider_video_id'] );

                    $count_ = 1;
                    foreach ( get_post_meta($slide->ID, 'ml-slider_video_id', false ) as $metakey => $value ) {
                        $video_url = wp_get_attachment_url( $value );
                        
                        if ( $video_url ) {
                            $slides_export[$key]['video_url_' . $count_] = $video_url;
                            $slides_export[$key]['meta']['video_id_' . $count_ . '_'] = $value;
                            $count_++;
                        }
                    }
                }

                // External videos - uses duplicated meta keys,
                // so we need to make them unique for json by renaming the meta keys to video_id_1_, video_id_2_, video_id_3_
                if ( in_array( $slide_type, array( 'external_video', 'html_overlay' ) ) ) {
                    // Remove meta video id - we'll add it next with unique names if multiple
                    unset( $slides_export[$key]['meta']['ml-slider_video_url'] );

                    $count_ = 1;
                    foreach ( get_post_meta($slide->ID, 'ml-slider_video_url', false ) as $metakey => $value ) {
                        $slides_export[$key]['meta']['video_exturl_' . $count_ . '_'] = $value;
                        $count_++;
                    }
                }

                // Images - get images URL for an easier importing and sync
                $images_ = array(
                    '_thumbnail_id' => 'image_url', // Regular slide thumbnail
                    '_meta_slider_slide_thumbnail_id' => 'custom_image_url' // Custom slide thumbnail
                );

                foreach ( $images_ as $meta_key => $export_key ) {
                    $image_id = $slides_export[$key]['meta'][ $meta_key ] ?? null;
                    
                    if ( $image_id ) {
                        $image_url = wp_get_attachment_url( $image_id );
                        
                        if ( $image_url ) {
                            $slides_export[$key][ $export_key ] = $image_url;
                        }
                        
                        unset( $slides_export[$key]['meta'][ $meta_key ] );
                    }
                }

                // @since 3.107 - Include text track from Local video and External video
                if ( $slide_type === 'local_video' 
                    && ! empty( $slides_export[$key]['meta']['ml-slider_track'] ) 
                ) {
                    $track = $this->maybe_unserialize( $slides_export[$key]['meta']['ml-slider_track'] );

                    if ( ! empty( $track['id'] ) ) {
                        // Extract original text track id
                        $track_id = $track['id'];

                        // Assign text track id to a temporary key
                        $track['original_id'] = $track_id;

                        // Remove 'id' key - We'll add back on import
                        unset( $track['id'] );

                        $slides_export[$key]['meta']['ml-slider_track'] = maybe_serialize( $track );

                        // Assign the text track URL to a temporary key
                        $track_url = wp_get_attachment_url( absint( $track['original_id'] ) );
                        
                        if ( $track_url ) {
                            $slides_export[$key]['track_url'] = $track_url;
                        }
                    }
                }
            }

            $slideshow_export['slides'] = $slides_export;
            $export[] = $slideshow_export;

            unset($slides_export);
            unset($slideshow_export);
        }

        // Add metadata
        $export['metadata'] = array(
            'version' => $this->plugin->version,
            'date' => date("Y/m/d"), // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
            'domain' => home_url(),
            'environment' => function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'unknown'
        );

        return $export;
    }

    /**
     * Modified version of WP core maybe_unserialize()
     * 
     * @since 3.95
     */
    public function maybe_unserialize( $data ) {
        if ( is_serialized( $data ) ) { // Don't attempt to unserialize data that wasn't serialized going in.
            return @unserialize( trim( $data ), array( 'allowed_classes' => false ) );
        }
    
        return $data;
    }
    
    /**
     * Will import slideshows
     *
     * @since 3.106 - Added $return param
     * @since 3.115.1 Sanitizes imported slideshow settings
     * 
     * @param array $slideshows - The data generated by the export method
     * @param string $return    'data' to return the slideshow import data or 'last_id' to return last created sldieshow ID
     *
     * @throws Exception - handled within method.
     * @return WP_Error|array - Last imported new slideshow ID or import data on success, WP_Error on failure
     */
    public function import($slideshows, $return = 'data')
    {
        $errors = array();
        foreach ($slideshows as $index => $slideshow) {
            $errors[$index] = array();
            $new_slideshow_id = 0;
            try {
                $new_slideshow_id = wp_insert_post(array(
                    'post_title' => $slideshow['title'],
                    'post_status' => 'publish',
                    'post_type' => 'ml-slider'
                ), true);

                if (is_wp_error($new_slideshow_id)) {
                    throw new Exception($new_slideshow_id->get_error_message());
                }

                if (isset($slideshow['meta']) && is_array($slideshow['meta'])) {
                    foreach ($slideshow['meta'] as $key => $value) {

                        // @since 3.95 - Stop the process and cleanup if we catch non valid data in JSON
                        if ( is_serialized( $value ) && substr( trim( $value ), 0, 2 ) === 'O:' ) {
                            wp_trash_post($new_slideshow_id);

                            return new WP_Error(
                                'import_slideshow_error',
                                esc_html__( 'Import file is invalid.', 'ml-slider' )
                            );
                        }

                        $value = $this->maybe_unserialize(str_replace('{#ID#}', $new_slideshow_id, $value));

                        // Imported settings get the same sanitizing as a normal save
                        if ('ml-slider_settings' === $key && is_array($value)) {
                            $value = MetaSlider_Slideshow_Settings::sanitize_values($value);
                        }

                        update_post_meta($new_slideshow_id, $key, $value);
                    }
                }

                // Slides are associated to a slideshow via post terms
                $term = wp_insert_term($new_slideshow_id, 'ml-slider');

                if (!isset($slideshow['slides']) || !$slideshow['slides']) {
                    continue;
                };
                foreach ($slideshow['slides'] as $slide) {
                    $new_slide_id = wp_insert_post(array(
                        'post_title' => "Slider {$new_slideshow_id} - {$slide['meta']['ml-slider_type']}",
                        'post_status' => 'publish',
                        'post_type' => 'ml-slide',
                        'post_excerpt' => $slide['post_excerpt'], //$this->restore_image_urls_from_string($slide['post_excerpt'])
                        'menu_order' => $slide['order']
                    ), true);

                    if (is_wp_error($new_slide_id)) {
                        throw new Exception($new_slideshow_id->get_error_message());
                    }

                    /*/ Update the thumbnail from the computed new image id
                    if (isset($slide['id'])) {
                        $slide['meta']['_thumbnail_id'] = $slide['id'];
                    }*/
                        
                    $slide_type = $slide['meta']['ml-slider_type'] ?? null;

                    // Local videos - upload videos and get new attachment IDs
                    if ( in_array( $slide_type, array( 'local_video', 'html_overlay' ) ) ) {
                        $videos_ = array(
                            'video_id_1_' => 'video_url_1',
                            'video_id_2_' => 'video_url_2',
                            'video_id_3_' => 'video_url_3'
                        );

                        foreach ( $videos_ as $meta_key => $export_key ) {
                            if ( isset( $slide[$export_key] ) ) {
                                $attachment_id = $this->import_file_to_media_library( $slide[$export_key] );

                                if ( is_wp_error( $attachment_id ) ) {
                                    // Log and collect the error
                                    // To get technical error, print: $attachment_id->get_error_message()
                                    $known = array( 'invalid_url', 'invalid_file_type', 'ssrf_blocked' );
                                    $error_message = in_array( $attachment_id->get_error_code(), $known, true )
                                        ? $attachment_id->get_error_message()
                                        /* translators: %s: video URL */
                                        : sprintf( __( 'Failed to import video from URL: %s.', 'ml-slider' ), esc_url( $slide[$export_key] ) );
                                    array_push( $errors[$index], $error_message );

                                    // Continue to next slide instead of aborting all
                                    continue;
                                }
                                
                                $slide['meta'][$meta_key] = $attachment_id;
                            }
                        }
                    }

                    // @since 3.107 - Upload text track and get new attachment IDs
                    if ( $slide_type === 'local_video' 
                        && ! empty( $slide['track_url'] ) 
                        && ! empty ( $slide['meta']['ml-slider_track'] ) 
                    ) {
                        $attachment_id = $this->import_file_to_media_library( sanitize_url( $slide['track_url'] ) );

                        if ( is_wp_error( $attachment_id ) ) {
                            // Log and collect the error
                            // To get technical error, print: $attachment_id->get_error_message()
                            $known = array( 'invalid_url', 'invalid_file_type', 'ssrf_blocked' );
                            $error_message = in_array( $attachment_id->get_error_code(), $known, true )
                                ? $attachment_id->get_error_message()
                                /* translators: %s: text track URL */
                                : sprintf( __( 'Failed to import text track from URL: %s.', 'ml-slider' ), esc_url( $slide['track_url'] ) );
                            array_push( $errors[$index], $error_message );

                            // Continue to next slide instead of aborting all
                            continue;
                        }
                        
                        $track = $this->maybe_unserialize( $slide['meta']['ml-slider_track'] );

                        if ( ! empty( $track['original_id'] ) ) {
                            // Assign text track id to 'id' key
                            $track['id'] = $attachment_id;

                            // Remove temporary key
                            unset( $track['original_id'] );

                            $slide['meta']['ml-slider_track'] = maybe_serialize( $track );
                        }
                    }

                    // Images - get images URL for an easier import and sync
                    $images_ = array(
                        '_thumbnail_id' => 'image_url', // Regular slide thumbnail
                        '_meta_slider_slide_thumbnail_id' => 'custom_image_url' // Custom slide thumbnail
                    );

                    foreach ( $images_ as $meta_key => $export_key ) {
                        if ( isset( $slide[$export_key] ) ) {
                            $attachment_id = $this->import_file_to_media_library( $slide[$export_key] );

                            if ( is_wp_error( $attachment_id ) ) {
                                $known = array( 'invalid_url', 'invalid_file_type', 'ssrf_blocked' );
                                $error_message = in_array( $attachment_id->get_error_code(), $known, true )
                                    ? $attachment_id->get_error_message()
                                    /* translators: %s: image URL */
                                    : sprintf( __( 'Failed to import image from URL: %s.', 'ml-slider' ), esc_url( $slide[$export_key] ) );
                                array_push( $errors[$index], $error_message );

                                // Continue to next slide instead of aborting all
                                continue;
                            }
                            
                            $slide['meta'][$meta_key] = $attachment_id;
                        }
                    }

                    // @since 3.115 - Map exported product, download and term slugs to this site's IDs
                    $slug_post_types = array( 'ppcart' => 'ppcart_product', 'msdownloads' => 'metaslider_file' );
                    if ( isset( $slug_post_types[ $slide_type ], $slide['meta']['ml-slider_settings'] ) ) {
                        $slide['meta']['ml-slider_settings'] = $this->remap_picked_items(
                            $slide['meta']['ml-slider_settings'],
                            isset( $slide[ $slide_type . '_slugs' ] ) && is_array( $slide[ $slide_type . '_slugs' ] ) ? $slide[ $slide_type . '_slugs' ] : array(),
                            $slug_post_types[ $slide_type ]
                        );
                    }

                    foreach ($slide['meta'] as $key => $value) {
                        //$value = $this->restore_image_urls_from_string($value);

                        // @since 3.95 - Stop the process and cleanup if we catch non valid data in JSON
                        if ( is_serialized( $value ) && substr( trim( $value ), 0, 2 ) === 'O:' ) {
                            wp_trash_post($new_slideshow_id);
                            $this->delete_all_slides($new_slideshow_id);

                            return new WP_Error(
                                'import_slideshow_error',
                                esc_html__( 'Import file is invalid.', 'ml-slider' )
                            );
                        }

                        if ( in_array( $slide_type, array( 'local_video', 'html_overlay' ) ) 
                            && in_array( $key, array( 'video_id_1_', 'video_id_2_', 'video_id_3_' ) ) 
                        ) {
                            // Local videos - adjust meta to allow duplicated meta keys
                            add_post_meta( $new_slide_id, 'ml-slider_video_id', $this->maybe_unserialize( $value ) );
                        } elseif ( in_array( $slide_type, array( 'external_video', 'html_overlay' ) ) 
                            && in_array( $key, array( 'video_exturl_1_', 'video_exturl_2_', 'video_exturl_3_' ) ) 
                        ) {
                            // External videos - adjust meta to allow duplicated meta keys
                            add_post_meta( $new_slide_id, 'ml-slider_video_url', $this->maybe_unserialize( $value ) );
                        } else {
                            // Other meta
                            add_post_meta( $new_slide_id, $key, $this->maybe_unserialize( $value ) );
                        }
                    }

                    wp_set_post_terms($new_slide_id, $term['term_id'], 'ml-slider', true);

                    // This will crop the image so it's ready (and not already cropped)
                    $settings = $this->maybe_unserialize($slideshow['meta']['ml-slider_settings']);
                    if (isset($settings['width']) && isset($settings['height'])) {
                        $image_cropper = new MetaSliderImageHelper(
                            $new_slide_id,
                            $settings['width'],
                            $settings['height'],
                            isset($settings['smartCrop']) ? $settings['smartCrop'] : 'false',
                            true,
                            null,
                            isset($settings['cropMultiply']) ? absint($settings['cropMultiply']) : 1
                        );
                        // This crops even though it doesn't sounds like it
                        $image_cropper->get_image_url();
                    }
                }
            } catch (Exception $e) {
                array_push($errors[$index], $e->getMessage());

                // If there was a failure somewhere, clean up
                wp_trash_post($new_slideshow_id);
                $this->delete_all_slides($new_slideshow_id);
            }

            // If no errors, remove the index
            if (!count($errors[$index])) {
                unset($errors[$index]);
            }

            // External modules manipulate data here
            do_action('metaslider_slideshow_imported', $new_slideshow_id);
        }

        $errors = reset($errors);
        return isset($errors[0]) ? new WP_Error('import_slideshow_error', $errors[0]) : ( $return == 'data' ? $slideshows : $new_slideshow_id );
    }

    /**
     * Get slugs of the items and terms picked in a PublishPress Cart or MetaSlider Downloads slide
     *
     * @since 3.115
     * @since 3.116.0 Renamed from get_ppcart_slugs(), also used for MetaSlider Downloads slides
     *
     * @param int $slide_id Slide ID
     * @return array
     */
    private function get_picked_item_slugs($slide_id)
    {
        $settings = get_post_meta($slide_id, 'ml-slider_settings', true);
        $slugs = array('posts' => array(), 'taxonomies' => array());

        if (!is_array($settings)) {
            return $slugs;
        }

        foreach ((array) ($settings['posts'] ?? array()) as $id) {
            $post = get_post((int) $id);
            if ($post) {
                $slugs['posts'][(string) $id] = $post->post_name;
            }
        }

        foreach ((array) ($settings['taxonomies'] ?? array()) as $taxonomy => $ids) {
            foreach ((array) $ids as $id) {
                $term = get_term((int) $id, $taxonomy);
                if ($term && !is_wp_error($term)) {
                    $slugs['taxonomies'][$taxonomy][(string) $id] = $term->slug;
                }
            }
        }

        return $slugs;
    }

    /**
     * Replace source site item and term IDs of a PublishPress Cart or MetaSlider Downloads slide
     * with IDs of this site. Items not found are dropped, so a slide left with none shows all items.
     *
     * @since 3.115
     * @since 3.116.0 Renamed from remap_ppcart_settings(), added $post_type for MetaSlider Downloads slides
     *
     * @param mixed  $settings  Slide settings, array or serialized string
     * @param array  $slugs     Slugs created by get_picked_item_slugs()
     * @param string $post_type Post type of the picked items
     * @return mixed
     */
    private function remap_picked_items($settings, $slugs, $post_type)
    {
        $settings = $this->maybe_unserialize($settings);

        if (!is_array($settings)) {
            return $settings;
        }

        $posts = array();
        foreach ((array) ($settings['posts'] ?? array()) as $id) {
            $slug = $slugs['posts'][(string) $id] ?? '';
            $found = $slug ? get_posts(array(
                'name' => $slug,
                'post_type' => $post_type,
                'post_status' => 'any',
                'posts_per_page' => 1,
                'fields' => 'ids',
            )) : array();
            if ($found) {
                $posts[] = (int) $found[0];
            }
        }

        $taxonomies = array();
        foreach ((array) ($settings['taxonomies'] ?? array()) as $taxonomy => $ids) {
            foreach ((array) $ids as $id) {
                $slug = $slugs['taxonomies'][$taxonomy][(string) $id] ?? '';
                $term = $slug && taxonomy_exists($taxonomy) ? get_term_by('slug', $slug, $taxonomy) : false;
                if ($term) {
                    $taxonomies[$taxonomy][] = (int) $term->term_id;
                }
            }
        }

        if (isset($settings['posts'])) {
            $settings['posts'] = $posts;
        }
        if (isset($settings['taxonomies'])) {
            $settings['taxonomies'] = $taxonomies;
        }

        return $settings;
    }

    /**
     * Function to leve a marker for images that are found in content.
     * This can be any string, but it will most likely be HTML
     * * Idea: this could keep track of image names that JS can use to search
     *
     * @param string $string - A string that may contain an image to be replaced
     *
     * @return string - the filtered string
     */
    private function stub_image_urls_from_string($string)
    {
        // First, replace the media upload url. We only handle images inside there
        $dir = wp_upload_dir(null, false);
        $string = str_replace($dir['baseurl'], '{#CONTENTURL#}', $string);

        // Next, attampt to parse the image and find it's name/slug
        return preg_replace_callback('/[\'\"]({#CONTENTURL#}.*?)[\'\"]/', array($this, 'format_image_stub'), $string);
    }

    /**
     * Attempt to locate an image by the image filename, and if not found, just update the content url
     *
     * @param string $string - A string that may contain a {#CONTENTURL#} to be replaced
     *
     * @return string - the filtered string
     */
    private function restore_image_urls_from_string($string)
    {
        return preg_replace_callback('/[\'\"]({#CONTENTURL#}.*?)[\'\"]/', array($this, 'unformat_image_stub'), $string);
    }

    /**
     * Used by a callback to replace images with a stub containing the name and title
     * Makes it possibel to look up images later
     *
     * @deprecated since 3.103
     * 
     * @see stub_image_urls_from_string()
     * @param array $matches - The image
     *
     * @return string - the filtered string
     */
    private function format_image_stub($matches)
    {
        global $wpdb;
        $dir = wp_upload_dir(null, false);
        $url = str_replace('{#CONTENTURL#}', $dir['baseurl'], $matches[1]);
        $content_urlname = str_replace('{#CONTENTURL#}', '', $matches[1]);
        $image = $wpdb->get_row($wpdb->prepare("SELECT post_name, post_title FROM $wpdb->posts WHERE guid = %s AND post_type = 'attachment' LIMIT 1", $url));
        return '"{#CONTENTURL#}{#URLname:' . $content_urlname . '#}{#filename:' . $image->post_name . '#}{#filetitle:' . $image->post_title . '#}"';
    }

    /**
     * This is the reverse of the above. IT will attempt to find the image locally
     * {#CONTENTURL#}{#URLname:/2020/04/imagename.jpg#}{#filename:imagename#}{#filetitle:imagename#}
     *
     * @deprecated since 3.103
     * 
     * @see restore_image_urls_from_string()
     * @param array $image_data - The image
     *
     * @return string - the filtered string
     */
    private function unformat_image_stub($image_data)
    {
        $filename = preg_match('{#filename:(.*?)#}', $image_data[1], $matches);
        if ($image = MetaSlider_Image::get_image_ids_from_file_name(array($matches[1]))) {
            $image = reset($image);
            return '"' . $image['url'] . '"';
        }
        $filetitle = preg_match('{#filetitle:(.*?)#}', $image_data[1], $matches);
        if ($image = MetaSlider_Image::get_image_ids_from_file_name(array($matches[1]))) {
            $image = reset($image);
            return '"' . $image['url'] . '"';
        }

        // nothing found, so return the image relative to the new media directory
        $urlname = preg_match('{#URLname:(.*?)#}', $image_data[1], $matches);
        $dir = wp_upload_dir(null, false);
        return '"' . $dir['baseurl'] . $matches[1] . '"';
    }

    /**
     * Method to delete a slideshow
     *
     * @param int|string $slideshow_id - The id of the slideshow to delete
     *
     * @return int|boolean - id of the next slideshow to show, or false
     */
    public function delete($slideshow_id)
    {

        // Send the post to trash
        $id = wp_update_post(array(
            'ID' => $slideshow_id,
            'post_status' => 'trash'
        ));

        $this->delete_all_slides($slideshow_id);

        $last_modified = self::get_last_modified();
        return !empty($last_modified) ? $last_modified['id'] : false;
    }


    /**
     * Method to disassociate slides from a slideshow
     *
     * @param int $slideshow_id - the id of the slideshow
     *
     * @return int
     */
    public function delete_all_slides($slideshow_id)
    {
        $args = array(
            'force_no_custom_order' => true,
            'orderby' => 'menu_order',
            'order' => 'ASC',
            'post_type' => array('ml-slide'),
            'post_status' => array('publish'),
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

        // I believe if this fails there's no real harm done
        // because slides don't really need to be linked to their parent slideshow
        $query = new WP_Query($args);
        while ($query->have_posts()) {
            $query->next_post();
            wp_trash_post($query->post->ID);
        }

        return $slideshow_id;
    }


    /**
     * Method to get the most recently modified slideshow
     *
     * @return array The id of the slideshow
     */
    public static function get_last_modified()
    {
        $args = array(
            'force_no_custom_order' => true,
            'post_type' => 'ml-slider',
            'num_posts' => 1,
            'post_status' => 'publish',
            'suppress_filters' => 1, // wpml, ignore language filter
            'orderby' => 'modified',
            'order' => 'DESC'
        );

        $slideshow = get_posts(apply_filters('metaslider_all_meta_sliders_args', $args));

        return isset($slideshow[0]) ? self::build_slideshow_object($slideshow[0]) : array();
    }

    /**
     * Method to get a single slideshow from the database
     *
     * @param int $id How many slideshows to return
     *
     * @return array
     */
    public function get_single($id)
    {
        $args = array(
            'post_type' => 'ml-slider',
            'post_status' => array('inherit', 'publish'),
            'orderby' => 'modified',
            'p' => $id,
            'suppress_filters' => 1, // wpml, ignore language filter,
        );

        $slideshow = new WP_Query(apply_filters('metaslider_get_single_slideshows_args', $args));
        if (is_wp_error($slideshow)) {
            return $slideshow;
        }

        return array_map([self::class, 'build_slideshow_object'], $slideshow->posts);
    }

    /**
     * Method to get slideshows from the database
     *
     * @param int $posts_per_page How many slideshows to return
     * @param int $page           What page to return
     *
     * @return array
     */
    public function get($posts_per_page = 25, $page = 1)
    {
        if (!$posts_per_page || !$page) {
            return array();
        }

        $args = array(
            'post_type' => 'ml-slider',
            'post_status' => array('inherit', 'publish'),
            'orderby' => 'modified',
            'suppress_filters' => 1, // wpml, ignore language filter,
            'paged' => $page,
            'posts_per_page' => $posts_per_page
        );

        $slideshows = new WP_Query(apply_filters('metaslider_get_some_slideshows_args', $args));
        if (is_wp_error($slideshows)) {
            return $slideshows;
        }

        $slideshows_formatted = array_map([self::class, 'build_slideshow_object'], $slideshows->posts);

        $remaining_pages = intval($slideshows->max_num_pages) - intval($page);
        if ($remaining_pages > 0) {
            $slideshows_formatted['page'] = $page;
            $slideshows_formatted['remaining_pages'] = $remaining_pages;
        }

        // Add the total count so we know there are more to fetch
        if (1 == $page) {
            $slideshows_formatted['totalSlideshows'] = $slideshows->found_posts;
        }

        return $slideshows_formatted;
    }

    /**
     * Method to get slideshows from the database by term
     *
     * @param int $term  The search term
     * @param int $count How many to return
     *
     * @return array
     */
    public function search($term, $count)
    {
        $args = array(
            'post_type' => 'ml-slider',
            'post_status' => array('inherit', 'publish'),
            'orderby' => $term ? 'relevance' : 'modified',
            's' => $term,
            'suppress_filters' => 1,
            'posts_per_page' => $count
        );

        $slideshows = new WP_Query(apply_filters('metaslider_get_some_slideshows_args', $args));
        if (is_wp_error($slideshows)) {
            return $slideshows;
        }

        return array_map('self::build_slideshow_object', $slideshows->posts);
    }

    /**
     * Method to get all slideshows from the database
     *
     * @return array
     */
    public function get_all_slideshows()
    {
        $args = array(
            'post_type' => 'ml-slider',
            'post_status' => array('inherit', 'publish'),
            'orderby' => 'modified',
            'suppress_filters' => 1, // wpml, ignore language filter
            // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page
            'posts_per_page' => -1
        );

        $slideshows = get_posts(apply_filters('metaslider_all_meta_sliders_args', $args));

        return array_map(array($this, 'build_slideshow_object_simple'), $slideshows);
    }

    /**
     * Method to get slideshows that uses legacy libraries
     * 
     * @return int
     */
    public function get_legacy_slideshows()
    {
        $slideshows = $this->get();
        $count_sliders = 0;
        foreach ($slideshows as $slideshow) {
            if(isset($slideshow['id'])) {
                $settings = get_post_meta($slideshow['id'], 'ml-slider_settings', true);
                if (is_array($settings) && isset($settings['type'])) {
                    $type = $settings['type'];
                    if($type !== 'flex'){
                        $count_sliders++;
                    }
                }
            }
        }
        return $count_sliders;
    }

    /**
     * Method to build out a simple slideshow object
     *
     * @param object $slideshow - The slideshow object
     * @return array
     */
    public function build_slideshow_object_simple($slideshow)
    {
        if (empty($slideshow)) {
            return array();
        }
        $slideshows = array(
            'id' => $slideshow->ID,
            'title' => $slideshow->post_title ? $slideshow->post_title : '# ' . $slideshow->ID,
        );
        return $slideshows;
    }

    /**
     * Method to build out the slideshow object
     *
     * @param object $slideshow - The slideshow object
     * @return array
     */
    public static function build_slideshow_object($slideshow)
    {
        if (empty($slideshow)) {
            return array();
        }

        $slideshows = array(
            'id' => $slideshow->ID,
            'title' => $slideshow->post_title ? $slideshow->post_title : '# ' . $slideshow->ID,
            'created_at' => $slideshow->post_date,
            'modified_at' => $slideshow->post_modified,
            'modified_at_gmt' => $slideshow->post_modified_gmt,
            'slides' => self::active_slide_ids($slideshow->ID)
        );

        foreach (get_post_meta($slideshow->ID) as $key => $value) {
            if (in_array($key, array('title', 'id', 'created_at', 'modified_at', 'modified_at_gmt', 'slides'))) {
                continue;
            }

            $key = str_replace('ml-slider_settings', 'settings', $key);
            $key = str_replace('metaslider_slideshow_theme', 'theme', $key);
            $slideshows[$key] = maybe_unserialize($value[0]);
        }

        return $slideshows;
    }

    /**
     * Method to get the slide ids
     *
     * @param int|string $id - The id of the slideshow
     * @return array - Returns an array of just the slide IDs
     */
    public static function active_slide_ids($id)
    {
        $slides = get_posts(array(
            'force_no_custom_order' => true,
            'orderby' => 'menu_order',
            'order' => 'ASC',
            'post_type' => array('attachment', 'ml-slide'),
            'post_status' => array('inherit', 'publish'),
            'lang' => '',
            // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page
            'posts_per_page' => -1,
            'tax_query' => array(
                array(
                    'taxonomy' => 'ml-slider',
                    'field' => 'slug',
                    'terms' => $id
                )
            )
        ));

        $slide_ids = array();
        foreach ($slides as $slide) {
            $type = get_post_meta($slide->ID, 'ml-slider_type', true);
            $type = $type ? $type : 'image'; // Default ot image

            // If this filter exists, that means the slide type is available (i.e. pro slides)
            if (has_filter("metaslider_get_{$type}_slide")) {
                array_push($slide_ids, $slide->ID);
            }
        }
        return $slide_ids;
    }

    /**
     * Method to get the latest slideshow
     */
    public function recently_modified()
    {
    }

    /**
     * Method to get a single slideshow from the database
     *
     * @param string $id - The id of a slideshow
     */
    public function single($id)
    {
    }

    /**
     * Returns the shortcode of the slideshow
     *
     * @param string|int  $id          - The id of a slideshow
     * @param string|int  $restrict_to - page to limit the slideshow to
     * @param string|null $theme_id    - load a theme, defaults to the current theme
     */
    public function shortcode($id = null, $restrict_to = null, $theme_id = null)
    {

        // if no id is given, try to find the first available slideshow
        if (is_null($id)) {
            if (function_exists('vip_get_random_posts')) {
                $ids = vip_get_random_posts(1, 'post', true);
                $id = isset($ids[0]) ? $ids[0] : $id;
            }

            if (! function_exists('vip_get_random_posts')) {
                // phpcs:ignore WordPressVIPMinimum.Performance.OrderByRand.orderby_orderby
                $the_query = get_posts(array('orderby' => 'rand', 'posts_per_page' => '1'));
                $id = isset($the_query[0]) ? $the_query[0]->ID : $id;
            }
        }

        return "[metaslider id='{$id}' restrict_to='{$restrict_to}' theme='{$theme_id}']";
    }

    /**
     * Script that stops links, buttons and form controls in the preview from doing anything.
     * Slider navigation and video players keep working.
     *
     * @since 3.116.0
     *
     * @return string
     */
    private function preview_click_guard()
    {
        // preview() collapses whitespace, so no line comments and every statement ends with a semicolon
        return "(function () {
            var blocked = 'a, button, input, select, textarea, label, summary, [role=\"button\"]';
            var allowed = '.flex-direction-nav, .flex-control-nav, .flex-pauseplay, .nivo-directionNav, .nivo-controlNav, .rslides_nav, .rslides_tabs, .cs-buttons, .cs-prev, .cs-next, .video-js, .play_button, .vjs-big-play-button';
            var label = " . wp_json_encode(__('Click disabled in preview', 'ml-slider')) . ";
            var tip = null;
            var find = function (node) {
                var target = node && node.closest ? node : node && node.parentElement;
                var control = target ? target.closest(blocked) : null;
                return control && !control.closest(allowed) ? control : null;
            };
            var guard = function (event) {
                if ('submit' !== event.type && !find(event.target)) {
                    return;
                }
                event.preventDefault();
                event.stopImmediatePropagation();
            };
            var hide = function () {
                if (tip) {
                    tip.remove();
                    tip = null;
                }
            };
            var show = function (x, y) {
                if (!tip) {
                    tip = document.createElement('div');
                    tip.className = 'ms-preview-disabled-tip';
                    tip.setAttribute('role', 'tooltip');
                    tip.textContent = label;
                    document.body.appendChild(tip);
                }
                tip.style.left = Math.max(0, Math.min(x, window.innerWidth - tip.offsetWidth - 4)) + 'px';
                tip.style.top = Math.max(0, Math.min(y, window.innerHeight - tip.offsetHeight - 4)) + 'px';
            };
            window.addEventListener('click', guard, true);
            window.addEventListener('auxclick', guard, true);
            window.addEventListener('submit', guard, true);
            document.addEventListener('mousemove', function (event) {
                if (find(event.target)) {
                    show(event.clientX + 12, event.clientY + 16);
                } else {
                    hide();
                }
            }, true);
            document.addEventListener('focusin', function (event) {
                var control = find(event.target);
                if (control) {
                    var rect = control.getBoundingClientRect();
                    show(rect.left, rect.bottom + 6);
                } else {
                    hide();
                }
            }, true);
            document.addEventListener('focusout', hide, true);
            document.documentElement.addEventListener('mouseleave', hide);
        })();";
    }

    /**
     * Return the preview
     *
     * @param int|string $slideshow_id The id of the current slideshow
     * @param string     $theme_id     The folder name of the theme
     *
     * @return string|WP_Error whether the file was included, or error class
     */
    public function preview($slideshow_id, $theme_id = null)
    {
        if (!class_exists('MetaSlider_Slideshow_Settings')) {
            require_once plugin_dir_path(__FILE__) . 'Settings.php';
        }
        $settings = new MetaSlider_Slideshow_Settings($slideshow_id);

        // get_single() returns a WP_Error when the setting is missing, so guard before casting to int.
        $width = $settings->get_single('width');
        $preview_width = is_numeric($width) && (int) $width > 0 ? (int) $width : 700;

        try {
            ob_start();

            // Remove the admin bar
            remove_action('wp_footer', 'wp_admin_bar_render', 1000);

            // Load in theme if set. Note that the shortcode below is set to 'none'
            $this->themes->load_theme($slideshow_id, $theme_id); ?>

<!DOCTYPE html>
<html>
    <head>
        <style type='text/css'>
            <?php ob_start(); ?>
            body, html {
                overflow: auto;
                height:100%;
                margin:0;
                padding:0;
                box-sizing: border-box;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
                font-size: 14px;
            }
            body {
                padding: 60px 40px 40px;
            }
            #preview-container {
                min-height: 100%;
                max-width: <?php echo (int) $preview_width; ?>px;
                margin: 0 auto;
                display: -webkit-box;
                display: -ms-flexbox;
                display: flex;
                -webkit-box-align: center;
                   -ms-flex-align: center;
                      align-items: center;
                -webkit-box-pack: center;
                   -ms-flex-pack: center;
                 justify-content: center;
            }
            #preview-inner {
                width: 100%;
                height: 100%;
            }
            .metaslider {
                margin: 0 auto;
            }
            .ms-preview-disabled-tip {
                position: fixed;
                z-index: 2147483647;
                padding: 4px 8px;
                border-radius: 2px;
                background: #1e1e1e;
                color: #fff;
                font-size: 12px;
                line-height: 1.4;
                white-space: nowrap;
                pointer-events: none;
            }
            <?php echo apply_filters('metaslider_preview_styles', ob_get_clean()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </style>
        <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
        <meta http-equiv="Pragma" content="no-cache">
        <meta http-equiv="Expires" content="0">
        <script><?php echo $this->preview_click_guard(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script ?></script>
    </head>
    <body>
        <div id="preview-container">
            <div id="preview-inner">
                <?php echo do_shortcode($this->shortcode(absint($slideshow_id), null, $this->themes->theme_id)); ?>
            </div>
        </div>
        <?php wp_footer(); ?>
    </body>
</html>
            <?php return preg_replace('/\s+/S', " ", ob_get_clean());
        } catch (Exception $e) {
            ob_clean();
            return new WP_Error('preview_failed', $e->getMessage());
        }
    }

    /**
     * Upload media files (image, video, text track) from URL to Media Library
     * 
     * @since 3.103
     * 
     * @param string $image_url - The full URL of the image or media file to import
     * 
     * @return int|WP_Error - Attachment ID on success, WP_Error on failure
     */
    public function import_file_to_media_library( $image_url ) {
        $parsed = parse_url( $image_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
        $scheme = $parsed['scheme'] ?? '';
        $host   = $parsed['host'] ?? '';
        $path   = $parsed['path'] ?? '';

        if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
            return new WP_Error( 'invalid_url', __( 'Only http/https URLs are allowed.', 'ml-slider' ) );
        }

        $image_extensions = array();
        foreach ( array_keys( array_filter( wp_get_mime_types(), function( $mime ) { return strpos( $mime, 'image/' ) === 0; } ) ) as $exts ) {
            $image_extensions = array_merge( $image_extensions, explode( '|', $exts ) );
        }
        $allowed_extensions = array_merge( $image_extensions, array( 'mp4', 'mov', 'webm', 'vtt', 'txt' ) );
        $ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, $allowed_extensions, true ) ) {
            return new WP_Error( 'invalid_file_type', __( 'URL does not point to an allowed file type.', 'ml-slider' ) );
        }

        $site_host = parse_url( home_url(), PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
        if ( $host && $host !== $site_host ) {
            $ip = gethostbyname( $host );
            if (
                filter_var( $ip, FILTER_VALIDATE_IP ) &&
                filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) === false
            ) {
                return new WP_Error( 'ssrf_blocked', __( 'URL resolves to a disallowed address.', 'ml-slider' ) );
            }
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        // Sideload the image into the uploads directory
        $tmp = download_url( $image_url );

        if ( is_wp_error( $tmp ) ) {
            return $tmp; // Return error object if download failed
        }

        // Get the filename and extension
        $file_array = [
            'name'     => basename( parse_url( $image_url, PHP_URL_PATH ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
            'tmp_name' => $tmp,
        ];

        // Do the actual media upload (sideload)
        $attachment_id = media_handle_sideload( $file_array, 0 );

        // Cleanup temp file if there was an error
        if ( is_wp_error( $attachment_id ) ) {
            @unlink( $file_array['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
            return $attachment_id;
        }

        return $attachment_id;
    }
}
