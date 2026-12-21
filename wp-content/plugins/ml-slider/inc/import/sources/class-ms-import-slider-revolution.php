<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Import source: Slider Revolution.
 *
 * Reads sliders/slides from Slider Revolution's custom tables
 * (revslider_sliders / revslider_slides). Each slide is imported as an image
 * slide built from its background image (params -> bg -> image), carrying the
 * slide title as a caption and its link. Background-video slides have no Free
 * equivalent and are skipped.
 *
 * @since 3.115.0
 * @package MetaSlider
 */
class MetaSlider_Import_Slider_Revolution extends MetaSlider_Import_Source
{
    public function id()
    {
        return 'sliderrevolution';
    }

    public function label()
    {
        return __('Slider Revolution', 'ml-slider');
    }

    protected function plugin_files()
    {
        return array('revslider/revslider.php');
    }

    private function sliders_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'revslider_sliders';
    }

    private function slides_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'revslider_slides';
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
        // Real sliders only (templates have a non-empty `type`).
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name is $wpdb->prefix plus a fixed string
        $rows = $wpdb->get_results("SELECT id, title FROM {$table} WHERE `type` = '' OR `type` IS NULL ORDER BY id ASC");
        if (! is_array($rows)) {
            return array();
        }

        $out = array();
        foreach ($rows as $row) {
            $out[] = array(
                'id'    => (int) $row->id,
                'title' => $this->clean_text($row->title),
            );
        }
        return $out;
    }

    public function get_slides($source_id)
    {
        global $wpdb;
        $table = $this->slides_table();
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT id, params, layers FROM {$table} WHERE slider_id = %d ORDER BY slide_order ASC",
                absint($source_id)
            )
        );

        $slides = array();
        if (! is_array($rows)) {
            return $slides;
        }

        $canvas = $this->get_canvas($source_id);

        foreach ($rows as $row) {
            $params = json_decode((string) $row->params, true);
            $params = is_array($params) ? $params : array();
            $bg     = (isset($params['bg']) && is_array($params['bg'])) ? $params['bg'] : array();

            $url   = $this->resolve_upload_url(isset($bg['image']) ? $bg['image'] : '');
            $image = $this->image_from_url($url);

            $slides[] = array(
                'attachment_id'    => $image['attachment_id'],
                'image_url'        => $image['image_url'],
                'caption'          => $this->clean_text(isset($params['title']) ? $params['title'] : ''),
                'link'             => $this->extract_link($params),
                'new_window'       => $this->extract_link_target($params),
                'layers'           => $this->extract_layers(isset($row->layers) ? (string) $row->layers : '', $canvas),
                'background_color' => isset($bg['color']) && is_string($bg['color']) ? $bg['color'] : '',
            );
        }

        return $slides;
    }

    public function get_settings($source_id)
    {
        global $wpdb;
        $table  = $this->sliders_table();
        $params = $wpdb->get_var(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT params FROM {$table} WHERE id = %d",
                absint($source_id)
            )
        );
        $params = json_decode((string) $params, true);
        $params = is_array($params) ? $params : array();

        $settings = array();
        $width  = $this->dig_numeric($params, array(array('size', 'width', 'd'), array('layout', 'width'), array('width')));
        $height = $this->dig_numeric($params, array(array('size', 'height', 'd'), array('layout', 'height'), array('height')));
        if ($width > 0) {
            $settings['width'] = $width;
        }
        if ($height > 0) {
            $settings['height'] = $height;
        }
        return $settings;
    }

    /**
     * Turn a slide's top-level text, button and image layers into positioned layers.
     *
     * Reads Slider Revolution 6's desktop ("d") values. Layers inside rows, columns and groups are
     * positioned relative to their parent, so they are skipped.
     *
     * @param string $json   The slide's "layers" column.
     * @param array  $canvas Slider width and height.
     * @return array
     */
    private function extract_layers($json, $canvas)
    {
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return array();
        }

        $layers = array();
        foreach ($data as $layer) {
            if (! is_array($layer) || empty($layer['type'])) {
                continue;
            }
            $parent = $this->device_value($layer, array('group', 'puid'));
            if (null !== $parent && '' !== $parent && -1 !== (int) $parent) {
                continue;
            }
            if (false === $this->device_value($layer, array('visibility', 'd'))) {
                continue;
            }

            $type  = $layer['type'];
            $style = $this->idle_style($layer);
            if ('image' === $type) {
                $id    = (int) $this->device_value($layer, array('media', 'imageId'));
                $image = $id && wp_get_attachment_url($id)
                    ? array('attachment_id' => $id, 'image_url' => '')
                    : $this->image_from_url($this->resolve_upload_url((string) $this->device_value($layer, array('media', 'imageUrl'))));
                if (! $image['attachment_id'] && '' === $image['image_url']) {
                    continue;
                }
                $clean = array('type' => 'image', 'attachment_id' => $image['attachment_id'], 'image_url' => $image['image_url']);
            } elseif ('text' === $type || 'button' === $type) {
                $text = isset($layer['text']) ? (string) $layer['text'] : '';
                if ('' === trim(wp_strip_all_tags($text))) {
                    continue;
                }
                $clean = array('type' => $type, 'html' => $text, 'style' => $style);
            } else {
                continue;
            }

            $font   = isset($style['font-size']) ? (float) $style['font-size'] : 20;
            $width  = $this->rs_measure($this->device_value($layer, array('size', 'width')), $canvas['width']);
            $height = $this->rs_measure($this->device_value($layer, array('size', 'height')), $canvas['height']);
            $width  = $width > 0 ? $width : min($canvas['width'], max(100, strlen(wp_strip_all_tags(isset($clean['html']) ? $clean['html'] : '')) * $font * 0.55 + 20));
            $height = $height > 0 ? $height : ('image' === $type ? null : $font * 1.4 + 10);
            $x      = (float) $this->rs_measure($this->device_value($layer, array('position', 'x')), $canvas['width']);
            $y      = (float) $this->rs_measure($this->device_value($layer, array('position', 'y')), $canvas['height']);
            $h      = (string) $this->device_value($layer, array('position', 'horizontal'));
            $v      = (string) $this->device_value($layer, array('position', 'vertical'));

            // Offsets are measured from the aligned edge: "right" + 20 is 20px in from the right
            if ('right' === $h) {
                $x = $canvas['width'] - $width - $x;
            } elseif ('center' === $h) {
                $x = ($canvas['width'] - $width) / 2 + $x;
            }
            $box_height = null === $height ? $width * 0.6 : $height;
            if ('bottom' === $v) {
                $y = $canvas['height'] - $box_height - $y;
            } elseif ('middle' === $v || 'center' === $v) {
                $y = ($canvas['height'] - $box_height) / 2 + $y;
            }

            $clean['left']          = $x;
            $clean['top']           = $y;
            $clean['width']         = $width;
            $clean['height']        = $height;
            $clean['link']          = $this->layer_link($layer);
            $clean['new_window']    = '_blank' === $this->layer_link($layer, 'link_open_in');
            $clean['animation_in']  = $this->frame_animation($layer, 'frame_0', 'frame_1', 'in');
            $clean['animation_out'] = $this->frame_animation($layer, 'frame_999', 'frame_999', 'out');
            $layers[]               = $clean;
        }

        return $layers;
    }

    /**
     * Read a setting that may be stored per device ({"d": {"v": value}}, {"d": value}) or plain.
     *
     * @param array $layer Layer.
     * @param array $path  Keys to the setting.
     * @return mixed
     */
    private function device_value($layer, $path)
    {
        $node = $layer;
        foreach ($path as $key) {
            if (! is_array($node) || ! array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }
        if (is_array($node) && array_key_exists('d', $node)) {
            $node = $node['d'];
        }
        if (is_array($node) && array_key_exists('v', $node)) {
            $node = $node['v'];
        }
        return $node;
    }

    /**
     * Read "20px", "50%" or 20 as pixels; percentages are of $base.
     *
     * @param mixed $value Raw value.
     * @param float $base  Pixels that 100% is.
     * @return float|null Null for "auto".
     */
    private function rs_measure($value, $base)
    {
        $number = is_scalar($value) ? $this->to_number((string) $value) : null;
        if (null === $number) {
            return null;
        }
        return is_string($value) && false !== strpos($value, '%') ? $base * $number / 100 : $number;
    }

    /**
     * Read a layer's text style (color, font, background) into CSS.
     *
     * @param array $layer Layer.
     * @return array
     */
    private function idle_style($layer)
    {
        $map   = array(
            'color'           => 'color',
            'backgroundColor' => 'background-color',
            'fontFamily'      => 'font-family',
            'fontSize'        => 'font-size',
            'fontWeight'      => 'font-weight',
            'lineHeight'      => 'line-height',
            'letterSpacing'   => 'letter-spacing',
            'textAlign'       => 'text-align',
            'textTransform'   => 'text-transform',
        );
        $style = array();
        foreach ($map as $key => $property) {
            $value = $this->device_value($layer, array('idle', $key));
            if (! is_scalar($value) || '' === trim((string) $value) || in_array($value, array('inherit', 'transparent'), true)) {
                continue;
            }
            $value = trim((string) $value);
            if (in_array($property, array('font-size', 'line-height', 'letter-spacing'), true) && is_numeric($value)) {
                $value .= 'px';
            }
            if ('font-family' === $property) {
                if (! preg_match('/^[\w \-]+$/', $value)) {
                    continue;
                }
                $value = "'" . $value . "', sans-serif";
            }
            $style[$property] = $value;
        }
        return $style;
    }

    /**
     * A layer's link from its "link" action.
     *
     * @param array  $layer Layer.
     * @param string $key   'image_link' for the URL, 'link_open_in' for the target.
     * @return string
     */
    private function layer_link($layer, $key = 'image_link')
    {
        $actions = isset($layer['actions']['action']) && is_array($layer['actions']['action']) ? $layer['actions']['action'] : array();
        foreach ($actions as $action) {
            if (is_array($action) && isset($action['action']) && 'link' === $action['action'] && isset($action[$key])) {
                return (string) $action[$key];
            }
        }
        return '';
    }

    /**
     * Map a layer's timeline frames to one effect: the "from" frame's offset, scale and rotation
     * give the direction, the "timing" frame gives the delay and length (milliseconds).
     *
     * @param array  $layer  Layer.
     * @param string $from   Frame with the motion (frame_0 for in, frame_999 for out).
     * @param string $timing Frame with start and speed.
     * @param string $kind   'in' or 'out'.
     * @return array|null
     */
    private function frame_animation($layer, $from, $timing, $kind)
    {
        $frames = isset($layer['timeline']['frames']) && is_array($layer['timeline']['frames']) ? $layer['timeline']['frames'] : array();
        if (empty($frames[$from]) || empty($frames[$timing])) {
            return null;
        }
        $motion = isset($frames[$from]['transform']) && is_array($frames[$from]['transform']) ? $frames[$from]['transform'] : array();
        $read   = function ($key, $default) use ($motion) {
            $value = $this->device_value($motion, array($key));
            $value = is_scalar($value) ? $this->to_number((string) $value) : null;
            return null === $value ? $default : $value;
        };
        $start  = (float) $this->device_value($frames[$timing], array('timeline', 'start'));
        $speed  = (float) $this->device_value($frames[$timing], array('timeline', 'speed'));

        // An out frame that only ends with the slide has no exit animation of its own
        if ('out' === $kind && ! empty($frames[$timing]['timeline']['endWithSlide'])) {
            return null;
        }

        return array(
            'effect'   => $this->effect_for_motion($kind, $read('x', 0), $read('y', 0), $read('scaleX', 1), $read('rotationZ', 0)),
            'delay'    => $start / 1000,
            'duration' => $speed > 0 ? $speed / 1000 : 1,
        );
    }

    private function extract_link($params)
    {
        $link = isset($params['seo']['link']) && is_string($params['seo']['link']) ? $params['seo']['link'] : '';
        return $this->clean_link($link);
    }

    private function extract_link_target($params)
    {
        $target = isset($params['seo']['link_open_in']) ? (string) $params['seo']['link_open_in'] : '';
        return '_blank' === $target;
    }

    private function dig_numeric($params, $paths)
    {
        foreach ($paths as $path) {
            $value = $params;
            $ok    = true;
            foreach ($path as $key) {
                if (is_array($value) && isset($value[$key])) {
                    $value = $value[$key];
                } else {
                    $ok = false;
                    break;
                }
            }
            if ($ok && is_numeric($value)) {
                return (int) $value;
            }
        }
        return 0;
    }
}
