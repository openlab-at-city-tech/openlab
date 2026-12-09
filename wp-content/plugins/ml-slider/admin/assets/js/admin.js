if (!window.metaslider) {
    window.metaslider = {}
}

/**
 * Shared wp-color-picker + alpha-plugin init, used by ThemeViewer.vue,
 * Caption.vue, and inc/metaslider.imagestyles.class.php's inline preview JS -
 * one implementation instead of three independently-drifting copies. Defined
 * as top-level code (not inside the jQuery-ready wrapper below) because this
 * file is enqueued before app.js, and app.js mounts the Vue app - which can
 * synchronously fire a mounted() hook that calls this - as its own top-level
 * code, before any ready event fires.
 *
 * @since 3.112
 *
 * @param {string|jQuery} selector    CSS selector or jQuery collection of the `.colorpicker` input(s) to initialize.
 * @param {?Object}       tooltipText Localized strings with `.tone`/`.opacity` properties for the iris-strip tooltips, or null/falsy to skip them.
 *
 * @return void
 */
var init_color_picker = window.metaslider.init_color_picker = function (selector, tooltipText) {
    var $ = window.jQuery
    if (!$ || !$.fn || !$.fn.wpColorPicker) { return }
    $(selector).each(function () {
        var $input = $(this)
        if ($input.hasClass('wp-color-picker')) { return }
        $input.wpColorPicker({
            change: function (event, ui) {
                var input = $(this).parents('.wp-picker-container').find('input.colorpicker')
                var btn = $(this).parents('.wp-picker-container').find('button.wp-color-result')
                var color = ui.color.toCSS('rgba')
                input.attr('value', color)
                btn.trigger('change')
            }
        }).promise().done(function () {
            if (tooltipText) {
                $(this).parents('.wp-picker-container').find('.iris-strip').eq(0).prepend('<span class="ms-color-tooltip">' + tooltipText.tone + '</span>')
                $(this).parents('.wp-picker-container').find('.iris-strip').eq(1).prepend('<span class="ms-color-tooltip">' + tooltipText.opacity + '</span>')
            }
        })
    })
}

window.jQuery(function ($) {

    const APP = window.metaslider.app ? window.metaslider.app.MetaSlider : null

    /**
     * The message from a failed AJAX response: a refused slide or slideshow sends a plain string, other errors send { message }
     *
     * @since 3.114.0
     *
     * @param {Object} xhr      The failed jqXHR
     * @param {string} fallback Message to use when the response has none
     *
     * @return {string}
     */
    var server_error_message = function (xhr, fallback) {
        var data = xhr && xhr.responseJSON && xhr.responseJSON.data
        if (typeof data === 'string' && data) {
            return data
        }
        return (data && data.message) || fallback
    }

    /**
     * Event listening to media library edits
     */
    var media_library_events = {
        loaded: false,
        /**
         * Attaches listenTo event to the library collection
         *
         * @param modal object wp.media modal
         */
        attach_event: function (modal) {
            var library = modal.state().get('library')
            modal.listenTo(library, 'change', function (model) {
                media_library_events.update_slide_metadata({
                    id: model.get('id'),
                    caption: model.get('caption'),
                    description: model.get('description'),
                    title: model.get('title'),
                    alt: model.get('alt')
                })
            })
        },

        /**
         * Updates slide caption and other metadata when a media is edited in a modal
         *
         * @param object metadata
         */
        update_slide_metadata: function (metadata) {
            var $slides = $('.slide').filter(function (i) {
                return $(this).data('attachment-id') === metadata.id
            })

            var slideIds = $slides.map(function () {
                return this.id.replace('slide-', '')
            })

            // To be picked up by vue components
            $(document).trigger('metaslider/image-meta-updated', [slideIds.toArray(), metadata])

            metadata.title ? $('.title .default', $slides).html(metadata.title) : $('.title .default', $slides).html('&nbsp;')
            metadata.alt ? $('.alt .default', $slides).html(metadata.alt) : $('.alt .default', $slides).html('&nbsp;')
        }
    }

    /**
     * UI for adding a slide. Managed through the WP media upload UI
     * Event managed here.
     */
    var create_slides = window.create_slides = wp.media.frames.file_frame = wp.media({
        multiple: 'add',
        frame: 'post',
        library: {type: 'image'},
    });

    // Remove unwanted image views
    var whiteList = ['insert', 'iframe'];
    var unwanted_media_menu_items = create_slides.states.models.filter(function (view) {
        var title = view.id;

        // Filter through the list and determine which elements to remove
        return !whiteList.filter(function (term) {
            return title.includes(term)
        }).length;
    })
    create_slides.states.remove(unwanted_media_menu_items);

    create_slides.on('insert', function () {

        var slide_ids = [];
        create_slides.state().get('selection').map(function (media) {
            slide_ids.push(media.toJSON().id);
        });

        if (APP) {
            const message = slide_ids.length == 1 ? APP.__('Preparing 1 slide...', 'ml-slider') : APP.__('Preparing %s slides...')
            APP.notifyInfo(
                'metaslider/creating-slides',
                APP.sprintf(message, slide_ids.length),
                true
            )
        }

        // Remove the events for image APIs
        remove_image_apis();

        if(window.location.href.indexOf('metaslider-start') > -1) {
            var slideshow_id = "";
        } else {
            var slideshow_id = window.parent.metaslider_slider_id;
        }

        var data = {
            action: 'create_image_slide',
            slider_id: slideshow_id,
            selection: slide_ids,
            _wpnonce: metaslider.create_slide_nonce
        };

        // TODO: Create micro feedback to the user.
        // TODO: Adding lots of slides locks up the page due to 'resizeSlides' event
        $.ajax({
            url: metaslider.ajaxurl,
            data: data,
            type: 'POST',
            error: function (xhr, status, error) {
                var err = xhr.responseJSON && xhr.responseJSON.data;
                // A refused slideshow sends a plain message; a failed image sends a list of errors
                var message = (typeof err === 'string' && err)
                    || (err && err.messages && err.messages[1] && err.messages[1]['errors']['create_failed'][0])
                    || (APP && APP.__('Undefined error occurred', 'ml-slider'));
                APP && APP.notifyError('metaslider/slide-create-failed', message, true)
            },
            success: function (response) {
                if(window.location.href.indexOf('metaslider-start') > -1) {
                    window.location.href = 'admin.php?page=metaslider&id=' + response.data;
                } else {
                    // Mount and insert each new slide - shared with the Pixabay/Unsplash "Add Slide" flow in External.vue
                    window.metaslider.app.mountNewSlides(response.data)
                    window.metaslider.app.scrollToSlide(response.data[response.data.length - 1].slide_id)

                    // Add timeouts to give some breating room to the notice animations
                    setTimeout(function () {
                        if (APP) {
                            const message = slide_ids.length == 1 ? APP.__('1 slide added successfully', 'ml-slider') : APP.__('%s slides added successfully')
                            APP.notifySuccess(
                                'metaslider/slides-created',
                                APP.sprintf(message, slide_ids.length),
                                true
                            )
                        }
                        setTimeout(function () {
                            APP && APP.triggerEvent('metaslider/save')
                        }, 1000);
                    }, 1000);
                }
            }
        })
    })

    /**
     * Starts to watch the media library for changes
     */
    create_slides.on('attach', function () {
        if (!media_library_events.loaded) {
            media_library_events.attach_event(create_slides)
        }
    })

    create_slides.on('content:activate', function () {
        // Remove filters to don't allow to insert other media type different to images
        $('#media-attachment-filters').remove();
    })

    /**
     * Fire events when the modal is opened
     * Available events: create_slides.on('all', function (e) { console.log(e) })
     */
    // This is also a little "hack-ish" but necessary since we are accessing the UI indirectly
    create_slides.on('open activate uploader:ready', function () {
        // TODO: when converted to vue component make this work for other languages
        $('.media-menu a:contains("Media Library")').remove()
        add_image_apis()

        // Remove unwanted side menu items
        unwanted_media_menu_items.forEach(function (item) {
            $('#menu-item-' + item.id).remove();
        })

        // Remove filters to don't allow to insert other media type different to images
        $('#media-attachment-filters').remove();
    })
    create_slides.on('all', function (){ 
        $('.media-frame-menu-heading').text( APP.__('Slide Types', 'ml-slider') );
        $('.media-button').text( APP.__('Add to slideshow', 'ml-slider') ); 
    });

    APP && create_slides.on('open', function () {
        APP.notifyInfo('metaslider/add-slide-opening-ui', APP.__('Opening add slide UI...', 'ml-slider'))
    })
    APP && create_slides.on('deactivate close', function () {
        APP.notifyInfo('metaslider/add-slide-closing-ui', APP.__('Closing add slide UI...', 'ml-slider'))
        remove_image_apis()
    })

    /**
     * Handles changing alt and title on SEO tab
     * TODO: refactor to remove this
     */
    $('.metaslider').on('change', '.js-inherit-from-image', function (e) {
        var $this = $(this)
        var $parent = $this.parents('.can-inherit')
        var input = $parent.children('textarea,input[type=text]')
        var default_item = $parent.children('.default')
        if ($this.is(':checked')) {
            $parent.addClass('inherit-from-image')
        } else {
            $parent.removeClass('inherit-from-image')
            input.focus()
            if ('' === input.val()) {
                if (0 === default_item.find('.no-content').length) {
                    input.val(default_item.html())
                }
            }
        }
    })

    /**
     * For changing slide image. Managed through the WP media upload UI
     * Initialized dynamically due to multiple slides.
     */
    var update_slide_frame;

    /**
     * Handles changing an image when edited by the user.
     */
    $('.metaslider').on('click', '.update-image', function (event) {
        event.preventDefault();
        var $this = $(this);
        var current_id = $this.data('attachment-id');

        /**
         * Opens up a media window showing images
         */
        update_slide_frame = window.update_slide_frame = wp.media.frames.file_frame = wp.media({
            title: MetaSlider_Helpers.capitalize(metaslider.update_image),
            library: {type: 'image'},
            button: {
                text: MetaSlider_Helpers.capitalize($this.attr('data-button-text'))
            }
        });

        /**
         * Selects current image
         */
        update_slide_frame.on('open', function () {
            if (current_id) {
                var selection = update_slide_frame.state().get('selection');
                selection.reset([wp.media.attachment(current_id)]);

                // Add various image APIs
                add_image_apis($this.data('slideType'), $this.data('slideId'))
            }
        });

        /**
         * Starts to watch the media library for changes
         */
        update_slide_frame.on('attach', function () {
            if (!media_library_events.loaded) {
                media_library_events.attach_event(update_slide_frame);
            }
        });

        /**
         * Open media modal
         */
        update_slide_frame.open();

        /**
         * Handles changing an image in DB and UI
         */
        update_slide_frame.on('select', function () {
            var selection = update_slide_frame.state().get('selection');
            selection.map(function (attachment) {
                attachment = attachment.toJSON();
                new_image_id = attachment.id;
                selected_item = attachment;
            });

            APP && APP.notifyInfo('metaslider/updating-slide', APP.__('Updating slide...', 'ml-slider'), true)

            // Remove the events for image APIs
            remove_image_apis()

            /**
             * Updates the meta information on the slide
             */
            var data = {
                action: 'update_slide_image',
                _wpnonce: metaslider.update_slide_image_nonce,
                slide_id: $this.data('slideId'),
                slider_id: window.parent.metaslider_slider_id,
                image_id: new_image_id
            };

            $.ajax({
                url: metaslider.ajaxurl,
                data: data,
                type: 'POST',
                error: function (error) {
                    APP && APP.notifyError('metaslider/slide-update-failed', server_error_message(error, APP.__('There is an error', 'ml-slider')), true)
                },
                success: function (response) {
                    /**
                     * Updates the image on success
                     */
                    var new_image = $('#slide-' + $this.data('slideId') + ' .thumb').find('img');
                    new_image.attr( 
                        'srcset',
                        `${response.data.thumbnail_url_large} 1024w, ${response.data.thumbnail_url_medium} 768w, ${response.data.thumbnail_url_small} 240w`
                    );
                    new_image.attr('src', response.data.thumbnail_url_small);
                    
                    // set new attachment ID
                    var $edited_slide_elms = $('#slide-' + $this.data('slideId') + ', #slide-' + $this.data('slideId') + ' .update-image');
                    $edited_slide_elms.data('attachment-id', selected_item.id);

                    if (response.data.thumbnail_url_small) {
                        $('#slide-' + $this.data('slideId')).trigger('metaslider/attachment/updated', response.data);
                    }

                    // Update metadata to new image
                    media_library_events.update_slide_metadata({
                        id: selected_item.id,
                        caption: selected_item.caption,
                        description: selected_item.description,
                        title: selected_item.title,
                        alt: selected_item.alt
                    })

                    APP && APP.notifySuccess('metaslider/slide-updated', APP.__('Slide updated successfully', 'ml-slider'), true)

                    // TODO: run a function in SlideViewer.vue to replace this
                    $(".metaslider table#metaslider-slides-list").trigger('resizeSlides');
                }
            });
        });

        update_slide_frame.on('close', function () {
            remove_image_apis()
        })
        create_slides.on('close', function () {
            remove_image_apis()
        })

        /**
         * Add back "Update Slide Image" button text and button-primary class
         * after saving image changes or going back from image-edit
         * https://github.com/MetaSlider/metaslider/issues/448
         */
        update_slide_frame.on('all', function () { 
            // Only in library screen
            if(update_slide_frame.state().id === 'library') {
                // Hide left menu (Actions)
                update_slide_frame.$el.addClass('hide-menu');
                // Add back text and class to the button
                update_slide_frame.$el.find('.media-button-select')
                    .text(update_slide_frame.options.button.text)
                    .addClass('button-primary');
            }
        });
    });

    /**
     * Handles duplicating slides
     */
    $('.metaslider').on('click', '.duplicate-slide-image', function (event) {
        event.preventDefault();
        var $this = $(this);
        var data = {
            action: 'duplicate_slide',
            _wpnonce: metaslider.duplicate_slide_nonce,
            slide_id: $this.data('slide-id'),
            slider_id: window.parent.metaslider_slider_id
        };

        $.ajax({
            url: metaslider.ajaxurl,
            data: data,
            type: 'POST',
            error: function (error) {
                APP && APP.notifyError('metaslider/slide-duplicate-failed', server_error_message(error, APP.__('Duplicating the slide failed.', 'ml-slider')), true)
            },
            success: function (response) {

                var res = window.metaslider.app.Vue.compile(response.data.html)

                // Mount the slide to the beginning or end of the list
                const cont_ = (new window.metaslider.app.Vue({
                    render: res.render,
                    staticRenderFns: res.staticRenderFns
                }).$mount()).$el;

                if (metaslider.newSlideOrder === 'last') {
                    $('#metaslider-slides-list > tbody').append(cont_);
                } else {
                    $('#metaslider-slides-list > tbody').prepend(cont_);
                }

                //Icon for mobile settings
                show_mobile_icon('slide-' + response.data.slide_id);

                //scroll to new slide
                $([document.documentElement, document.body]).animate({
                    scrollTop: metaslider.newSlideOrder === 'last' ? $("#slide-"+response.data.slide_id).offset().top : 0
                }, 2000);

                // Add timeouts to give some breating room to the notice animations
                setTimeout(function () {
                    setTimeout(function () {
                        APP && APP.triggerEvent('metaslider/save')
                    }, 1000);
                }, 1000);
            }
        });
        
    });

    /**
     * When Carousel mode or Loop continuously changes
     * 
     * @since 3.90
     */
    $('.metaslider').on('change', '.ms-settings-table input[name="settings[autoPlay]"], .ms-settings-table input[name="settings[carouselMode]"], .ms-settings-table input[name="settings[infiniteLoop]"]', function () {
        showHideAutoPlay();
    });

    /**
     * Show/hide Auto play, Play / pause & Lazy load images if Carousel mode and Loop continuously are both enabled
     * 
     * @since 3.101 - Added Lazy load images
     * @since 3.90
     */
    var showHideAutoPlay = function () {
        var carouselMode = $('.ms-settings-table input[name="settings[carouselMode]"]');
        var infiniteLoop = $('.ms-settings-table input[name="settings[infiniteLoop]"]');
        var autoPlay = $('.ms-settings-table input[name="settings[autoPlay]"]');
        var pausePlay = $('.ms-settings-table input[name="settings[pausePlay]"]');
        var progressBar = $('.ms-settings-table input[name="settings[progressBar]"]');
        var lazyLoad = $('.ms-settings-table input[name="settings[lazyLoad]"]');

        if (carouselMode.is(':checked') && infiniteLoop.is(':checked')) {
            // Hide "Auto play", "Play / pause" and "Lazy Load Images" if "Carousel mode" AND "Loop carousel continuously" are enabled
            autoPlay.parents('tr').hide();
            pausePlay.parents('tr').hide();
            lazyLoad.parents('tr').hide();
        } else {
            // Show "Auto play", "Play / pause" and "Lazy Load Images" if "Carousel mode" OR "Loop carousel continuously" are disabled
            autoPlay.parents('tr').show();
            pausePlay.parents('tr').show();
            lazyLoad.parents('tr').show();
        }

        var showProgressBar = autoPlay.is(':checked') && (!carouselMode.is(':checked') || !infiniteLoop.is(':checked')) ? true : false;

        progressBar.parents('tr').toggle(showProgressBar);
        $('.slideshow_progress_bar_color').parents('tr.customizer-slideshow').toggle(showProgressBar && progressBar.is(':checked'));
    }
    showHideAutoPlay();

    /**
     * Show/hide Pause/Play Button options
     * 
     * @since 3.96
     * 
     */
    $('.metaslider').on('change', '.ms-settings-table input[name="settings[pausePlay]"], .ms-settings-table input[name="settings[autoPlay]"], .ms-settings-table input[name="settings[showPlayText]"], .ms-settings-table input[name="settings[infiniteLoop]"]', function () {
        showHidePlayButtonOptions();
    });

    var showHidePlayButtonOptions = function () {
        var table = $('.ms-settings-table');
        var pausePlay = table.find('input[name="settings[pausePlay]"]');
        var showPlayText = table.find('input[name="settings[showPlayText]"]');
        var infiniteLoop = table.find('input[name="settings[infiniteLoop]"]');
        var hoverPauseRow = table.find('input[name="settings[hoverPause]"]').closest('tr');
        var playTextRow = table.find('input[name="settings[playText]"]').closest('tr');
        var pauseTextRow = table.find('input[name="settings[pauseText]"]').closest('tr');
        var pausePlayRow = pausePlay.closest('tr');
        var showPlayTextRow = showPlayText.closest('tr');
    
        if (infiniteLoop.is(':checked')) {
            pausePlayRow.add(showPlayTextRow).add(playTextRow).add(pauseTextRow).hide();
        } else {
            pausePlayRow.show();
            showPlayTextRow.toggle(pausePlay.is(':checked'));
            var showText = pausePlay.is(':checked') && showPlayText.is(':checked');
            playTextRow.add(pauseTextRow).toggle(showText);
            hoverPauseRow.toggle(!pausePlay.is(':checked'));
        }
    };
    
    showHidePlayButtonOptions();

    /**
     * When Pause/Play button changes
     * 
     * @since 3.92
     */
    $('.metaslider').on('change', '.ms-settings-table input[name="settings[pausePlay]"]', function () {
        showHideCustomPlayColor();
    });

    /**
     * Show/hide custom color settings for play button
     * 
     * @since 3.92
     */
    var showHideCustomPlayColor = function () {
        var $table = $('.ms-settings-table');
        var pausePlay = $table.find('input[name="settings[pausePlay]"]');
        var customizerRow = $('tr.customizer-play_pause');
    
        var isChecked = pausePlay.is(':checked');
        customizerRow.toggle(isChecked);
    };

    setTimeout(function () {
        showHideCustomPlayColor();
    }, 100);

    /**
     * When Arrows changes
     * 
     * @since 3.92
     */
    $('.metaslider').on('change', '.ms-settings-table select[name="settings[links]"]', function () {
        showHideCustomArrowColor();
    });

    /**
     * Show/hide custom color settings for arrows button
     * 
     * @since 3.92
     */
    var showHideCustomArrowColor = function () {
        var links = $('.ms-settings-table select[name="settings[links]"]').val();
        if (links === 'false') {
            $('tr.customizer-arrows').hide();
        } else {
            $('tr.customizer-arrows').show();
        }
    }

    setTimeout(function () {
        showHideCustomArrowColor();
    }, 100);

    /**
     * When Navigation changes
     * 
     * @since 3.92
     */
    $('.metaslider').on('change', '.ms-settings-table select[name="settings[navigation]"]', function () {
        showHideCustomNavigationColor();
    });

    /**
     * Show/hide custom color settings for navigation
     * 
     * @since 3.92
     */
    var showHideCustomNavigationColor = function () {
        var navigation = $('.ms-settings-table select[name="settings[navigation]"]').val();
        if (navigation === 'true' || navigation === 'dots_onhover') {
            $('tr.customizer-navigation').show();
        } else {
            $('tr.customizer-navigation').hide();
        }
    }

    setTimeout(function () {
        showHideCustomNavigationColor();
    }, 100);

    /**
     * When Auto play or Loop changes
     * 
     * @since 3.90
     */
    $('.metaslider').on('change', '.ms-settings-table input[name="settings[autoPlay]"], .ms-settings-table select[name="settings[loop]"]', function () {
        adjustLoop();
    });

    /**
     * When Image crop changes, enable/disable fields inside Crop tab
     * 
     * @since 3.93
     */
    $('.metaslider').on('change', '.ms-settings-table select[name="settings[smartCrop]"]', function () {
        var $this = $(this);
        var el_status = $this.val() == 'true' || $this.val() == 'false' ? true : false;

        $("#metaslider-slides-list tr.slide").each(function () {
            var row = $(this);
            if (row.hasClass('image')) {
                var crop_position = row.find('select.crop_position');
                var recrop_image = row.find('button.recrop_image');

                if (!el_status) {
                    crop_position.attr('disabled', 'disabled');
                    recrop_image.attr('disabled', 'disabled');
                } else {
                    crop_position.removeAttr('disabled');
                    recrop_image.removeAttr('disabled');
                }
            }
        });
    });

    /**
     * Add/remove 'Stop on first slide' option for Loop setting
     * 
     * @since 3.90
     */
    var adjustLoop = function () {
        var autoPlay = $('.ms-settings-table input[name="settings[autoPlay]"]');
        var loop = $('.ms-settings-table select[name="settings[loop]"]');

        if (autoPlay.is(':checked')) {
            // Add 'Stop on first slide' option if doesn't exists
            if (loop.find('option[value="stopOnFirst"]').length === 0) {
                loop.append(`<option value="stopOnFirst">${APP.__('Stop on first slide after looping', 'ml-slider')}</option>`);
            }
        } else {
            // Remove 'Stop on first slide' option
            loop.find('option[value="stopOnFirst"]').remove();
        }
    }
    adjustLoop();

    /**
     * When Progress Bar changes
     * 
     * @since 3.94
     */
    $('.metaslider').on('change', '.ms-settings-table input[name="settings[progressBar]"], .ms-settings-table input[name="settings[infiniteLoop]"]', function () {
        showHideCustomProgressBarColor();
    });

    /**
     * When Extra Effect changes
     * 
     * @since 3.99
     */
    $('.metaslider').on('change', '.ms-settings-table input[name="settings[carouselMode]"], .ms-settings-table select[name="settings[effect]"], .ms-settings-table select[name="settings[extra_effect]"]', function () {
        showHideExtraEffect();
    });

    // Make sure to be in sync when selecting another theme
    window.metaslider.app.EventManager.$on("metaslider/theme-updated", function () {
        setTimeout(() => {
            showHideCustomProgressBarColor();
            addTooltips();
        }, 1000);
    });

    /**
     * Show/hide custom color settings for progress bar
     * 
     * @since 3.92
     */
    var showHideCustomProgressBarColor = function () {
        var carouselMode = $('.ms-settings-table input[name="settings[carouselMode]"]');
        var progressBar = $('.ms-settings-table input[name="settings[progressBar]"]');
        var infiniteLoop = $('.ms-settings-table input[name="settings[infiniteLoop]"]');
        var autoPlay = $('.ms-settings-table input[name="settings[autoPlay]"]');

        var showProgressBar = autoPlay.is(':checked') && (!carouselMode.is(':checked') || !infiniteLoop.is(':checked')) ? true : false;

        progressBar.parents('tr').toggle(showProgressBar);
        $('.slideshow_progress_bar_color').parents('tr.customizer-slideshow').toggle(showProgressBar && progressBar.is(':checked'));
    }
    setTimeout(function () {
        showHideCustomProgressBarColor();
    }, 100);
    
/**
     * Show/hide extra effect
     * 
     * @since 3.99
     */
    var showHideExtraEffect = function () {
        var carouselMode = $('.ms-settings-table input[name="settings[carouselMode]"]');
        var extraEffect = $('.ms-settings-table select[name="settings[extra_effect]"]');

        var showExtraEffect = !carouselMode.is(':checked') ? true : false;
        extraEffect.parents('tr').toggle(showExtraEffect);
    }
    setTimeout(function () {
        showHideExtraEffect();
    }, 100);

    /**
     * Show/hide full width options
     * 
     * @since 3.105
     * 
     */
    $('.metaslider').on('change', '.ms-settings-table input[name="settings[fullWidth]"], .ms-settings-table input[name="settings[forceFullWidth]"], .ms-settings-table input[name="settings[fullWidthTarget]"]', function () {
        showHideFullWidthOptions();
    });

    var showHideFullWidthOptions = function () {
        var table = $('.ms-settings-table');
        var fullWidth = table.find('input[name="settings[fullWidth]"]');
        var forceFullWidth = table.find('input[name="settings[forceFullWidth]"]');
        var fullWidthTarget = table.find('input[name="settings[fullWidthTarget]"]');
    
        forceFullWidth.parents('tr').toggle(fullWidth.is(':checked'));
        fullWidthTarget.parents('tr').toggle(fullWidth.is(':checked') && forceFullWidth.is(':checked'));
    };
    
    showHideFullWidthOptions();

    /**
     * Show/hide image options
     * 
     * @since 3.107
     * 
     */
    $('.metaslider').on('change', '.ms-settings-table select[name="settings[smartCrop]"], .ms-settings-table select[name="settings[smartCropSource]"]', function () {
        showHideImageOptions();
    });

    var showHideImageOptions = function () {
        var table = $('.ms-settings-table');
        var smartCrop = table.find('select[name="settings[smartCrop]"]');
        var smartCropSource = table.find('select[name="settings[smartCropSource]"]');
        var imageWidth = table.find('input[name="settings[imageWidth]"]') || null;
        var imageHeight = table.find('input[name="settings[imageHeight]"]') || null;
        var cropMultiply = table.find('select[name="settings[cropMultiply]"]');
    
        if (smartCrop.val() == 'true') {
            cropMultiply.parents('tr').show();
            smartCropSource.parents('tr').show();
            
            if (smartCropSource.val() == 'image') {
                imageWidth.parents('tr').show();
                imageHeight.parents('tr').show();
            } else {
                imageWidth.parents('tr').hide();
                imageHeight.parents('tr').hide();
            }
        } else {
            smartCropSource.parents('tr').hide();
            imageWidth.parents('tr').hide();
            imageHeight.parents('tr').hide();

            if (smartCrop.val() == 'false') {
                cropMultiply.parents('tr').show();
            } else {
                cropMultiply.parents('tr').hide();
            }
        }
    };
    
    showHideImageOptions();

    /**
     * External image API tabs (Unsplash, Pixabay, ...). Add events everytime the modal is open
     * TODO: right now this replaces the content pane. It might take some time but look for more native integration
     * TODO: It gets a little bit buggy when someone triggers a download and clicks around. Maybe not important.
     */
    var image_api_tabs = [
        {
            source: 'unsplash',
            className: 'unsplash-tab',
            label: function () { return window.metaslider.app.MetaSlider.__('Unsplash Library', 'ml-slider') }
        },
        {
            source: 'pixabay',
            className: 'pixabay-tab',
            label: function () { return window.metaslider.app.MetaSlider.__('Pixabay Library', 'ml-slider') }
        }
    ]

    // Let addons register extra tabs. Read at call-time (not here, at parse-time) so it
    // doesn't matter whether this script or the addon's runs first
    // Drop tabs an addon registers for a source that's already built in here - MetaSlider
    // Slideshow Pro 2.60.0 and older push their own 'pixabayvideo' tab, which would
    // otherwise be appended a second time alongside ours
    var dedupe_api_tabs = function (tabs) {
        var seen = {}
        return tabs.filter(function (tab) {
            if (seen[tab.source]) {
                return false
            }
            seen[tab.source] = true
            return true
        })
    }

    var get_image_api_tabs = function () {
        return dedupe_api_tabs(image_api_tabs.concat(window.metaslider.image_api_tabs || []))
    }

    var get_image_api_tab_selector = function () {
        var tabs = get_image_api_tabs()
        // Avoid returning the invalid selector '.' when there are no tabs at all
        return tabs.length ? '.' + tabs.map(function (tab) { return tab.className }).join(', .') : ''
    }

    var image_api_events = function (event) {
        event.preventDefault()

        // Some things shouldn't happen when we're about to reload
        if (window.metaslider.about_to_reload) {
            return
        }

        // Set this tab as active
        $(this).addClass('active').siblings().removeClass('active')

        // If the image api container exists we don't want to create it again
        if ($('#image-api-container').length) {
            return
        }

        var source = $(this).data('source')

        // Move the content and trigger vue to fetch the data
        // Add a container to house the content
        $(this).parents('.media-frame-router').siblings('.media-frame-content').append('<div id="image-api-container"></div>')

        // Add content to the container
        $('#image-api-container').append('<metaslider-external source="' + source + '" :slideshow-id="' + window.parent.metaslider_slider_id + '" :slide-id="' + window.metaslider.slide_id + '" slide-type="' + (window.metaslider.slide_type || 'image') + '"></metaslider-external>')

        // Tell our app to render a new component
        $(window).trigger('metaslider/initialize_external_api', {
            'selector': '#image-api-container'
        })
    }

    var add_image_apis = window.metaslider.add_image_apis = function (slide_type, slide_id, show_external_apis = true) {

        var APP = window.metaslider.app.MetaSlider;

        // Pro's "Add Slide > Layer Slide" screen (its 'insert-html' media-frame state) - matched by id, not by its translatable label
        var is_layer_screen = $('.media-menu-item.active').is('#menu-item-insert-html')
        if (is_layer_screen && !window.metaslider.pro_supports_imports) {
            return
        }
        window.metaslider.slide_type = is_layer_screen ? 'layer' : 'image'

        // If slide type is set then override the above because we're just updating an image
        if (slide_type) {
            window.metaslider.slide_type = slide_type
        }

        window.metaslider.slide_id = slide_id

        // First remove potentially leftover tabs in case the WP close event doesn't fire
        $(get_image_api_tab_selector()).remove()
        if (show_external_apis) {
            get_image_api_tabs().forEach(function (tab) {
                $('.media-frame-router .media-router').append('<a href="#" data-source="' + tab.source + '" class="text-black hover:text-blue-dark ' + tab.className + ' media-menu-item">' + ( APP && tab.label() ) + '</a>')
            })
            $('.toplevel_page_metaslider').on('click', get_image_api_tab_selector(), image_api_events)
        }

        // Each API will fake the container, so if we click on a native WP container, we should delete the API container
        $('.media-frame-router .media-router .media-menu-item').on('click', function () {

            // Destroy the component (does clean up)
            $(window).trigger('metaslider/destroy_external_api')

            // Additionally set the active tab
            $(this).addClass('active').siblings().removeClass('active')
        })
    }

    /**
     * Remove tabs and events for api type images. Add this when a modal closes to avoid duplicate events
     */
    var remove_image_apis = window.metaslider.remove_image_apis = function () {

        // Some things shouldn't happen when we're about to reload
        if (window.metaslider.about_to_reload) {
            return
        }

        // Tell tell components they are about to be removed
        $(window).trigger('metaslider/destroy_external_api')

        $('.toplevel_page_metaslider').off('click', get_image_api_tab_selector(), image_api_events)
        $(get_image_api_tab_selector()).remove()

        // Discard these only once the modal closes: re-opening an API tab after a native one rebuilds the component from them
        delete window.metaslider.slide_id
        delete window.metaslider.slide_type

        // Since we will destroy the container each time we should add the active class to whatever is first
        $('.media-frame-router .media-router > a').first().trigger('click')
    }

    /**
     * External VIDEO API tabs. Only ever invoked by the Local Video module when picking a
     * slide's main video source - a parallel, video-scoped version of add_image_apis() above.
     */
    var video_api_tabs = [
        {
            source: 'pixabayvideo',
            className: 'pixabayvideo-tab',
            label: function () { return window.metaslider.app.MetaSlider.__('Pixabay Library', 'ml-slider') }
        }
    ]

    // Read at call-time (not here, at parse-time) so it doesn't matter whether this script or
    // the addon's runs first
    var get_video_api_tabs = function () {
        return dedupe_api_tabs(video_api_tabs.concat(window.metaslider.video_api_tabs || []))
    }

    var get_video_api_tab_selector = function () {
        var tabs = get_video_api_tabs()
        // Avoid returning the invalid selector '.' when there are no tabs at all
        return tabs.length ? '.' + tabs.map(function (tab) { return tab.className }).join(', .') : ''
    }

    var add_video_apis = window.metaslider.add_video_apis = function (slide_id) {

        var APP = window.metaslider.app.MetaSlider;

        window.metaslider.slide_type = 'local_video'
        window.metaslider.slide_id = slide_id

        // First remove potentially leftover tabs in case the WP close event doesn't fire
        var video_api_tab_selector = get_video_api_tab_selector()
        $(video_api_tab_selector).remove()
        get_video_api_tabs().forEach(function (tab) {
            $('.media-frame-router .media-router').append('<a href="#" data-source="' + tab.source + '" class="text-black hover:text-blue-dark ' + tab.className + ' media-menu-item">' + ( APP && tab.label() ) + '</a>')
        })
        // An empty delegated selector would throw on every click that bubbles up, so only
        // bind when something actually registered a tab
        if (video_api_tab_selector) {
            $('.toplevel_page_metaslider').on('click', video_api_tab_selector, image_api_events)
        }

        // Each API will fake the container, so if we click on a native WP container, we should delete the API container
        $('.media-frame-router .media-router .media-menu-item').on('click', function () {

            // Destroy the component (does clean up)
            $(window).trigger('metaslider/destroy_external_api')

            // Additionally set the active tab
            $(this).addClass('active').siblings().removeClass('active')
        })
    }

    /**
     * Remove tabs and events for api type videos. Add this when a modal closes to avoid duplicate events
     */
    var remove_video_apis = window.metaslider.remove_video_apis = function () {

        // Some things shouldn't happen when we're about to reload
        if (window.metaslider.about_to_reload) {
            return
        }

        // Tell tell components they are about to be removed
        $(window).trigger('metaslider/destroy_external_api')

        var video_api_tab_selector = get_video_api_tab_selector()
        if (video_api_tab_selector) {
            $('.toplevel_page_metaslider').off('click', video_api_tab_selector, image_api_events)
        }
        $(video_api_tab_selector).remove()

        // Since we will destroy the container each time we should add the active class to whatever is first
        $('.media-frame-router .media-router > a').first().trigger('click')
    }

    /**
     * Announce a status message to screen readers
     *
     * @since 3.114.1
     */
    var speakA11y = function (message) {
        if (window.wp && wp.a11y && wp.a11y.speak && message) {
            wp.a11y.speak(message);
        }
    };

    /**
     * delete a slide using ajax (avoid losing changes)
     */
    $(".metaslider").on('click', '.delete-slide', function (event) {
        event.preventDefault();
        var $this = $(this);
        var data = {
            action: 'delete_slide',
            _wpnonce: metaslider.delete_slide_nonce,
            slide_id: $this.data('slideId'),
            slider_id: window.parent.metaslider_slider_id
        };

        // Set the slider state to deleting
        $this.parents('#slide-' + $this.data('slideId'))
            .removeClass('ms-restored')
            .addClass('ms-deleting')
            .append('<div class="ms-delete-overlay"><i style="height:24px;width:24px"><svg class="ms-spin" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-loader"><line x1="12" y1="2" x2="12" y2="6"/><line x1="12" y1="18" x2="12" y2="22"/><line x1="4.93" y1="4.93" x2="7.76" y2="7.76"/><line x1="16.24" y1="16.24" x2="19.07" y2="19.07"/><line x1="2" y1="12" x2="6" y2="12"/><line x1="18" y1="12" x2="22" y2="12"/><line x1="4.93" y1="19.07" x2="7.76" y2="16.24"/><line x1="16.24" y1="7.76" x2="19.07" y2="4.93"/></svg></i></div>');
        $this.parents('#slide-' + $this.data('slideId'))
            .find('.ms-delete-status')
            .remove();

        $.ajax({
            url: metaslider.ajaxurl,
            data: data,
            type: 'POST',
            error: function (response) {

                // Delete failed. Remove delete state UI
                alert(server_error_message(response, 'There was an error with the server and the action could not be completed.'));
                $slide = $this.parents('#slide-' + $this.data('slideId'));
                $slide.removeClass('ms-deleting');
                $slide.find('.ms-delete-overlay').remove();
            },
            success: function (response) {
                var count = 10;

                // Remove deleting state and add a deleted state with restore option
                setTimeout(function () {
                    $slide = $this.parents('#slide-' + $this.data('slideId'));
                    $slide.addClass('ms-deleted')
                        .removeClass('ms-deleting')
                        .find('.metaslider-ui-controls').append(
                        '<button type="button" class="undo-delete-slide" title="' + metaslider.restore_language + '" data-slide-id="' + $this.data('slideId') + '">' + metaslider.restore_language + '</button>'
                    );
                    $slide.find('.ms-delete-overlay').remove();
                    speakA11y(metaslider.trashed_language);
                    $slide.find('.undo-delete-slide').trigger('focus');

                    // Grab the image from the slide
                    var img = $slide.find('.thumb').css('background-image')
                        .replace(/^url\(["']?/, '')
                        .replace(/["']?\)$/, '');

                    // If the image is the same as the URL then it's empty (external slide type)
                    img = (window.location.href === img) ? '' : img;

                    // @codingStandardsIgnoreStart
                    // Will be refactored in the the next branch
                    // Send a notice to the user
                    // var notice = new MS_Notification(metaslider.deleted_language, metaslider.click_to_undo_language, img);

                    // Fire the notice and set callback to undo
                    // notice.fire(10000, function() {
                    //     jQuery('#slide-' + $this.data('slideId'))
                    //         .addClass('hide-status')
                    //         .find('.undo-delete-slide').trigger('click');
                    // });
                    // @codingStandardsIgnoreEnd

                    // If the trash link isn't there, add it in (without counter)
                    if ('none' == $('.trashed-slides-cont').css('display')) {
                        $('.trashed-slides-cont').css('display', '');
                    }
                }, 1000);
            }
        });
    });

    /**
     * undelete a slide using ajax (avoid losing changes)
     */
    $(".metaslider").on('click', '.undo-delete-slide, .trash-view-restore', function (event) {
        event.preventDefault();
        var $this = $(this);
        var data = {
            action: 'undelete_slide',
            _wpnonce: metaslider.undelete_slide_nonce,
            slide_id: $this.data('slideId'),
            slider_id: window.parent.metaslider_slider_id
        };

        // Remove undo button
        $('#slide-' + $this.data('slideId')).find('.undo-delete-slide').html('');

        // Set the slider state to deleting
        $this.parents('#slide-' + $this.data('slideId'))
            .removeClass('ms-deleted')
            .addClass('ms-deleting')
            .css('padding-top', '31px')
            .append('<div class="ms-delete-overlay"><i style="height:24px;width:24px"><svg class="ms-spin" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-loader"><line x1="12" y1="2" x2="12" y2="6"/><line x1="12" y1="18" x2="12" y2="22"/><line x1="4.93" y1="4.93" x2="7.76" y2="7.76"/><line x1="16.24" y1="16.24" x2="19.07" y2="19.07"/><line x1="2" y1="12" x2="6" y2="12"/><line x1="18" y1="12" x2="22" y2="12"/><line x1="4.93" y1="19.07" x2="7.76" y2="16.24"/><line x1="16.24" y1="7.76" x2="19.07" y2="4.93"/></svg></i></div>');
        $this.parents('#slide-' + $this.data('slideId'))
            .find('.ms-delete-status')
            .remove();
        $this.parents('#slide-' + $this.data('slideId'))
            .find('.delete-slide')
            .focus();

        $.ajax({
            url: metaslider.ajaxurl,
            data: data,
            type: 'POST',
            error: function (response) {

                // Undelete failed. Remove delete state UI
                $slide = $this.parents('#slide-' + $this.data('slideId'));
                $slide.removeClass('ms-restoring').addClass('ms-deleted');
                $slide.find('.ms-delete-overlay').remove();

                alert(server_error_message(response, 'There was an error with the server and the action could not be completed.'));
            },
            success: function (response) {

                // Restore to original state
                $slide = $this.parents('#slide-' + $this.data('slideId'));
                $slide.addClass('ms-restored')
                $slide.removeClass('ms-deleting')
                    .find('.undo-delete-slide, .trash-view-restore').remove();
                $slide.find('.ms-delete-overlay').remove();
                $('#slide-' + $this.data('slideId') + ' .slide-details').after('<span class="ms-delete-status is-success">' + metaslider.restored_language + '</span>');
                speakA11y(metaslider.restored_language);

                // We can try to remove the buton actions too (trashed view)
                $('#slide-' + $this.data('slideId')).find('.row-actions.trash-btns').html('');

                // Grab the image from the slide
                var img = $slide.find('.thumb').css('background-image')
                    .replace(/^url\(["']?/, '')
                    .replace(/["']?\)$/, '');

                // If the image is the same as the URL then it's empty (external slide type)
                img = (window.location.href === img) ? '' : img;

                // @codingStandardsIgnoreStart
                // Will be refactored in the the next branch
                // Send a success notification
                // TODO: fire notification
                // var notice = new MS_Notification(metaslider.restored_language, '', img, 'is-success');

                // Fire the notice
                // notice.fire(5000);
                // @codingStandardsIgnoreEnd
            }
        });
    });

    /**
     * delete a slide permanently using ajax (avoid losing changes)
     */
    $(".metaslider").on('click', '.trash-view-permanent', function (event) {
        event.preventDefault();
        var $this = $(this);
        var data = {
            action: 'permanent_delete_slide',
            _wpnonce: metaslider.permanent_delete_slide_nonce,
            slide_id: $this.data('slideId')
        };

        // Set the slider state to deleting
        $this.parents('#slide-' + $this.data('slideId'))
            .removeClass('ms-restored')
            .addClass('ms-deleting')
            .append('<div class="ms-delete-overlay"><i style="height:24px;width:24px"><svg class="ms-spin" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-loader"><line x1="12" y1="2" x2="12" y2="6"/><line x1="12" y1="18" x2="12" y2="22"/><line x1="4.93" y1="4.93" x2="7.76" y2="7.76"/><line x1="16.24" y1="16.24" x2="19.07" y2="19.07"/><line x1="2" y1="12" x2="6" y2="12"/><line x1="18" y1="12" x2="22" y2="12"/><line x1="4.93" y1="19.07" x2="7.76" y2="16.24"/><line x1="16.24" y1="7.76" x2="19.07" y2="4.93"/></svg></i></div>');
        $this.parents('#slide-' + $this.data('slideId'))
            .find('.ms-delete-status')
            .remove();

        $.ajax({
            url: metaslider.ajaxurl,
            data: data,
            type: 'POST',
            error: function (response) {
                // Delete failed. Remove delete state UI
                alert(server_error_message(response, 'There was an error with the server and the action could not be completed.'));
                $slide = $this.parents('#slide-' + $this.data('slideId'));
                $slide.removeClass('ms-deleting');
                $slide.find('.ms-delete-overlay').remove();
            },
            success: function (response) {
                var count = 10;

                // Remove deleting state and add a deleted state with restore option
                setTimeout(function () {
                    $slide = $this.parents('#slide-' + $this.data('slideId'));
                    $slide.addClass('ms-deleted')
                        .removeClass('ms-deleting')
                        .find('.metaslider-ui-controls').append(
                        '<button type="button" class="undo-delete-slide" title="' + metaslider.restore_language + '" data-slide-id="' + $this.data('slideId') + '">' + metaslider.restore_language + '</button>'
                    );
                    $slide.find('.ms-delete-overlay').remove();

                    // Grab the image from the slide
                    var img = $slide.find('.thumb').css('background-image')
                        .replace(/^url\(["']?/, '')
                        .replace(/["']?\)$/, '');

                    // If the image is the same as the URL then it's empty (external slide type)
                    img = (window.location.href === img) ? '' : img;

                    speakA11y(metaslider.deleted_language);

                    // If the trash link isn't there, add it in (without counter)
                    if ('none' == $('.restore-slide-link').css('display')) {
                        $('.restore-slide-link').css('display', 'inline');
                    }
                }, 1000);
            }
        });
    });

    /**
     * Resize a single slide image 
     * 
     * @since 3.93
     * 
     * @param object el The input[name='resize_slide_id'] element
     */
    var resize_single_slide_image = function (el) {
        return new Promise(function (resolve, reject) {
            var slideshow_width = $("input.width").val();
            var slideshow_height = $("input.height").val();
            var thumb_width = el.attr("data-width");
            var thumb_height = el.attr("data-height");
            var slide_row = el.closest('tr');
            var crop_changed = slide_row.data('crop_changed');

            // Get the current Image crop size value and data-value attributes
            // The value for data-value is updated after all image resize through cropSlidesTheOldWay()
            var crop_multiply = parseInt($("select.cropMultiply").val());
            var prev_crop_multiply = parseInt($("select.cropMultiply").attr('data-value'));
    
            // Check if resizing is needed
            if (thumb_width != slideshow_width 
                    || thumb_height != slideshow_height 
                    || crop_changed 
                    || crop_multiply !== prev_crop_multiply
                ) {
                el.attr("data-width", slideshow_width);
                el.attr("data-height", slideshow_height);
    
                var data = {
                    action: "resize_image_slide",
                    slider_id: window.parent.metaslider_slider_id,
                    slide_id: el.attr("data-slide_id"),
                    _wpnonce: metaslider.resize_nonce
                };
    
                // AJAX call wrapped in a Promise
                $.ajax({
                    type: "POST",
                    data: data,
                    async: false,
                    cache: false,
                    url: metaslider.ajaxurl,
                    success: function (response) {
                        if (crop_changed) {
                            slide_row.data('crop_changed', false);
                        }
                        if (response.data && response.data.thumbnail_url_small) {
                            el.closest('tr.slide').trigger('metaslider/attachment/updated', response.data);
                        }
                        // Resolve the promise on success
                        resolve(response);
                    },
                    error: function (error) {
                        // Reject the promise on failure
                        reject(error);
                    }
                });
            } else {
                // Resolve immediately if no resizing is needed
                resolve("No resizing needed.");
            }
        });
    };
    
    /**
     * Save crop position for a single slide image 
     * 
     * @since 3.93
     * 
     * @param object el The input[name='resize_slide_id'] element
     */
    var crop_position_single_slide_image = function (el) {
        return new Promise(function (resolve, reject) {
            var slide_id = el.attr("data-slide_id");
            var slide_row = el.closest('tr');
            var crop_position = slide_row.find('.crop_position').val();
    
            if (crop_position.length > 0) {
                var data = {
                    action: "crop_position_image_slide",
                    slide_id: slide_id,
                    crop_position: crop_position,
                    _wpnonce: metaslider.resize_nonce
                };
    
                $.ajax({
                    type: "POST",
                    data: data,
                    async: false,
                    cache: false,
                    url: metaslider.ajaxurl,
                    success: function (response) {
                        slide_row.data('crop_changed', true);
                        // Resolve the promise on success
                        resolve(response);
                    },
                    error: function (error) {
                        // Reject the promise on failure
                        reject(error);
                    }
                });
            } else {
                // Resolve immediately if crop position can't be saved
                resolve("Can't save new crop position.");
            }
        });
    };

    // bind an event to the slides table to update the menu order of each slide
    // TODO: Remove this soon
    $(".metaslider").on('resizeSlides', 'table#metaslider-slides-list', function (event) {
        $("tr.slide input[name='resize_slide_id']", this).each(function () {
            resize_single_slide_image($(this));
        });
    });

    $(".metaslider").on('click', 'tr.slide button.recrop_image', function (event) {
        var recrop_image = $(this);
        var resize_slide_id = recrop_image.closest('tr').find("input[name='resize_slide_id']");
        
        recrop_image.attr('disabled',true);
        
        crop_position_single_slide_image(resize_slide_id)
            .then(function(response) {
                console.log('New crop position saved'); 
                return resize_single_slide_image(resize_slide_id);
            })
            .then(function(response) {
                setTimeout(function () {
                    recrop_image.attr('disabled', false);
                    APP && APP.notifySuccess(
                        'metaslider/slide-updated',
                        APP.__('Crop position saved and image cropped', 'ml-slider'),
                        true
                    );
                }, 1000);
            })
            .catch(function(error) {
                // Handle error from either crop_position_single_slide_image() or resize_single_slide_image()
                console.error('There was an error when saving crop position or cropping the image:', error);

                // Specific error message if the error originated in crop_position_single_slide_image()
                if (error instanceof Error && error.message.includes('crop_position_single_slide_image')) {
                    console.error('There was an error when trying to save new crop position:', error);
                }

                setTimeout(function () {
                    APP && APP.notifyError(
                        'metaslider/slide-update-failed',
                        server_error_message(error, APP.__('There was an error when saving crop position or cropping the image', 'ml-slider')),
                        true
                    );
                }, 1000);
            });
    });

    /**
     * Hide 'Click the "Add Slide" button to create your slideshow' notice
     * 
     * @deprecated 3.101
     * @since 3.80
     */
    var hideNoSlidesNotice = function () {
        $('#add-first-slide-notice').hide();
    }

    var a11yTooltipCount = 0;
    /**
     * Tipsy removes the title attribute, so give its text to keyboard and screen reader users
     *
     * @since 3.114.1
     */
    var a11yTooltips = function () {
        $('.tipsy-tooltip, .tipsy-tooltip-top, .tipsy-tooltip-bottom, .tipsy-tooltip-bottom-toolbar').each(function () {
            var $el = $(this);
            var raw = $el.attr('title') || $el.attr('original-title') || '';
            var text = $.trim(new DOMParser().parseFromString(raw, 'text/html').body.textContent || '');
            // The flag and hint span guard against a second run, e.g. after Vue re-renders the markup
            if (!text || $el.is('td') || $el.attr('aria-describedby') || $el.data('msA11yTip') || $el.children('.ms-a11y-tip').length) {
                return;
            }
            $el.data('msA11yTip', true);
            var ownText = $.trim($el.text());
            if ($el.is('input, select, textarea')) {
                // Describe the field; the span lives in body so sibling CSS selectors are untouched
                if ($el.attr('aria-label') !== text) {
                    var tipId = 'ms-tip-' + (++a11yTooltipCount);
                    $('body').append($('<span class="screen-reader-text"></span>').attr('id', tipId).text(text));
                    $el.attr('aria-describedby', tipId);
                }
            } else if ($el.attr('aria-label')) {
                return;
            } else if ($el.is('button, a, [role="button"]')) {
                if (!ownText) {
                    $el.attr('aria-label', text);
                } else if (ownText !== text) {
                    $el.append($('<span class="screen-reader-text ms-a11y-tip"></span>').text(' ' + text));
                }
            } else if ($el.parents('a, button, label').length || $el.find('input, select, textarea, button, a').length) {
                // Inside or around a control: just add the text, a second tab stop would be confusing
                if (ownText !== text) {
                    $el.append($('<span class="screen-reader-text ms-a11y-tip"></span>').text(' ' + text));
                }
            } else if (!ownText) {
                $el.attr({tabindex: '0', role: 'img', 'aria-label': text});
            } else if (ownText !== text) {
                $el.append($('<span class="screen-reader-text ms-a11y-tip"></span>').text(' ' + text));
            }
        });
    }

    // Close open tooltips with Escape
    $(document).on('keydown', function (e) {
        if ('Escape' === e.key && $('.tipsy').length) {
            $('.tipsy').remove();
        }
    });

    // helptext tooltips
    var addTooltips = function () {
        a11yTooltips();
        $('.tipsy-tooltip').tipsy({className: 'msTipsy', live: false, delayIn: 500, html: true, gravity: 'e'});
        $('.tipsy-tooltip-top').tipsy({live: false, delayIn: 500, html: true, gravity: 's'});
        $('.tipsy-tooltip-bottom').tipsy({live: false, delayIn: 500, html: true, gravity: 'n'});
        $('.tipsy-tooltip-bottom-toolbar').tipsy({live: false, delayIn: 500, html: true, gravity: 'n', offset: 2});
    }
    addTooltips();

    // Add tooltips when a new slide (<tr>) is added (to <table>)
    const slidesTable = $('#metaslider-slides-list');
    if (slidesTable.length) {
        const observer = new MutationObserver(
            function (mutationsList, observer) {
                for (const mutation of mutationsList) {
                    if (mutation.type === 'childList' && mutation.addedNodes.length > 0) {
                        addTooltips();
                    }
                }
            }
        );
    
        const observerConfig = { childList: true, subtree: true };
        observer.observe(slidesTable[0], observerConfig);
    }

    // welcome screen dropdown
    $('#sampleslider-btn').on('click', function () {
        window.location.href = $('#sampleslider-options').val();
    });

    if (window.location.href.indexOf("withcaption") > -1) {
        $("input[value='override']").attr('checked', true).trigger('click');
    }

    $("#quickstart-browse-button").click(function(){
        window.create_slides.open();
    });

    //dashboard search query on pagination
    if($("#slideshows-list").length) {
        if($("#search_slideshow-search-input").length) {
            var search_string = $("#search_slideshow-search-input").val();
            if(search_string != "") {
                $("#slideshows-list .pagination-links a").each(function() {
                    this.href = this.href + "&s=" + search_string;
                });
            }
        }
    }

    /**
     * Hide smooth height setting when image crop is disabled
     *
    **/
    if ($('select[name="settings[smartCrop]"]').val() == 'disabled') {
        $('input[name="settings[smoothHeight]"]').closest('tr').show();
    } else {
        $('input[name="settings[smoothHeight]"]').closest('tr').hide();
    }
    $('select[name="settings[smartCrop]"]').change(function(){
        if ($(this).val() == 'disabled') {
            $('input[name="settings[smoothHeight]"]').closest('tr').show();
        } else {
            $('input[name="settings[smoothHeight]"]').closest('tr').hide();
            $('input[name="settings[smoothHeight]"]').prop( "checked", false );
        }
    });

    /* Dismiss legacy setting notices */
    $(document).on( 'click', '.ml-legacy-notice .notice-dismiss', function() {
        var data = {
            action: 'legacy_notification',
            notif_status: 'hide',
            _wpnonce: metaslider.legacy_notification_nonce
        };
        $.ajax({
            url: metaslider.ajaxurl,
            data: data,
            type: 'POST',
            error: function (error) {
                console.log('Something went wrong:' +  error);
            },
            success: function (response) {
                console.log(response);
            }
        });
    
    });

    /* Copy to clipboard on Dashboard Page*/
    $('.copy-shortcode').on('keydown', function (e) {
        if ('Enter' === e.key || ' ' === e.key) {
            e.preventDefault();
            $(this).trigger('click');
        }
    });
    $('.copy-shortcode').click(function() {
        // Read the shortcode only, not the screen reader hint added after it
        var textToCopy = $(this).children('div').first().text() || $(this).text();
        if (window.isSecureContext) {
            navigator.clipboard.writeText(textToCopy);
        } else {
            var $tempElement = $("<input>");
            $("body").append($tempElement);
            $tempElement.val(textToCopy).select();
            document.execCommand("Copy");
            $tempElement.remove();
        }
        $(this).next('.copy-message').fadeIn().delay(1000).fadeOut();
        speakA11y(metaslider.shortcode_copied_language);
    });

    /**
     * Fallback after adding a new slide
     * 
     * @since 3.60
     * 
     * @param {object} data The added slide data 
     * 
     * @return void
     */
    var after_adding_slide_success = window.metaslider.after_adding_slide_success = function ( data ) {
        // Mount the slide to the beginning or end of the list
        var table = $(".metaslider table#metaslider-slides-list");

        if (window.metaslider.newSlideOrder === 'last') {
            table.append(data.html);
        } else {
            table.prepend(data.html);
        }

        $('html, body').animate({
            scrollTop: window.metaslider.newSlideOrder === 'last' 
                ? $($('#slide-'+data.slide_id)).offset().top
                : 0
        }, 2000);
        
        var APP = window.metaslider.app.MetaSlider;
        $(".media-modal-close").click();

        // Add timeouts to give some breating room to the notice animations
        setTimeout(function () {
            if (APP) {
                APP.notifySuccess(
                    'metaslider/slides-created',
                    APP.__('1 slide added successfully', 'ml-slider'),
                    true
                )
            }
            setTimeout(function () {
                APP && APP.triggerEvent('metaslider/save')
            }, 1000);
        }, 1000);
    }

    /**
     * Fallback after imporing slides
     * 
     * @since 3.98
     * 
     * @param {object} data The added slide data 
     * 
     * @return void
     */
    var after_importing_slides_success = window.metaslider.after_importing_slides_success = function ( data ) {
        if (!data) {
            console.error('No data found!');
            return;
        }

        var table = $(".metaslider table#metaslider-slides-list");
        
        data.forEach(function(slide) {
            // Mount the slide to the beginning or end of the list
            // Here we may follow an inverted approach due import 
            window.metaslider.newSlideOrder === 'last' 
                ? table.prepend(slide['html'])
                : table.append(slide['html']);
        });

        // Hide loading box
        $('#loading-add-sample-slides-notice').hide();

        var APP = window.metaslider.app.MetaSlider;

        // Add timeouts to give some breating room to the notice animations
        setTimeout(function () {
            if (APP) {
                const message = data.length == 1 ? APP.__('1 slide added successfully', 'ml-slider') : APP.__('%s slides added successfully')
                APP.notifySuccess(
                    'metaslider/slides-created',
                    APP.sprintf(message, data.length),
                    true
                )
            }
            setTimeout(function () {
                APP && APP.triggerEvent('metaslider/save')
            }, 1000);
        }, 1000);
    }

    /* Add mobile icon for slides with existing mobile setting */
    var show_mobile_icon = function (slide_id) {
        var mobile_label = APP && APP.__('Device options are enabled for this slide. Adjust using the Device tab.', 'ml-slider');
        var mobile_checkboxes = $('#metaslider-slides-list #'+ slide_id +' .mobile-checkbox:checked');
        var icon = '<span class="mobile_setting_enabled float-left tipsy-tooltip-top" title="'+ mobile_label +'"><span class="inline-block mr-1"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-smartphone"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg></span></span>';
        var mobile_enabled = $('#metaslider-slides-list #'+ slide_id +' .slide-details .mobile_setting_enabled');
        if (mobile_checkboxes.length > 0) {
            if(mobile_enabled.length == 0) {
                $('#metaslider-slides-list #'+ slide_id +' .slide-details').append(icon);
            }
        } else {
            mobile_enabled.remove();
        }
    };

    $('#metaslider-slides-list > tbody  > tr').each(function() {
        var tr_id = $(this).attr('id');
        show_mobile_icon(tr_id);
    });

    $('.metaslider').on('click', '.mobile-checkbox', function(){
        var slider_id = $(this).attr('name').replace(/[^0-9]/g,'');
        show_mobile_icon('slide-'+slider_id);
    });

    //thumbnail animation on dashboard page
    $(".slidethumb").each(function() {
        var count = 1; 
        var container = $(this); 
        setInterval(function() {
            count = container.find(":nth-child(" + count + ")").fadeOut().next().length ? count + 1 : 1;
            container.find(":nth-child(" + count + ")").fadeIn();
        }, 2000);
    });

    /**
     * Trigger slideshow save after a quickstart has been created
     *
     * @deprecated 3.106 - We use the native import for the quickstart
     * @since 3.103 - Previously removed on 3.98
     */
    var sampleSlidesWereAdded = function () {
        if (window.location.href.indexOf('metaslider_add_sample_slides_after') !== -1) {
            setTimeout(function () {
                APP && APP.triggerEvent('metaslider/save');
            }, 1000);
        }
    }

    /* Dashboard modal */
    var modalOpener = null;
    $(".open-modal").on("click", function (event) {
        event.preventDefault(); 
        let id = $(this).data("id");
        modalOpener = this;
        $("#modal-" + id).fadeIn();
        $("#overlay-" + id).fadeIn();

        // Empty when "Load Slideshow Usage on Demand" is on, so load it now (#2613)
        let $results = $("#modal-" + id + " .usage-results");
        if ($results.html() === '' || $results.data('failed')) {
            $results.text(metaslider.loading).data('failed', false);
            $.post(metaslider.ajaxurl, {
                action: 'ms_get_slideshow_usage',
                slideshow_id: id,
                METASLIDER_NONCE: metaslider.request_nonce
            }, function (response) {
                if (response.success) {
                    $results.html(response.data.html);
                } else {
                    $results.text(metaslider.usage_error).data('failed', true);
                }
            }).fail(function () {
                // Flag it so reopening the window tries again
                $results.text(metaslider.usage_error).data('failed', true);
            });
        }
        $("#modal-" + id).find('.close-modal').trigger('focus');
    });

    /**
     * Close the View Usage dialog and give focus back
     *
     * @since 3.114.1
     */
    var closeModal = function (id) {
        $("#modal-" + id).fadeOut();
        $("#overlay-" + id).fadeOut();
        if (modalOpener) {
            $(modalOpener).trigger('focus');
            modalOpener = null;
        }
    };

    $(".close-modal, .modal-overlay").on("click", function () {
        closeModal($(this).data("id") || $(this).attr("id").replace("overlay-", ""));
    });

    // Escape closes the dialog and Tab stays inside it
    $(".shortcode-modal").on("keydown", function (e) {
        var id = $(this).attr("id").replace("modal-", "");
        if ('Escape' === e.key) {
            e.preventDefault();
            closeModal(id);
            return;
        }
        if ('Tab' === e.key) {
            var focusable = $(this).find('a[href], button').filter(':visible');
            if (!focusable.length) return;
            if (e.shiftKey && document.activeElement === focusable[0]) {
                e.preventDefault();
                focusable.last().trigger('focus');
            } else if (!e.shiftKey && document.activeElement === focusable[focusable.length - 1]) {
                e.preventDefault();
                focusable.first().trigger('focus');
            }
        }
    }); 
    
    /**
     * Hide slide
     */
    // Stop propagation
    $(".metaslider").on('click', 'button.hide-slide input[type=checkbox]', function(e){
        e.stopPropagation();
    });
    // Button click handler
    $(".metaslider").on('click', 'button.hide-slide', function(e) {
        e.stopPropagation();
        $(this).find('input[type=checkbox]').trigger('click');
        $(this).closest('tr.slide').toggleClass('slide-is-hidden', $(this).find('input[type=checkbox]').is(':checked'));
        $(this).attr('aria-pressed', $(this).find('input[type=checkbox]').is(':checked') ? 'true' : 'false');
    });

    /**
     * Set Hiden slide class on page load
     */
    $(".metaslider button.hide-slide input[type=checkbox]").each(function(i) {
        $(this).closest('tr.slide').toggleClass('slide-is-hidden', $(this).is(':checked'));
    });

    /**
     * Display cancel / create quickstart options when click on a quickstart demo option
     * 
     * @since 3.106
     */
    $('.ms-quickstart-selector a:not([target="_blank"]').on('click', function(e) {
        e.preventDefault();
        var el = $(this);

        // Remove block class for all instances
        $('.quickstart-confirm-wrapper').each(function() {
            $(this).removeClass('block');
            $(this).addClass('hidden');
            $(this).parents('li').find('.quickstart-title-wrapper').addClass('block').removeClass('hidden');
        });

        // Show current instance
        el.parents('li').find('.quickstart-confirm-wrapper').addClass('block').removeClass('hidden');
        el.parents('li').find('.quickstart-title-wrapper').addClass('hidden').removeClass('block');

        // Move focus into the confirm box so keyboard users can answer it
        el.parents('li').find('.quickstart-confirm-wrapper').find('button, a[href]').filter(':visible').first().trigger('focus');
    });

    /**
     * Redirect to quickstart slideshow creation when click on 'yes'
     * 
     * @since 3.106
     */
    $('.quickstart-confirm-wrapper button[data-btn-type="yes"]').on('click', function(e) {
        e.preventDefault();
        var el = $(this);
        var href = el.parents('li').find('a').attr('href') || null;

        if (!href) {
            console.error('href attribute not found!');
            return;
        }

        // Redirect to new custom theme creation
        window.location.href = href;
    });

    /**
     * Hide options when click on 'no' option
     * 
     * @since 3.106
     */
    $('.quickstart-confirm-wrapper button[data-btn-type="no"]').on('click', function(e) {
        e.preventDefault();
        var el = $(this);
        var target = el.parents('li').find('.quickstart-confirm-wrapper') || null;

        if (!target) {
            console.error('Target not found!');
        }

        // Hide current instance
        target.addClass('hidden').removeClass('block');
        target.parents('li').find('.quickstart-title-wrapper').addClass('block').removeClass('hidden');

        // Return focus to the demo the confirm box belongs to
        target.parents('li').find('a').first().trigger('focus');
    });

    /**
     * Open demo slideshow
     * 
     * @since 3.106
     */
    $('.quickstart-confirm-wrapper button[data-btn-type="demo"]').on('click', function(e) {
        e.preventDefault();
        var el = $(this);
        var href = el.attr('data-href') || null;

        if (!href) {
            console.error('href attribute not found!');
            return;
        }

        // Redirect to demo URL
        window.open(href, '_blank');
    });

    /**
     * Toggle all settings boxes on load
     * 
     * @since 3.101
     */
    var toggleSettingsBoxes = function() {
        $('.ms-settings-box').each(function () {
            var box = $(this);
            var isVisible = box.hasClass('ms-on') ? true : false;
            var table = box.find('.ms-settings-box-inner');

            if (isVisible) {
                table.show();
            } else {
                table.hide();
            }
        });
        // Patch to make sure disabled attribute remains for some checkboxes
        $('.disabled-checkbox, .disabled-text').each(function() {
            $(this).attr('disabled', true);
        });
        $('.ms-loading-settings').remove();
        $('.ms-settings-table').fadeIn();
    }
    toggleSettingsBoxes();

    /**
     * Expose each settings section as a heading with an expand/collapse button
     *
     * @since 3.114.1
     */
    var syncSettingsBoxToggle = function (box) {
        box.find('> .ms-highlight .ms-toggle-static').first()
            .attr('aria-expanded', box.hasClass('ms-on') ? 'true' : 'false');
    };
    $('.ms-settings-box').each(function (i) {
        var box = $(this);
        var inner = box.find('> .ms-settings-box-inner').first();
        var toggle = box.find('> .ms-highlight .ms-toggle-static').first();
        if (!inner.attr('id')) {
            inner.attr('id', 'ms-settings-box-' + i);
        }
        box.find('> .ms-highlight').first().attr({role: 'heading', 'aria-level': '2'});
        toggle.attr({role: 'button', 'aria-controls': inner.attr('id')});
        toggle.find('.dashicons').attr('aria-hidden', 'true');
        syncSettingsBoxToggle(box);
        // Other code (e.g. the settings search) also opens and closes sections
        if (window.MutationObserver) {
            new MutationObserver(function () {
                syncSettingsBoxToggle(box);
            }).observe(this, {attributes: true, attributeFilter: ['class']});
        }
    });
    $('.ms-toggle-static').on('keydown', function (e) {
        if (' ' === e.key) {
            e.preventDefault();
            $(this).trigger('click');
        }
    });

    /**
     * Event trigger to show/hide a settings box
     * 
     * @since 3.101
     */
    $('.ms-highlight').on('click', function (e) {
        e.preventDefault();

        var btn = $(this);
        var box = btn.parents('.ms-settings-box');
        var isVisible = box.hasClass('ms-on') ? true : false;
        var table = box.find('.ms-settings-box-inner');

        box.removeClass('ms-on ms-off');

        if (isVisible) {
            table.hide();
            box.addClass('ms-off');
        } else {
            table.show();
            box.addClass('ms-on');
        }
    });

    /**
     * Quickstart tabs
     * 
     * @since 3.106
     */
    $('#quickstart-screen .tabs li a').on('click', function(e) {
        e.preventDefault();

        var el = $(this);
        var href = el.attr('href') || null;

        if (!href || $('.tabs-content-wrapper > div' + href).length === 0) {
            console.error('href attribute not found!');
            return;
        }

        // Hide all tabs content
        $('.tabs-content-wrapper > div').each(function() {
            $(this).hide();
        });

        // Remove active class from all tabs
        $('#quickstart-screen .tabs li').each(function() {
            $(this).removeClass('selected');
        });

        // Show new active tab content
        $('.tabs-content-wrapper > div' + href).each(function() {
            $(this).show();
        });

        // Set new active tab
        el.parent().addClass('selected');
    });

    /**
     * Quickstart filters
     * 
     * @since 3.106
     */
    var quickstartFilters = function() {
        /*var filter = $(this).val();
        var items = $('ul.ms-quickstart-selector > li');
        console.log(filter);*/
        const filters = {
            features: $('#ms-qs-slide-features').val(),
            price: $('#ms-qs-slide-price').val(),
            theme: $('#ms-qs-slide-theme').val(),
            animation: $('#ms-qs-slide-animation').val(),
            integration: $('#ms-qs-slide-integration').val(),
            type: $('#ms-qs-slide-type').val()
        };

        $('ul.ms-quickstart-selector > li').each(function () {

            const $el = $(this);
            const no_results_box = $('#ms-quickstart-no-results');

            const data = {
                features: $el.data('features') || [],
                price: $el.data('price'),
                theme: $el.data('theme'),
                animation: $el.data('animation') || [],
                integration: $el.data('integration') || [],
                type: $el.data('type') || []
            };

            let visible = true;

            // array filters (must include selected value)
            if (filters.features && !data.features.includes(filters.features)) visible = false;
            if (filters.integration && !data.integration.includes(filters.integration)) visible = false;
            if (filters.type && !data.type.includes(filters.type)) visible = false;
            if (filters.animation && !data.animation.includes(filters.animation)) visible = false;

            // string filters (exact match)
            if (filters.price && data.price !== filters.price) visible = false;
            if (filters.theme && data.theme !== filters.theme) visible = false;

            $el.toggle(visible);

            // Show no results message?
            if ($('ul.ms-quickstart-selector > li:visible').length > 0) {
                no_results_box.hide();
            } else {
                no_results_box.show();
            }
        });
    }
    $('#ms-qs-filters select').on('change', quickstartFilters);

    // Announce the number of matching demos after the filters change
    $('#ms-qs-filters select').on('change', function () {
        var noResults = $('#ms-quickstart-no-results');
        if (noResults.is(':visible')) {
            speakA11y($.trim(noResults.text()));
        } else if (metaslider.quickstart_results_language) {
            speakA11y(metaslider.quickstart_results_language.replace('%d', $('ul.ms-quickstart-selector > li:visible').length));
        }
    });

    /**
     * Quickstart reset filters
     * 
     * @since 3.106
     */
    $('#ms-qs-slide-reset').on('click', function () {
        $('#ms-qs-filters select').val('').trigger('change');
    });

    /**
     * Quickstart filter active class toggle
     * 
     * @since 3.106
     */
    $('#ms-qs-filters select').on('change', function () {
        $(this).toggleClass('ms-qs-filter-active', !!$(this).val()?.length);
    });

    /**
     * Switch sections to show/hide based on selected case
     * 
     * @since 3.106
     * */
    $('#ms-qs-sections > a').on('click', function(e) {
        var section = $(this).attr('data-section');
        if (section == 'false') {
            return;
        }

        e.preventDefault();

        // Hide all the sections
        $('.section-content-wrapper > div').hide();

        // Show the selected section
        $('.section-content-wrapper').find('#' + section).show();
    });
});

/**
 * Various helper functions to use throughout
 */
var MetaSlider_Helpers = {

    /**
     * Various helper functions to use throughout
     *
     * @param  string string A string to capitalise
     * @return string Returns capitalised string
     */
    capitalize: function (string) {
        return string.replace(/\b\w/g, function (l) {
            return l.toUpperCase();
        });
    }
};
