(function ($) {
    'use strict';

    // --- Modals ---
    function openModal(id) { $('#' + id).show(); }
    function closeAllModals() { $('.kp-modal').hide(); }
    $(document).on('click', '.kp-modal-close', closeAllModals);
    $(document).on('click', '.kp-modal', function (e) {
        if ($(e.target).hasClass('kp-modal')) closeAllModals();
    });

    // --- Add Walk ---
    $('#kp-add-walk-btn, #kp-add-walk-btn-empty').on('click', function (e) {
        e.preventDefault();
        openModal('kp-modal-add-walk');
    });

    $('#kp-form-add-walk').on('submit', function (e) {
        e.preventDefault();
        var $btn = $(this).find('[type=submit]');
        var $msg = $(this).find('.kp-msg');
        $btn.prop('disabled', true);
        $msg.text('').removeClass('error');

        $.post(kp_admin.ajax_url, {
            action:        'kp_add_walk',
            nonce:         kp_admin.nonce,
            walk_date:     $(this).find('[name=walk_date]').val(),
            meeting_point: $(this).find('[name=meeting_point]').val(),
            description:   $(this).find('[name=description]').val(),
            min_capacity:  $(this).find('[name=min_capacity]').val(),
            max_capacity:  $(this).find('[name=max_capacity]').val(),
            price_per_person: $(this).find('[name=price_per_person]').val(),
        }, function (res) {
            $btn.prop('disabled', false);
            if (res.success) {
                $msg.text(res.data.msg);
                setTimeout(function () { location.reload(); }, 900);
            } else {
                $msg.addClass('error').text(res.data.msg);
            }
        });
    });

    // --- Delete Walk ---
    $(document).on('click', '.kp-btn-delete-walk', function () {
        if (!confirm('Naozaj chcete odstrániť tento termín?')) return;
        var id = $(this).data('id');
        var $row = $(this).closest('tr');
        $.post(kp_admin.ajax_url, { action: 'kp_delete_walk', nonce: kp_admin.nonce, walk_id: id }, function (res) {
            if (res.success) $row.fadeOut(300);
            else alert(res.data.msg);
        });
    });

    // --- Cena termínu (zľava na konkrétny dátum) ---
    $(document).on('click', '.kp-btn-price', function () {
        $('#price_walk_id').val($(this).data('id'));
        $('#price_value').val($(this).data('price') || '');
        $('#price_walk_date').text($(this).data('date') || '');
        $('#kp-form-price').find('.kp-msg').text('').removeClass('error');
        openModal('kp-modal-price');
    });

    $('#kp-form-price').on('submit', function (e) {
        e.preventDefault();
        var $btn = $(this).find('[type=submit]');
        var $msg = $(this).find('.kp-msg');
        $btn.prop('disabled', true);
        $msg.text('').removeClass('error');

        $.post(kp_admin.ajax_url, {
            action:           'kp_update_walk_price',
            nonce:            kp_admin.nonce,
            walk_id:          $('#price_walk_id').val(),
            price_per_person: $(this).find('[name=price_per_person]').val(),
        }, function (res) {
            $btn.prop('disabled', false);
            if (res.success) {
                $msg.text(res.data.msg);
                setTimeout(function () { location.reload(); }, 900);
            } else {
                $msg.addClass('error').text(res.data.msg);
            }
        });
    });

    // --- Reschedule ---
    $(document).on('click', '.kp-btn-reschedule', function () {
        $('#rs_walk_id').val($(this).data('id'));
        $('#rs_meeting_point').val($(this).data('meeting') || '');
        openModal('kp-modal-reschedule');
    });

    $('#kp-form-reschedule').on('submit', function (e) {
        e.preventDefault();
        var $btn = $(this).find('[type=submit]');
        var $msg = $(this).find('.kp-msg');
        $btn.prop('disabled', true);
        $msg.text('').removeClass('error');

        $.post(kp_admin.ajax_url, {
            action:             'kp_reschedule_walk',
            nonce:              kp_admin.nonce,
            walk_id:            $('#rs_walk_id').val(),
            new_date:           $(this).find('[name=new_date]').val(),
            new_meeting_point:  $(this).find('[name=new_meeting_point]').val(),
            reason:             $(this).find('[name=reason]').val(),
        }, function (res) {
            $btn.prop('disabled', false);
            if (res.success) {
                $msg.text(res.data.msg);
                setTimeout(function () { location.reload(); }, 1200);
            } else {
                $msg.addClass('error').text(res.data.msg);
            }
        });
    });

    // --- Cancel Walk ---
    $(document).on('click', '.kp-btn-cancel-walk', function () {
        $('#cancel_walk_id').val($(this).data('id'));
        openModal('kp-modal-cancel');
    });

    $('#kp-form-cancel').on('submit', function (e) {
        e.preventDefault();
        var $btn = $(this).find('[type=submit]');
        var $msg = $(this).find('.kp-msg');
        $btn.prop('disabled', true);
        $msg.text('').removeClass('error');

        $.post(kp_admin.ajax_url, {
            action:   'kp_cancel_walk',
            nonce:    kp_admin.nonce,
            walk_id:  $('#cancel_walk_id').val(),
            reason:   $(this).find('[name=reason]').val(),
        }, function (res) {
            $btn.prop('disabled', false);
            if (res.success) {
                $msg.text(res.data.msg);
                setTimeout(function () { location.reload(); }, 1200);
            } else {
                $msg.addClass('error').text(res.data.msg);
            }
        });
    });

    // --- Confirm Payment ---
    $(document).on('click', '.kp-btn-confirm-payment', function () {
        if (!confirm('Potvrdíte platbu pre túto rezerváciu?')) return;
        var id   = $(this).data('id');
        var $row = $(this).closest('tr');
        var $btn = $(this);
        $btn.prop('disabled', true);

        $.post(kp_admin.ajax_url, { action: 'kp_confirm_payment', nonce: kp_admin.nonce, booking_id: id }, function (res) {
            if (res.success) {
                $row.find('.kp-badge-orange').replaceWith('<span class="kp-badge kp-badge-green">✓ Zaplatené</span>');
                $btn.remove();
            } else {
                alert(res.data.msg);
                $btn.prop('disabled', false);
            }
        });
    });

    // --- Cancel Booking ---
    $(document).on('click', '.kp-btn-cancel-booking', function () {
        if (!confirm('Naozaj zrušiť túto rezerváciu?')) return;
        var id   = $(this).data('id');
        var $row = $(this).closest('tr');
        $row.find('.kp-btn-confirm-payment, .kp-btn-cancel-booking').prop('disabled', true);

        $.post(kp_admin.ajax_url, { action: 'kp_cancel_booking', nonce: kp_admin.nonce, booking_id: id }, function (res) {
            if (res.success) $row.css('opacity', 0.45).find('td:nth-child(8)').text('Zrušený');
            else alert(res.data.msg);
        });
    });

    // --- Settings ---
    $('#kp-settings-form').on('submit', function (e) {
        e.preventDefault();
        var $btn = $(this).find('[type=submit]');
        var $msg = $(this).find('.kp-msg');
        $btn.prop('disabled', true);
        $msg.text('').removeClass('error');

        var data = { action: 'kp_save_settings', nonce: kp_admin.nonce };
        $.each($(this).serializeArray(), function () { data[this.name] = this.value; });

        $.post(kp_admin.ajax_url, data, function (res) {
            $btn.prop('disabled', false);
            if (res.success) {
                $msg.text(res.data.msg);
                // Show connect button if credentials were just saved
                setTimeout(function () { location.reload(); }, 800);
            } else {
                $msg.addClass('error').text(res.data.msg);
            }
        });
    });

    // --- Disconnect Google Calendar ---
    $('#kp-gcal-disconnect').on('click', function () {
        if (!confirm('Odpojiť Google Kalendár?')) return;
        $.post(kp_admin.ajax_url, { action: 'kp_gcal_disconnect', nonce: kp_admin.nonce }, function (res) {
            if (res.success) location.reload();
        });
    });

})(jQuery);
