<?php
if (!defined('ABSPATH')) {
    exit;
}
/**
 * @phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 */

require_once B2S_PLUGIN_DIR . 'includes/B2S/Ship/Image.php';

$imageSelectId = isset($imageSelectModal['id']) ? sanitize_html_class($imageSelectModal['id']) : 'b2s-network-select-image';
$imageOptions = (isset($imageSelectModal['options']) && is_array($imageSelectModal['options'])) ? $imageSelectModal['options'] : array();
$image = new B2S_Ship_Image($imageOptions);
$imageSelectModalClass = 'modal' . (!empty($imageSelectModal['fade']) ? ' fade' : '');
$imageSelectModalZIndex = isset($imageSelectModal['z_index']) ? absint($imageSelectModal['z_index']) : 0;
if (!empty($imageSelectModal['selected_image'])) {
    $image->setImageData(array(array($imageSelectModal['selected_image'])));
}
$includeAssistiniContext = !empty($imageSelectModal['include_assistini_context']);
if ($includeAssistiniContext) {
    $assistiniData = B2S_Tools::getAssistiniAccountData();
}
?>
<div id="<?php echo esc_attr($imageSelectId); ?>" class="<?php echo esc_attr($imageSelectModalClass); ?>" data-b2s-image-select-modal role="dialog" aria-labelledby="<?php echo esc_attr($imageSelectId); ?>" aria-hidden="true" data-backdrop="false" style="display:none;<?php echo ($imageSelectModalZIndex > 0) ? 'z-index:' . esc_attr($imageSelectModalZIndex) . ';' : ''; ?>">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <?php if (!empty($imageSelectModal['include_ship_image_context'])) { ?>
                <input type="hidden" id="b2s-image-select-network-id" value="">
                <input type="hidden" id="b2s-image-select-post-format" value="">
                <input type="hidden" id="b2s-image-select-is-story" value="0">
                <input type="hidden" id="b2s-image-select-is-reel" value="0">
            <?php } ?>
            <?php if ($includeAssistiniContext) { ?>
                <input type="hidden" id="b2s-ship-ass-connected" value="<?php echo esc_attr(!empty($assistiniData['connected']) ? 1 : 0); ?>">
                <input type="hidden" id="b2s-ship-ass-nonce" value="<?php echo esc_attr(wp_create_nonce('assi_security_nonce')); ?>">
            <?php } ?>
            <div class="modal-header">
                <button type="button" class="b2s-modal-close close" data-modal-name="#<?php echo esc_attr($imageSelectId); ?>">&times;</button>
                <h4 class="modal-title"><?php
                    if (isset($imageSelectModal['title'])) {
                        echo esc_html($imageSelectModal['title']);
                    } else {
                        esc_html_e('Select image for', 'blog2social');
                        ?> <span class="b2s-selected-network-for-image-info"></span><?php
                    }
                    ?> <button type="button" class="btn btn-link b2s-image-select-info-btn" aria-label="<?php esc_attr_e('Image information', 'blog2social'); ?>"><span class="glyphicon glyphicon-info-sign" aria-hidden="true"></span></button></h4>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-xs-12">
                        <?php
                        echo wp_kses($image->getItemHtml(
                            $imageSelectModal['post_id'],
                            $imageSelectModal['post_content'],
                            $imageSelectModal['post_url'],
                            $imageSelectModal['user_lang']
                        ), array(
                            'br' => array(),
                            'div' => array(
                                'class' => array(),
                                'style' => array(),
                                'data-apply-mode' => array(),
                                'data-ai-context-selector' => array(),
                                'data-ai-context-content' => array(),
                                'data-ai-context-post-id' => array(),
                                'data-image-editor-label' => array(),
                                'data-image-editor-disabled' => array(),
                                'data-image-editor-available' => array()
                            ),
                            'span' => array(
                                'id' => array(),
                                'class' => array(),
                                'style' => array(),
                                'aria-hidden' => array()
                            ),
                            'a' => array(
                                'target' => array(),
                                'href' => array(),
                                'rel' => array(),
                                'class' => array()
                            ),
                            'i' => array(
                                'class' => array(),
                                'style' => array()
                            ),
                            'svg' => array(
                                'class' => array(),
                                'aria-hidden' => array()
                            ),
                            'use' => array(
                                'href' => array()
                            ),
                            'label' => array(
                                'for' => array(),
                                'class' => array(),
                                'data-apply-target' => array()
                            ),
                            'img' => array(
                                'class' => array(),
                                'alt' => array(),
                                'src' => array()
                            ),
                            'input' => array(
                                'type' => array(),
                                'value' => array(),
                                'class' => array(),
                                'name' => array(),
                                'id' => array(),
                                'checked' => array(),
                                'min' => array(),
                                'step' => array(),
                            ),
                            'textarea' => array(
                                'id' => array(),
                                'class' => array(),
                                'rows' => array(),
                                'maxlength' => array(),
                                'placeholder' => array()
                            ),
                            'select' => array(
                                'id' => array(),
                                'class' => array()
                            ),
                            'optgroup' => array(
                                'label' => array()
                            ),
                            'option' => array(
                                'value' => array(),
                                'selected' => array(),
                                'data-description' => array()
                            ),
                            'ul' => array(
                                'class' => array()
                            ),
                            'li' => array(
                                'class' => array(),
                                'data-format-group' => array()
                            ),
                            'strong' => array(
                                'class' => array()
                            ),
                            'button' => array(
                                'type' => array(),
                                'disabled' => array(),
                                'data-modal-name' => array(),
                                'class' => array(),
                                'data-post-id' => array(),
                                'data-network-id' => array(),
                                'data-network-auth-id' => array(),
                                'data-meta-type' => array(),
                                'data-image-count' => array(),
                                'aria-label' => array(),
                                'title' => array(),
                                'style' => array(),
                            )
                        ));
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require B2S_PLUGIN_DIR . 'views/b2s/partials/image-cropper-modal.php'; ?>
