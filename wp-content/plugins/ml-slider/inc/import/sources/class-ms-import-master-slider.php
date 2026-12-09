<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Import source: Master Slider.
 *
 * Reads sliders from Master Slider's custom table (masterslider_sliders). Each
 * panel is imported as an image slide built from its background image, carrying
 * the panel's alt text as a caption and its link. Video panels have no Free
 * equivalent and are skipped.
 *
 * @since 3.115.0
 * @package MetaSlider
 */
class MetaSlider_Import_Master_Slider extends MetaSlider_Import_Source
{
    public function id()
    {
        return 'masterslider';
    }

    public function label()
    {
        return __('Master Slider', 'ml-slider');
    }

    protected function plugin_files()
    {
        return array('master-slider/master-slider.php', 'masterslider/masterslider.php');
    }

    private function sliders_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'masterslider_sliders';
    }

    public function detect()
    {
        global $wpdb;
        $table = $this->sliders_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        return $found === $table;
    }

    protected function get_slideshow_rows()
    {
        if (! $this->detect()) {
            return array();
        }

        global $wpdb;
        $table = $this->sliders_table();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name is $wpdb->prefix plus a fixed string
        $rows = $wpdb->get_results("SELECT ID, title FROM {$table} WHERE status = 'published' ORDER BY ID ASC");
        if (! is_array($rows)) {
            return array();
        }

        $out = array();
        foreach ($rows as $row) {
            $out[] = array(
                'id'    => (int) $row->ID,
                'title' => $this->clean_text($row->title),
            );
        }
        return $out;
    }

    /**
     * Read and decode a slider's params (raw JSON or base64-encoded JSON).
     *
     * @param int|string $source_id Slider ID.
     * @return object|array|null
     */
    private function get_data($source_id)
    {
        global $wpdb;
        $table = $this->sliders_table();
        $raw   = $wpdb->get_var(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT params FROM {$table} WHERE ID = %d",
                absint($source_id)
            )
        );
        return $this->decode_params($raw);
    }

    private function decode_params($raw)
    {
        $raw  = (string) $raw;
        $data = json_decode($raw);
        if (is_object($data) || is_array($data)) {
            return $data;
        }

        // Mirror Master Slider's msp_maybe_base64_decode().
        $decoded = base64_decode($raw, true);
        if (false !== $decoded && base64_encode($decoded) === $raw) {
            $data = json_decode($decoded);
            if (is_object($data) || is_array($data)) {
                return $data;
            }
        }

        return null;
    }

    public function get_slides($source_id)
    {
        $data   = $this->get_data($source_id);
        $slides = array();

        $raw_slides = null;
        if (is_object($data) && isset($data->{'MSPanel.Slide'})) {
            $raw_slides = $data->{'MSPanel.Slide'};
        } elseif (is_array($data) && isset($data['MSPanel.Slide'])) {
            $raw_slides = $data['MSPanel.Slide'];
        }

        if (empty($raw_slides)) {
            return $slides;
        }

        $parsed = array();
        foreach ((array) $raw_slides as $raw_slide) {
            $slide_data = json_decode((string) $raw_slide, true);
            if (! is_array($slide_data)) {
                continue;
            }
            // Slides with order < 0 are the global/overlay panel, not real slides.
            $order = isset($slide_data['order']) ? (int) $slide_data['order'] : 0;
            if ($order < 0) {
                continue;
            }
            $parsed[] = array('order' => $order, 'slide' => $slide_data);
        }

        usort(
            $parsed,
            function ($a, $b) {
                return $a['order'] - $b['order'];
            }
        );

        $canvas     = $this->get_canvas($source_id);
        $raw_layers = is_object($data) && isset($data->{'MSPanel.Layer'}) ? (array) $data->{'MSPanel.Layer'} : array();

        foreach ($parsed as $entry) {
            $slide_data = $entry['slide'];
            $bg         = isset($slide_data['bg']) ? $slide_data['bg'] : '';

            // Master Slider saves "/2024/01/x.jpg", relative to the uploads folder (msp_get_the_absolute_media_url())
            $url   = $this->resolve_upload_url($bg, true);
            $image = $this->image_from_url($url);

            $slides[] = array(
                'attachment_id' => $image['attachment_id'],
                'image_url'     => $image['image_url'],
                'caption'       => isset($slide_data['bgAlt']) ? $this->clean_text($slide_data['bgAlt']) : '',
                'link'             => isset($slide_data['link']) ? $this->clean_link($slide_data['link']) : '',
                'new_window'       => isset($slide_data['linkTarget']) && '_blank' === $slide_data['linkTarget'],
                'layers'           => $this->slide_layers($slide_data, $raw_layers, $canvas),
                'background_color' => isset($slide_data['bgColor']) ? $slide_data['bgColor'] : '',
            );
        }

        return $slides;
    }

    /**
     * Turn a slide's layers (Master Slider's paid edition) into positioned layers.
     *
     * @param array $slide_data Slide.
     * @param array $raw_layers All layers as JSON strings, keyed by ID.
     * @param array $canvas     Slider width and height.
     * @return array
     */
    private function slide_layers($slide_data, $raw_layers, $canvas)
    {
        $ids    = isset($slide_data['layer_ids']) && is_array($slide_data['layer_ids']) ? $slide_data['layer_ids'] : array();
        $layers = array();
        foreach ($ids as $id) {
            $raw   = isset($raw_layers[$id]) ? $raw_layers[$id] : (isset($raw_layers[(string) $id]) ? $raw_layers[(string) $id] : null);
            $layer = is_string($raw) ? json_decode($raw, true) : (is_object($raw) ? json_decode(wp_json_encode($raw), true) : null);
            if (! is_array($layer)) {
                continue;
            }

            $type = isset($layer['type']) ? $layer['type'] : 'text';
            if ('image' === $type) {
                $src   = $this->pick($layer, array('img', 'src'));
                $image = $this->image_from_url($this->resolve_upload_url((string) $src, true));
                if (! $image['attachment_id'] && '' === $image['image_url']) {
                    continue;
                }
                $clean = array('type' => 'image', 'attachment_id' => $image['attachment_id'], 'image_url' => $image['image_url'], 'alt' => (string) $this->pick($layer, array('imgAlt', 'alt')));
            } elseif ('text' === $type || 'button' === $type) {
                $html = (string) $this->pick($layer, array('content', 'btnText'));
                if ('' === trim(wp_strip_all_tags($html))) {
                    continue;
                }
                $clean = array('type' => $type, 'html' => $html);
            } else {
                continue;
            }

            $width  = $this->to_number($this->pick($layer, array('width')));
            $height = $this->to_number($this->pick($layer, array('height')));
            $width  = $width > 0 ? $width : min($canvas['width'], 400);
            $height = $height > 0 ? $height : ('image' === $type ? null : 60);
            $x      = (float) $this->to_number($this->pick($layer, array('offsetX', 'offsetx')));
            $y      = (float) $this->to_number($this->pick($layer, array('offsetY', 'offsety')));
            $origin = (string) $this->pick($layer, array('origin'));
            $origin = '' !== $origin ? strtolower($origin) : 'tl';
            $box_h  = null === $height ? $width * 0.6 : $height;

            // Origin is two letters, vertical (t, m, b) then horizontal (l, c, r); offsets are from that point
            if ('r' === substr($origin, 1, 1)) {
                $x = $canvas['width'] - $width - $x;
            } elseif ('c' === substr($origin, 1, 1)) {
                $x = ($canvas['width'] - $width) / 2 + $x;
            }
            if ('b' === substr($origin, 0, 1)) {
                $y = $canvas['height'] - $box_h - $y;
            } elseif ('m' === substr($origin, 0, 1)) {
                $y = ($canvas['height'] - $box_h) / 2 + $y;
            }

            $clean['left']          = $x;
            $clean['top']           = $y;
            $clean['width']         = $width;
            $clean['height']        = $height;
            $clean['link']          = (string) $this->pick($layer, array('link'));
            $clean['new_window']    = '_blank' === $this->pick($layer, array('linkTarget', 'target'));
            $clean['animation_in']  = $this->layer_animation($layer, 'show', 'in');
            $clean['animation_out'] = $this->pick($layer, array('useHide', 'use_hide')) ? $this->layer_animation($layer, 'hide', 'out') : null;
            $layers[]               = $clean;
        }
        return $layers;
    }

    /**
     * Map a layer's show or hide effect (a name such as "left", or Master Slider's
     * "t(true,x,y,...)" transform) plus its delay and duration in milliseconds to one effect.
     *
     * @param array  $layer  Layer.
     * @param string $prefix 'show' or 'hide'.
     * @param string $kind   'in' or 'out'.
     * @return array|null
     */
    private function layer_animation($layer, $prefix, $kind)
    {
        $effect = strtolower((string) $this->pick($layer, array($prefix . 'Effect', $prefix . '_effect', $prefix . 'EffFunc')));
        $dx     = 0;
        $dy     = 0;
        if (preg_match('/^t\(\s*\w+\s*,\s*(-?[\d.]+|n)\s*,\s*(-?[\d.]+|n)/', $effect, $m)) {
            $dx = 'n' === $m[1] ? 0 : (float) $m[1];
            $dy = 'n' === $m[2] ? 0 : (float) $m[2];
        } else {
            $dx = false !== strpos($effect, 'left') ? -1 : (false !== strpos($effect, 'right') ? 1 : 0);
            $dy = false !== strpos($effect, 'top') ? -1 : (false !== strpos($effect, 'bottom') ? 1 : 0);
        }
        $scale  = false !== strpos($effect, 'front') || false !== strpos($effect, 'back') ? 0.5 : 1;
        $rotate = false !== strpos($effect, 'rotate') ? 90 : 0;
        $delay  = (float) $this->pick($layer, array($prefix . 'Delay', $prefix . '_delay'));
        $length = (float) $this->pick($layer, array($prefix . 'Duration', $prefix . '_duration'));
        $ms     = function ($value) {
            return $value > 20 ? $value / 1000 : $value;
        };

        return array(
            'effect'   => $this->effect_for_motion($kind, $dx, $dy, $scale, $rotate),
            'delay'    => $ms($delay),
            'duration' => $length > 0 ? $ms($length) : 1,
        );
    }

    /**
     * First set value among several possible keys.
     *
     * @param array    $data Data.
     * @param string[] $keys Keys to try.
     * @return mixed|null
     */
    private function pick($data, $keys)
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && '' !== $data[$key]) {
                return $data[$key];
            }
        }
        return null;
    }

    public function get_settings($source_id)
    {
        $data     = $this->get_data($source_id);
        $settings = array();

        $setting_json = null;
        if (is_object($data) && isset($data->{'MSPanel.Settings'}) && isset($data->{'MSPanel.Settings'}->{'1'})) {
            $setting_json = $data->{'MSPanel.Settings'}->{'1'};
        }
        if (null === $setting_json) {
            return $settings;
        }

        $setting = json_decode((string) $setting_json, true);
        if (! is_array($setting)) {
            return $settings;
        }

        if (isset($setting['width'])) {
            $width = (int) rtrim((string) $setting['width'], 'px');
            if ($width > 0) {
                $settings['width'] = $width;
            }
        }
        if (isset($setting['height'])) {
            $height = (int) rtrim((string) $setting['height'], 'px');
            if ($height > 0) {
                $settings['height'] = $height;
            }
        }

        return $settings;
    }
}
