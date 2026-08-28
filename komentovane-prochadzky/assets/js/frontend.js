(function ($) {
    'use strict';

    var selectedWalk = null;

    $(function () {
        loadWalks();
        bindEvents();
    });

    function loadWalks() {
        var $list = $('#kp-walks-list');
        $list.html('<div class="kp-loading">Načítavam termíny…</div>');

        $.post(kp_data.ajax_url, {
            action: 'kp_get_walks',
            nonce:  kp_data.nonce
        }, function (res) {
            if (!res.success || !res.data.length) {
                $list.html('<div class="kp-no-walks">Momentálne nie sú dostupné žiadne termíny. Sledujte nás pre ďalšie dátumy.</div>');
                return;
            }
            var html = '';
            $.each(res.data, function (i, w) {
                var few = w.spots_left <= 3;
                var spotsLabel = w.spots_left === 1 ? '1 voľné miesto' : w.spots_left + ' voľných miest';
                html +=
                    '<div class="kp-walk-card">' +
                        '<div class="kp-walk-card-info">' +
                            '<div class="kp-walk-card-date">' + esc(w.date_label) + '</div>' +
                            (w.meeting ? '<div class="kp-walk-card-meeting">&#128205; ' + esc(w.meeting) + '</div>' : '') +
                            priceTag(w) +
                        '</div>' +
                        '<div class="kp-walk-card-right">' +
                            '<span class="kp-spots-badge' + (few ? ' kp-few' : '') + '">' + spotsLabel + '</span>' +
                            '<button class="kp-select-btn" data-walk=\'' + JSON.stringify(w) + '\'>Vybrať &rarr;</button>' +
                        '</div>' +
                    '</div>';
            });
            $list.html(html);
        }).fail(function () {
            $list.html('<div class="kp-no-walks">Chyba pri načítavaní termínov. Skúste obnoviť stránku.</div>');
        });
    }

    function bindEvents() {
        /* Vybrať termín */
        $(document).on('click', '.kp-select-btn', function (e) {
            e.stopPropagation();
            selectedWalk = $(this).data('walk');
            showStep2();
        });

        /* Späť */
        $(document).on('click', '#kp-back-btn', function () {
            selectedWalk = null;
            $('#kp-booking-form')[0].reset();
            $('#kp-form-error').hide();
            updatePrice();
            $('#kp-step-2').hide();
            $('#kp-step-1').show();
            scrollToWrap();
        });

        /* Počet osôb → aktualizuj cenu */
        $(document).on('change', '#kp_num_people', updatePrice);

        /* Odoslanie */
        $(document).on('submit', '#kp-booking-form', function (e) {
            e.preventDefault();
            submitBooking();
        });
    }

    function showStep2() {
        if (!selectedWalk) return;

        $('#kp_walk_id').val(selectedWalk.id);

        $('#kp-selected-info').html(
            '<strong>' + esc(selectedWalk.date_label) + '</strong>' +
            (selectedWalk.meeting ? '<br>&#128205; ' + esc(selectedWalk.meeting) : '') +
            '<br>Voľné miesta: <strong>' + selectedWalk.spots_left + '</strong>' +
            '<br>Cena: <strong>' + esc(priceLabel(selectedWalk)) + ' € / osoba</strong>' +
            (selectedWalk.discounted ? ' <span class="kp-discount-badge">zľava</span>' : '')
        );

        // Nastav max počet osôb podľa voľných miest
        var $sel = $('#kp_num_people');
        $sel.empty();
        var max = Math.min(selectedWalk.spots_left, 10);
        for (var i = 1; i <= max; i++) {
            $sel.append('<option value="' + i + '">' + i + '</option>');
        }

        updatePrice();
        $('#kp-step-1').hide();
        $('#kp-step-2').show();
        scrollToWrap();
    }

    /* Cena za osobu vybraného termínu; kp_data.price je len záloha pre stav bez výberu. */
    function unitPrice(walk) {
        var p = walk && walk.price !== undefined && walk.price !== null
            ? parseFloat(walk.price)
            : parseFloat(kp_data.price);
        return isNaN(p) ? 0 : p;
    }

    function priceLabel(walk) {
        return unitPrice(walk).toFixed(2).replace('.', ',');
    }

    function priceTag(walk) {
        if (!walk) return '';
        var label = '<div class="kp-walk-card-price">' + esc(priceLabel(walk)) + ' € / osoba';
        if (walk.discounted) {
            label += ' <span class="kp-discount-badge">zľava</span>';
        }
        return label + '</div>';
    }

    function updatePrice() {
        var n     = parseInt($('#kp_num_people').val()) || 1;
        var total = (n * unitPrice(selectedWalk)).toFixed(2).replace('.', ',');
        $('#kp-price-total').text(total + ' €');
    }

    function submitBooking() {
        var $btn = $('#kp-submit-btn');
        var $err = $('#kp-form-error');
        $err.hide();
        $btn.prop('disabled', true).text('Odosielam…');

        $.post(kp_data.ajax_url, {
            action:     'kp_submit_booking',
            nonce:      kp_data.nonce,
            walk_id:    $('#kp_walk_id').val(),
            first_name: $('#kp_first_name').val(),
            last_name:  $('#kp_last_name').val(),
            email:      $('#kp_email').val(),
            phone:      $('#kp_phone').val(),
            num_people: $('#kp_num_people').val()
        }, function (res) {
            $btn.prop('disabled', false).text('Prihlásiť sa');
            if (res.success) {
                showStep3(res.data);
            } else {
                $err.text(res.data.msg).show();
            }
        }).fail(function () {
            $btn.prop('disabled', false).text('Prihlásiť sa');
            $err.text('Nastala chyba. Skúste znova.').show();
        });
    }

    function showStep3(data) {
        $('#kp-success-msg').text(data.msg);
        $('#kp-success-price').text('€' + data.total_price);
        if (data.darujme_url) {
            $('#kp-darujme-btn').attr('href', data.darujme_url).show();
        } else {
            $('#kp-darujme-btn').hide();
        }
        $('#kp-step-2').hide();
        $('#kp-step-3').show();
        scrollToWrap();
    }

    function scrollToWrap() {
        var $wrap = $('#kp-booking-wrap');
        if ($wrap.length) {
            $('html, body').animate({ scrollTop: $wrap.offset().top - 40 }, 280);
        }
    }

    function esc(str) {
        return $('<div>').text(str).html();
    }

})(jQuery);
