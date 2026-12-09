<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Import source: WP Carousel (Free).
 *
 * Reads image carousels created by WP Carousel (the sp_wp_carousel CPT). The
 * carousel's images are existing media-library attachments, so they are reused
 * (never re-imported). Fully compatible with MetaSlider Free.
 *
 * @since 3.115.0
 * @package MetaSlider
 */
class MetaSlider_Import_WP_Carousel extends MetaSlider_Import_Source
{
    const POST_TYPE = 'sp_wp_carousel';
    const META_KEY  = 'sp_wpcp_upload_options';

    public function id()
    {
        return 'wpcarousel';
    }

    public function label()
    {
        return __('WP Carousel', 'ml-slider');
    }

    protected function plugin_files()
    {
        return array('wp-carousel-free/wp-carousel-free.php', 'wp-carousel-pro/wp-carousel-pro.php');
    }

    public function detect()
    {
        if (post_type_exists(self::POST_TYPE)) {
            return true;
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'",
                self::POST_TYPE
            )
        );
        return ! empty($count);
    }

    protected function get_slideshow_rows()
    {
        if (! $this->detect()) {
            return array();
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' ORDER BY ID ASC",
                self::POST_TYPE
            )
        );
        if (! is_array($rows)) {
            return array();
        }

        $out = array();
        foreach ($rows as $row) {
            $out[] = array(
                'id'    => (int) $row->ID,
                'title' => $this->clean_text($row->post_title),
            );
        }
        return $out;
    }

    public function get_slides($source_id)
    {
        $slides  = array();
        $options = get_post_meta(absint($source_id), self::META_KEY, true);
        $gallery = (is_array($options) && isset($options['wpcp_gallery'])) ? $options['wpcp_gallery'] : '';
        if ('' === $gallery) {
            return $slides;
        }

        $ids = array_values(array_filter(array_map('intval', explode(',', $gallery))));

        foreach ($ids as $attachment_id) {
            if (! wp_get_attachment_url($attachment_id)) {
                continue;
            }

            $attachment = get_post($attachment_id);
            $link       = (string) get_post_meta($attachment_id, 'wpcplinking', true);

            $slides[] = array(
                'attachment_id' => $attachment_id,
                'image_url'     => '',
                'caption'       => $attachment ? $this->clean_text($attachment->post_excerpt) : '',
                'link'          => $this->clean_link($link),
                'new_window'    => '_blank' === get_post_meta($attachment_id, 'wpcplinktarget', true),
            );
        }

        return $slides;
    }
}
