(function ($) {
    'use strict';

    var modalSelector = '[data-b2s-image-select-modal]';
    var aiRequested = false;
    var upgradeModal = null;
    var externalModalOpen = false;
    var cropper = null;
    var cropperScaleX = 1;
    var cropperScaleY = 1;
    var cropTarget = null;

    function getModal() {
        return $(modalSelector).first();
    }

    function getRoot() {
        return getModal().find('.b2s-image-select--normal').first();
    }

    function setImageEditorContext($modal, context) {
        var $root = $modal.find('.b2s-image-select--normal').first();
        var authId = String(context.authId || '');
        var networkId = context.networkId || '';
        var networkCount = (typeof context.networkCount === 'undefined' || context.networkCount === null || context.networkCount === '') ? '-1' : context.networkCount;
        var imageEditorNetworks = [1, 2, 3, 6, 7, 12, 15, 18, 17, 19, 24, 26, 36, 42, 43, 44, 45];
        var imageEditorEnabled = $root.attr('data-image-editor-available') === '1' &&
            (context.enableImageEditor === true ||
                (context.mode === 'single' && $.inArray(parseInt(networkId, 10), imageEditorNetworks) !== -1));

        $root
            .attr('data-image-editor-enabled', imageEditorEnabled ? '1' : '0')
            .attr('data-network-id', networkId)
            .attr('data-network-auth-id', authId)
            .attr('data-network-count', networkCount);
        $modal.find('.b2s-image-select-cropper')
            .prop('disabled', $root.attr('data-image-editor-disabled') === '1');
    }

    function replaceModal(markup) {
        if (typeof markup !== 'string') {
            return $();
        }
        var $response = $(markup);
        var $modal = $response.filter(modalSelector).first();
        if ($modal.length === 0) {
            return $();
        }
        getModal().remove();
        $('#b2s-network-editor-image-modal').remove();
        $('body').append($response);
        return getModal();
    }

    function openModal(markup, context) {
        var $parentModal = $('.modal.in').not(modalSelector).last();
        var $modal = replaceModal(markup);
        if ($modal.length === 0) {
            return $modal;
        }

        context = context || {};
        var authId = String(context.authId || '');
        var networkId = context.networkId;
        if (typeof networkId === 'undefined' || networkId === null || networkId === '') {
            networkId = $('.b2s-post-item-details-post-format[data-network-auth-id="' + authId + '"]').attr('data-network-id') || '';
        }
        var networkCount = context.networkCount;
        if (typeof networkCount === 'undefined' || networkCount === null || networkCount === '') {
            networkCount = '-1';
        }
        var metaType = context.metaType || '';
        var mode = context.mode || 'single';
        setImageEditorContext($modal, {
            authId: authId,
            networkId: networkId,
            networkCount: networkCount,
            mode: mode
        });
        var $thisTarget = $modal.find('.b2s-image-change-this-network');
        var $metaTarget = $modal.find('.b2s-image-change-meta-network');
        var $galleryTarget = $modal.find('.b2s-image-add-this-network');
        var hasImageTarget = $thisTarget.get(0).style.display !== 'none' ||
            $metaTarget.get(0).style.display !== 'none' ||
            $galleryTarget.get(0).style.display !== 'none';

        $modal.find('.b2s-image-apply-legacy button')
            .attr('data-network-auth-id', authId)
            .attr('data-network-id', networkId)
            .attr('data-network-count', networkCount)
            .attr('data-meta-type', metaType);

        $thisTarget.hide();
        $metaTarget.hide();
        $galleryTarget.hide();
        if (mode === 'gallery') {
            $galleryTarget.attr('data-image-count', context.imageCount || '').show();
        } else if (mode === 'html') {
            $thisTarget.show();
        } else if (hasImageTarget || context.forceTarget === true) {
            if (metaType !== '' && context.postFormat !== '1') {
                $metaTarget.show();
            } else {
                $thisTarget.show();
            }
        }

        $modal.find('.b2s-upload-image')
            .attr('data-network-auth-id', authId)
            .attr('data-network-count', networkCount);
        var accountImage = $('.b2s-post-item-network-image[data-network-auth-id="' + authId + '"]').attr('src');
        var accountName = $('.b2s-post-item-details-network-display-name[data-network-auth-id="' + authId + '"]').html();
        $modal.find('.b2s-selected-network-for-image-info').html(
            "<img class='b2s-post-item-network-image-selected-account' height='22px' src='" + accountImage + "' /> " + (accountName || '')
        );
        $('#b2sInsertImageType').val(mode === 'html' ? '1' : '0');
        $modal.find('.networkImage').each(function () {
            var width = this.naturalWidth;
            var height = this.naturalHeight;
            $(this).parents('.b2s-image-item').find('.b2s-image-item-caption-resolution').html(width + 'x' + height);
        });
        if ($parentModal.length > 0) {
            $modal.data('b2s-parent-modal', $parentModal);
            $parentModal.one('hidden.bs.modal.b2sImageSelect', function () {
                $modal.modal('show');
            });
            $parentModal.modal('hide');
        } else {
            $modal.modal('show');
        }
        return $modal;
    }

    function showAiView() {
        var $root = getRoot();
        if ($root.find('.b2s-image-ai-view').length === 0) {
            return;
        }
        $(document).trigger('b2s:image-select:prepare-ai-view', [$root]);
        updatePostContextToggle($root);
        renderStyle($root);
        $root.addClass('b2s-image-select--ai');
        $root.find('.b2s-image-ai-view').show();
        $root.find('.b2s-image-ai-prompt').trigger('focus');
    }

    function showSelection() {
        var $root = getRoot();
        $root.removeClass('b2s-image-select--ai');
        $root.find('.b2s-image-ai-view').hide();
    }

    function isAssistiniConnected() {
        var $connected = $('#b2s-ship-ass-connected');
        if ($connected.length > 0) {
            return $connected.val() == 1;
        }
        return $('.b2s-post-item-ass-create-btn:visible').length > 0;
    }

    function renderStyle($root) {
        var $selected = $root.find('.b2s-image-ai-style-select option:selected');
        var description = $selected.attr('data-description') || '';
        $root.find('.b2s-image-ai-style-description').text(description).toggle(description !== '');
        $root.find('.b2s-image-ai-style-custom').toggle($selected.val() === 'custom');
    }

    function getContextContent($root) {
        var selector = $root.attr('data-ai-context-selector');
        var $source = selector ? $(selector).filter(':visible').first() : $();
        if ($source.length === 0) {
            $source = $('.b2s-post-item-details-item-message-input:visible').first();
        }
        if ($source.length > 0 && String($source.val() || '').trim() !== '') {
            return $source.val();
        }
        return $root.attr('data-ai-context-content') || '';
    }

    function updatePostContextToggle($root) {
        if ($root.attr('data-ai-context-selector') !== '#b2s-compose-main-textarea') {
            return;
        }
        var hasTitle = String($('#b2s-compose-main-title').val() || '').trim() !== '';
        var hasText = String($('#b2s-compose-main-textarea').val() || '').trim() !== '';
        var $toggle = $root.find('.b2s-image-ai-send-context');
        $toggle.prop('disabled', !hasTitle && !hasText);
        if (!hasTitle && !hasText) {
            $toggle.prop('checked', false);
        }
    }

    $(document).on('input change', '#b2s-compose-main-title, #b2s-compose-main-textarea', function () {
        updatePostContextToggle(getRoot());
    });

    function updateExternalApplyButton($root) {
        if ($root.attr('data-apply-mode') !== 'external') {
            return;
        }
        $root.find('.b2s-image-apply-btn').prop('disabled', $root.find('.checkNetworkImage:checked').length === 0);
    }

    function destroyCropper() {
        if (cropper) {
            cropper.destroy();
            cropper = null;
        }
        cropperScaleX = 1;
        cropperScaleY = 1;
    }

    function updateImageResolution($image) {
        var image = $image.get(0);
        var update = function () {
            if (image.naturalWidth && image.naturalHeight) {
                $image.closest('.b2s-image-item').find('.b2s-image-item-caption-resolution').text(image.naturalWidth + 'x' + image.naturalHeight);
            }
        };
        if (image.complete) {
            update();
        } else {
            $image.one('load.b2sImageCrop error.b2sImageCrop', update);
        }
    }

    function initializeCropper(sourceImage) {
        if (!sourceImage.naturalWidth || !sourceImage.naturalHeight) {
            $(sourceImage).one('load.b2sImageCrop', function () {
                initializeCropper(sourceImage);
            });
            return;
        }

        var width = sourceImage.naturalWidth;
        var height = sourceImage.naturalHeight;
        var image = $('#b2s-network-editor-image-src').get(0);
        var minsize = 250;
        var minCropBoxValue;
        var imageRatio = width / height;
        if (imageRatio > 6 / 4) {
            minCropBoxValue = 600 / (width / minsize);
        } else {
            minCropBoxValue = 400 / (height / minsize);
        }

        var initialized = false;
        var onImageLoad = function () {
            if (initialized) {
                return;
            }
            initialized = true;
            image.onload = null;
            image.onerror = null;
            cropper = new window.Cropper(image, {
                zoomable: false,
                minCropBoxWidth: minCropBoxValue,
                minCropBoxHeight: minCropBoxValue,
                ready: function () {
                    $('#b2s-network-editor-image-btn-save').prop('disabled', false);
                },
                crop: function () {}
            });
        };
        image.onload = onImageLoad;
        image.onerror = function () {
            $('#b2s-network-editor-error-not-save').show();
        };
        image.src = sourceImage.src;
        if (image.complete && image.naturalWidth) {
            onImageLoad();
        }
    }

    function imageFilename(url) {
        var filename = String(url).replace(/\\/g, '/').split('/').pop();
        return filename.replace(/[?#].+$/, '').split('.')[0];
    }

    $(document).on('click', '.b2s-image-select-cropper', function (event) {
        var $button = $(this);
        var $root = $button.closest('.b2s-image-select--normal');
        var networkCount = $root.attr('data-network-count');
        var networkAuthId = $root.attr('data-network-auth-id');
        var networkId = $root.attr('data-network-id');

        if (typeof networkCount === 'undefined' || typeof networkAuthId === 'undefined' || typeof networkId === 'undefined') {
            return false;
        }
        if (!$('#b2s-network-editor-image-modal').length || typeof window.Cropper !== 'function') {
            return false;
        }

        event.preventDefault();
        event.stopPropagation();
        destroyCropper();
        $('#b2s-network-editor-error-not-save').hide();
        $('#b2s-network-editor-image-network-auth-id').val(networkAuthId);
        $('#b2s-network-editor-image-network-count').val(networkCount);
        $('#b2s-network-editor-image-network-id').val(networkId);
        $('#b2s-network-editor-image-network-account').html($('.b2s-post-item-details-network-display-name[data-network-auth-id="' + networkAuthId + '"]').html() || '');

        cropTarget = $button.closest('.b2s-image-item');
        var sourceImage = cropTarget.find('.networkImage').get(0);
        if (!sourceImage) {
            return false;
        }

        $('#b2s-network-editor-image-name').val(imageFilename(sourceImage.src));
        $('#b2s-network-editor-image-src').attr('src', '');
        $('#b2s-network-editor-image-btn-save').prop('disabled', true);
        $('#b2s-network-editor-image-modal').modal('show');
        initializeCropper(sourceImage);
        return false;
    });

    $(document).on('click', '.b2s-network-editor-image-option', function (event) {
        if (!cropper) {
            return false;
        }
        switch (event.currentTarget.id) {
            case 'b2s-rot-left':
                cropper.rotate(-5);
                break;
            case 'b2s-rot-right':
                cropper.rotate(5);
                break;
            case 'b2s-x-mirror':
                cropperScaleX = cropperScaleX === 1 ? -1 : 1;
                cropper.scaleX(cropperScaleX);
                break;
            case 'b2s-y-mirror':
                cropperScaleY = cropperScaleY === 1 ? -1 : 1;
                cropper.scaleY(cropperScaleY);
                break;
        }
        return false;
    });

    $(document).on('click', '.b2s-network-editor-image-modal-close', function () {
        $('#b2s-network-editor-image-modal').modal('hide');
        return false;
    });

    $(document).on('hidden.bs.modal', '#b2s-network-editor-image-modal', function () {
        destroyCropper();
        cropTarget = null;
        if (getModal().hasClass('in')) {
            $('body').addClass('modal-open');
        }
    });

    $(document).on('click', '#b2s-network-editor-image-btn-save', function () {
        if (!cropper || $(this).prop('disabled')) {
            return false;
        }
        var filename = $('#b2s-network-editor-image-name').val();
        var canvas = cropper.getCroppedCanvas();
        if (!canvas || typeof canvas.toBlob !== 'function') {
            $('#b2s-network-editor-error-not-save').show();
            return false;
        }
        canvas.toBlob(function (blob) {
            if (!blob) {
                $('#b2s-network-editor-error-not-save').show();
                return;
            }
            $.ajax({
                url: $('#b2s-network-editor-image-rest-endpoint').val() + 'wp/v2/media',
                method: 'POST',
                beforeSend: function (xhr) {
                    xhr.setRequestHeader('X-WP-Nonce', $('#b2s-network-editor-image-rest-nonce').val());
                    xhr.setRequestHeader('Content-Disposition', 'attachment;filename=' + filename + '_edit.png');
                },
                data: blob,
                cache: false,
                contentType: false,
                processData: false
            }).done(function (response) {
                if (!response || !response.source_url) {
                    $('#b2s-network-editor-error-not-save').show();
                    return;
                }
                var path = response.source_url;
                var $imageItem = cropTarget;
                var $image = $imageItem.find('.networkImage').attr('src', path);
                $imageItem.find('.checkNetworkImage')
                    .val(path)
                    .attr('data-src', path)
                    .data('attachment-id', parseInt(response.id, 10) || 0)
                    .prop('checked', true)
                    .trigger('change');
                $imageItem.siblings('.b2s-image-item').removeClass('b2s-image-item-selected');
                $imageItem.addClass('b2s-image-item-selected');
                updateImageResolution($image);
                cropTarget = null;
                $('#b2s-network-editor-image-modal').modal('hide');
            }).fail(function () {
                $('#b2s-network-editor-error-not-save').show();
            });
        });
        return false;
    });

    function appendGeneratedImage($root, image, attachmentId) {
        var id = 'b2s-image-ai-generated-' + Date.now();
        var $item = $('<div class="b2s-image-item b2s-image-item-selected">');
        var $thumb = $('<div class="b2s-image-item-thumb">');
        var $caption = $('<div class="b2s-image-item-caption text-center">');
        $thumb.append($('<label>').attr('for', id).append($('<img class="img-thumbnail networkImage img-responsive">').attr('alt', '').attr('src', image)));
        var editLabel = $root.attr('data-image-editor-label') || 'Edit image';
        var $editButton = $('<button type="button" class="b2s-image-select-cropper"><span class="glyphicon glyphicon-pencil" aria-hidden="true"></span></button>')
            .attr('aria-label', editLabel)
            .attr('title', editLabel)
            .prop('disabled', $root.attr('data-image-editor-disabled') === '1');
        if ($root.attr('data-image-editor-disabled') === '1') {
            $editButton.append($('<span class="label label-success">').text('PRO'));
        }
        $item.append($editButton);
        $caption.append($('<div class="b2s-image-item-caption-resolution clearfix small">'));
        $caption.append($('<input type="radio" class="checkNetworkImage" name="image_url" checked>').attr('id', id).val(image).data('attachment-id', parseInt(attachmentId, 10) || 0));
        $item.append($thumb).append($caption);
        $root.find('.b2s-image-select-grid').append($item).find('.b2s-image-item').removeClass('b2s-image-item-selected').last().addClass('b2s-image-item-selected');
        $root.find('.checkNetworkImage').prop('checked', false);
        $item.find('.checkNetworkImage').prop('checked', true);
        updateExternalApplyButton($root);
        $(document).trigger('b2s:image-select:image-generated', [$root, image]);
    }

    function initInfoPopover($modal) {
        var $infoBtn = $modal.find('.b2s-image-select-info-btn');
        if ($infoBtn.length === 0 || typeof $infoBtn.popover !== 'function' || $infoBtn.data('bs.popover')) {
            return;
        }
        $infoBtn.popover({
            html: true,
            trigger: 'click',
            placement: 'bottom',
            container: $modal,
            content: function () {
                return $('<div class="b2s-image-select-info-popover"></div>').append(getRoot().find('.b2s-image-select-info-source').children().clone());
            }
        });
        $infoBtn.on('hidden.bs.popover', function () {
            var popover = $(this).data('bs.popover');
            if (popover && popover.inState) {
                popover.inState.click = false;
            }
        });
    }

    window.B2SImageSelectModal = {
        showAiView: showAiView,
        showSelection: showSelection,
        openModal: openModal,
        setImageEditorContext: setImageEditorContext,
        suspendParentModal: function () {
            externalModalOpen = true;
        },
        resumeParentModal: function () {
            externalModalOpen = false;
        }
    };

    $(document).on('click', '.b2s-image-select--normal .b2s-image-ai-open', function () {
        $(document).trigger('b2s:image-select:request-ai-view', [getRoot()]);
        return false;
    });

    $(document).on('click', '.b2s-image-ai-context-info-link', function (event) {
        event.preventDefault();
        var $infoLink = $(this);
        var $infoBox = $infoLink.closest('.b2s-image-ai-context').find('.b2s-image-ai-context-info-box');
        var isExpanded = $infoLink.attr('aria-expanded') === 'true';
        $infoBox.toggle(!isExpanded);
        $infoLink.attr('aria-expanded', isExpanded ? 'false' : 'true');
    });

    $(document).on('click', '.b2s-image-select--normal .b2s-image-ai-back', function () {
        showSelection();
        return false;
    });

    $(document).on('b2s:image-select:request-ai-view', function () {
        if (isAssistiniConnected()) {
            showAiView();
            return;
        }
        aiRequested = true;
        getModal().modal('hide');
        $('.b2sAssAuthModal').modal('show');
    });

    $(document).on('hidden.bs.modal', '.b2sAssAuthModal', function () {
        if (!aiRequested) {
            return;
        }
        aiRequested = false;
        getModal().modal('show');
        if (isAssistiniConnected()) {
            showAiView();
        } else {
            showSelection();
        }
    });

    $(document).on('hidden.bs.modal', modalSelector, function () {
        if (aiRequested || upgradeModal !== null || externalModalOpen) {
            if (!aiRequested) {
                showSelection();
            }
            return;
        }
        var $parentModal = $(this).data('b2s-parent-modal');
        if ($parentModal && $parentModal.length > 0) {
            $(this).removeData('b2s-parent-modal');
            $parentModal.modal('show');
        }
        $('.b2s-multi-image-info-text').hide();
        $('.b2s-default-image-info-text').show();
        showSelection();
    });

    $(document).on('show.bs.modal', '.modal', function (event) {
        var $imageModal = getModal();
        if (event.target !== this || this === $imageModal.get(0) || $(this).find('.modal-advertising-content').length === 0) {
            return;
        }
        if ($imageModal.length === 0 || !$imageModal.hasClass('in') || $('.b2s-image-select--normal').length === 0) {
            return;
        }
        upgradeModal = this;
        $imageModal.modal('hide');
    });

    $(document).on('hidden.bs.modal', '.modal', function (event) {
        if (event.target !== this || upgradeModal !== this) {
            return;
        }
        upgradeModal = null;
        getModal().modal('show');
    });

    $(document).on('change', '.b2s-image-select--normal .b2s-image-ai-style-select', function () {
        renderStyle($(this).closest('.b2s-image-select--normal'));
    });

    $(document).on('input', '.b2s-image-select--normal .b2s-image-ai-prompt', function () {
        $(this).closest('.b2s-image-select--normal').find('.b2s-image-ai-generate').prop('disabled', String($(this).val() || '').trim() === '');
    });

    $(document).on('change', '.b2s-image-select--normal .checkNetworkImage', function () {
        var $root = $(this).closest('.b2s-image-select--normal');
        $root.find('.b2s-image-item').removeClass('b2s-image-item-selected');
        $(this).closest('.b2s-image-item').addClass('b2s-image-item-selected');
        updateExternalApplyButton($root);
    });

    $(document).on('click', '.b2s-image-select--normal .b2s-image-ai-generate', function () {
        var $button = $(this);
        var $root = $button.closest('.b2s-image-select--normal');
        var prompt = String($root.find('.b2s-image-ai-prompt').val() || '').trim();
        var imageSize = String($root.find('.b2s-image-ai-size-select').val() || 'auto');
        var includePostContext = $root.find('.b2s-image-ai-send-context').is(':checked');
        var contextPostId = String($root.attr('data-ai-context-post-id') || '0');
        if (prompt === '') {
            return false;
        }

        $button.prop('disabled', true).addClass('disabled');
        $root.find('.b2s-image-ai-loading-overlay').css('display', 'flex');
        $root.find('.b2s-image-ai-error').hide().text('');

        $.ajax({
            url: window.ajaxurl || window.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'b2s_ass_generate_image',
                b2s_security_nonce: $('#b2s_security_nonce').val(),
                request_id: 'b2s_image_' + Date.now(),
                user_prompt: prompt,
                size: imageSize,
                style_id: $root.find('.b2s-image-ai-style-select').val() || 'photorealism',
                include_post_context: includePostContext ? 1 : 0,
                post_id: contextPostId,
                context_title: includePostContext && contextPostId === '0' ? String($('#b2s-compose-main-title').val() || '') : '',
                context_text: includePostContext && contextPostId === '0' ? getContextContent($root) : ''
            }
        }).done(function (data) {
            var generatedImage = data && data.content && data.content[0] ? data.content[0] : null;
            var image = generatedImage ? generatedImage.image : '';
            if (!data || data.result !== true || !image) {
                $root.find('.b2s-image-ai-error').text((data && (data.error_message || data.error)) || 'The image could not be generated.').show();
                return;
            }
            if (typeof data.ass_words_open !== 'undefined' && typeof data.ass_words_total !== 'undefined') {
                var wordsOpen = parseInt(data.ass_words_open, 10);
                var wordsTotal = parseInt(data.ass_words_total, 10);
                if (!isNaN(wordsOpen) && !isNaN(wordsTotal)) {
                    $('#sidebar_ship_ass_words_open').text(wordsOpen);
                    $('#sidebar_ship_ass_words_total').text(wordsTotal);
                    $('#b2s-ship-ass-words-open').val(wordsOpen);
                    $('#b2s-ship-ass-words-total').val(wordsTotal);
                }
            }
            appendGeneratedImage($root, image, generatedImage.attachment_id);
            $root.find('.b2s-image-ai-prompt').val('');
            showSelection();
        }).fail(function () {
            $root.find('.b2s-image-ai-error').text('The image could not be generated.').show();
        }).always(function () {
            $root.find('.b2s-image-ai-loading-overlay').hide();
            $button.prop('disabled', false).removeClass('disabled');
            $button.prop('disabled', String($root.find('.b2s-image-ai-prompt').val() || '').trim() === '');
        });
        return false;
    });

    $(document).on('shown.bs.modal', modalSelector, function () {
        initInfoPopover($(this));
    });

    $(document).on('hide.bs.modal', modalSelector, function () {
        var $infoBtn = $(this).find('.b2s-image-select-info-btn');
        if ($infoBtn.length > 0 && typeof $infoBtn.popover === 'function') {
            $infoBtn.popover('hide');
        }
    });
})(jQuery);
