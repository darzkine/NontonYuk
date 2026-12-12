/**
 * "Tiket Saya": renders the logged-in customer's e-tickets and supports
 * cancelling upcoming tickets before showtime starts.
 */
(function () {
    'use strict';

    var all = [];
    var query = '';

    function $(id) {
        return document.getElementById(id);
    }

    function statusBadge(status) {
        var map = {
            PAID: 'bg-lime text-forest',
            PENDING: 'bg-amber-100 text-amber-700',
            CANCELLED: 'bg-red-100 text-red-600'
        };

        return '<span class="rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wider ' +
            (map[status] || 'bg-gray-100 text-gray-600') + '">' + window.NyUI.escapeHtml(status) + '</span>';
    }

    function ticketCard(booking) {
        var poster = window.NyUI.posterFrame(booking.poster_path, booking.movie_title, 'aspect-[2/3] w-full rounded-xl');
        var seats = (booking.seat_codes || []).join(', ') || '—';
        var cancelBtn = booking.is_cancellable
            ? '<button type="button" data-cancel-booking="' + booking.booking_id + '" ' +
                'data-booking-code="' + window.NyUI.escapeHtml(booking.booking_code) + '" ' +
                'class="no-print mt-2 w-full rounded-full border border-red-200 px-3 py-1.5 text-[11px] font-bold text-red-600 transition hover:bg-red-50">' +
                'Batalkan tiket</button>'
            : '';

        return '<article class="ticket-card fade-up overflow-hidden rounded-3xl bg-white shadow-card ring-1 ring-black/5">' +
            '<div class="flex flex-col gap-4 p-4 sm:flex-row sm:p-5">' +
                '<div class="w-24 shrink-0">' + poster + '</div>' +
                '<div class="min-w-0 flex-1">' +
                    '<div class="flex flex-wrap items-center gap-2">' +
                        statusBadge(booking.payment_status) +
                        '<span class="text-[11px] font-medium text-gray-400">Dipesan ' +
                            window.NyUI.escapeHtml(window.NyUI.dateLabel(String(booking.booking_time).slice(0, 10), 'short')) + '</span>' +
                    '</div>' +
                    '<h2 class="mt-2 text-lg font-extrabold leading-tight tracking-tight text-charcoal">' +
                        window.NyUI.escapeHtml(booking.movie_title) + '</h2>' +
                    '<p class="mt-1 text-sm text-gray-500">' + window.NyUI.escapeHtml(booking.cinema_name) + ' · ' +
                        window.NyUI.escapeHtml(booking.studio_name) + ' · ' + window.NyUI.escapeHtml(booking.kecamatan) + '</p>' +
                    '<div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">' +
                        '<div><p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Tanggal</p>' +
                            '<p class="mt-0.5 text-sm font-bold text-charcoal">' + window.NyUI.escapeHtml(window.NyUI.dateLabel(booking.show_date)) + '</p></div>' +
                        '<div><p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Jam</p>' +
                            '<p class="mt-0.5 text-sm font-bold text-charcoal">' + window.NyUI.escapeHtml(booking.start_time) + ' WIB</p></div>' +
                        '<div><p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Kursi</p>' +
                            '<p class="mt-0.5 text-sm font-bold text-forest">' + window.NyUI.escapeHtml(seats) + '</p></div>' +
                        '<div><p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Total</p>' +
                            '<p class="mt-0.5 text-sm font-extrabold text-charcoal">' + window.NyUI.rupiah(booking.total_price) + '</p></div>' +
                    '</div>' +
                '</div>' +
                '<div class="flex w-full shrink-0 flex-col justify-between rounded-2xl bg-bg p-4 sm:w-44">' +
                    '<div>' +
                        '<p class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Kode booking</p>' +
                        '<p class="mt-1 font-mono text-[13px] font-bold tracking-tight text-forest">' +
                            window.NyUI.escapeHtml(booking.booking_code) + '</p>' +
                    '</div>' +
                    '<div class="barcode mt-4 h-10 w-full rounded opacity-80" aria-hidden="true"></div>' +
                    '<p class="mt-2 text-right text-[10px] font-semibold text-gray-400">' +
                        (booking.payment_status === 'CANCELLED' ? 'Dibatalkan' : 'Tunjukkan ke petugas') + '</p>' +
                    cancelBtn +
                '</div>' +
            '</div>' +
        '</article>';
    }

    function render() {
        var list = $('tickets-list');
        if (!list) { return; }

        var needle = query.toLowerCase();
        var filtered = all.filter(function (booking) {
            if (!needle) { return true; }
            return String(booking.booking_code).toLowerCase().indexOf(needle) !== -1 ||
                String(booking.movie_title).toLowerCase().indexOf(needle) !== -1;
        });

        var count = $('ticket-count');
        if (count) {
            count.textContent = all.length + ' tiket tersimpan';
        }

        if (filtered.length === 0) {
            list.innerHTML = window.NyUI.emptyState({
                title: all.length === 0 ? 'Belum ada tiket' : 'Tiket tidak ditemukan',
                description: all.length === 0
                    ? 'Yuk pilih film favoritmu — e-ticket akan muncul di sini setelah pemesanan.'
                    : 'Coba kata kunci lain, misalnya kode booking TIX-…',
                actionHtml: '<a href="' + window.NyApi.BASE + '#now-showing" class="btn-lime">Pilih film</a>'
            });
            return;
        }

        list.innerHTML = filtered.map(ticketCard).join('');
        window.NyUI.observeFade(list);
    }

    function load() {
        var list = $('tickets-list');

        if (!window.NyApi.token()) {
            window.sessionStorage.setItem('ny_open_login', '1');
            window.location.href = window.NyApi.BASE;
            return;
        }

        if (list) {
            list.innerHTML = '<div class="skeleton h-40 w-full rounded-3xl"></div><div class="skeleton h-40 w-full rounded-3xl"></div>';
        }

        window.NyApi.get('api/my-bookings')
            .then(function (data) {
                all = data.bookings || [];
                render();
            })
            .catch(function (error) {
                if (list) {
                    window.NyUI.errorState(list, error.message, 'Muat ulang tiket');
                }
            });
    }

    async function cancelTicket(bookingId, code) {
        if (!window.confirm('Batalkan tiket "' + code + '"? Kursi akan dilepas kembali ke studio.')) {
            return;
        }

        try {
            await window.NyApi.post('api/bookings/' + bookingId + '/cancel', {});
            window.NyUI.toast('Tiket ' + code + ' berhasil dibatalkan.', 'success');
            load();
        } catch (error) {
            window.NyUI.toast(error.message, 'error');
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        window.NyUI.observeFade();
        load();

        var search = $('ticket-search');
        if (search) {
            search.addEventListener('input', window.NyUI.debounce(function (event) {
                query = event.target.value.trim();
                render();
            }, 250));
        }

        var print = $('print-tickets');
        if (print) {
            print.addEventListener('click', function () { window.print(); });
        }
    });

    document.addEventListener('click', function (event) {
        if (event.target.closest('#tickets-list [data-retry]')) {
            load();
            return;
        }

        var cancelBtn = event.target.closest('[data-cancel-booking]');
        if (cancelBtn) {
            cancelTicket(Number(cancelBtn.dataset.cancelBooking), cancelBtn.dataset.bookingCode || '');
        }
    });
})();
