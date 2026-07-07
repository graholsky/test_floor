(function ($) {
    $(document).ready(function () {
        var $includes = $('[data-include]');
        var remaining = $includes.length;

        function done() {
            $(document).trigger('includes:loaded');
        }

        if (remaining === 0) {
            done();
            return;
        }

        $includes.each(function () {
            var $el = $(this);
            $el.load($el.data('include'), function () {
                if (--remaining === 0) {
                    done();
                }
            });
        });
    });
})(jQuery);
