(function (blocks, element, i18n) {
    var config = window.CFSBlockEditor || {};
    var groups = config.groups || [];
    var createElement = element.createElement;
    var __ = i18n.__;

    // Block Editor saves legacy metaboxes without reloading their hidden inputs.
    if (window.wp.apiFetch && window.wp.data) {
        function revisionInput(name) {
            return document.querySelector('input[name="cfs[' + name + ']"]');
        }
        function updateRevision(response, header, name) {
            var revision = response.headers && response.headers.get(header);
            if (revision && /^[a-f0-9]{64}$/.test(revision)) {
                document.querySelectorAll('input[name="cfs[' + name + ']"]').forEach(function (input) {
                    input.value = revision;
                });
            }
        }
        window.wp.apiFetch.use(function (options, next) {
            var body = options.body;
            var nativeInput = revisionInput('native_revision');
            var fieldsInput = revisionInput('write_revision');
            var path = options.path && options.path.split('?')[0];
            var coreSave = config.postRestPath && (path === config.postRestPath || path === config.postRestPath + '/autosaves') &&
                ['POST', 'PUT', 'PATCH'].indexOf(options.method) !== -1 && nativeInput && fieldsInput;
            var metaboxSave = options.url === window._wpMetaBoxUrl && options.method === 'POST' &&
                body && typeof body.has === 'function' && body.has('cfs[write_revision]');
            if (!coreSave && !metaboxSave) {
                return next(options);
            }
            var parse = options.parse !== false;
            if (coreSave) {
                options = Object.assign({}, options, {parse: false, headers: Object.assign({}, options.headers, {
                    'X-Atshift-CFS-Native-Revision': nativeInput.value,
                    'X-Atshift-CFS-Revision': fieldsInput.value
                })});
            } else {
                body.set('cfs[revision_response]', '1');
                if (nativeInput) body.set('cfs[native_revision]', nativeInput.value);
            }
            return next(options).then(function (response) {
                updateRevision(response, 'X-Atshift-CFS-Native-Revision', 'native_revision');
                if (metaboxSave) updateRevision(response, 'X-Atshift-CFS-Revision', 'write_revision');
                window.wp.data.dispatch('core/notices').removeNotice('atshift-cfs-save-error');
                return coreSave && parse ? response.json() : response;
            }).catch(function (error) {
                window.wp.data.dispatch('core/notices').createErrorNotice(config.saveConflict, {
                    id: 'atshift-cfs-save-error', isDismissible: true
                });
                if (coreSave && parse && typeof error.json === 'function') {
                    return error.json().then(function (parsed) { throw parsed; });
                }
                throw error;
            });
        });
    }

    groups.forEach(function (group) {
        blocks.registerBlockType(group.name, {
            apiVersion: 3,
            title: group.blockTitle,
            description: config.description || __('Displays a CFS field group.', 'atshift-fields-maintenance-for-custom-field-suite' ),
            category: config.category || 'atshift-cfs',
            icon: 'feedback',
            attributes: {
                groupId: {
                    type: 'number',
                    default: group.id
                }
            },
            supports: {
                html: false,
                reusable: false
            },
            edit: function () {
                return createElement(
                    'div',
                    { className: 'atshift-cfs-block-editor-placeholder' },
                    createElement('strong', {}, group.title),
                    createElement(
                        'span',
                        {},
                        (config.fieldGroup || __('Field Group', 'atshift-fields-maintenance-for-custom-field-suite' )) + ' / ' +
                            (config.fieldCount || __('Fields', 'atshift-fields-maintenance-for-custom-field-suite' )) + ': ' + group.fieldCount
                    ),
                    0 === group.fieldCount ? createElement('em', {}, config.noFields || __('No fields in this group.', 'atshift-fields-maintenance-for-custom-field-suite' )) : null
                );
            },
            save: function () {
                return null;
            }
        });
    });

    if (config.hidePanels && config.hidePanels.length && window.wp.domReady) {
        window.wp.domReady(function () {
            var hidePostTitle = config.hidePanels.indexOf('post-title') !== -1;
            var hideRevisions = config.hidePanels.indexOf('post-revisions') !== -1 || config.hidePanels.indexOf('revisions') !== -1;
            var panelNames = config.hidePanels.filter(function (panelName) {
                return 'post-title' !== panelName && 'post-revisions' !== panelName && 'revisions' !== panelName;
            });
            var editor;

            if (hidePostTitle) {
                document.body.classList.add('atshift-cfs-hide-post-title');
            }

            if (hideRevisions) {
                document.body.classList.add('atshift-cfs-hide-revisions');
            }

            if (!panelNames.length || !window.wp.data) {
                return;
            }

            editor = window.wp.data.dispatch('core/editor');

            if (!editor || 'function' !== typeof editor.removeEditorPanel) {
                editor = window.wp.data.dispatch('core/edit-post');
            }

            if (!editor || 'function' !== typeof editor.removeEditorPanel) {
                return;
            }

            panelNames.forEach(function (panelName) {
                editor.removeEditorPanel(panelName);
            });
        });
    }
})(window.wp.blocks, window.wp.element, window.wp.i18n);
