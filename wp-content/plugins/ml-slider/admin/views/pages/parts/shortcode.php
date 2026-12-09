<?php if (!defined('ABSPATH')) {
    die('No direct access.');
}
/**
 * The shortcode module
 */
?>
<metaslider-shortcode inline-template>
    <div class="flex flex-col">
        <div class="mt-0">
            <pre id="shortcode" ref="shortcode" dir="ltr" class="text-yellow text-lg tipsy-tooltip bg-yellow-50 shadow p-4" original-title="<?php esc_attr_e('Click to copy shortcode.', 'ml-slider'); ?>" aria-describedby="ms-shortcode-hint"><div @click.prevent="copyShortcode($event)" @keydown.enter.prevent="copyShortcode($event)" @keydown.space.prevent="copyShortcode($event)" role="button" tabindex="0" aria-describedby="ms-shortcode-hint" class="text-orange cursor-pointer whitespace-normal lowercase flex items-center justify-center">[metaslider id="{{ current.id }}"]</div></pre>
            <span id="ms-shortcode-hint" class="screen-reader-text"><?php esc_html_e('Click to copy shortcode.', 'ml-slider'); ?></span>
        </div>
    </div>
</metaslider-shortcode>
