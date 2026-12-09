<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Slide abilities: add, read, change, order, copy and trash slides of every free slide type
 *
 * @since 3.115.0
 */
class MetaSlider_Abilities_Slides
{
    /**
     * Device names used by the "hide on" settings
     *
     * @var array
     */
    const DEVICES = array('smartphone', 'tablet', 'laptop', 'desktop');

    /**
     * Crop positions offered in the image slide's Crop tab
     *
     * @var array
     */
    const CROP_POSITIONS = array(
        'left-top', 'center-top', 'right-top',
        'left-center', 'center-center', 'right-center',
        'left-bottom', 'center-bottom', 'right-bottom',
    );

    /**
     * Player settings each video slide type saves, as 'on'/'off'
     *
     * @var array
     */
    const VIDEO_SETTINGS = array(
        'livid' => array('mute', 'controls', 'autoPlay', 'loop', 'lazyLoad'),
        'local_video' => array('mute', 'controls', 'autoPlay', 'lazyLoad', 'loop', 'fit', 'fade'),
    );

    /**
     * Fields update-slide accepts for each slide type. Other types only accept the shared fields.
     *
     * @var array
     */
    const TYPE_FIELDS = array(
        'image' => array('caption', 'url', 'new_window', 'title', 'alt', 'crop_position', 'hide_caption_on'),
        'livid' => array('video_url', 'video_settings'),
        'local_video' => array('caption', 'url', 'new_window', 'video_settings'),
        'ppcart' => array('product_settings', 'hide_caption_on'),
    );

    /**
     * Fields update-slide accepts for every slide type
     *
     * @var array
     */
    const SHARED_FIELDS = array('slide_id', 'hidden', 'hide_slide_on');

    /**
     * The slide type of a slide. Old slides without one are image slides.
     *
     * @param int $slide_id Slide ID
     * @return string
     */
    public function type_of($slide_id)
    {
        $type = get_post_meta($slide_id, 'ml-slider_type', true);

        return $type ? $type : 'image';
    }

    /**
     * Describe one slide, with the fields of its own type
     *
     * @param int $slide_id Slide ID
     * @return array
     */
    public function data($slide_id)
    {
        $slide = get_post($slide_id);
        $type = $this->type_of($slide_id);
        $image_id = 'attachment' === $slide->post_type ? $slide->ID : (int) get_post_thumbnail_id($slide_id);

        $data = array(
            'id' => $slide->ID,
            'type' => $type,
            'order' => (int) $slide->menu_order,
            'status' => 'trash' === $slide->post_status ? 'trash' : 'publish',
            'hidden' => (bool) get_post_meta($slide_id, '_meta_slider_slide_is_hidden', true),
            'hide_slide_on' => $this->devices($slide_id, 'slide'),
            'image_id' => $image_id,
            'image_url' => $image_id ? (string) wp_get_attachment_url($image_id) : '',
        );

        switch ($type) {
            case 'image':
                $source = get_post_meta($slide_id, 'ml-slider_caption_source', true);
                $crop = get_post_meta($slide_id, 'ml-slider_crop_position', true);
                $data += array(
                    'caption' => $slide->post_excerpt,
                    'caption_source' => $source ? $source : 'slide',
                    'url' => (string) get_post_meta($slide_id, 'ml-slider_url', true),
                    'new_window' => (bool) get_post_meta($slide_id, 'ml-slider_new_window', true),
                    'title' => get_post_meta($slide_id, 'ml-slider_inherit_image_title', true) ? '' : (string) get_post_meta($slide_id, 'ml-slider_title', true),
                    'alt' => get_post_meta($slide_id, 'ml-slider_inherit_image_alt', true) ? '' : (string) get_post_meta($slide_id, '_wp_attachment_image_alt', true),
                    'crop_position' => $crop ? $crop : 'center-center',
                    'hide_caption_on' => $this->devices($slide_id, 'caption'),
                );
                break;
            case 'livid':
                $data += array(
                    'video_url' => (string) get_post_meta($slide_id, 'ml-slider_livid_url', true),
                    'video_settings' => $this->video_settings($slide_id, $type),
                );
                break;
            case 'local_video':
                $video_id = (int) get_post_meta($slide_id, 'ml-slider_video_id', true);
                $data += array(
                    'video_id' => $video_id,
                    'video_url' => $video_id ? (string) wp_get_attachment_url($video_id) : '',
                    'caption' => (string) get_post_meta($slide_id, 'ml-slider_caption', true),
                    'url' => (string) get_post_meta($slide_id, 'ml-slider_url', true),
                    'new_window' => (bool) get_post_meta($slide_id, 'ml-slider_new_window', true),
                    'video_settings' => $this->video_settings($slide_id, $type),
                );
                break;
            case 'ppcart':
                $settings = get_post_meta($slide_id, 'ml-slider_settings', true);
                $data += array(
                    'product_settings' => is_array($settings) ? $settings : array(),
                    'hide_caption_on' => $this->devices($slide_id, 'caption'),
                );
                break;
            default:
                $data['caption'] = $slide->post_excerpt;
                break;
        }

        // Lets Pro add the fields of its own slide types
        return apply_filters('metaslider_ability_slide_data', $data, $slide_id, $type);
    }

    /**
     * Fields that other plugins add to update-slide, by slide type
     *
     * @return array Slide type => array(field name => JSON schema)
     */
    public function extra_fields()
    {
        // Lets Pro make update-slide accept the fields of its own slide types
        $fields = apply_filters('metaslider_ability_slide_fields', array());

        return is_array($fields) ? $fields : array();
    }

    /**
     * Check that every ID is an image the current user can use
     *
     * @param array $image_ids Attachment IDs
     * @return true|WP_Error
     */
    public function check_images(array $image_ids)
    {
        $bad = array();
        foreach ($image_ids as $image_id) {
            if (! wp_attachment_is_image($image_id) || ! current_user_can('read_post', $image_id)) {
                $bad[] = (int) $image_id;
            }
        }

        if ($bad) {
            return new WP_Error(
                'metaslider_invalid_image',
                /* translators: %s: comma-separated list of IDs */
                sprintf(__('These IDs are not images in the Media Library: %s', 'ml-slider'), implode(', ', $bad))
            );
        }

        return true;
    }

    /**
     * Add one image slide per image, after the existing slides
     *
     * @param int   $slideshow_id Slideshow ID
     * @param array $image_ids    Attachment IDs, already checked
     * @return array|WP_Error New slide IDs
     */
    public function create_image_slides($slideshow_id, array $image_ids)
    {
        $image_slide = $this->type_object('image');
        $slide_ids = array();

        foreach ($image_ids as $image_id) {
            $result = $image_slide->add_slide($slideshow_id, $image_slide->make_image_slide_data($image_id));
            if (is_wp_error($result)) {
                return $result;
            }

            $this->append($result['slide_id'], $slideshow_id);
            $image_slide->resize_slide($result['slide_id'], $slideshow_id);
            $slide_ids[] = $result['slide_id'];
        }

        return $slide_ids;
    }

    /**
     * Ability: add image slides from Media Library images
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function add_image_slides($input)
    {
        $error = $this->check_images($input['image_ids']);
        if (is_wp_error($error)) {
            return $error;
        }

        return $this->added($input['id'], $this->create_image_slides($input['id'], $input['image_ids']));
    }

    /**
     * Ability: download images into the Media Library, then add them as image slides
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function add_image_slides_from_urls($input)
    {
        $image_ids = array();
        foreach ($input['urls'] as $url) {
            $image_id = $this->import_media($url, 'image');
            if (is_wp_error($image_id)) {
                return $image_ids ? $this->added($input['id'], $this->create_image_slides($input['id'], $image_ids), $image_id) : $image_id;
            }
            $image_ids[] = $image_id;
        }

        return $this->added($input['id'], $this->create_image_slides($input['id'], $image_ids));
    }

    /**
     * Ability: add a livid.com video slide
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function add_livid_slide($input)
    {
        $livid = $this->type_object('livid');
        $slide_id = $livid->create_slide_from_url($input['id'], esc_url_raw($input['url']));
        if (is_wp_error($slide_id)) {
            return $slide_id;
        }

        $this->append($slide_id, $input['id']);
        if (isset($input['video_settings'])) {
            $this->apply($slide_id, array('video_settings' => $input['video_settings']));
        }

        return $this->added($input['id'], array($slide_id));
    }

    /**
     * Ability: add a video slide from a Media Library video, or a video URL to download first
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function add_local_video_slide($input)
    {
        if (! class_exists('MetaLocalVideoSlide')) {
            return new WP_Error('metaslider_type_unavailable', __('The Local Video slide type is not available.', 'ml-slider'));
        }

        if (isset($input['video_id'])) {
            $video_id = (int) $input['video_id'];
            if (! $this->is_allowed_video($video_id) || ! current_user_can('read_post', $video_id)) {
                return new WP_Error('metaslider_invalid_video', __('This ID is not an MP4, WebM or MOV video in the Media Library.', 'ml-slider'));
            }
        } elseif (isset($input['video_url'])) {
            $video_id = $this->import_media($input['video_url'], 'video');
            if (is_wp_error($video_id)) {
                return $video_id;
            }
        } else {
            return new WP_Error('metaslider_missing_video', __('Send a video_id or a video_url.', 'ml-slider'));
        }

        $slide_id = $this->type_object('local_video')->create_slide($input['id'], array(), $video_id);
        if (is_wp_error($slide_id) || ! $slide_id) {
            return is_wp_error($slide_id) ? $slide_id : new WP_Error('metaslider_create_failed', __('The slide could not be created.', 'ml-slider'));
        }

        $this->append($slide_id, $input['id']);
        $changes = array_intersect_key($input, array_flip(array('caption', 'url', 'new_window', 'video_settings')));
        if ($changes) {
            $this->apply($slide_id, $changes);
        }

        return $this->added($input['id'], array($slide_id));
    }

    /**
     * Ability: add a PublishPress Cart products slide
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function add_ppcart_slide($input)
    {
        $helper = class_exists('MetaPPCartHelper') ? new MetaPPCartHelper() : null;
        if (! $helper || ! $helper->is_cart_active()) {
            return new WP_Error(
                'metaslider_cart_inactive',
                /* translators: %s: PublishPress Cart, the plugin name */
                sprintf(__('Please activate %s first.', 'ml-slider'), 'PublishPress Cart')
            );
        }

        $settings = isset($input['product_settings']) ? $input['product_settings'] : array();
        $slide_id = $this->type_object('ppcart')->create_slide($input['id'], array(
            'approach' => isset($settings['approach']) ? $settings['approach'] : 'taxonomies',
        ));
        if (is_wp_error($slide_id) || ! $slide_id) {
            return is_wp_error($slide_id) ? $slide_id : new WP_Error('metaslider_create_failed', __('The slide could not be created.', 'ml-slider'));
        }

        $this->append($slide_id, $input['id']);
        if ($settings) {
            $this->apply($slide_id, array('product_settings' => $settings));
        }

        return $this->added($input['id'], array($slide_id));
    }

    /**
     * Ability: change one slide
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function update_slide($input)
    {
        $slide_id = (int) $input['slide_id'];
        $error = $this->validate($slide_id, $input);
        if (is_wp_error($error)) {
            return $error;
        }

        $error = $this->apply($slide_id, $input);

        return is_wp_error($error) ? $error : $this->data($slide_id);
    }

    /**
     * Ability: change several slides in one call
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function update_slides($input)
    {
        // Check every change first, so a bad one doesn't leave the others half done
        foreach ($input['slides'] as $changes) {
            $error = $this->validate((int) $changes['slide_id'], $changes);
            if (is_wp_error($error)) {
                return $error;
            }
        }

        $slides = array();
        foreach ($input['slides'] as $changes) {
            $error = $this->apply((int) $changes['slide_id'], $changes);
            if (is_wp_error($error)) {
                return $error;
            }
            $slides[] = $this->data((int) $changes['slide_id']);
        }

        return array('slides' => $slides);
    }

    /**
     * Ability: put the slides of a slideshow in a new order
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function reorder_slides($input)
    {
        $id = (int) $input['id'];
        $current = array_map('intval', MetaSlider_Slideshows::active_slide_ids($id));
        $wanted = array_map('intval', $input['slide_ids']);

        $sorted_current = $current;
        $sorted_wanted = $wanted;
        sort($sorted_current);
        sort($sorted_wanted);
        if ($sorted_current !== $sorted_wanted) {
            return new WP_Error(
                'metaslider_slide_mismatch',
                /* translators: %s: comma-separated list of slide IDs */
                sprintf(__('Send every slide of this slideshow exactly once. Its slides are: %s', 'ml-slider'), implode(', ', $current))
            );
        }

        foreach ($wanted as $order => $slide_id) {
            wp_update_post(array('ID' => $slide_id, 'menu_order' => $order));
        }
        MetaSlider_Abilities::changed($id);

        return array('id' => $id, 'slides' => array_map(array($this, 'data'), MetaSlider_Slideshows::active_slide_ids($id)));
    }

    /**
     * Ability: use a different image for an image slide
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function replace_slide_image($input)
    {
        $slide_id = (int) $input['slide_id'];
        if ('image' !== $this->type_of($slide_id) || 'ml-slide' !== get_post_type($slide_id)) {
            return new WP_Error('metaslider_not_image_slide', __('Only image slides can get a new image.', 'ml-slider'));
        }

        $error = $this->check_images(array($input['image_id']));
        if (is_wp_error($error)) {
            return $error;
        }

        $slideshow_id = MetaSlider_Abilities::slideshow_of_slide($slide_id);
        $image_slide = $this->type_object('image');
        $result = $image_slide->update_slide($slide_id, (int) $input['image_id'], $slideshow_id);
        if (is_wp_error($result)) {
            return $result;
        }
        $image_slide->resize_slide($slide_id, $slideshow_id);
        MetaSlider_Abilities::changed($slideshow_id);

        return $this->data($slide_id);
    }

    /**
     * Ability: copy a slide to the end of its slideshow
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function duplicate_slide($input)
    {
        $slide_id = (int) $input['slide_id'];
        $slideshow_id = MetaSlider_Abilities::slideshow_of_slide($slide_id);
        $type_object = $this->type_object($this->type_of($slide_id));

        if (! $type_object || ! method_exists($type_object, 'duplicate_slide')) {
            return new WP_Error('metaslider_cannot_duplicate', __('This type of slide cannot be copied.', 'ml-slider'));
        }

        $result = $type_object->duplicate_slide($slideshow_id, $slide_id);
        $new_id = is_array($result) && isset($result['slide_id']) ? (int) $result['slide_id'] : 0;
        if (! $new_id) {
            return new WP_Error('metaslider_duplicate_failed', __('The slide could not be copied.', 'ml-slider'));
        }

        $this->append($new_id, $slideshow_id);

        return $this->data($new_id);
    }

    /**
     * Ability: move a slide to the trash
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function delete_slide($input)
    {
        $slide_id = (int) $input['slide_id'];
        $slideshow_id = MetaSlider_Abilities::slideshow_of_slide($slide_id);
        $result = MetaSliderPlugin::get_instance()->delete_slide($slide_id, $slideshow_id);
        if (is_wp_error($result)) {
            return $result;
        }
        MetaSlider_Abilities::changed($slideshow_id);

        return $this->data($slide_id);
    }

    /**
     * Ability: take a slide back out of the trash
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function restore_slide($input)
    {
        $slide_id = (int) $input['slide_id'];
        $slideshow_id = MetaSlider_Abilities::slideshow_of_slide($slide_id);
        $result = MetaSliderPlugin::get_instance()->undelete_slide($slide_id, $slideshow_id);
        if (is_wp_error($result)) {
            return $result;
        }
        MetaSlider_Abilities::changed($slideshow_id);

        return $this->data($slide_id);
    }

    /**
     * Check that every field sent is one this slide's type has
     *
     * @param int   $slide_id Slide ID
     * @param array $changes  Fields to change
     * @return true|WP_Error
     */
    private function validate($slide_id, array $changes)
    {
        $type = $this->type_of($slide_id);
        $extra = $this->extra_fields();
        $allowed = array_merge(
            self::SHARED_FIELDS,
            isset(self::TYPE_FIELDS[$type]) ? self::TYPE_FIELDS[$type] : array(),
            isset($extra[$type]) ? array_keys($extra[$type]) : array()
        );
        $unsupported = array_diff(array_keys($changes), $allowed);

        if ($unsupported) {
            return new WP_Error(
                'metaslider_unsupported_field',
                sprintf(
                    /* translators: 1: slide ID, 2: slide type, 3: field names it doesn't have, 4: field names it has */
                    __('Slide %1$d is a "%2$s" slide and does not have: %3$s. It has: %4$s', 'ml-slider'),
                    $slide_id,
                    sanitize_key($type),
                    implode(', ', array_map('sanitize_key', $unsupported)),
                    implode(', ', array_diff($allowed, array('slide_id')))
                )
            );
        }

        if ('ppcart' === $type && isset($changes['product_settings'])) {
            $helper = class_exists('MetaPPCartHelper') ? new MetaPPCartHelper() : null;
            if (! $helper || ! $helper->is_cart_active()) {
                return new WP_Error(
                    'metaslider_cart_inactive',
                    /* translators: %s: PublishPress Cart, the plugin name */
                    sprintf(__('Please activate %s first.', 'ml-slider'), 'PublishPress Cart')
                );
            }
        }

        return true;
    }

    /**
     * Write the changed fields only, the way each slide type stores them.
     * This doesn't run the editor's save action, which would reset the settings Pro saves with it.
     *
     * @param int   $slide_id Slide ID
     * @param array $changes  Fields to change, already validated
     * @return true|WP_Error
     */
    private function apply($slide_id, array $changes)
    {
        $type = $this->type_of($slide_id);

        if (isset($changes['hidden'])) {
            update_post_meta($slide_id, '_meta_slider_slide_is_hidden', (bool) $changes['hidden']);
        }

        foreach (array('slide' => 'hide_slide_on', 'caption' => 'hide_caption_on') as $part => $field) {
            if (isset($changes[$field])) {
                foreach ($changes[$field] as $device => $hide) {
                    $this->meta($slide_id, "ml-slider_hide_{$part}_{$device}", (bool) $hide);
                }
            }
        }

        if (isset($changes['caption'])) {
            if ('local_video' === $type) {
                $this->meta($slide_id, 'ml-slider_caption', wp_kses_post($changes['caption']));
            } else {
                wp_update_post(array('ID' => $slide_id, 'post_excerpt' => wp_kses_post($changes['caption'])));
                // Show the slide's own caption, not the one from the image
                delete_post_meta($slide_id, 'ml-slider_caption_source');
                update_post_meta($slide_id, 'ml-slider_inherit_image_caption', false);
            }
        }

        if (isset($changes['url'])) {
            $this->meta($slide_id, 'ml-slider_url', esc_url_raw(trim($changes['url'])));
        }

        if (isset($changes['new_window'])) {
            $this->meta($slide_id, 'ml-slider_new_window', (bool) $changes['new_window']);
        }

        if (isset($changes['title'])) {
            $title = sanitize_text_field($changes['title']);
            $this->meta($slide_id, 'ml-slider_title', $title);
            update_post_meta($slide_id, 'ml-slider_inherit_image_title', '' === $title);
        }

        if (isset($changes['alt'])) {
            $alt = sanitize_text_field($changes['alt']);
            $this->meta($slide_id, '_wp_attachment_image_alt', $alt);
            update_post_meta($slide_id, 'ml-slider_inherit_image_alt', '' === $alt);
        }

        if (isset($changes['crop_position'])) {
            update_post_meta($slide_id, 'ml-slider_crop_position', $changes['crop_position']);
            $this->type_object('image')->resize_slide($slide_id, MetaSlider_Abilities::slideshow_of_slide($slide_id));
        }

        if (isset($changes['video_url'])) {
            $result = $this->type_object('livid')->update_video_url($slide_id, esc_url_raw($changes['video_url']));
            if (is_wp_error($result)) {
                return $result;
            }
        }

        if (isset($changes['video_settings'])) {
            $settings = get_post_meta($slide_id, 'ml-slider_settings', true);
            $settings = is_array($settings) ? $settings : array();
            foreach ($changes['video_settings'] as $key => $on) {
                if (in_array($key, self::VIDEO_SETTINGS[$type], true)) {
                    $settings[$key] = $on ? 'on' : 'off';
                }
            }
            update_post_meta($slide_id, 'ml-slider_settings', $settings);
        }

        if (isset($changes['product_settings'])) {
            $settings = get_post_meta($slide_id, 'ml-slider_settings', true);
            $settings = is_array($settings) ? $settings : array();
            $new = $changes['product_settings'];
            if (isset($new['filters'], $settings['filters']) && is_array($settings['filters'])) {
                $new['filters'] = array_merge($settings['filters'], $new['filters']);
            }
            foreach (array('nl2br', 'posts_with_no_image') as $key) {
                if (isset($new[$key]) && is_bool($new[$key])) {
                    $new[$key] = $new[$key] ? 'on' : 'off';
                }
            }
            update_post_meta($slide_id, 'ml-slider_settings', $this->type_object('ppcart')->sanitize_settings(array_merge($settings, $new)));
        }

        $extra = $this->extra_fields();
        $extra_changes = isset($extra[$type]) ? array_intersect_key($changes, $extra[$type]) : array();
        if ($extra_changes) {
            // The plugin that added these fields saves them, or returns a WP_Error
            $result = apply_filters('metaslider_ability_update_slide', true, $slide_id, $extra_changes, $type);
            if (is_wp_error($result)) {
                return $result;
            }
        }

        MetaSlider_Abilities::changed(MetaSlider_Abilities::slideshow_of_slide($slide_id));

        return true;
    }

    /**
     * The object that handles a slide type: the one MetaSlider registered, so its hooks aren't added twice
     *
     * @param string $type Slide type
     * @return MetaSlide|null
     */
    private function type_object($type)
    {
        global $wp_filter;

        $hook = "metaslider_get_{$type}_slide";
        if (isset($wp_filter[$hook])) {
            foreach ($wp_filter[$hook]->callbacks as $callbacks) {
                foreach ($callbacks as $callback) {
                    if (is_array($callback['function']) && $callback['function'][0] instanceof MetaSlide) {
                        return $callback['function'][0];
                    }
                }
            }
        }

        $classes = array(
            'image' => 'MetaImageSlide',
            'livid' => 'MetaLividSlide',
            'local_video' => 'MetaLocalVideoSlide',
            'ppcart' => 'MetaPPCartSlide',
        );

        return isset($classes[$type]) && class_exists($classes[$type]) ? new $classes[$type]() : null;
    }

    /**
     * Put a new slide after the existing slides of its slideshow
     *
     * @param int $slide_id     Slide ID
     * @param int $slideshow_id Slideshow ID
     * @return void
     */
    private function append($slide_id, $slideshow_id)
    {
        $last = -1;
        foreach (MetaSlider_Slideshows::active_slide_ids($slideshow_id) as $existing_id) {
            if ((int) $existing_id !== (int) $slide_id) {
                $last = max($last, (int) get_post_field('menu_order', $existing_id));
            }
        }

        wp_update_post(array('ID' => $slide_id, 'menu_order' => $last + 1));
        MetaSlider_Abilities::changed($slideshow_id);
    }

    /**
     * The result of adding slides
     *
     * @param int            $slideshow_id Slideshow ID
     * @param array|WP_Error $slide_ids    New slide IDs
     * @param WP_Error|null  $error        An error that stopped some slides from being added
     * @return array|WP_Error
     */
    private function added($slideshow_id, $slide_ids, $error = null)
    {
        if (is_wp_error($slide_ids)) {
            return $slide_ids;
        }

        $result = array(
            'id' => (int) $slideshow_id,
            'added_slide_ids' => array_map('intval', $slide_ids),
            'slides' => array_map(array($this, 'data'), MetaSlider_Slideshows::active_slide_ids($slideshow_id)),
        );

        if ($error) {
            $result['error'] = $error->get_error_message();
        }

        return $result;
    }

    /**
     * Download a file into the Media Library and check its type
     *
     * @param string $url  File URL
     * @param string $kind 'image' or 'video'
     * @return int|WP_Error Attachment ID
     */
    private function import_media($url, $kind)
    {
        $attachment_id = MetaSlider_Slideshows::get_instance()->import_file_to_media_library(esc_url_raw($url));
        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        $ok = 'image' === $kind ? wp_attachment_is_image($attachment_id) : $this->is_allowed_video($attachment_id);
        if (! $ok) {
            wp_delete_attachment($attachment_id, true);

            return new WP_Error(
                'metaslider_invalid_media',
                /* translators: %s: a web address */
                sprintf(__('This file is not a supported image or video: %s', 'ml-slider'), esc_url_raw($url))
            );
        }

        return (int) $attachment_id;
    }

    /**
     * Whether an attachment is a video the Local Video slide can play (MP4, WebM or MOV)
     *
     * @param int $video_id Attachment ID
     * @return bool
     */
    private function is_allowed_video($video_id)
    {
        return in_array(get_post_mime_type($video_id), array('video/quicktime', 'video/mp4', 'video/webm'), true);
    }

    /**
     * The "hide on" state of a slide or its caption for each device
     *
     * @param int    $slide_id Slide ID
     * @param string $part     'slide' or 'caption'
     * @return array
     */
    private function devices($slide_id, $part)
    {
        $devices = array();
        foreach (self::DEVICES as $device) {
            $devices[$device] = (bool) get_post_meta($slide_id, "ml-slider_hide_{$part}_{$device}", true);
        }

        return $devices;
    }

    /**
     * A video slide's player settings as booleans
     *
     * @param int    $slide_id Slide ID
     * @param string $type     'livid' or 'local_video'
     * @return array
     */
    private function video_settings($slide_id, $type)
    {
        $stored = get_post_meta($slide_id, 'ml-slider_settings', true);
        $stored = is_array($stored) ? $stored : array();

        $settings = array();
        foreach (self::VIDEO_SETTINGS[$type] as $key) {
            // Livid shows its controls unless they were turned off
            $default = 'livid' === $type && 'controls' === $key;
            $settings[$key] = isset($stored[$key]) ? 'on' === $stored[$key] : $default;
        }

        return $settings;
    }

    /**
     * Save a meta value, or delete it when empty or false, like MetaSlide::add_or_update_or_delete_meta()
     *
     * @param int    $post_id Post ID
     * @param string $key     Meta key
     * @param mixed  $value   Meta value
     * @return void
     */
    private function meta($post_id, $key, $value)
    {
        if (false === $value || '' === $value) {
            delete_post_meta($post_id, $key);
        } else {
            update_post_meta($post_id, $key, $value);
        }
    }
}
