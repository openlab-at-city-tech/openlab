<?php

/**
 * @phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
 */

class B2S_Ship_Image {

    public $isImage;
    private $imageData = null;
    private $options = array();

    public function __construct($options = array()) {
        $this->options = is_array($options) ? $options : array();
    }

    public function setImageData(array $data) {
        $this->imageData = $data;
    }

    public function getItemHtml($postId, $postContent, $postUrl, $userLang = 'en') {
        $firstImage = "";
        if ($this->imageData) {
            $imageData = $this->imageData;
        } else {
            $hook_filter = new B2S_Hook_Filter();
            $imageData = $hook_filter->get_wp_post_image($postId, false, $postContent, $postUrl, true, $userLang);
        }
        
        $isImage = (is_array($imageData) && !empty($imageData)) ? true : false;

        return $this->renderHtml($postId, $imageData, $isImage, $this->options, $postContent);
    }

    /**
     * Renders the shared image selector; page-specific apply behavior stays on its page adapter.
     */
    private function renderHtml($postId, $imageData, $isImage, $options = array(), $postContent = '') {
        $firstImage = "";
        $isFreeVersion = (B2S_PLUGIN_USER_VERSION > 0) ? false : true;
        $allowAllNetworks = !array_key_exists('allow_all_networks', $options) || (bool) $options['allow_all_networks'];
        $applyMode = (isset($options['apply_mode']) && $options['apply_mode'] === 'external') ? 'external' : 'ship';
        $aiContextSelector = isset($options['ai_context_selector']) ? sanitize_text_field($options['ai_context_selector']) : '';
        $aiContextContent = wp_strip_all_tags(strip_shortcodes((string) $postContent));
        $enableMultiNetwork = !array_key_exists('enable_multi_network', $options) || (bool) $options['enable_multi_network'];

        $content = '<div class="b2s-image-select b2s-image-select--normal" data-apply-mode="' . esc_attr($applyMode) . '" data-ai-context-selector="' . esc_attr($aiContextSelector) . '" data-ai-context-content="' . esc_attr($aiContextContent) . '" data-ai-context-post-id="' . esc_attr((int) $postId) . '" data-ai-enable-multi-network="' . esc_attr($enableMultiNetwork ? '1' : '0') . '" data-image-editor-label="' . esc_attr__('Edit image', 'blog2social') . '" data-image-editor-disabled="' . esc_attr(B2S_PLUGIN_USER_VERSION < 1 ? '1' : '0') . '" data-image-editor-available="' . esc_attr(current_user_can('upload_files') ? '1' : '0') . '">';
        $content .= '<div class="b2s-image-ai-loading-overlay" aria-hidden="true"><span class="b2s-loader-impulse b2s-loader-impulse-sm"></span></div>';

        $content .= '<div class="b2s-image-select-alerts">';
        $content .= '<div class="alert alert-danger b2s-upload-image-invalid-extension" style="display:none;"><span id="b2s-upload-image-invalid-extension-file-name"></span>' . esc_html__('The images file types .jpg and .png are allowed. Please try another.', 'blog2social') . '</div>';
        $content .= '<div class="alert alert-info b2s-upload-image-no-permission" style="display:none;">' . esc_html__('You need a higher user role to upload an image on this blog. Please contact your administrator.', 'blog2social') . '</div>';
        $content .= '<div class="alert alert-danger b2s-upload-image-free-version-info" style="display:none;">' . esc_html__('To select an individual image from your media library,', 'blog2social');
        $content .= ' <a target="_blank" href="' . esc_url(B2S_Tools::getSupportLink('upgrade_version')) . '">' . esc_html__('please upgrade', 'blog2social') . '</a>';
        $content .= '</div>';
        $content .= '<div class="alert alert-danger b2s-image-ai-free-version-info" style="display:none;">' . esc_html__('To generate an AI image,', 'blog2social');
        $content .= ' <a target="_blank" href="' . esc_url(B2S_Tools::getSupportLink('upgrade_version')) . '">' . esc_html__('please upgrade', 'blog2social') . '</a>';
        $content .= '</div>';
        $content .= '<div class="alert alert-info b2s-gif-support-info" style="display:none;">' . esc_html__('The network Google Business Profile does not support the GIF image format and will display your standard image instead.', 'blog2social') . '</div>';
        $content .= '</div>';

        // Source for the info popover in the modal header; visibility of the children is still toggled by ship.js
        $content .= '<div class="b2s-image-select-info-source" style="display:none;">';
        $content .= '<div class="alert alert-primary b2s-change-meta-image-info" style="display:none;">' . esc_html__('By changing your image in the link post format it will be changed for all networks listed below. This also applies for all scheduled posts in this post format. ', 'blog2social') . '<a href="' . esc_url(B2S_Tools::getSupportLink('open_graph_tags')) . '" target="_blank">' . esc_html__('More Information', 'blog2social') . '</a></div>';
        $content .= '</div>';

        $content .= '<div class="b2s-image-select-heading">' . esc_html__('Select an image', 'blog2social') . '</div>';
        $content .= '<div class="b2s-image-select-grid">';

        // Item markup matches the template used by the upload handler in ship.js
        $tempCountImage = 0;
        $content .= '<div class="b2s-image-choose-area">';
        if ($isImage) {
            foreach ($imageData as $key => $image) {
                $checked = (($tempCountImage == 0) ? "checked" : "");
                $firstImage = ($tempCountImage == 0) ? $image[0] : $firstImage;
                $content .= '<div class="b2s-image-item' . (($tempCountImage == 0) ? ' b2s-image-item-selected' : '') . '">';
                $content .= '<div class="b2s-image-item-thumb">';
                $content .= '<label for="b2s-image-count-' . esc_attr($tempCountImage) . '">';
                $content .= '<img class="img-thumbnail networkImage img-responsive" alt="" src="' . esc_url($image[0]) . '">';
                $content .= '</label>';
                $content .= '</div>';
                if (current_user_can('upload_files')) {
                    $isVersionInfo = (B2S_PLUGIN_USER_VERSION < 1) ? 'disabled="true"' : '';
                    $versionInfoBtn = (!empty($isVersionInfo)) ? ' <span class="label label-success">PRO</span>' : '';
                    $content .= '<button type="button" ' . $isVersionInfo . ' class="b2s-image-select-cropper" aria-label="' . esc_attr__('Edit image', 'blog2social') . '" title="' . esc_attr__('Edit image', 'blog2social') . '"><span class="glyphicon glyphicon-pencil" aria-hidden="true"></span>' . $versionInfoBtn . '</button>';
                }
                $content .= '<div class="b2s-image-item-caption text-center">';
                $content .= '<div class="b2s-image-item-caption-resolution clearfix small"></div>';
                $content .= '<input type="radio" value="' . esc_url($image[0]) . '" class="checkNetworkImage" name="image_url" id="b2s-image-count-' . $tempCountImage . '" ' . $checked . '>';
                $content .= '</div>';
                $content .= '</div>';
                $tempCountImage++;
            }
        } else {
            $content .= '<div class="b2s-choose-image-no-image-info-text"><div class="alert alert-info">' . esc_html__('No images are included in your post.', 'blog2social') . '</div></div>';
        }
        $content .= '</div>';

        // Upload tile: same classes and license condition as the former "Image upload / Media Gallery" button
        if (current_user_can('upload_files')) {
            if (B2S_PLUGIN_USER_VERSION > 1) {
                $content .= '<button type="button" class="b2s-upload-image b2s-image-upload-tile">';
            } else {
                $content .= '<button type="button" class="b2s-btn-disabled b2s-upload-image-free-version b2s-image-upload-tile">';
            }
            $content .= '<span class="glyphicon glyphicon-picture" aria-hidden="true"></span>';
            $content .= '<span class="b2s-image-upload-tile-label">' . esc_html__('Upload own image', 'blog2social') . '</span>';
            if (B2S_PLUGIN_USER_VERSION <= 1) {
                $content .= '<span class="label label-success">' . esc_html__('PRO', 'blog2social') . '</span>';
            }
            $content .= '</button>';

            // AI tile: an action, not an image option (no image_url radio); same license and capability gate as the upload tile
            if (B2S_PLUGIN_USER_VERSION > 1) {
                $content .= '<button type="button" class="b2s-image-ai-tile b2s-image-ai-open">';
            } else {
                $content .= '<button type="button" class="b2s-btn-disabled b2s-image-ai-tile b2s-image-ai-free-version">';
            }
            $content .= '<svg class="b2s-ass-button-icon" aria-hidden="true"><use href="#i-robot"></use></svg>';
            $content .= '<span class="b2s-image-upload-tile-label">' . esc_html__('Generate AI Image', 'blog2social') . '</span>';
            if (B2S_PLUGIN_USER_VERSION <= 1) {
                $content .= '<span class="label label-success">' . esc_html__('PRO', 'blog2social') . '</span>';
            }
            $content .= '</button>';
        }
        $content .= '</div>';
        $content .= '<input type="hidden" class="b2s-choose-image-count" value="' . esc_attr($tempCountImage) . '">';

        $content .= '<div class="b2s-image-apply">';
        if (B2S_PLUGIN_USER_VERSION > 1 && current_user_can('upload_files')) {
            $aiImageGuide = B2S_Tools::getAiImageSizeGuide();
            if (is_array($aiImageGuide)) {
                $content .= '<div class="b2s-image-ai-guide"><span>' . esc_html($aiImageGuide['text']) . '</span> <a class="b2s-image-ai-guide-link" href="' . esc_url($aiImageGuide['url']) . '" target="_blank" rel="noopener noreferrer">' . esc_html($aiImageGuide['link_text']) . '</a></div>';
            }
        }

        if ($applyMode === 'external' && !$isFreeVersion) {
            $content .= '<div class="b2s-image-apply-actions">';
            $content .= '<button type="button" class="btn btn-default b2s-modal-close" data-modal-name="#b2s-network-select-image">' . esc_html__('Cancel', 'blog2social') . '</button>';
            $content .= '<button type="button" class="btn btn-primary b2s-image-apply-btn" ' . (!$isImage ? 'disabled' : '') . '>' . esc_html__('Apply image', 'blog2social') . '</button>';
            $content .= '</div>';
            $content .= '</div>';
        // Free: changing the image is not available, so no apply targets and no apply buttons are rendered
        } elseif ($isFreeVersion) {
            $content .= '<div class="b2s-image-apply-license-info">' . esc_html__('Changing the image requires a PRO license.', 'blog2social') . '</div>';
            $content .= '<div class="b2s-image-apply-actions">';
            $content .= '<button type="button" class="btn btn-default b2s-modal-close" data-modal-name="#b2s-network-select-image">' . esc_html__('Close', 'blog2social') . '</button>';
            $content .= '</div>';
            $content .= '</div>';
        } else {
            $content .= '<div class="b2s-image-apply-target">';
            $content .= '<div class="b2s-image-apply-target-title">' . esc_html__('Apply image to:', 'blog2social') . '</div>';
            $content .= '<label class="b2s-image-apply-option" data-apply-target="this" for="b2s-image-apply-target-this">';
            $content .= '<input type="radio" class="b2s-image-apply-target-input" name="b2s_image_apply_target" id="b2s-image-apply-target-this" value="this" checked>';
            $content .= '<span class="b2s-image-apply-label-this">' . esc_html__('This social media post', 'blog2social') . '</span>';
            $content .= '<span class="b2s-image-apply-label-meta" style="display:none;">' . esc_html__('All link posts of this article', 'blog2social') . '</span>';
            $content .= '</label>';
            if ($allowAllNetworks) {
                $content .= '<label class="b2s-image-apply-option" data-apply-target="all" for="b2s-image-apply-target-all">';
                $content .= '<input type="radio" class="b2s-image-apply-target-input" name="b2s_image_apply_target" id="b2s-image-apply-target-all" value="all">';
                $content .= '<span>' . esc_html__('All social media posts', 'blog2social') . '</span>';
                $content .= '</label>';
            }
            $content .= '</div>';

            $content .= '<div class="b2s-image-apply-actions">';
            $content .= '<button type="button" class="btn btn-default b2s-modal-close" data-modal-name="#b2s-network-select-image">' . esc_html__('Cancel', 'blog2social') . '</button>';
            $content .= '<button type="button" class="btn btn-primary b2s-image-apply-btn">' . esc_html__('Apply image', 'blog2social') . '</button>';
            $content .= '</div>';

            // Legacy apply buttons: unchanged classes, attributes and conditions; triggered by .b2s-image-apply-btn
            $content .= '<div class="b2s-image-apply-legacy" style="display:none;">';
            if ($allowAllNetworks) {
                $content .= '<button class="btn btn-primary b2s-image-change-all-network b2s-image-change-btn-area" data-network-id="" data-post-id="' . esc_attr($postId) . '">' . esc_html__('Apply image for all posts', 'blog2social') . '</button>';
            }
            $content .= '<button class="btn btn-primary b2s-image-change-this-network b2s-image-change-btn-area" ' . (!$isImage ? 'style="display:none"' : '') . ' data-network-auth-id="" data-network-id="" data-meta-type="" data-post-id="' . esc_attr($postId) . '">' . esc_html__('Apply image for this post', 'blog2social') . '</button>';
            $content .= '<button class="btn btn-primary b2s-image-change-meta-network b2s-image-change-btn-area" ' . (!$isImage ? 'style="display:none"' : '') . ' data-network-auth-id="" data-network-id="" data-meta-type="" data-post-id="' . esc_attr($postId) . '">' . esc_html__('Apply image for this post', 'blog2social') . '</button>';
            $content .= '<button class="btn btn-primary b2s-image-add-this-network b2s-image-change-btn-area" ' . (!$isImage ? 'style="display:none"' : '') . ' data-network-auth-id="" data-network-id="" data-image-count="" data-post-id="' . esc_attr($postId) . '">' . esc_html__('Apply image for this image gallery', 'blog2social') . '</button>';
            $content .= '</div>';
            $content .= '</div>';
        }

        // AI image view: reusable modal state; generation is handled by image-select-modal.js.
        if (B2S_PLUGIN_USER_VERSION > 1 && current_user_can('upload_files')) {
            $content .= '<div class="b2s-image-ai-view" style="display:none;">';
            $content .= '<div class="b2s-image-ai-header">';
            $content .= '<div class="b2s-image-ai-title">' . esc_html__('AI Image', 'blog2social') . '</div>';
            // image credits in the style of the existing quota display (B2S_Notice::getPostStats); shown only with real backend values
            $content .= '<div class="b2s-image-ai-credits" style="display:none;">';
            $content .= '<div class="b2s-image-ai-credits-head b2s-font-size-11 b2s-text-bold">' . esc_html__('Image credits', 'blog2social') . '</div>';
            $content .= '<div class="progress b2s-margin-bottom-3 b2s-progress-height-10"><div class="progress-bar progress-bar-success b2s-image-ai-credits-bar" style="width: 0%;"></div></div>';
            $content .= '<div class="b2s-font-size-11 b2s-image-ai-credits-text"></div>';
            // reserved for a later product link (purchase / upgrade of image credits is not defined yet)
            $content .= '<div class="b2s-font-size-11 b2s-image-ai-credits-more" style="display:none;"></div>';
            $content .= '</div>';
            $content .= '</div>';
            $content .= '<label class="b2s-image-ai-prompt-label" for="b2s-image-ai-prompt">' . esc_html__('Describe the image you want to create', 'blog2social') . '</label>';
            $content .= '<textarea id="b2s-image-ai-prompt" class="form-control b2s-image-ai-prompt" rows="4" maxlength="1000"></textarea>';
            $content .= '<div class="b2s-image-ai-context">';
            $content .= '<div class="alert alert-info b2s-image-ai-context-info-box" style="display:none;">' . esc_html__('Includes the full WordPress post as additional context for AI image generation. When sharing your own content, the text entered in the sharing form is used instead.', 'blog2social') . '</div>';
            $content .= '<div class="b2s-ai-template-enable-wrapper b2s-image-ai-context-toggle">';
            $content .= '<label class="b2s-ai-template-enable-switch">';
            $content .= '<input type="checkbox" class="b2s-image-ai-send-context">';
            $content .= '<span class="b2s-ai-template-enable-slider"></span>';
            $content .= '</label>';
            $content .= '<span class="b2s-ai-template-enable-label">' . esc_html__('Include post context', 'blog2social') . '</span>';
            $content .= '<a href="#" class="b2s-image-ai-context-info-link" aria-expanded="false">' . esc_html__('Info', 'blog2social') . '</a>';
            $content .= '</div>';
            $content .= '</div>';

            $content .= '<div class="b2s-image-ai-options">';
            // Assistini owns the available image styles; generation settings stay fixed for this integration.
            $aiImageStyles = class_exists('ASSI_Tools') ? ASSI_Tools::getArtStyle() : array(
                'Traditional & Fine Art' => array('photorealism' => esc_html__('Photorealism', 'blog2social'))
            );
            $content .= '<div class="b2s-image-ai-style">';
            $content .= '<label class="b2s-image-ai-label" for="b2s-image-ai-style-select">' . esc_html__('Style', 'blog2social') . '</label>';
            $content .= '<select id="b2s-image-ai-style-select" class="form-control input-sm b2s-image-ai-style-select">';
            foreach ($aiImageStyles as $categoryLabel => $styles) {
                $styleOptions = '';
                foreach ($styles as $styleId => $styleLabel) {
                    $styleOptions .= '<option value="' . esc_attr($styleId) . '"' . ($styleId === 'photorealism' ? ' selected' : '') . '>' . esc_html($styleLabel) . '</option>';
                }
                if ($styleOptions !== '') {
                    $content .= '<optgroup label="' . esc_attr($categoryLabel) . '">' . $styleOptions . '</optgroup>';
                }
            }
            $content .= '</select>';
            $content .= '<div class="b2s-image-ai-style-description" style="display:none;"></div>';
            $content .= '</div>';
            // Assistini keeps quality and output format fixed.
            $content .= '<div class="b2s-image-ai-target">';
            $aiImageSizes = B2S_Tools::getAiImageSizes();
            $content .= '<div class="b2s-image-ai-size">';
            $content .= '<label class="b2s-image-ai-label" for="b2s-image-ai-size-select">' . esc_html__('Size', 'blog2social') . '</label>';
            $content .= '<select id="b2s-image-ai-size-select" class="form-control input-sm b2s-image-ai-size-select">';
            foreach ($aiImageSizes as $sizeValue => $sizeData) {
                $content .= '<option value="' . esc_attr($sizeValue) . '"' . ($sizeValue === 'auto' ? ' selected' : '') . '>' . esc_html($sizeData['label']) . '</option>';
            }
            $content .= '</select>';
            $content .= '</div>';
            $content .= '</div>';
            $content .= '</div>';
            $aiImageData = array(
                'sizeMatrix' => B2S_Tools::getAiImageSizeMatrix(),
                'text' => array(
                    // translators: %1$d is the number of remaining image credits, %2$d the total number of image credits
                    'creditsRemaining' => __('%1$d remaining of %2$d', 'blog2social'),
                    'recommended' => __('recommended', 'blog2social'),
                ),
            );
            $content .= '<input type="hidden" id="b2s-image-ai-size-data" value="' . esc_attr(wp_json_encode($aiImageData)) . '">';
            $content .= '<input type="hidden" class="b2s-image-ai-ass-nonce" value="' . esc_attr(wp_create_nonce('assi_security_nonce')) . '">';

            $content .= '<div class="b2s-image-ai-actions">';
            $content .= '<div class="alert alert-danger b2s-image-ai-error" style="display:none;"></div>';
            $content .= '<button type="button" class="btn btn-default b2s-image-ai-back">' . esc_html__('Back to image selection', 'blog2social') . '</button>';
            $content .= '<button type="button" class="btn btn-primary b2s-image-ai-generate" disabled><svg class="b2s-ass-button-icon" aria-hidden="true"><use href="#i-robot"></use></svg><span class="b2s-image-ai-generate-label">' . esc_html__('Generate image', 'blog2social') . '</span></button>';
            $content .= '</div>';
            $content .= '</div>';
        }

        $content .= '<input type="hidden" id="b2s_wp_media_headline" value="' . esc_attr__('Select or upload an image from media gallery', 'blog2social') . '">';
        $content .= '<input type="hidden" id="b2s_wp_media_btn" value="' . esc_attr__('Use image', 'blog2social') . '">';
        $content .= '<input type="hidden" id="b2s_blog_default_image" value="' . esc_url($firstImage) . '">';
        $content .= "<input type='hidden' id='blog_image' name='blog_image' value='" . esc_attr(trim($isImage)) . "'>";
        $content .= '</div>';
        return $content;
    }

}
