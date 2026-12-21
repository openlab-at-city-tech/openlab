<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Slideshow abilities: find, read, create, change, copy, trash, restore, export, import and preview slideshows
 *
 * @since 3.115.0
 */
class MetaSlider_Abilities_Slideshows
{
    /**
     * Slide abilities, used for the slides of a slideshow
     *
     * @var MetaSlider_Abilities_Slides
     */
    private $slides;

    /**
     * Settings abilities, used for slideshow settings
     *
     * @var MetaSlider_Abilities_Settings
     */
    private $settings;

    /**
     * Constructor
     *
     * @param MetaSlider_Abilities_Slides   $slides   Slide abilities
     * @param MetaSlider_Abilities_Settings $settings Settings abilities
     */
    public function __construct($slides, $settings)
    {
        $this->slides = $slides;
        $this->settings = $settings;
    }

    /**
     * Ability: find slideshows
     *
     * @param array $input Ability input
     * @return array
     */
    public function list_slideshows($input = array())
    {
        $input = (array) $input;
        $search = isset($input['search']) ? sanitize_text_field($input['search']) : '';
        $status = isset($input['status']) && 'trash' === $input['status'] ? 'trash' : array('inherit', 'publish');

        $query = new WP_Query(apply_filters('metaslider_get_some_slideshows_args', array(
            'post_type' => 'ml-slider',
            'post_status' => $status,
            'orderby' => $search ? 'relevance' : 'modified',
            's' => $search,
            'suppress_filters' => 1,
            'paged' => isset($input['page']) ? (int) $input['page'] : 1,
            'posts_per_page' => isset($input['per_page']) ? (int) $input['per_page'] : 20,
        )));

        $slideshows = array();
        foreach ($query->posts as $post) {
            $slideshows[] = array(
                'id' => $post->ID,
                'title' => $post->post_title,
                'status' => $post->post_status,
                'slide_count' => count(MetaSlider_Slideshows::active_slide_ids($post->ID)),
                'modified' => $post->post_modified_gmt,
                'shortcode' => $this->shortcode($post->ID),
            );
        }

        return array(
            'slideshows' => $slideshows,
            'total' => (int) $query->found_posts,
            'total_pages' => (int) $query->max_num_pages,
        );
    }

    /**
     * Ability: read one slideshow with its settings and slides
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function get_slideshow($input)
    {
        $id = (int) $input['id'];
        $post = get_post($id);
        if (! $post || ! in_array($post->post_status, array('publish', 'inherit', 'trash'), true)) {
            return new WP_Error('metaslider_not_found', __('This slideshow was not found.', 'ml-slider'));
        }

        $settings = get_post_meta($id, 'ml-slider_settings', true);
        $settings = array_merge(MetaSlider_Slideshow_Settings::defaults(), is_array($settings) ? $settings : array());
        unset($settings['title']);
        $theme = get_post_meta($id, 'metaslider_slideshow_theme', true);

        return array(
            'id' => $id,
            'title' => $post->post_title,
            'status' => $post->post_status,
            'shortcode' => $this->shortcode($id),
            'theme' => is_array($theme) && isset($theme['folder']) ? $theme['folder'] : 'none',
            'settings' => $this->settings->readable_all($settings),
            'slides' => array_map(array($this->slides, 'data'), MetaSlider_Slideshows::active_slide_ids($id)),
            'trashed_slide_ids' => $this->trashed_slide_ids($id),
        );
    }

    /**
     * Ability: create a slideshow
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function create_slideshow($input = array())
    {
        $input = (array) $input;
        $image_ids = isset($input['image_ids']) ? $input['image_ids'] : array();

        // Check the images and setting names first, so a mistake doesn't leave an empty slideshow behind
        $error = $this->slides->check_images($image_ids);
        if (! is_wp_error($error) && ! empty($input['settings'])) {
            $error = $this->settings->check_names($input['settings']);
        }
        if (is_wp_error($error)) {
            return $error;
        }

        $id = MetaSlider_Slideshows::create();
        if (is_wp_error($id)) {
            return $id;
        }

        if (! empty($input['title'])) {
            wp_update_post(array('ID' => $id, 'post_title' => sanitize_text_field($input['title'])));
        }

        if (! empty($input['settings'])) {
            $error = $this->settings->patch_slideshow($id, $input['settings']);
            if (is_wp_error($error)) {
                return $error;
            }
        }

        if ($image_ids) {
            $slides = $this->slides->create_image_slides($id, $image_ids);
            if (is_wp_error($slides)) {
                return $slides;
            }
        }

        return $this->get_slideshow(array('id' => $id));
    }

    /**
     * Ability: change a slideshow's title and settings
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function update_slideshow($input)
    {
        $id = (int) $input['id'];

        if (! empty($input['settings'])) {
            $error = $this->settings->patch_slideshow($id, $input['settings']);
            if (is_wp_error($error)) {
                return $error;
            }
        }

        if (isset($input['title'])) {
            wp_update_post(array('ID' => $id, 'post_title' => sanitize_text_field($input['title'])));
        }
        MetaSlider_Abilities::changed($id);

        return $this->get_slideshow(array('id' => $id));
    }

    /**
     * Ability: copy a slideshow and its slides
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function duplicate_slideshow($input)
    {
        $new_id = MetaSlider_Slideshows::get_instance()->duplicate((int) $input['id']);

        return is_wp_error($new_id) ? $new_id : $this->get_slideshow(array('id' => $new_id));
    }

    /**
     * Ability: move a slideshow and its slides to the trash
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function delete_slideshow($input)
    {
        $id = (int) $input['id'];
        if ('publish' !== get_post_status($id)) {
            return new WP_Error('metaslider_not_found', __('This slideshow is not published, so it cannot be moved to the trash.', 'ml-slider'));
        }

        MetaSlider_Slideshows::get_instance()->delete($id);
        // Lets Pro clear cached pages that showed it
        do_action('metaslider_save_slideshow', $id, (array) get_post_meta($id, 'ml-slider_settings', true));

        return array('id' => $id, 'status' => get_post_status($id));
    }

    /**
     * Ability: take a slideshow and its slides back out of the trash, as the Slideshows list does
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function restore_slideshow($input)
    {
        $id = (int) $input['id'];
        if ('trash' !== get_post_status($id)) {
            return new WP_Error('metaslider_not_trashed', __('This slideshow is not in the trash.', 'ml-slider'));
        }

        wp_update_post(array('ID' => $id, 'post_status' => 'publish'));
        foreach ($this->trashed_slide_ids($id) as $slide_id) {
            wp_update_post(array('ID' => $slide_id, 'post_status' => 'publish'));
        }
        MetaSlider_Abilities::changed($id);

        return $this->get_slideshow(array('id' => $id));
    }

    /**
     * Ability: find where a slideshow is shown
     *
     * @param array $input Ability input
     * @return array
     */
    public function get_usage($input)
    {
        $html = MetaSlider_Admin_Table::get_posts_using_slideshow((int) $input['id']);

        $places = array();
        foreach (preg_split('/<h4>/', $html) as $group) {
            if (! preg_match('/^(.*?):<\/h4>/', $group, $heading)) {
                continue;
            }
            preg_match_all('/<li>(?:<a href="([^"]*)"[^>]*>)?(.*?)(?:<\/a>)?<\/li>/', $group, $items, PREG_SET_ORDER);
            foreach ($items as $item) {
                $places[] = array(
                    'kind' => wp_strip_all_tags($heading[1]),
                    'name' => html_entity_decode(wp_strip_all_tags($item[2]), ENT_QUOTES),
                    'url' => $item[1] ? html_entity_decode($item[1], ENT_QUOTES) : '',
                );
            }
        }

        return array('id' => (int) $input['id'], 'places' => $places);
    }

    /**
     * Ability: export slideshows in the format the import tool reads
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function export_slideshows($input)
    {
        $export = MetaSlider_Slideshows::get_instance()->export(array_map('intval', $input['ids']));
        if (is_wp_error($export)) {
            return $export;
        }

        // Kept apart, as the Import page drops it before importing
        $metadata = isset($export['metadata']) ? $export['metadata'] : array();
        unset($export['metadata']);

        return array('slideshows' => array_values($export), 'metadata' => $metadata);
    }

    /**
     * Ability: import slideshows from export data
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function import_slideshows($input)
    {
        $new_ids = array();
        foreach (array_map(array($this, 'clean_import'), $input['slideshows']) as $slideshow) {
            // One at a time, so each new ID is known
            $new_id = MetaSlider_Slideshows::get_instance()->import(array($slideshow), 'last_id');
            if (is_wp_error($new_id)) {
                return $new_ids ? array('imported_ids' => $new_ids, 'error' => $new_id->get_error_message()) : $new_id;
            }
            $new_ids[] = (int) $new_id;
        }

        return array('imported_ids' => $new_ids);
    }

    /**
     * Keep only MetaSlider's own meta in import data, and clean HTML for users who can't post unfiltered HTML
     *
     * @param array $slideshow One slideshow from export data
     * @return array
     */
    private function clean_import($slideshow)
    {
        $slideshow = is_array($slideshow) ? $slideshow : array();
        $slideshow['title'] = isset($slideshow['title']) ? sanitize_text_field($slideshow['title']) : '';
        $slideshow['meta'] = $this->clean_import_meta(isset($slideshow['meta']) ? $slideshow['meta'] : array());

        $slides = isset($slideshow['slides']) && is_array($slideshow['slides']) ? $slideshow['slides'] : array();
        foreach ($slides as $key => $slide) {
            if (! is_array($slide)) {
                unset($slides[$key]);
                continue;
            }
            $slides[$key]['meta'] = $this->clean_import_meta(isset($slide['meta']) ? $slide['meta'] : array());
        }
        $slideshow['slides'] = $slides;

        return $slideshow;
    }

    /**
     * Meta keys an import may write: the ones MetaSlider and Pro save on slideshows and slides
     *
     * @param array $meta Meta key => value
     * @return array
     */
    private function clean_import_meta($meta)
    {
        $clean = array();
        $prefixes = array('ml-slider_', 'metaslider_', '_meta_slider_', 'video_id_', 'video_exturl_');
        $exact = array('_thumbnail_id', '_wp_attachment_image_alt');
        $filter_html = ! current_user_can('unfiltered_html');

        foreach ((array) $meta as $key => $value) {
            $allowed = in_array($key, $exact, true);
            foreach ($prefixes as $prefix) {
                $allowed = $allowed || 0 === strpos((string) $key, $prefix);
            }
            if (! $allowed) {
                continue;
            }
            $clean[$key] = $filter_html && is_string($value) && ! is_serialized($value) ? wp_kses_post($value) : $value;
        }

        return $clean;
    }

    /**
     * Ability: render the slideshow as the editor preview shows it
     *
     * @param array $input Ability input
     * @return array|WP_Error
     */
    public function preview($input)
    {
        $id = (int) $input['id'];
        if ('publish' !== get_post_status($id)) {
            return new WP_Error('metaslider_not_found', __('This slideshow is no longer available.', 'ml-slider'));
        }

        $html = MetaSlider_Slideshows::get_instance()->preview($id);

        return is_wp_error($html) ? $html : array('id' => $id, 'html' => $html);
    }

    /**
     * The trashed slides of a slideshow
     *
     * @param int $id Slideshow ID
     * @return array
     */
    private function trashed_slide_ids($id)
    {
        return array_map('intval', get_posts(array(
            'post_type' => 'ml-slide',
            'post_status' => 'trash',
            'fields' => 'ids',
            'lang' => '',
            'suppress_filters' => 1,
            'posts_per_page' => 200,
            'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- slides belong to a slideshow through this term
                array(
                    'taxonomy' => 'ml-slider',
                    'field' => 'slug',
                    'terms' => $id,
                ),
            ),
        )));
    }

    /**
     * The shortcode that shows a slideshow
     *
     * @param int $id Slideshow ID
     * @return string
     */
    private function shortcode($id)
    {
        return '[metaslider id="' . (int) $id . '"]';
    }
}
