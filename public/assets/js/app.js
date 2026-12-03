(function ($) {
    'use strict';

    // Attach the CSRF token to same-origin AJAX requests.
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });

    // Show/hide password fields.
    $(document).on('click', '[data-toggle-password]', function () {
        var target = $($(this).attr('data-toggle-password'));
        var isPassword = target.attr('type') === 'password';

        target.attr('type', isPassword ? 'text' : 'password');
        $(this).find('i').toggleClass('bi-eye bi-eye-slash');
        $(this).attr('aria-label', isPassword ? 'Hide password' : 'Show password');
    });

    // Prevent duplicate submissions and show a loading state.
    $(document).on('submit', 'form[data-loading]', function () {
        var $form = $(this);

        if ($form.data('submitting')) {
            return false;
        }

        $form.data('submitting', true);
        $form.find('button[type="submit"]').prop('disabled', true).each(function () {
            $(this).find('.spinner-border').removeClass('d-none');
            $(this).find('.btn-label').addClass('opacity-75');
        });
    });

    // Confirm destructive actions before submitting.
    $(document).on('submit', 'form[data-confirm]', function (event) {
        var message = $(this).attr('data-confirm');

        if (message && !window.confirm(message)) {
            event.preventDefault();
            return false;
        }
    });

    // Success alerts fade out; errors stay until dismissed.
    window.setTimeout(function () {
        $('.alert-success').fadeOut(250, function () {
            $(this).remove();
        });
    }, 6000);
})(jQuery);
