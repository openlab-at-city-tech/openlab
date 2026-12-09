<?php

if (! defined('ABSPATH')) {
    die('No direct access.');
}

/**
 * Base class for an "Import from another plugin" source.
 *
 * A source reads slideshows/sliders created by a third-party plugin (Smart
 * Slider 3, Slider Revolution, Master Slider, WP Carousel, Depicter) directly
 * from the database and turns each one into MetaSlider's import-format array,
 * which is then handed to MetaSlider_Slideshows::import().
 *
 * Subclasses implement the source-specific reading; this base handles the
 * conversion to MetaSlider's import format and the shared helpers.
 *
 * @since 3.115.0
 * @package MetaSlider
 */
abstract class MetaSlider_Import_Source
{
    /**
     * Entrance effects a layer can use, the same list as Pro's Layer Editor.
     */
    const EFFECTS_IN = array(
        'flash', 'bounce', 'shake', 'tada', 'swing', 'wobble', 'wiggle', 'pulse', 'flip', 'flipInX',
        'flipInY', 'fadeIn', 'fadeInUp', 'fadeInDown', 'fadeInLeft', 'fadeInRight', 'fadeInUpBig',
        'fadeInDownBig', 'fadeInLeftBig', 'fadeInRightBig', 'bounceIn', 'bounceInDown', 'bounceInUp',
        'bounceInLeft', 'bounceInRight', 'rotateIn', 'rotateInDownLeft', 'rotateInDownRight',
        'rotateInUpLeft', 'rotateInUpRight', 'lightSpeedIn', 'hinge', 'rollIn',
    );

    /**
     * Exit effects a layer can use, the same list as Pro's Layer Editor.
     */
    const EFFECTS_OUT = array(
        'flash', 'bounce', 'shake', 'tada', 'swing', 'wobble', 'wiggle', 'pulse', 'flip', 'rollOut',
        'lightSpeedOut', 'rotateOut', 'rotateOutDownLeft', 'rotateOutDownRight', 'rotateOutUpLeft',
        'rotateOutUpRight', 'bounceOut', 'bounceOutDown', 'bounceOutUp', 'bounceOutLeft', 'bounceOutRight',
        'flipOutY', 'flipOutX', 'fadeOut', 'fadeOutUp', 'fadeOutDown', 'fadeOutLeft', 'fadeOutRight',
        'fadeOutUpBig', 'fadeOutDownBig', 'fadeOutLeftBig', 'fadeOutRightBig', 'hinge',
    );

    /**
     * CSS properties a layer's style may set.
     */
    const LAYER_STYLES = array(
        'color', 'background-color', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height',
        'letter-spacing', 'text-align', 'text-transform', 'text-decoration', 'padding', 'border-radius',
        'border', 'opacity',
    );
    /**
     * Stable identifier for this source (used in requests and keys).
     *
     * @return string
     */
    abstract public function id();

    /**
     * Human-readable source name shown in the UI.
     *
     * @return string
     */
    abstract public function label();

    /**
     * Whether this source's data is present on the site.
     *
     * @return bool
     */
    abstract public function detect();

    /**
     * Plugin files (folder/file.php) of the plugin that owns this data, free and paid editions.
     *
     * @return string[]
     */
    abstract protected function plugin_files();

    /**
     * Whether the plugin that owns this data is installed, active or not.
     *
     * @return bool
     */
    public function is_installed()
    {
        foreach ($this->plugin_files() as $file) {
            if (file_exists(trailingslashit(WP_PLUGIN_DIR) . $file)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the plugin that owns this data is active.
     *
     * @return bool
     */
    public function is_active()
    {
        if (! function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach ($this->plugin_files() as $file) {
            if (is_plugin_active($file)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Message shown when the owning plugin is not active.
     *
     * @return string
     */
    public function inactive_message()
    {
        return sprintf(
            /* translators: %s: name of another slider plugin, e.g. "Smart Slider 3" */
            __('%s is not active. Activate it to import its slideshows.', 'ml-slider'),
            $this->label()
        );
    }

    /**
     * List the source's slideshows, without slide counts.
     *
     * @return array<int,array{id:int|string,title:string}>
     */
    abstract protected function get_slideshow_rows();

    /**
     * List the source's slideshows with how many slides each will import.
     *
     * @return array<int,array{id:int|string,title:string,count:int,layers:int}> "layers" counts slides that have layers.
     */
    public function get_slideshows()
    {
        $out = array();
        foreach ($this->get_slideshow_rows() as $row) {
            $row['count']  = 0;
            $row['layers'] = 0;
            foreach ($this->get_slides($row['id']) as $slide) {
                $row['count']  += $this->slide_is_importable($slide) ? 1 : 0;
                $row['layers'] += empty($slide['layers']) ? 0 : 1;
            }
            $out[] = $row;
        }
        return $out;
    }

    /**
     * Whether the source has at least one slideshow, without reading its slides.
     *
     * @return bool
     */
    public function has_slideshows()
    {
        return array() !== $this->get_slideshow_rows();
    }

    /**
     * Read the slides for one source slideshow, normalised to a common shape.
     *
     * Each returned slide is:
     *   array(
     *     'attachment_id'    => int    // existing media library ID (preferred), or 0
     *     'image_url'        => string // URL to sideload when no attachment_id
     *     'caption'          => string
     *     'link'             => string
     *     'new_window'       => bool
     *     'layers'           => array  // optional, see normalize_layer()
     *     'background_color' => string // optional, for slides with layers but no image
     *   )
     *
     * @param int|string $source_id Source slideshow identifier.
     * @return array<int,array<string,mixed>>
     */
    abstract public function get_slides($source_id);

    /**
     * Whether something (MetaSlider Slideshow Pro) turns imported layers into layer slides.
     *
     * @return bool
     */
    public static function layers_supported()
    {
        return (bool) has_filter('metaslider_import_slide');
    }

    /**
     * Whether any slide of a source slideshow has layers.
     *
     * @param int|string $source_id Source slideshow identifier.
     * @return bool
     */
    public function has_layers($source_id)
    {
        foreach ($this->get_slides($source_id) as $slide) {
            if (! empty($slide['layers'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Why slideshows with layers can't be imported yet: Pro is missing, or too old to import layers.
     *
     * @return string
     */
    public static function layers_message()
    {
        return metaslider_pro_is_active()
            ? __('This slideshow has layers. Update MetaSlider Slideshow Pro to import it.', 'ml-slider')
            : __('This slideshow has layers. You need MetaSlider Slideshow Pro to import it.', 'ml-slider');
    }

    /**
     * Count the slides that will actually import (those with a usable image).
     *
     * Mirrors the imageless-slide skip in build(), so the number shown in the
     * admin list matches what the import produces.
     *
     * @param int|string $source_id Source slideshow identifier.
     * @return int
     */
    public function importable_count($source_id)
    {
        $count = 0;
        foreach ($this->get_slides($source_id) as $slide) {
            if ($this->slide_is_importable($slide)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Whether a normalised slide will import: it has an image, or layers that Pro can rebuild.
     *
     * @param array $slide Slide from get_slides().
     * @return bool
     */
    protected function slide_is_importable($slide)
    {
        if (! empty($slide['attachment_id']) || ! empty($slide['image_url'])) {
            return true;
        }
        return ! empty($slide['layers']) && self::layers_supported();
    }

    /**
     * Optional per-slideshow MetaSlider settings overrides (width/height/etc).
     *
     * @param int|string $source_id Source slideshow identifier.
     * @return array<string,mixed>
     */
    public function get_settings($source_id)
    {
        return array();
    }

    /**
     * Build the MetaSlider import-format array for one source slideshow.
     *
     * @param int|string $source_id Source slideshow identifier.
     * @param string     $title     Destination slideshow title.
     * @return array<string,mixed>|WP_Error Import array, or WP_Error if nothing importable.
     */
    public function build($source_id, $title)
    {
        $slides = $this->get_slides($source_id);
        $import_slides = array();
        $order = 0;
        $with_layers = self::layers_supported();
        $canvas      = $with_layers ? $this->get_canvas($source_id) : array();

        foreach ($slides as $slide) {
            $attachment_id = isset($slide['attachment_id']) ? absint($slide['attachment_id']) : 0;
            $image_url     = isset($slide['image_url']) ? trim((string) $slide['image_url']) : '';
            $layers        = array();
            if ($with_layers && ! empty($slide['layers']) && is_array($slide['layers'])) {
                $layers = array_values(array_filter(array_map(array($this, 'normalize_layer'), $slide['layers'])));
            }

            // Without Pro every slide is an image slide, so skip ones with no image (e.g. video-only)
            if (! $attachment_id && '' === $image_url && empty($layers)) {
                continue;
            }

            $meta = array('ml-slider_type' => 'image');

            if ($attachment_id) {
                // Reuse the existing attachment instead of re-importing it.
                $meta['_thumbnail_id'] = $attachment_id;
            }

            $link = isset($slide['link']) ? esc_url_raw((string) $slide['link']) : '';
            if ('' !== $link) {
                $meta['ml-slider_url'] = $link;
                if (! empty($slide['new_window'])) {
                    $meta['ml-slider_new_window'] = 'on';
                }
            }

            $import_slide = array(
                'order'        => $order,
                'post_excerpt' => isset($slide['caption']) ? wp_kses_post((string) $slide['caption']) : '',
                'meta'         => $meta,
            );

            // Only set image_url when we need import() to sideload a remote/local URL.
            if (! $attachment_id && '' !== $image_url) {
                $import_slide['image_url'] = esc_url_raw($image_url);
            }

            // Read by the metaslider_import_slide filter, then removed before import()
            if (! empty($layers)) {
                $import_slide['layers']           = $layers;
                $import_slide['canvas']           = $canvas;
                $import_slide['background_color'] = isset($slide['background_color']) ? $this->clean_color($slide['background_color']) : '';
            }

            $import_slides[] = $import_slide;
            $order++;
        }

        if (empty($import_slides)) {
            return new WP_Error(
                'metaslider_import_empty',
                __('No importable image slides were found in this slideshow.', 'ml-slider')
            );
        }

        return array(
            'title' => $title,
            'meta'  => array(
                // Serialized so import() keeps value types such as booleans
                'ml-slider_settings' => maybe_serialize($this->make_settings($title, $source_id)),
            ),
            'slides' => $import_slides,
        );
    }

    /**
     * Size of the source slideshow's design area, in pixels. Layer positions are relative to it.
     *
     * @param int|string $source_id Source slideshow identifier.
     * @return array{width:int,height:int}
     */
    public function get_canvas($source_id)
    {
        $settings = $this->make_settings('', $source_id);

        return array(
            'width'  => max(1, (int) $settings['width']),
            'height' => max(1, (int) $settings['height']),
        );
    }

    /**
     * Check and clean one layer from a reader.
     *
     * A layer is:
     *   array(
     *     'type'          => 'text'|'button'|'image',
     *     'html'          => string        // text and button content
     *     'image_url'     => string        // image layers: URL to download when no attachment_id
     *     'attachment_id' => int           // image layers: existing media library ID
     *     'alt'           => string
     *     'link'          => string
     *     'new_window'    => bool
     *     'left', 'top'   => float         // pixels from the canvas's top left corner
     *     'width'         => float|null    // pixels, null for auto
     *     'height'        => float|null    // pixels, null for auto
     *     'style'         => array         // CSS property => value, see LAYER_STYLES
     *     'animation_in'  => array|null    // effect (EFFECTS_IN), delay and duration in seconds from slide start
     *     'animation_out' => array|null    // effect (EFFECTS_OUT), delay and duration in seconds from slide start
     *   )
     *
     * @param mixed $layer Raw layer.
     * @return array|null Clean layer, or null when it has nothing to show.
     */
    protected function normalize_layer($layer)
    {
        if (! is_array($layer) || empty($layer['type']) || ! in_array($layer['type'], array('text', 'button', 'image'), true)) {
            return null;
        }

        $clean = array(
            'type'          => $layer['type'],
            'html'          => '',
            'image_url'     => '',
            'attachment_id' => 0,
            'alt'           => isset($layer['alt']) ? $this->clean_text($layer['alt']) : '',
            'link'          => isset($layer['link']) ? $this->clean_link($layer['link']) : '',
            'new_window'    => ! empty($layer['new_window']),
            'left'          => isset($layer['left']) ? round((float) $layer['left'], 2) : 0,
            'top'           => isset($layer['top']) ? round((float) $layer['top'], 2) : 0,
            'width'         => isset($layer['width']) && (float) $layer['width'] > 0 ? round((float) $layer['width'], 2) : null,
            'height'        => isset($layer['height']) && (float) $layer['height'] > 0 ? round((float) $layer['height'], 2) : null,
            'style'         => array(),
            'animation_in'  => $this->clean_animation(isset($layer['animation_in']) ? $layer['animation_in'] : null, self::EFFECTS_IN),
            'animation_out' => $this->clean_animation(isset($layer['animation_out']) ? $layer['animation_out'] : null, self::EFFECTS_OUT),
        );

        if ('image' === $clean['type']) {
            $clean['attachment_id'] = isset($layer['attachment_id']) ? absint($layer['attachment_id']) : 0;
            $clean['image_url']     = isset($layer['image_url']) ? esc_url_raw((string) $layer['image_url']) : '';
            if (! $clean['attachment_id'] && '' === $clean['image_url']) {
                return null;
            }
        } else {
            $clean['html'] = isset($layer['html']) ? trim(wp_kses_post((string) $layer['html'])) : '';
            if ('' === wp_strip_all_tags($clean['html'])) {
                return null;
            }
        }

        if (isset($layer['style']) && is_array($layer['style'])) {
            foreach ($layer['style'] as $property => $value) {
                $property = strtolower((string) $property);
                if (! in_array($property, self::LAYER_STYLES, true) || ! is_scalar($value) || '' === trim((string) $value)) {
                    continue;
                }
                // safecss_filter_attr() rejects rgba(), so colors use the stricter clean_color() instead
                if (in_array($property, array('color', 'background-color'), true)) {
                    $color = $this->clean_color($value);
                    if ('' !== $color) {
                        $clean['style'][$property] = $color;
                    }
                    continue;
                }
                $css = safecss_filter_attr($property . ': ' . trim((string) $value));
                if ('' !== $css) {
                    $clean['style'][$property] = trim(substr($css, strlen($property) + 1));
                }
            }
        }

        return $clean;
    }

    /**
     * Check one layer animation.
     *
     * @param mixed    $animation Raw animation: effect, delay, duration.
     * @param string[] $effects   Allowed effect names.
     * @return array|null
     */
    protected function clean_animation($animation, $effects)
    {
        if (! is_array($animation) || empty($animation['effect']) || ! in_array($animation['effect'], $effects, true)) {
            return null;
        }

        return array(
            'effect'   => $animation['effect'],
            'delay'    => isset($animation['delay']) ? max(0, round((float) $animation['delay'], 2)) : 0,
            'duration' => isset($animation['duration']) && (float) $animation['duration'] > 0 ? round((float) $animation['duration'], 2) : 1,
        );
    }

    /**
     * Pick the closest entrance or exit effect for a movement.
     *
     * @param string $kind   'in' or 'out'.
     * @param float  $dx     Horizontal offset the layer moves from (in) or to (out); negative is left.
     * @param float  $dy     Vertical offset; negative is up.
     * @param float  $scale  Starting (in) or ending (out) scale, 1 for none.
     * @param float  $rotate Starting (in) or ending (out) rotation in degrees.
     * @return string
     */
    protected function effect_for_motion($kind, $dx = 0, $dy = 0, $scale = 1, $rotate = 0)
    {
        $in = 'in' === $kind;

        if (abs((float) $rotate) > 0.01) {
            return $in ? 'rotateIn' : 'rotateOut';
        }
        if (abs((float) $dx) >= abs((float) $dy) && abs((float) $dx) > 0.01) {
            return $in ? ($dx < 0 ? 'fadeInLeft' : 'fadeInRight') : ($dx < 0 ? 'fadeOutLeft' : 'fadeOutRight');
        }
        if (abs((float) $dy) > 0.01) {
            return $in ? ($dy < 0 ? 'fadeInDown' : 'fadeInUp') : ($dy < 0 ? 'fadeOutUp' : 'fadeOutDown');
        }
        if (abs((float) $scale - 1) > 0.01) {
            return $in ? 'bounceIn' : 'bounceOut';
        }
        return $in ? 'fadeIn' : 'fadeOut';
    }

    /**
     * Turn a color value from a reader into CSS: "#rgb", "#rrggbb", "rrggbbaa" (Smart Slider 3) or rgb()/rgba().
     *
     * @param mixed $value Raw color.
     * @return string CSS color, or '' when unusable.
     */
    protected function clean_color($value)
    {
        $value = trim((string) $value);
        if ('' === $value) {
            return '';
        }

        $hex = ltrim($value, '#');
        if (preg_match('/^[0-9a-f]{8}$/i', $hex)) {
            $alpha = round(hexdec(substr($hex, 6, 2)) / 255, 3);
            if ($alpha <= 0) {
                return '';
            }
            return sprintf('rgba(%d, %d, %d, %s)', hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), $alpha);
        }
        if (preg_match('/^([0-9a-f]{3}|[0-9a-f]{6})$/i', $hex)) {
            return '#' . strtolower($hex);
        }
        if (preg_match('/^rgba?\(\s*[\d.]+\s*,\s*[\d.]+\s*,\s*[\d.]+\s*(,\s*[\d.]+\s*)?\)$/i', $value)) {
            return $value;
        }
        return '';
    }

    /**
     * Read a number from values such as 36, "36px", "36||px" or array('value' => 36).
     *
     * @param mixed $value Raw value.
     * @return float|null Null when there is no number (e.g. "auto").
     */
    protected function to_number($value)
    {
        if (is_array($value)) {
            $value = isset($value['value']) ? $value['value'] : (isset($value['v']) ? $value['v'] : null);
        } elseif (is_object($value)) {
            $value = isset($value->value) ? $value->value : (isset($value->v) ? $value->v : null);
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value) && preg_match('/^\s*(-?[\d.]+)/', $value, $m)) {
            return (float) $m[1];
        }
        return null;
    }

    /**
     * Merge MetaSlider's default settings with this source's overrides.
     *
     * @param string     $title     Slideshow title.
     * @param int|string $source_id Source slideshow identifier.
     * @return array<string,mixed>
     */
    protected function make_settings($title, $source_id)
    {
        $defaults = class_exists('MetaSlider_Slideshow_Settings')
            ? MetaSlider_Slideshow_Settings::defaults()
            : array('width' => 700, 'height' => 300);

        $settings = array_merge($defaults, $this->get_settings($source_id));
        $settings['title'] = $title;

        return $settings;
    }

    /**
     * Resolve a possibly-relative media reference to an absolute URL.
     *
     * Absolute URLs are returned as-is; site-relative paths resolve against the
     * home URL; everything else resolves against the uploads base URL.
     *
     * @param string $value        Raw media reference.
     * @param bool   $slash_uploads Treat a leading "/" as relative to the uploads folder, not the site root.
     * @return string Absolute URL, or '' when unresolvable.
     */
    protected function resolve_upload_url($value, $slash_uploads = false)
    {
        $value = is_string($value) ? trim($value) : '';
        if ('' === $value) {
            return '';
        }

        // Ignore unresolved template tokens.
        if (false !== strpos($value, '{{') || false !== strpos($value, '}}')) {
            return '';
        }

        // Strip a leading placeholder token such as $ss$/ or $upload$/.
        if (preg_match('/^\$[^$]+\$\/?(.*)$/', $value, $m)) {
            $value = $m[1];
        }

        if (false !== strpos($value, '://')) {
            return $this->encode_url_path($value);
        }

        $uploads  = wp_get_upload_dir();
        $base_url = isset($uploads['baseurl']) ? trailingslashit($uploads['baseurl']) : trailingslashit(content_url('uploads'));

        // A path that already names the uploads folder is site-relative either way
        $uploads_path = (string) wp_parse_url($base_url, PHP_URL_PATH);
        $in_uploads   = '' !== $uploads_path && 0 === strpos($value, $uploads_path);

        if ('' !== $value && '/' === $value[0] && (! $slash_uploads || $in_uploads)) {
            return $this->join_url_path(home_url(), $value);
        }

        return $this->join_url_path($base_url, $value);
    }

    /**
     * Join a base URL and stored media path, encoding each path segment.
     *
     * Third-party slider tables often store filesystem-ish values rather than
     * browser-ready URLs, so encode path segments before handing URLs to import().
     *
     * @param string $base_url Base URL.
     * @param string $path     Relative media path.
     * @return string Encoded URL.
     */
    protected function join_url_path($base_url, $path)
    {
        $segments = array_filter(explode('/', str_replace('\\', '/', (string) $path)), 'strlen');
        $segments = array_map(
            function ($segment) {
                return rawurlencode(rawurldecode($segment));
            },
            $segments
        );

        return trailingslashit($base_url) . implode('/', $segments);
    }

    /**
     * Encode the path part of an absolute URL without changing query/fragment.
     *
     * @param string $url Absolute URL.
     * @return string Encoded URL.
     */
    protected function encode_url_path($url)
    {
        $parts = wp_parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return $url;
        }

        $base = $parts['scheme'] . '://' . $parts['host'];
        if (! empty($parts['port'])) {
            $base .= ':' . (int) $parts['port'];
        }

        $encoded = $this->join_url_path($base, isset($parts['path']) ? $parts['path'] : '');
        if (isset($parts['query'])) {
            $encoded .= '?' . $parts['query'];
        }
        if (isset($parts['fragment'])) {
            $encoded .= '#' . $parts['fragment'];
        }

        return $encoded;
    }

    /**
     * Prefer an existing attachment for a URL to avoid duplicate media entries.
     *
     * Returns a normalised slide image pair: ['attachment_id' => int, 'image_url' => string].
     * When the URL already maps to a media-library item, image_url is left blank
     * so import() reuses the attachment instead of sideloading a copy.
     *
     * @param string $url Absolute image URL.
     * @return array{attachment_id:int,image_url:string}
     */
    protected function image_from_url($url)
    {
        $url = trim((string) $url);
        if ('' === $url) {
            return array('attachment_id' => 0, 'image_url' => '');
        }

        $attachment_id = 0;
        foreach ($this->attachment_url_candidates($url) as $candidate) {
            $attachment_id = (int) attachment_url_to_postid($candidate);
            if ($attachment_id) {
                break;
            }
        }

        return array(
            'attachment_id' => $attachment_id,
            'image_url'     => $attachment_id ? '' : $url,
        );
    }

    /**
     * URLs to try when looking an image up in the media library, most exact first.
     *
     * WordPress only matches an attachment's main file, so a resized size ("photo-1024x682.jpg")
     * or the original of a large image WordPress scaled down ("photo.jpg" kept as
     * "photo-scaled.jpg") would otherwise be downloaded again as a new media item.
     *
     * @param string $url Absolute image URL.
     * @return string[]
     */
    protected function attachment_url_candidates($url)
    {
        $candidates = array($url);

        $base = preg_replace('/[?#].*$/', '', $url);
        if (! preg_match('/^(.+?)(\.[a-z0-9]+)$/i', $base, $m)) {
            return $candidates;
        }

        list(, $name, $ext) = $m;
        $name               = preg_replace('/-\d+x\d+$/', '', $name);

        $candidates[] = $name . $ext;
        if ('-scaled' !== substr($name, -7)) {
            $candidates[] = $name . '-scaled' . $ext;
        }

        return array_values(array_unique($candidates));
    }

    /**
     * Sanitise a plain-text value (strip tags, trim).
     *
     * @param mixed $value Raw value.
     * @return string
     */
    protected function clean_text($value)
    {
        return sanitize_text_field(wp_strip_all_tags((string) $value));
    }

    /**
     * Keep only genuine URLs (absolute or site-relative), dropping anchors/tokens.
     *
     * @param string $link Raw link.
     * @return string
     */
    protected function clean_link($link)
    {
        $link = trim((string) $link);
        if ('' === $link || 0 === strpos($link, '#')) {
            return '';
        }
        if (false !== strpos($link, '{{') || false !== strpos($link, '}}')) {
            return '';
        }
        if (false === strpos($link, '://') && '/' !== substr($link, 0, 1)) {
            return '';
        }
        return esc_url_raw($link);
    }
}
