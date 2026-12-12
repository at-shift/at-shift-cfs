(function ($) {
    function input(name) { return document.querySelector('input[name="cfs[' + name + ']"]'); }
    // Bind after core's ready handlers so wp_autosave has been added to the payload.
    $(window).on('load', function () {
        $(document).on('heartbeat-send.atshiftCfs', function (event, data) {
            var native = input('native_revision');
            var fields = input('write_revision');
            if (data.wp_autosave && native && fields) {
                data.wp_autosave.atshift_cfs_native_revision = native.value;
                data.wp_autosave.atshift_cfs_field_revision = fields.value;
            }
        });
        $(document).on('heartbeat-tick.atshiftCfs', function (event, data) {
            var revision = data.atshift_cfs_native_revision;
            if (revision && /^[a-f0-9]{64}$/.test(revision) && data.wp_autosave && data.wp_autosave.success) {
                document.querySelectorAll('input[name="cfs[native_revision]"]').forEach(function (element) {
                    element.value = revision;
                });
            }
        });
    });
})(jQuery);
