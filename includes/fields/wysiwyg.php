<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


class Atshift_CFS_wysiwyg extends Atshift_CFS_field
{

    function __construct() {
        $this->name = 'wysiwyg';
        $this->label = __( 'Wysiwyg Editor', 'atshift-fields-maintenance-for-custom-field-suite' );

        // add the "code" button
        add_filter( 'mce_external_plugins', [ $this, 'mce_external_plugins' ], 20 );
    }


    function html( $field ) {
        $field->value = null === $field->value ? '' : $field->value;
    ?>
        <div class="wp-editor-wrap">
            <div class="wp-media-buttons">
                <?php do_action( 'media_buttons' ); ?>
            </div>
            <div class="wp-editor-container">
                <textarea name="<?php echo esc_attr( $field->input_name ); ?>" class="wp-editor-area <?php echo esc_attr( $field->input_class ); ?>" style="height:300px"><?php echo esc_textarea( $field->value ); ?></textarea>
            </div>
        </div>
    <?php
    }


    function options_html( $key, $field ) {
    ?>
        <tr class="field_option field_option_<?php echo esc_attr( $this->name ); ?>">
            <td class="label">
                <label><?php esc_html_e( 'Formatting', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></label>
            </td>
            <td>
                <?php
                    atshift_fields_maintenance_for_custom_field_suite()->create_field( [
                        'type' => 'select',
                        'input_name' => 'cfs[fields]['  . $this->normalize_admin_key( $key ) . '][options][formatting]',
                        'options' => [
                            'choices' => [
                                'default' => __( 'Default', 'atshift-fields-maintenance-for-custom-field-suite' ),
                                'none' => __( 'None (bypass filters)', 'atshift-fields-maintenance-for-custom-field-suite' )
                            ],
                            'force_single' => true,
                        ],
                        'value' => $this->get_option( $field, 'formatting', 'default' ),
                    ] );
                ?>
            </td>
        </tr>
        <tr class="field_option field_option_<?php echo esc_attr( $this->name ); ?>">
            <td class="label">
                <label><?php esc_html_e( 'Validation', 'atshift-fields-maintenance-for-custom-field-suite' ); ?></label>
            </td>
            <td>
                <?php
                    atshift_fields_maintenance_for_custom_field_suite()->create_field( [
                        'type' => 'true_false',
                        'input_name' => 'cfs[fields]['  . $this->normalize_admin_key( $key ) . '][options][required]',
                        'input_class' => 'true_false',
                        'value' => $this->get_option( $field, 'required' ),
                        'options' => [ 'message' => __( 'This is a required field', 'atshift-fields-maintenance-for-custom-field-suite' ) ],
                    ] );
                ?>
            </td>
        </tr>
    <?php
    }


    function input_head( $field = null ) {
        $tinymce_content_style = $this->get_tinymce_content_style();

        // make sure the user has WYSIWYG enabled
        if ( 'true' == get_user_meta( get_current_user_id(), 'rich_editing', true ) ) {
            if ( ! is_admin() ) {
    ?>
        <div class="hidden"><?php wp_editor( '', 'cfswysi', [ 'tinymce' => [ 'content_style' => $tinymce_content_style ] ] ); ?></div>
    <?php
            }
    ?>
        <?php wp_add_inline_script( 'atshift-cfs-validation', atshift_cfs_capture_output( function() use ( $tinymce_content_style ) { ?>
        (function($) {

            var wpautop;
            var resize;
            var wysiwyg_count = 0;
            var cfsCodePluginUrl = '<?php echo esc_js( ATSHIFT_CFS_URL . '/assets/js/tinymce/code.min.js' ); ?>';
            var cfsEditorContentStyle = <?php echo wp_json_encode( $tinymce_content_style ); ?>;

            function ensurePlugin(settings, plugin, url) {
                var plugins = settings.plugins ? settings.plugins.split(',') : [];

                if (plugins.indexOf(plugin) < 0) {
                    plugins.push(plugin);
                }
                settings.plugins = plugins.join(',');

                if (url) {
                    settings.external_plugins = settings.external_plugins || {};
                    settings.external_plugins[plugin] = url;
                }
            }

            function ensureContentStyle(settings, style) {
                if (!style) {
                    return;
                }

                if (!settings.content_style) {
                    settings.content_style = style;
                    return;
                }

                if (settings.content_style.indexOf('atshift-cfs-editor-font-reset') < 0) {
                    settings.content_style += "\n" + style;
                }
            }

            function getWysiwygHeight($textarea) {
                var height = parseInt($textarea.attr('data-cfs-wysiwyg-height'), 10);

                if (!height) {
                    height = parseInt($textarea[0].style.height, 10);
                }

                if (!height) {
                    height = parseInt($textarea.css('height'), 10);
                }

                return height || 300;
            }

            function restoreMovedEditor($textarea, editor) {
                var iframe = editor.iframeElement;

                if (!iframe || editor.getDoc() === iframe.contentDocument) {
                    return editor;
                }

                // Moving a metabox can replace the iframe document without replacing TinyMCE.
                var value = editor.getContent({ format: 'raw' });
                var settings = $.extend({}, editor.settings);
                var dirty = editor.isDirty();
                var input_id = $textarea.attr('id');

                editor.remove();
                $textarea.val(value);
                editor = new tinyMCE.Editor(input_id, settings, tinyMCE);
                editor.on('init', function() {
                    editor.setDirty(dirty);
                    scheduleWysiwygRefresh($textarea.closest('.cfs_wysiwyg'));
                });
                editor.render();
                return editor;
            }

            function refreshWysiwygEditors($context) {
                if ('undefined' === typeof tinyMCE || !tinyMCE.get) {
                    return;
                }

                $context = $context && $context.length ? $context : $(document);

                $context.find('.cfs_wysiwyg .wysiwyg').add($context.filter('.cfs_wysiwyg .wysiwyg')).each(function() {
                    var $textarea = $(this);
                    var input_id = $textarea.attr('id');
                    var editor = input_id ? tinyMCE.get(input_id) : null;
                    var $wrap = $textarea.closest('.wp-editor-wrap');
                    var $container;
                    var $iframe;
                    var minHeight;
                    var currentHeight;
                    var currentWidth;

                    if (!editor || !editor.initialized) {
                        return;
                    }

                    editor = restoreMovedEditor($textarea, editor);
                    if (!editor.initialized || !$wrap.is(':visible')) {
                        return;
                    }

                    $container = editor.getContainer ? $(editor.getContainer()) : $();
                    $iframe = editor.iframeElement ? $(editor.iframeElement) : $container.find('iframe').first();
                    minHeight = getWysiwygHeight($textarea);
                    currentHeight = $iframe.length ? $iframe.height() : 0;
                    currentWidth = $wrap.find('.wp-editor-container').innerWidth() || ($container.length ? $container.parent().width() : 0);

                    if ($iframe.length && (!currentHeight || currentHeight < (minHeight * 0.75))) {
                        $iframe.height(minHeight);
                        currentHeight = minHeight;
                    }

                    if (editor.theme && editor.theme.resizeTo && currentWidth) {
                        try {
                            editor.theme.resizeTo(currentWidth, Math.max(currentHeight, minHeight));
                        } catch (e) {}
                    }

                    try {
                        editor.fire('ResizeEditor');
                    } catch (e) {}

                    if (editor.nodeChanged) {
                        editor.nodeChanged();
                    }
                });
            }

            function scheduleWysiwygRefresh($context) {
                refreshWysiwygEditors($context);
                window.setTimeout(function() {
                    refreshWysiwygEditors($context);
                }, 80);
                window.setTimeout(function() {
                    refreshWysiwygEditors($context);
                }, 250);
            }

            function watchBlockEditorMetaboxes() {
                var root = document.getElementById('editor');
                if (!$('body').hasClass('block-editor-page') || !root || !window.MutationObserver) {
                    return;
                }

                var pending = false;
                var observer = new MutationObserver(function(records) {
                    var moved = records.some(function(record) {
                        return Array.prototype.some.call(record.addedNodes, function(node) {
                            return node.nodeType === 1 && ($(node).is('.cfs_wysiwyg') || $(node).find('.cfs_wysiwyg').length);
                        });
                    });

                    if (!moved || pending) {
                        return;
                    }
                    pending = true;
                    window.setTimeout(function() {
                        pending = false;
                        $(root).find('.cfs_wysiwyg:not(.ready)').init_wysiwyg();
                        scheduleWysiwygRefresh($(root));
                    }, 0);
                });
                observer.observe(root, { childList: true, subtree: true });
            }

            $(function() {
                watchBlockEditorMetaboxes();
                $(document).on('cfs/ready', '.cfs_add_field', function() {
                    $('.cfs_wysiwyg:not(.ready)').init_wysiwyg();
                });
                $('.cfs_wysiwyg').init_wysiwyg();

                $(document).on('cfs/layout/changed', function(event) {
                    scheduleWysiwygRefresh($(event.target));
                });

                // set the active editor
                $(document).on('click', 'a.add_media', function() {
                    var editor_id = $(this).closest('.wp-editor-wrap').find('.wp-editor-area').attr('id');
                    wpActiveEditor = editor_id;
                });
            });

            $.fn.init_wysiwyg = function() {
                this.each(function() {
                    var $wysiwyg = $(this);
                    var $editor = $wysiwyg.find('.wysiwyg');

                    if ($wysiwyg.hasClass('ready') || ($('body').hasClass('block-editor-page') && $wysiwyg.closest('#metaboxes').length)) {
                        return;
                    }

                    $wysiwyg.addClass('ready');

                    // generate css id
                    wysiwyg_count = wysiwyg_count + 1;
                    var input_id = 'cfs_wysiwyg_' + wysiwyg_count;

                    // set the wysiwyg css id
                    $editor.attr('id', input_id);
                    $editor.attr('data-cfs-wysiwyg-height', getWysiwygHeight($editor));
                    $wysiwyg.find('a.add_media').attr('data-editor', input_id);

                    // if all editors on page are in 'text' tab, tinyMCE.settings will not be set
                    if ('undefined' === typeof tinyMCE.settings || Object.keys(tinyMCE.settings).length === 0) {

                        // let's pull from tinyMCEPreInit for main content area (if it's set)
                        if ('undefined' !== typeof tinyMCEPreInit && 'undefined' !== typeof tinyMCEPreInit.mceInit.content) {
                            tinyMCE.settings = tinyMCEPreInit.mceInit.content;
                        }
                        // otherwise, setup basic settings object
                        else {
                            tinymce.settings = {
                                wpautop : true,
                                resize : 'vertical',
                                toolbar2 : 'code'
                            };
                        }
                    }

                    // add the "code" button
                    if ('undefined' !== typeof tinyMCE.settings.toolbar2) {
                        if (tinyMCE.settings.toolbar2.indexOf('code') < 0) {
                            tinyMCE.settings.toolbar2 += ',code';
                        }
                    }

                    // create wysiwyg
                    wpautop = tinyMCE.settings.wpautop;
                    resize = tinyMCE.settings.resize;

                    ensurePlugin(tinyMCE.settings, 'code', cfsCodePluginUrl);
                    ensurePlugin(tinyMCE.settings, 'link');
                    ensureContentStyle(tinyMCE.settings, cfsEditorContentStyle);

                    tinyMCE.settings.wpautop = false;
                    tinyMCE.settings.resize = 'vertical';
                    tinyMCE.execCommand('mceAddEditor', false, input_id);
                    tinyMCE.settings.wpautop = wpautop;
                    tinyMCE.settings.resize = resize;

                    var editor = tinyMCE.get(input_id);
                    if (editor && !editor.initialized) {
                        editor.on('init', function() {
                            scheduleWysiwygRefresh($wysiwyg);
                        });
                    }
                    scheduleWysiwygRefresh($wysiwyg);
                });
            };

            $('.meta-box-sortables, .cfs_loop').on('sortstart', function(event, ui) {
                // Only moved editors lose their iframe document; leave other fields untouched.
                var $scope = ui && ui.item ? ui.item : $(this);
                tinyMCE.settings.wpautop = false;
                tinyMCE.settings.resize = 'vertical';
                $scope.find('.wysiwyg').each(function() {
                    tinyMCE.execCommand('mceRemoveEditor', false, $(this).attr('id'));
                });
            });

            $('.meta-box-sortables, .cfs_loop').on('sortstop', function(event, ui) {
                var $scope = ui && ui.item ? ui.item : $(this);
                $scope.find('.wysiwyg').each(function() {
                    tinyMCE.execCommand('mceAddEditor', false, $(this).attr('id'));
                });
                tinyMCE.settings.wpautop = wpautop;
                tinyMCE.settings.resize = resize;
                scheduleWysiwygRefresh($scope);
            });
        })(jQuery);
        <?php } ) ); ?>
    <?php
        }
    }


    function mce_external_plugins( $plugins ) {
        if ( version_compare( get_bloginfo( 'version' ), '3.9', '>=' ) ) {
            $plugins['code'] = ATSHIFT_CFS_URL . '/assets/js/tinymce/code.min.js';
        }
        return $plugins;
    }


    function format_value_for_input( $value, $field = null ) {
        return $this->normalize_editor_input_value( $value );
    }


    function pre_save( $value, $field = null ) {
        return $this->normalize_editor_input_value( $value );
    }


    function format_value_for_api( $value, $field = null ) {
        $formatting = $this->get_option( $field, 'formatting', 'default' );
        $value = $this->normalize_editor_input_value( $value );
        return ( 'none' == $formatting ) ? $value : apply_filters( 'the_content', $value );
    }
}
