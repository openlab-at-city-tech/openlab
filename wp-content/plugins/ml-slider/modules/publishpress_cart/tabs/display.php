<?php
if (! defined('ABSPATH')) {
    die('No direct access.');
}

$nl2br_checked = isset($this->slide_settings['nl2br']) && 'on' === $this->slide_settings['nl2br'];
$no_image_checked = isset($this->slide_settings['posts_with_no_image']) && 'on' === $this->slide_settings['posts_with_no_image'];
?>
<div class="row has-right-field">
    <label><?php esc_html_e('Slide Link', 'ml-slider'); ?></label>
    <?php echo $this->get_link_to_options(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_link_to_options() ?>
</div>
<div class="row has-right-field">
    <label><?php esc_html_e('Order By', 'ml-slider'); ?></label>
    <?php
    echo $this->get_order_by_options(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_order_by_options()
    echo $this->get_order_direction_options(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_order_direction_options()
    ?>
</div>
<div class="row has-right-field">
    <label><?php esc_html_e('Product Limit', 'ml-slider'); ?></label>
    <?php echo $this->get_limit_options(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_limit_options() ?>
</div>
<div class="row has-right-field">
    <label><?php esc_html_e('Preserve New Lines', 'ml-slider'); ?></label>
    <?php echo $this->switch_button('attachment[' . esc_attr($this->slide->ID) . '][settings][nl2br]', $nl2br_checked); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by switch_button() ?>
</div>
<div class="row has-right-field">
    <label>
        <?php
        esc_html_e('Include products with no image', 'ml-slider');
        echo $this->info_tooltip(__('Products without a featured image show their caption on a blank slide.', 'ml-slider'), array('line-height' => '20px')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by info_tooltip()
        ?>
    </label>
    <?php echo $this->switch_button('attachment[' . esc_attr($this->slide->ID) . '][settings][posts_with_no_image]', $no_image_checked); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by switch_button() ?>
</div>
<?php if ($this->helper->mobile_settings_enabled()) : ?>
<div class="row has-right-field flex">
    <label>
        <?php
        esc_html_e('Product Title Length', 'ml-slider');
        echo $this->info_tooltip(__('Applies to the {title} tag.', 'ml-slider'), array('line-height' => '1.2em')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by info_tooltip()
        ?>
    </label>
    <?php echo $this->get_title_length_options(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_title_length_options() ?>
</div>
<?php endif; ?>
