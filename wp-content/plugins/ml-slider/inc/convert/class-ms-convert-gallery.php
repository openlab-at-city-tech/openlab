<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Converts a MetaSlider Gallery gallery into a new slideshow. The gallery is not changed.
 *
 * MetaSlider Gallery links here from its editor through metaslider_convert_gallery_url().
 *
 * @since 3.116.0
 */
class MetaSlider_Convert_Gallery
{
    const ACTION = 'ms_convert_gallery';
    const SOURCE_META = '_metaslider_source_gallery';

    /**
     * @var MetaSlider_Convert_Gallery|null
     */
    private static $instance = null;

    /**
     * Get the single instance.
     *
     * @return MetaSlider_Convert_Gallery
     */
    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register hooks.
     */
    private function __construct()
    {
        add_action('admin_post_' . self::ACTION, array($this, 'handle'));
        add_action('metaslider_admin_notices', array($this, 'converted_notice'));
    }

    /**
     * The nonce-protected URL that converts a gallery.
     *
     * @param int $gallery_id Gallery (ml_gallery) post ID.
     *
     * @return string
     */
    public static function url($gallery_id)
    {
        $gallery_id = absint($gallery_id);
        return wp_nonce_url(
            admin_url('admin-post.php?action=' . self::ACTION . '&gallery_id=' . $gallery_id),
            self::ACTION . '_' . $gallery_id
        );
    }

    /**
     * Handle admin-post.php?action=ms_convert_gallery&gallery_id=X.
     *
     * @return void
     */
    public function handle()
    {
        $gallery_id = isset($_GET['gallery_id']) ? absint($_GET['gallery_id']) : 0;
        $nonce = isset($_GET['_wpnonce']) ? sanitize_key(wp_unslash($_GET['_wpnonce'])) : '';

        if (! $gallery_id || ! wp_verify_nonce($nonce, self::ACTION . '_' . $gallery_id)) {
            wp_die(esc_html__('Security check failed.', 'ml-slider'));
        }

        $capability = apply_filters('metaslider_capability', MetaSliderPlugin::DEFAULT_CAPABILITY_EDIT_SLIDES);
        if (! current_user_can($capability) || ! current_user_can('edit_post', $gallery_id)) {
            wp_die(esc_html__('You do not have permission to do this.', 'ml-slider'));
        }

        $result = $this->convert($gallery_id);
        if (is_wp_error($result)) {
            wp_die(esc_html($result->get_error_message()));
        }

        wp_safe_redirect(add_query_arg(array(
            'page' => 'metaslider',
            'id' => $result['slideshow_id'],
            'ms_converted' => 1,
            'ms_skipped' => $result['skipped'],
            'ms_needs_pro' => $result['needs_pro'],
        ), admin_url('admin.php')));
        exit;
    }

    /**
     * Create a slideshow from a gallery's items and captions.
     *
     * @param int $gallery_id Gallery (ml_gallery) post ID.
     *
     * @return array|WP_Error slideshow_id, slides and skipped counts, or an error.
     */
    public function convert($gallery_id)
    {
        $gallery = get_post($gallery_id);
        if (! $gallery || 'ml_gallery' !== $gallery->post_type) {
            return new WP_Error('metaslider_gallery_not_found', __('Gallery not found.', 'ml-slider'));
        }

        $items = get_post_meta($gallery_id, '_ml_gallery_images', true);
        $items = is_array($items) ? array_values(array_filter(array_map('absint', $items))) : array();
        if (empty($items)) {
            return new WP_Error('metaslider_gallery_empty', __('This gallery has no images or videos to convert.', 'ml-slider'));
        }

        $captions = get_post_meta($gallery_id, '_ml_gallery_captions', true);
        $captions = is_array($captions) ? $captions : array();
        $posters = get_post_meta($gallery_id, '_ml_gallery_posters', true);
        $posters = is_array($posters) ? $posters : array();

        $slideshow_id = MetaSlider_Slideshows::create();
        if (is_wp_error($slideshow_id) || ! $slideshow_id) {
            return new WP_Error('metaslider_convert_failed', __('The slideshow could not be created.', 'ml-slider'));
        }

        $title = '' !== $gallery->post_title ? $gallery->post_title : __('Untitled Gallery', 'ml-slider');
        wp_update_post(array('ID' => $slideshow_id, 'post_title' => $title));

        $created = 0;
        $needs_pro = 0;
        foreach ($items as $order => $item_id) {
            $caption = isset($captions[$item_id]) && is_string($captions[$item_id]) ? wp_kses_post($captions[$item_id]) : '';
            $poster = isset($posters[$item_id]) ? absint($posters[$item_id]) : 0;
            if ($this->add_slide($slideshow_id, $item_id, $caption, $poster, $order)) {
                $created++;
            } elseif ($this->is_pro_item($item_id)) {
                $needs_pro++;
            }
        }

        if (0 === $created) {
            wp_trash_post($slideshow_id);
            return new WP_Error('metaslider_gallery_empty', __('None of the items in this gallery can be used in a slideshow.', 'ml-slider'));
        }

        update_post_meta($slideshow_id, self::SOURCE_META, $gallery_id);

        return array(
            'slideshow_id' => $slideshow_id,
            'slides' => $created,
            'skipped' => count($items) - $created,
            'needs_pro' => $needs_pro,
        );
    }

    /**
     * Whether a gallery item is a Gallery Pro item that only MetaSlider Slideshow Pro can turn into a slide.
     *
     * @param int $item_id Gallery item (attachment) ID.
     *
     * @return bool
     */
    private function is_pro_item($item_id)
    {
        // Pro versions without the convert filter can't add these items either
        if (metaslider_pro_is_active() && has_filter('metaslider_convert_gallery_item')) {
            return false;
        }
        return in_array(get_post_mime_type($item_id), array('video/x-youtube', 'video/x-vimeo', 'application/x-ml-wc-products'), true);
    }

    /**
     * Add one gallery item to the slideshow as an image, Local Video or Livid slide.
     *
     * @param int    $slideshow_id Slideshow ID.
     * @param int    $item_id      Gallery item (attachment) ID.
     * @param string $caption      Sanitized caption HTML.
     * @param int    $poster       Poster image ID for a video, or 0.
     * @param int    $order        Slide position.
     *
     * @return int New slide ID, or 0 if the item can't become a slide.
     */
    private function add_slide($slideshow_id, $item_id, $caption, $poster, $order)
    {
        $slide_id = 0;

        if (wp_attachment_is_image($item_id)) {
            $slide = new MetaImageSlide();
            $result = $slide->add_slide($slideshow_id, $slide->make_image_slide_data($item_id));
            $slide_id = is_wp_error($result) ? 0 : absint($result['slide_id']);
            if ($slide_id && '' !== $caption) {
                wp_update_post(array('ID' => $slide_id, 'post_excerpt' => $caption));
            }
        } elseif ('video/x-livid' === get_post_mime_type($item_id)) {
            $url = (string) get_post_field('guid', $item_id);
            $slide = new MetaLividSlide();
            $result = $slide->create_slide_from_url($slideshow_id, $url);
            $slide_id = is_wp_error($result) ? 0 : absint($result);
        } elseif (in_array(get_post_mime_type($item_id), array('video/mp4', 'video/webm', 'video/quicktime'), true) && class_exists('MetaLocalVideoSlide')) {
            $slide = new MetaLocalVideoSlide();
            $slide_id = absint($slide->create_slide($slideshow_id, array(), $item_id));
            if ($slide_id) {
                $cover = $poster ? $poster : absint(get_post_thumbnail_id($item_id));
                if ($cover) {
                    set_post_thumbnail($slide_id, $cover);
                }
                if ('' !== $caption) {
                    update_post_meta($slide_id, 'ml-slider_caption', $caption);
                }
            }
        }

        if (! $slide_id) {
            /**
             * Create a slide for a gallery item MetaSlider can't convert itself, e.g. a Gallery Pro item.
             *
             * @since 3.116.0
             *
             * @param int    $slide_id     New slide ID, or 0 if no slide was created.
             * @param int    $item_id      Gallery item (attachment) ID.
             * @param int    $slideshow_id Slideshow ID.
             * @param string $caption      Sanitized caption HTML from the gallery.
             * @param int    $poster       Poster image ID set in the gallery, or 0.
             */
            $slide_id = absint(apply_filters('metaslider_convert_gallery_item', 0, $item_id, $slideshow_id, $caption, $poster));
        }

        if ($slide_id) {
            wp_update_post(array('ID' => $slide_id, 'menu_order' => $order));
        }

        return $slide_id;
    }

    /**
     * Say the slideshow was made from a gallery, and how many items were left out.
     *
     * @return void
     */
    public function converted_notice()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display flags set by our own redirect.
        if (empty($_GET['ms_converted']) || ! isset($_GET['page']) || 'metaslider' !== $_GET['page']) {
            return;
        }
        $skipped = isset($_GET['ms_skipped']) ? absint($_GET['ms_skipped']) : 0;
        $needs_pro = isset($_GET['ms_needs_pro']) ? absint($_GET['ms_needs_pro']) : 0;
        // phpcs:enable

        $message = __('This slideshow was created from your gallery. The gallery has not been changed.', 'ml-slider');
        if ($skipped) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of gallery items that were not added */
                _n('%d item could not be added to the slideshow.', '%d items could not be added to the slideshow.', $skipped, 'ml-slider'),
                $skipped
            );
        }

        if ($needs_pro && metaslider_pro_is_active()) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of YouTube, Vimeo or WooCommerce gallery items */
                _n('Update MetaSlider Slideshow Pro to add %d YouTube, Vimeo or WooCommerce item.', 'Update MetaSlider Slideshow Pro to add %d YouTube, Vimeo or WooCommerce items.', $needs_pro, 'ml-slider'),
                $needs_pro
            );
        } elseif ($needs_pro) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of YouTube, Vimeo or WooCommerce gallery items */
                _n('%d YouTube, Vimeo or WooCommerce item needs MetaSlider Slideshow Pro.', '%d YouTube, Vimeo or WooCommerce items need MetaSlider Slideshow Pro.', $needs_pro, 'ml-slider'),
                $needs_pro
            );
        }

        printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html($message));
    }
}
