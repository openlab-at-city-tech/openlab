<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Import source: Smart Slider 3.
 *
 * Reads sliders/slides from Smart Slider 3's custom tables
 * (nextend2_smartslider3_sliders / _slides). Each slide is imported as an image
 * slide built from its background image, carrying the slide title as a caption
 * and its link. Layered content and background video have no Free equivalent.
 *
 * @since 3.115.0
 * @package MetaSlider
 */
class MetaSlider_Import_SmartSlider3 extends MetaSlider_Import_Source
{
    public function id()
    {
        return 'smartslider3';
    }

    public function label()
    {
        return __('Smart Slider 3', 'ml-slider');
    }

    protected function plugin_files()
    {
        return array('smart-slider-3/smart-slider-3.php', 'nextend-smart-slider3-pro/nextend-smart-slider3-pro.php');
    }

    private function sliders_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'nextend2_smartslider3_sliders';
    }

    private function slides_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'nextend2_smartslider3_slides';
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
        $rows = $wpdb->get_results("SELECT id, title FROM {$table} WHERE slider_status = 'published' ORDER BY ordering ASC");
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
                "SELECT id, title, description, slide, params FROM {$table} WHERE slider = %d AND published = 1 AND generator_id = 0 ORDER BY ordering ASC",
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

            $url = $this->resolve_upload_url(isset($params['backgroundImage']) ? $params['backgroundImage'] : '');
            $image = $this->image_from_url($url);

            $caption = $this->clean_text($row->title);
            if ('' === $caption) {
                $caption = $this->clean_text($row->description);
            }

            $slides[] = array(
                'attachment_id' => $image['attachment_id'],
                'image_url'     => $image['image_url'],
                'caption'       => $caption,
                'link'             => $this->extract_link($params),
                'new_window'       => $this->extract_link_target($params),
                'layers'           => $this->extract_layers((string) $row->slide, $canvas),
                'background_color' => isset($params['backgroundColor']) ? $params['backgroundColor'] : '',
            );
        }

        return $slides;
    }

    /**
     * Turn a slide's layer tree into positioned layers.
     *
     * Smart Slider 3's default "content" layout flows rows, columns and their layers like a web
     * page, so positions are estimated: each column's layers are stacked inside its share of the
     * content width and the whole block is centred vertically. Absolute layers keep their position.
     *
     * @param string $json   The slide's "slide" column.
     * @param array  $canvas Slider width and height.
     * @return array
     */
    private function extract_layers($json, $canvas)
    {
        $tree = json_decode($json, true);
        if (! is_array($tree)) {
            return array();
        }

        $layers = array();
        foreach ($tree as $node) {
            if (! is_array($node) || ! $this->is_visible($node)) {
                continue;
            }
            $type = isset($node['type']) ? $node['type'] : '';
            if ('content' === $type) {
                $max   = $this->to_number(isset($node['desktopportraitmaxwidth']) ? $node['desktopportraitmaxwidth'] : 0);
                $width = $max > 0 ? min($max, $canvas['width']) : $canvas['width'];
                $box   = array(
                    'x' => ($canvas['width'] - $width) / 2,
                    'y' => 0,
                    'w' => $width,
                    'h' => $canvas['height'],
                );
                $valign = isset($node['verticalalign']) ? $node['verticalalign'] : 'center';
                $layers = array_merge($layers, $this->layout_flow(isset($node['layers']) ? $node['layers'] : array(), $box, $valign));
            } elseif ('layer' === $type) {
                $layer = $this->absolute_layer($node, $canvas);
                if ($layer) {
                    $layers[] = $layer;
                }
            }
        }

        return $layers;
    }

    /**
     * Stack rows and loose layers inside a box, centred vertically.
     *
     * @param array  $children Rows and layers.
     * @param array  $box      x, y, w, h.
     * @param string $valign   top, center or bottom.
     * @return array
     */
    private function layout_flow($children, $box, $valign)
    {
        $blocks = array();
        $total  = 0;
        foreach ((array) $children as $child) {
            if (! is_array($child) || ! $this->is_visible($child)) {
                continue;
            }
            $block = 'row' === (isset($child['type']) ? $child['type'] : '')
                ? $this->measure_row($child, $box['w'])
                : $this->measure_column(array($child), $box['w'], array(0, 0, 0, 0));
            $blocks[] = $block;
            $total   += $block['height'];
        }

        $y = $box['y'];
        if ('bottom' === $valign) {
            $y += max(0, $box['h'] - $total);
        } elseif ('top' !== $valign) {
            $y += max(0, ($box['h'] - $total) / 2);
        }

        $layers = array();
        foreach ($blocks as $block) {
            foreach ($block['columns'] as $column) {
                $item_y = $y + $column['padding'][0] + max(0, ($block['height'] - $column['height']) / 2);
                foreach ($column['items'] as $item) {
                    $item['layer']['left']  = $box['x'] + $column['x'] + $column['padding'][3];
                    $item['layer']['top']   = $item_y;
                    $item['layer']['width'] = isset($item['width']) ? min($item['width'], $column['inner']) : $column['inner'];
                    if ('image' !== $item['layer']['type']) {
                        $item['layer']['height'] = $item['height'];
                    }
                    $layers[] = $item['layer'];
                    $item_y  += $item['height'];
                }
            }
            $y += $block['height'];
        }

        return $layers;
    }

    /**
     * Measure a row: split its width between its columns ("2/5" style widths).
     *
     * @param array $row   Row node.
     * @param float $width Width available.
     * @return array{height:float,columns:array}
     */
    private function measure_row($row, $width)
    {
        $cols = array();
        foreach ((array) (isset($row['cols']) ? $row['cols'] : array()) as $col) {
            if (is_array($col) && $this->is_visible($col)) {
                $cols[] = $col;
            }
        }
        if (empty($cols)) {
            return array('height' => 0, 'columns' => array());
        }

        $fractions = array();
        foreach ($cols as $col) {
            $fraction = 1 / count($cols);
            if (isset($col['colwidth']) && preg_match('#^(\d+)/(\d+)$#', (string) $col['colwidth'], $m) && (int) $m[2] > 0) {
                $fraction = (int) $m[1] / (int) $m[2];
            }
            $fractions[] = $fraction;
        }
        $sum = array_sum($fractions) > 0 ? array_sum($fractions) : 1;

        $columns = array();
        $x       = 0;
        $height  = 0;
        foreach ($cols as $i => $col) {
            $col_width = $width * $fractions[$i] / $sum;
            $padding   = $this->box_sides(isset($col['desktopportraitpadding']) ? $col['desktopportraitpadding'] : '');
            $column    = $this->measure_column(isset($col['layers']) ? $col['layers'] : array(), $col_width, $padding);
            $column    = $column['columns'][0];
            $column['x'] = $x;
            $columns[]   = $column;
            $height      = max($height, $column['height']);
            $x          += $col_width;
        }

        return array('height' => $height, 'columns' => $columns);
    }

    /**
     * Measure a column of stacked layers.
     *
     * @param array $nodes   Layer nodes.
     * @param float $width   Column width.
     * @param array $padding Top, right, bottom, left in pixels.
     * @return array{height:float,columns:array}
     */
    private function measure_column($nodes, $width, $padding)
    {
        $inner  = max(1, $width - $padding[1] - $padding[3]);
        $items  = array();
        $height = $padding[0] + $padding[2];
        foreach ((array) $nodes as $node) {
            if (! is_array($node) || ! $this->is_visible($node)) {
                continue;
            }
            $layer = $this->item_layer($node, $inner);
            if (! $layer) {
                continue;
            }
            $items[] = $layer;
            $height += $layer['height'];
        }

        return array(
            'height'  => $height,
            'columns' => array(array(
                'x'       => 0,
                'inner'   => $inner,
                'padding' => $padding,
                'height'  => $height,
                'items'   => $items,
            )),
        );
    }

    /**
     * A layer that keeps its own position (Smart Slider 3's "absolute" layers).
     *
     * @param array $node   Layer node.
     * @param array $canvas Slider width and height.
     * @return array|null
     */
    private function absolute_layer($node, $canvas)
    {
        $width  = $this->to_number(isset($node['desktopportraitwidth']) ? $node['desktopportraitwidth'] : null);
        $width  = $width > 0 ? $width : min(400, $canvas['width']);
        $item   = $this->item_layer($node, $width);
        if (! $item) {
            return null;
        }
        $height = $this->to_number(isset($node['desktopportraitheight']) ? $node['desktopportraitheight'] : null);
        $height = $height > 0 ? $height : $item['height'];
        $left   = (float) $this->to_number(isset($node['desktopportraitleft']) ? $node['desktopportraitleft'] : 0);
        $top    = (float) $this->to_number(isset($node['desktopportraittop']) ? $node['desktopportraittop'] : 0);
        $align  = isset($node['desktopportraitalign']) ? $node['desktopportraitalign'] : 'center';
        $valign = isset($node['desktopportraitvalign']) ? $node['desktopportraitvalign'] : 'middle';

        // Offsets are measured from the aligned position, e.g. "center" + 20 is 20px right of centre
        $x = 'left' === $align ? $left : ('right' === $align ? $canvas['width'] - $width + $left : ($canvas['width'] - $width) / 2 + $left);
        $y = 'top' === $valign ? $top : ('bottom' === $valign ? $canvas['height'] - $height + $top : ($canvas['height'] - $height) / 2 + $top);

        $layer           = $item['layer'];
        $layer['left']   = $x;
        $layer['top']    = $y;
        $layer['width']  = $width;
        $layer['height'] = 'image' === $layer['type'] ? null : $height;

        $animations = isset($node['animations']) && is_array($node['animations']) ? $node['animations'] : array();
        $layer['animation_in']  = $this->animation(isset($animations['in']) ? $animations['in'] : array(), 'in', 0);
        $layer['animation_out'] = $this->animation(isset($animations['out']) ? $animations['out'] : array(), 'out', 0);

        return $layer;
    }

    /**
     * Map Smart Slider 3's animation steps (x, y, scale, rotation per step) to one effect.
     *
     * @param array  $steps Animation steps.
     * @param string $kind  'in' or 'out'.
     * @param float  $start Seconds the layer's animation starts after the slide.
     * @return array|null
     */
    private function animation($steps, $kind, $start)
    {
        if (empty($steps) || ! is_array($steps)) {
            return null;
        }
        $first    = reset($steps);
        $first    = is_array($first) ? $first : array();
        $duration = 0;
        $delay    = $start;
        foreach ($steps as $step) {
            $duration += isset($step['duration']) ? (float) $step['duration'] : 0;
            $delay    += isset($step['delay']) ? (float) $step['delay'] : 0;
        }

        return array(
            'effect'   => $this->effect_for_motion(
                $kind,
                isset($first['x']) ? (float) $first['x'] : 0,
                isset($first['y']) ? (float) $first['y'] : 0,
                isset($first['scaleX']) ? (float) $first['scaleX'] : 1,
                isset($first['rotationZ']) ? (float) $first['rotationZ'] : 0
            ),
            'delay'    => $delay,
            'duration' => $duration > 0 ? $duration : 1,
        );
    }

    /**
     * Turn one layer node (heading, text, button or image) into a layer and estimate its height.
     *
     * @param array $node  Layer node.
     * @param float $width Width it will have.
     * @return array{layer:array,height:float}|null
     */
    private function item_layer($node, $width)
    {
        $item   = isset($node['item']) && is_array($node['item']) ? $node['item'] : array();
        $type   = isset($item['type']) ? $item['type'] : '';
        $values = isset($item['values']) && is_array($item['values']) ? $item['values'] : array();
        $font   = $this->font_style(isset($values['font']) ? $values['font'] : '');
        $size   = isset($font['font-size']) ? (float) $font['font-size'] : 16;
        $line   = isset($font['line-height']) ? (float) $font['line-height'] : 1.5;

        switch ($type) {
            case 'heading':
            case 'text':
                $text = 'heading' === $type ? (isset($values['heading']) ? $values['heading'] : '') : (isset($values['content']) ? $values['content'] : '');
                $html = 'heading' === $type ? esc_html($text) : (string) $text;
                if ('' === trim(wp_strip_all_tags($html))) {
                    return null;
                }
                return array(
                    'layer'  => array(
                        'type'  => 'text',
                        'html'  => $html,
                        'link'  => isset($values['href']) ? $values['href'] : '',
                        'style' => $font,
                    ),
                    'height' => $this->text_height(wp_strip_all_tags($html), $width, $size, $line),
                );

            case 'button':
                $label = isset($values['content']) ? (string) $values['content'] : '';
                if ('' === trim($label)) {
                    return null;
                }
                $box   = $this->button_style(isset($values['style']) ? $values['style'] : '');
                $pad   = isset($box['padding']) ? $this->box_sides($box['padding'], $size) : array(0, 0, 0, 0);
                return array(
                    'layer'  => array(
                        'type'       => 'button',
                        'html'       => esc_html($label),
                        'link'       => isset($values['href']) ? $values['href'] : '',
                        'new_window' => isset($values['href-target']) && '_blank' === $values['href-target'],
                        'style'      => array_merge($font, $box),
                    ),
                    'height' => $size * $line + $pad[0] + $pad[2] + 10,
                    'width'  => strlen($label) * $size * 0.65 + $pad[1] + $pad[3] + 4,
                );

            case 'image':
                $url   = $this->resolve_upload_url(isset($values['image']) ? $values['image'] : '');
                $image = $this->image_from_url($url);
                if (! $image['attachment_id'] && '' === $image['image_url']) {
                    return null;
                }
                $height = $width * 0.6;
                if ($image['attachment_id']) {
                    $meta = wp_get_attachment_metadata($image['attachment_id']);
                    if (! empty($meta['width']) && ! empty($meta['height'])) {
                        $height = $width * $meta['height'] / $meta['width'];
                    }
                }
                return array(
                    'layer'  => array(
                        'type'          => 'image',
                        'attachment_id' => $image['attachment_id'],
                        'image_url'     => $image['image_url'],
                        'alt'           => isset($values['alt']) ? $values['alt'] : '',
                        'link'          => isset($values['href']) ? $values['href'] : '',
                    ),
                    'height' => $height,
                );
        }

        return null;
    }

    /**
     * Read a font setting (JSON with a "data" list) into CSS.
     *
     * @param string $json Font setting.
     * @return array CSS property => value; font-size and line-height are plain numbers for measuring.
     */
    private function font_style($json)
    {
        $data = json_decode((string) $json, true);
        $font = isset($data['data'][0]) && is_array($data['data'][0]) ? $data['data'][0] : array();

        $style = array();
        if (! empty($font['color'])) {
            $style['color'] = $this->clean_color($font['color']);
        }
        $size = $this->to_number(isset($font['size']) ? $font['size'] : null);
        if ($size > 0) {
            $style['font-size'] = $size . 'px';
        }
        if (! empty($font['afont'])) {
            $family = trim(explode(',', (string) $font['afont'])[0]);
            if (preg_match('/^[\w \-]+$/', $family)) {
                $style['font-family'] = "'" . $family . "', sans-serif";
            }
        }
        if (isset($font['lineheight']) && is_numeric($font['lineheight'])) {
            $style['line-height'] = (float) $font['lineheight'];
        }
        if (isset($font['weight'])) {
            // 1 and 0 are the old bold and normal switch; anything else is a weight number
            $weight = (int) $font['weight'];
            $style['font-weight'] = 1 === $weight ? 'bold' : (0 === $weight ? 'normal' : (string) $weight);
        }
        if (! empty($font['italic'])) {
            $style['font-style'] = 'italic';
        }
        if (! empty($font['align']) && in_array($font['align'], array('left', 'center', 'right', 'justify'), true)) {
            $style['text-align'] = $font['align'];
        }
        if (! empty($font['letterspacing']) && 'normal' !== $font['letterspacing']) {
            $style['letter-spacing'] = (string) $font['letterspacing'];
        }
        if (! empty($font['texttransform']) && 'none' !== $font['texttransform']) {
            $style['text-transform'] = (string) $font['texttransform'];
        }

        return array_filter($style, 'strlen');
    }

    /**
     * Read a button's style setting (background, padding, rounded corners) into CSS.
     *
     * @param string $json Style setting.
     * @return array
     */
    private function button_style($json)
    {
        $data  = json_decode((string) $json, true);
        $box   = isset($data['data'][0]) && is_array($data['data'][0]) ? $data['data'][0] : array();
        $style = array();
        if (! empty($box['backgroundcolor'])) {
            $style['background-color'] = $this->clean_color($box['backgroundcolor']);
        }
        if (! empty($box['padding'])) {
            $parts = explode('|*|', (string) $box['padding']);
            $unit  = isset($parts[4]) && in_array($parts[4], array('px', 'em', '%'), true) ? $parts[4] : 'px';
            $style['padding'] = implode(' ', array_map(function ($v) use ($unit) {
                return (float) $v . $unit;
            }, array_slice(array_pad($parts, 4, 0), 0, 4)));
        }
        if (isset($box['borderradius']) && is_numeric($box['borderradius'])) {
            $style['border-radius'] = (float) $box['borderradius'] . 'px';
        }
        return array_filter($style, 'strlen');
    }

    /**
     * Read "10|*|10|*|10|*|10|*|px" or "1em 2em 1em 2em" into top, right, bottom, left pixels.
     *
     * @param string $value     Padding setting.
     * @param float  $font_size Font size for em values.
     * @return float[]
     */
    private function box_sides($value, $font_size = 16)
    {
        $value = (string) $value;
        $parts = false !== strpos($value, '|*|') ? explode('|*|', $value) : preg_split('/\s+/', trim($value));
        $unit  = 'px';
        if (false !== strpos($value, '|*|') && isset($parts[4])) {
            $unit = $parts[4];
        }
        $sides = array();
        for ($i = 0; $i < 4; $i++) {
            $raw     = isset($parts[$i]) ? $parts[$i] : 0;
            $number  = (float) $this->to_number($raw);
            $is_em   = 'em' === $unit || false !== strpos((string) $raw, 'em');
            $sides[] = $is_em ? $number * $font_size : $number;
        }
        return $sides;
    }

    /**
     * Rough height of wrapped text: about half an em per character.
     *
     * @param string $text  Plain text.
     * @param float  $width Box width.
     * @param float  $size  Font size in pixels.
     * @param float  $line  Line height.
     * @return float
     */
    private function text_height($text, $width, $size, $line)
    {
        $per_line = max(1, floor($width / max(1, $size * 0.5)));
        $lines    = max(1, ceil(strlen(trim($text)) / $per_line));
        return $lines * $size * $line + 10;
    }

    /**
     * Whether a node shows on desktop.
     *
     * @param array $node Layer, row or column node.
     * @return bool
     */
    private function is_visible($node)
    {
        return ! isset($node['desktopportrait']) || ! empty($node['desktopportrait']);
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
        $width  = $this->first_numeric($params, array('width', 'sliderWidth', 'desktopportraitwidth'));
        $height = $this->first_numeric($params, array('height', 'sliderHeight', 'desktopportraitheight'));
        if ($width > 0) {
            $settings['width'] = $width;
        }
        if ($height > 0) {
            $settings['height'] = $height;
        }
        return $settings;
    }

    private function extract_link($params)
    {
        $href = '';
        if (isset($params['href']) && is_string($params['href'])) {
            $href = trim($params['href']);
        } elseif (isset($params['link']) && is_string($params['link'])) {
            $href = trim($params['link']);
        }
        if (false !== strpos($href, '|*|')) {
            $parts = explode('|*|', $href);
            $href  = isset($parts[0]) ? trim($parts[0]) : '';
        }
        return $this->clean_link($href);
    }

    private function extract_link_target($params)
    {
        $raw = isset($params['href']) && is_string($params['href']) ? $params['href'] : '';
        if (false !== strpos($raw, '|*|')) {
            $parts  = explode('|*|', $raw);
            $target = isset($parts[1]) ? trim($parts[1]) : '';
            return '_blank' === $target;
        }
        return ! empty($params['href-target']) && '_blank' === $params['href-target'];
    }

    private function first_numeric($params, $keys)
    {
        foreach ($keys as $key) {
            if (isset($params[$key]) && is_numeric($params[$key])) {
                return (int) $params[$key];
            }
        }
        return 0;
    }
}
