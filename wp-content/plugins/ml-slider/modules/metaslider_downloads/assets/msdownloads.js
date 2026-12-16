/**
 * MetaSlider Downloads slides in the slideshow editor: duplicating, the download and term
 * pickers, the order fields, the slide count notice and the caption editor.
 *
 * @since 3.116.0
 */
window.jQuery(function ($) {
    if (typeof metaslider_msdownloads === 'undefined' || ! window.metaslider || ! window.metaslider.app) {
        return;
    }

    var APP = window.metaslider.app.MetaSlider;
    var EventManager = window.metaslider.app.EventManager;

    /**
     * Duplicate a slide and mount the copy in the slide list
     */
    $('.metaslider').on('click', '.duplicate-slide-msdownloads', function (event) {
        event.preventDefault();

        $.ajax({
            url: window.metaslider.ajaxurl,
            type: 'POST',
            data: {
                action: 'duplicate_msdownloads_slide',
                slide_id: $(this).data('slide-id'),
                slider_id: window.metaslider_slider_id,
                nonce: metaslider_msdownloads.duplicate_slide_nonce
            },
            error: function (error) {
                var message = error && error.responseJSON && typeof error.responseJSON.data === 'string' && error.responseJSON.data;
                APP && APP.notifyError('metaslider/slide-duplicate-failed', message || metaslider_msdownloads.duplicate_failed, true);
            },
            success: function (response) {
                var compiled = window.metaslider.app.Vue.compile(response.data.html);
                var row = (new window.metaslider.app.Vue({
                    render: compiled.render,
                    staticRenderFns: compiled.staticRenderFns
                }).$mount()).$el;

                if (window.metaslider.newSlideOrder === 'last') {
                    $('#metaslider-slides-list > tbody').append(row);
                } else {
                    $('#metaslider-slides-list > tbody').prepend(row);
                }

                $([document.documentElement, document.body]).animate({
                    scrollTop: window.metaslider.newSlideOrder === 'last' ? $('#slide-' + response.data.slide_id).offset().top : 0
                }, 2000);

                // Give the notice animations some room before saving
                setTimeout(function () {
                    APP && APP.triggerEvent('metaslider/slide-duplicated');
                    setTimeout(function () {
                        APP && APP.triggerEvent('metaslider/save');
                    }, 1000);
                }, 1000);
            }
        });
    });

    /**
     * Download search and term pickers
     */
    var initPickers = function () {
        if (! $.fn.select2) {
            return;
        }

        $('tr.msdownloads .ms-msdownloads-select-multiple').each(function () {
            if (! $(this).hasClass('select2-hidden-accessible')) {
                $(this).select2({ width: '100%', placeholder: metaslider_msdownloads.search_placeholder });
            }
        });

        $('tr.msdownloads .ms-msdownloads-search-downloads').each(function () {
            if ($(this).hasClass('select2-hidden-accessible')) {
                return;
            }

            $(this).select2({
                width: '100%',
                placeholder: metaslider_msdownloads.search_placeholder,
                allowClear: true,
                ajax: {
                    url: window.metaslider.ajaxurl,
                    dataType: 'json',
                    method: 'post',
                    delay: 250,
                    data: function (params) {
                        return {
                            search: params.term || '',
                            action: 'search_posts_msdownloads',
                            nonce: metaslider_msdownloads.search_posts_nonce
                        };
                    },
                    processResults: function (data) {
                        return {
                            results: $.map(data || [], function (item) {
                                return { id: item.id, text: item.title };
                            })
                        };
                    }
                }
            });
        });
    };

    /**
     * The count notice can't be recalculated in the browser, so say a reload is needed
     */
    var showCountOutdated = function (row) {
        row.find('.msdownloads-count-text p').eq(0).hide();
        row.find('.msdownloads-count-text p').eq(1).show();
    };

    $('.metaslider').on('change', 'tr.msdownloads .msdownloads-filters :input, tr.msdownloads .msdownloads-approach, tr.msdownloads [name$="[settings][number_of_posts]"], tr.msdownloads [name$="[settings][order_by]"], tr.msdownloads [name$="[settings][posts_with_no_image]"]', function () {
        showCountOutdated($(this).closest('tr.slide'));
    });

    /**
     * Hide the direction for random order
     */
    $('.metaslider').on('change', 'tr.msdownloads .msdownloads-order-by', function () {
        var row = $(this).closest('tr.slide');
        row.find('.msdownloads-order').toggle($(this).val() !== 'rand');
    });

    /**
     * Caption editor, with a menu to insert download details
     */
    var insertIntoTextarea = function (textarea, text) {
        var el = textarea[0];
        var start = el.selectionStart || 0;
        var end = el.selectionEnd || 0;
        var value = textarea.val();

        textarea.val(value.substring(0, start) + text + value.substring(end)).trigger('change');
    };

    var tagOptions = function (editorElement) {
        var select = $(editorElement).closest('tr.slide').find('select.ms-msdownloads-template-tags');

        return select.find('option').not(':disabled').map(function () {
            return { text: $(this).text(), value: $(this).val() };
        }).get();
    };

    /**
     * Ask for the download button colors, then insert the shortcode, like the PublishPress Cart buy button
     *
     * @since 3.116.0
     *
     * @param {Object}   editor   TinyMCE editor
     * @param {Function} onInsert Called after the shortcode is inserted
     */
    var openButtonDialog = function (editor, onInsert) {
        var text = metaslider_msdownloads.button_dialog;
        var fields = [
            { id: 'background', label: text.background, value: '#111111' },
            { id: 'color', label: text.color, value: '#ffffff' },
            { id: 'background-hover', label: text.background_hover, value: '#404040' },
            { id: 'color-hover', label: text.color_hover, value: '#ffffff' }
        ];

        editor.windowManager.open({
            title: text.title,
            body: {
                type: 'panel',
                items: fields.map(function (field) {
                    return {
                        type: 'htmlpanel',
                        html: '<label class="tox-label">' + field.label + '</label>'
                            + '<div class="ms-color-tooltip-wrapper"><input type="text" class="colorpicker ms-msdownloads-button-color" data-option="' + field.id + '" value="' + field.value + '" data-alpha-enabled="true" /></div>'
                    };
                })
            },
            buttons: [
                { type: 'cancel', name: 'cancel', text: text.cancel },
                { type: 'submit', name: 'submit', text: text.insert, primary: true }
            ],
            onSubmit: function (api) {
                var options = fields.map(function (field) {
                    var value = $('.tox-dialog-wrap .ms-msdownloads-button-color[data-option="' + field.id + '"]').val() || field.value;
                    return field.id + '="' + value.replace(/"/g, '') + '"';
                });

                editor.insertContent('[metaslider_downloads_slide_button id="{id}" ' + options.join(' ') + ']');
                onInsert();
                api.close();
            }
        });

        // The dialog's fields are in the DOM only after open() returns
        setTimeout(function () {
            if (window.metaslider.init_color_picker) {
                window.metaslider.init_color_picker('.tox-dialog-wrap .ms-msdownloads-button-color', window.metaslider);
            }
        }, 100);
    };

    var TAGS_WITH_LIMIT = ['cats', 'tags', 'content', 'content_with_formatting'];

    /**
     * Ask how many categories, tags or words to show, then insert the tag, like the WooCommerce slide in Pro
     *
     * @since 3.116.0
     *
     * @param {Object}   editor   TinyMCE editor
     * @param {string}   tag      Tag name without braces, e.g. cats
     * @param {Function} onInsert Called after the tag is inserted
     */
    var openLimitDialog = function (editor, tag, onInsert) {
        var text = metaslider_msdownloads.tag_dialog;
        var labels = text.limits[tag];
        var hasLinks = tag === 'cats' || tag === 'tags';

        var items = function (limited) {
            var list = [
                {
                    type: 'selectbox',
                    name: 'elements',
                    items: [
                        { text: labels.all, value: 'all' },
                        { text: labels.limited, value: 'limited' }
                    ]
                }
            ];

            if (limited) {
                list.push({ type: 'input', name: 'limit', label: labels.instructions });
            }

            if (hasLinks) {
                list.push({ type: 'checkbox', name: 'links', label: text.enable_links });
            }

            return list;
        };

        var dialog = function (limited, data) {
            return {
                title: text.configuration.replace('%s', labels.option),
                body: { type: 'panel', items: items(limited) },
                buttons: [
                    { type: 'cancel', name: 'cancel', text: text.cancel },
                    { type: 'submit', name: 'submit', text: text.insert, primary: true }
                ],
                initialData: data,
                onChange: function (api) {
                    var current = api.getData();

                    // Show or hide the number field when the choice changes
                    if ((current.elements === 'limited') !== limited) {
                        api.redial(dialog(current.elements === 'limited', $.extend({ limit: tag === 'content' ? '10' : '1' }, current)));
                    }
                },
                onSubmit: function (api) {
                    var current = api.getData();
                    var result = tag;

                    if (current.elements === 'limited') {
                        var limit = parseInt(current.limit, 10);

                        if (! (limit > 0)) {
                            window.alert(text.enter_number);
                            return;
                        }

                        result += ' limit=' + limit;
                    }

                    if (hasLinks && current.links === false) {
                        result += ' links=false';
                    }

                    editor.insertContent('{' + result + '}');
                    onInsert();
                    api.close();
                }
            };
        };

        var initial = { elements: 'all' };
        if (hasLinks) {
            initial.links = true;
        }

        editor.windowManager.open(dialog(false, initial));
    };

    /**
     * Pick a download detail from a searchable list, like "Insert Product Details" on the PublishPress Cart slide
     *
     * @since 3.116.0
     *
     * @param {Object}   editor   TinyMCE editor
     * @param {Function} onInsert Called after the tag is inserted
     */
    var openTagDialog = function (editor, onInsert) {
        var text = metaslider_msdownloads.tag_dialog;
        var options = tagOptions(editor.getElement());
        var limitTag = function (value) {
            var match = value.match(/^\{(.*?)\}$/);
            return match && TAGS_WITH_LIMIT.indexOf(match[1]) !== -1 ? match[1] : false;
        };

        var select = '<select id="ms-msdownloads-tag-select" style="width:100%;">'
            + options.map(function (option) {
                return '<option value="' + $('<div>').text(option.value).html() + '">' + $('<div>').text(option.text).html() + '</option>';
            }).join('')
            + '</select>';

        editor.windowManager.open({
            title: text.title,
            body: {
                type: 'panel',
                items: [{ type: 'htmlpanel', html: select }]
            },
            buttons: [
                { type: 'cancel', text: text.cancel },
                { type: 'submit', text: text.insert, primary: true }
            ],
            onSubmit: function (api) {
                var value = $('#ms-msdownloads-tag-select').val();
                var tag = value ? limitTag(value) : false;

                api.close();

                if (tag) {
                    openLimitDialog(editor, tag, onInsert);
                } else if (value) {
                    editor.insertContent(value);
                    onInsert();
                }
            }
        });

        // The dialog's fields are in the DOM only after open() returns
        setTimeout(function () {
            var dialog = $('.tox-dialog').last();
            var field = $('#ms-msdownloads-tag-select');
            var submit = dialog.find('.tox-dialog__footer button.tox-button:not(.tox-button--secondary)');
            var updateSubmit = function () {
                submit.text(limitTag(field.val() || '') ? text.continue : text.insert);
            };

            dialog.addClass('ms-insert-tags-panel-wrapper');

            if ($.fn.select2) {
                field.select2({ dropdownParent: dialog, width: '100%' });
                field.on('select2:open', function () {
                    setTimeout(function () {
                        $('.select2-search__field').attr('placeholder', text.search);
                    }, 1);
                });
            }

            field.on('change', updateSubmit);
            updateSubmit();
        }, 100);
    };

    var hasEditor = typeof tinymce !== 'undefined' && Number(metaslider_msdownloads.caption_editor);

    if (hasEditor) {
        var shared = window.metaslider.app.captionEditor;

        var configuration = $.extend(shared ? shared.defaults() : {}, {
            // An array, like Pro's WooCommerce slide: TinyMCE then wraps the buttons instead of hiding them behind "..."
            toolbar: [
                'undo redo bold italic underline strikethrough removeformat forecolor fontsizeinput lineheight link unlink alignleft aligncenter alignright add_image add_icon styles code | device_options add_button ms_msdownloads_tags'
            ],
            menubar: false,
            plugins: 'code link',
            line_height_formats: '0.8 0.9 1 1.1 1.2 1.3 1.4 1.5 1.6 1.7 1.8 1.9 2 2.1 2.2 2.3 2.4 2.5 2.6 2.7 2.8 2.9 3',
            branding: false,
            promotion: false,
            height: 280,
            forced_root_block: 'div',
            convert_urls: false,
            setup: function (editor) {
                var updateContent = function () {
                    var el = document.getElementById(editor.id);
                    if (el) {
                        el.value = editor.getContent();
                    }
                };

                editor.on('input', updateContent);
                editor.on('ExecCommand', updateContent);
                editor.on('change', updateContent);

                // Same "Shortcodes" menu as the WooCommerce slide, with the device options first
                if (shared) {
                    shared.registerButtons(editor, [
                        {
                            text: metaslider_msdownloads.shortcodes.button,
                            onAction: function () {
                                openButtonDialog(editor, updateContent);
                            }
                        }
                    ]);
                }

                editor.ui.registry.addButton('ms_msdownloads_tags', {
                    text: metaslider_msdownloads.insert_tag,
                    onAction: function () {
                        openTagDialog(editor, updateContent);
                    }
                });
            }
        });

        // Registered so the slide list can rebuild the editor after slides are reordered
        if (typeof window.metaslider.tinymce.find(function (obj) { return obj.type === 'msdownloads'; }) === 'undefined') {
            window.metaslider.tinymce.push({ type: 'msdownloads', configuration: configuration });
        }
    }

    var initEditor = function (textarea) {
        if (! tinymce.get(textarea.id)) {
            tinymce.init($.extend({
                selector: '#' + textarea.id,
                init_instance_callback: function () {
                    textarea.parentNode.classList.remove('ms-editor-pending');
                }
            }, configuration));
        }
    };

    // TinyMCE sizes its toolbar when it starts, so wait until the editor is on screen (its tab may be hidden), like Pro does
    var editorObserver = hasEditor && typeof IntersectionObserver !== 'undefined'
        ? new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    editorObserver.unobserve(entry.target);
                    initEditor(entry.target);
                }
            });
        }, { rootMargin: '400px 0px' })
        : null;

    var loadEditors = function () {
        if (! hasEditor) {
            // Without the editor, the plain list inserts tags into the textarea
            $('tr.msdownloads select.ms-msdownloads-template-tags').show();
            $('.metaslider-ui textarea.wysiwyg-msdownloads').parent().removeClass('ms-editor-pending');
            return;
        }

        $('.metaslider-ui textarea.wysiwyg-msdownloads').each(function () {
            var id = $(this).attr('id');

            if (! id || tinymce.get(id)) {
                return;
            }

            if (editorObserver) {
                editorObserver.observe(this);
            } else {
                initEditor(this);
            }
        });
    };

    $('.metaslider').on('change', 'tr.msdownloads select.ms-msdownloads-template-tags', function () {
        var tag = $(this).val();

        if (tag) {
            insertIntoTextarea($(this).closest('tr.slide').find('textarea.wysiwyg-msdownloads'), tag);
        }

        $(this).prop('selectedIndex', 0);
    });

    var refresh = function () {
        initPickers();
        loadEditors();
    };

    // Editors wait for "metaslider/app-loaded": the app replaces the slide rows when it mounts, which would leave a dead copy of an earlier editor
    if (EventManager) {
        initPickers();
    } else {
        refresh();
    }

    if (EventManager) {
        EventManager.$on(['metaslider/app-loaded', 'metaslider/slides-created', 'metaslider/slide-duplicated'], refresh);
        EventManager.$on(['metaslider/save-success'], function () {
            $('tr.msdownloads').each(function () {
                showCountOutdated($(this));
            });
        });
    }
});
