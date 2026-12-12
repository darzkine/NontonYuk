/**
 * Seat picker: date strip, live showtime filters, seat map and booking submit.
 * Correctly resolves deep-linked `?showtime=<id>` across today AND future dates.
 */
(function () {
    'use strict';

    var cfg = window.NY_BOOKING || {};
    var MAX_SEATS = 6;

    var state = {
        movie: null,
        showtimes: [],
        studios: null,
        date: window.NyUI.isoToday(),
        extraDates: [],
        kecamatan: '',
        cinema: '',
        type: '',
        showtime: null,
        seats: [],
        selected: [],
        busy: false,
        seatVisible: false
    };

    function $(id) {
        return document.getElementById(id);
    }

    function setText(id, value) {
        var el = $(id);
        if (el) { el.textContent = value; }
    }

    function money(value) {
        return window.NyUI.rupiah(value);
    }

    // ------------------------------------------------------------------
    // Movie header
    // ------------------------------------------------------------------
    function renderMovieHeader() {
        var movie = state.movie;
        if (!movie) { return; }

        setText('movie-title', movie.title);
        setText('movie-age', movie.age_rating);
        setText('movie-overview', movie.overview || '');

        var meta = [
            movie.duration_minutes + ' menit',
            (movie.genre_names || []).join(', '),
            'Rilis ' + window.NyUI.dateLabel(movie.release_date, 'short'),
            Number(movie.vote_average || 0).toFixed(1) + '/10'
        ].filter(Boolean).join(' · ');
        setText('movie-meta', meta);

        var posterBox = $('movie-poster');
        if (posterBox) {
            posterBox.innerHTML = window.NyUI.posterFrame(movie.poster_path, movie.title, 'aspect-[2/3] w-full rounded-2xl shadow-card');
        }

        var backdrop = $('movie-backdrop');
        if (backdrop) {
            var bgUrl = window.NyUI.posterUrl(movie.backdrop_path || movie.poster_path);
            var fallbackUrl = window.NyUI.posterUrl(movie.poster_path);
            if (bgUrl) {
                backdrop.src = bgUrl;
                backdrop.addEventListener('error', function () {
                    if (fallbackUrl && backdrop.src !== fallbackUrl && !backdrop.dataset.retried) {
                        backdrop.dataset.retried = '1';
                        backdrop.src = fallbackUrl;
                        return;
                    }
                    backdrop.remove();
                });
            } else {
                backdrop.remove();
            }
        }

        setText('sum-movie', movie.title);
        document.title = movie.title + ' — Pilih Kursi | NontonYuk';
    }

    function loadMovie() {
        return window.NyApi.get('api/movies?movie_id=' + encodeURIComponent(cfg.movieId) + '&limit=1')
            .then(function (data) {
                var movies = data.movies || [];
                state.movie = movies.filter(function (item) {
                    return Number(item.movie_id) === Number(cfg.movieId);
                })[0] || null;

                if (!state.movie) {
                    window.NyUI.toast('Film tidak ditemukan.', 'error');
                    setText('movie-title', 'Film tidak ditemukan');
                    return;
                }

                renderMovieHeader();
            })
            .catch(function (error) {
                window.NyUI.toast(error.message, 'error');
            });
    }

    // ------------------------------------------------------------------
    // Date strip
    // ------------------------------------------------------------------
    function buildDateStrip() {
        var strip = $('date-strip');
        if (!strip) { return; }

        var today = window.NyUI.isoToday();
        var base = window.NyUI.parseDate(today);
        var dates = [];

        for (var i = 0; i < 7; i++) {
            var date = new Date(base.getTime());
            date.setDate(base.getDate() + i);
            var iso = date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
            dates.push(iso);
        }

        state.extraDates.forEach(function (iso) {
            if (iso && dates.indexOf(iso) === -1) {
                dates.push(iso);
            }
        });
        dates.sort();

        strip.innerHTML = dates.map(function (iso) {
            var active = iso === state.date;

            return '<button type="button" role="tab" aria-selected="' + (active ? 'true' : 'false') + '" data-date="' + iso + '" ' +
                'class="flex min-w-[4.6rem] flex-col items-center rounded-2xl border px-3 py-2 transition ' +
                (active
                    ? 'border-lime bg-lime text-forest shadow-card'
                    : 'border-gray-200 bg-white text-charcoal/70 hover:border-lime hover:text-forest') + '">' +
                '<span class="text-[10px] font-bold uppercase tracking-wider ' + (active ? 'text-forest/60' : 'text-gray-400') + '">' +
                    window.NyUI.escapeHtml(window.NyUI.dateLabel(iso)) + '</span>' +
                '<span class="mt-0.5 text-sm font-extrabold">' + window.NyUI.escapeHtml(window.NyUI.dateLabel(iso, 'short')) + '</span>' +
            '</button>';
        }).join('');
    }

    // ------------------------------------------------------------------
    // Filters (kecamatan / cinema / studio type)
    // ------------------------------------------------------------------
    function fillFilters() {
        if (!state.studios) { return; }

        var kecSelect = $('filter-kecamatan');
        var cinemaSelect = $('filter-cinema');
        var typeSelect = $('filter-type');

        if (kecSelect && kecSelect.options.length <= 1) {
            (state.studios.kecamatan || []).forEach(function (value) {
                kecSelect.insertAdjacentHTML('beforeend', '<option value="' + window.NyUI.escapeHtml(value) + '">' + window.NyUI.escapeHtml(value) + '</option>');
            });
        }

        if (cinemaSelect && cinemaSelect.options.length <= 1) {
            (state.studios.cinemas || []).forEach(function (value) {
                cinemaSelect.insertAdjacentHTML('beforeend', '<option value="' + window.NyUI.escapeHtml(value) + '">' + window.NyUI.escapeHtml(value) + '</option>');
            });
        }

        if (typeSelect && typeSelect.options.length <= 1) {
            (state.studios.studio_types || []).forEach(function (item) {
                typeSelect.insertAdjacentHTML('beforeend', '<option value="' + window.NyUI.escapeHtml(item.studio_type) + '">' + window.NyUI.escapeHtml(item.studio_type) + '</option>');
            });
        }
    }

    // ------------------------------------------------------------------
    // Showtimes
    // ------------------------------------------------------------------
    function showtimePill(showtime, active) {
        var disabled = showtime.is_started || showtime.seats_available <= 0;
        var label = showtime.start_time;
        var note = showtime.seats_available <= 0
            ? 'Habis'
            : (showtime.is_started ? 'Lewat' : showtime.seats_available + ' kursi');

        if (disabled) {
            return '<span class="chip cursor-not-allowed opacity-40" aria-disabled="true" title="' + window.NyUI.escapeHtml(note) + '">' +
                window.NyUI.escapeHtml(label) + '<span class="text-[10px] font-semibold text-gray-400">' + window.NyUI.escapeHtml(note) + '</span></span>';
        }

        return '<button type="button" data-showtime="' + showtime.showtime_id + '" aria-pressed="' + (active ? 'true' : 'false') + '" ' +
            'class="chip ' + (active ? 'is-active' : '') + '">' +
            window.NyUI.escapeHtml(label) +
            '<span class="text-[10px] font-semibold ' + (active ? 'text-forest/60' : 'text-gray-400') + '">' + window.NyUI.escapeHtml(note) + '</span>' +
        '</button>';
    }

    function renderShowtimes() {
        var list = $('showtime-list');
        if (!list) { return; }

        var filtered = state.showtimes.filter(function (item) {
            if (state.kecamatan && item.kecamatan !== state.kecamatan) { return false; }
            if (state.cinema && item.cinema_name !== state.cinema) { return false; }
            if (state.type && item.studio_type !== state.type) { return false; }
            return true;
        });

        if (filtered.length === 0) {
            list.innerHTML = window.NyUI.emptyState({
                title: 'Belum ada jadwal di tanggal ini',
                description: 'Coba pilih tanggal lain, atau longgarkan filter bioskop dan tipe studio.',
                actionHtml: '<button type="button" class="btn-outline" data-reset-filters>Reset filter</button>'
            });
            return;
        }

        var byCinema = {};

        filtered.forEach(function (item) {
            if (!byCinema[item.cinema_name]) {
                byCinema[item.cinema_name] = { kecamatan: item.kecamatan, studios: {} };
            }

            var cinema = byCinema[item.cinema_name];
            var key = item.studio_name + '|' + item.studio_type;

            if (!cinema.studios[key]) {
                cinema.studios[key] = { name: item.studio_name, type: item.studio_type, price: item.ticket_price, items: [] };
            }

            cinema.studios[key].items.push(item);
        });

        list.innerHTML = Object.keys(byCinema).map(function (cinemaName) {
            var cinema = byCinema[cinemaName];

            var studios = Object.keys(cinema.studios).map(function (key) {
                var studio = cinema.studios[key];
                var pills = studio.items.map(function (item) {
                    return showtimePill(item, state.showtime && state.showtime.showtime_id === item.showtime_id);
                }).join('');

                return '<div class="mt-3 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-3 first:border-t-0 first:pt-0">' +
                    '<div class="w-full sm:w-52 shrink-0">' +
                        '<p class="text-sm font-bold text-charcoal">' + window.NyUI.escapeHtml(studio.name) + '</p>' +
                        '<p class="mt-0.5 text-[11px] text-gray-500">' + window.NyUI.escapeHtml(studio.type) + ' · ' + money(studio.price) + '</p>' +
                    '</div>' +
                    '<div class="flex flex-1 flex-wrap gap-1.5">' + pills + '</div>' +
                '</div>';
            }).join('');

            return '<article class="card-soft p-5">' +
                '<div class="flex flex-wrap items-center justify-between gap-2">' +
                    '<div>' +
                        '<h3 class="text-base font-extrabold tracking-tight text-charcoal">' + window.NyUI.escapeHtml(cinemaName) + '</h3>' +
                        '<p class="mt-0.5 text-[11px] font-medium text-gray-500">' + window.NyUI.escapeHtml(cinema.kecamatan) + '</p>' +
                    '</div>' +
                    '<span class="badge-lime">' + window.NyUI.escapeHtml(window.NyUI.dateLabel(state.date)) + '</span>' +
                '</div>' + studios +
            '</article>';
        }).join('');
    }

    function loadShowtimes() {
        var list = $('showtime-list');
        if (list) {
            list.innerHTML = '<div class="skeleton h-24 w-full"></div><div class="skeleton mt-3 h-24 w-full"></div>';
        }

        var params = ['movie_id=' + encodeURIComponent(cfg.movieId), 'date=' + encodeURIComponent(state.date)];
        if (state.kecamatan) { params.push('kecamatan=' + encodeURIComponent(state.kecamatan)); }
        if (state.type) { params.push('studio_type=' + encodeURIComponent(state.type)); }

        return window.NyApi.get('api/showtimes?' + params.join('&'))
            .then(function (data) {
                state.showtimes = data.showtimes || [];
                renderShowtimes();
            })
            .catch(function (error) {
                if (list) { window.NyUI.errorState(list, error.message, 'Muat ulang jadwal'); }
            });
    }

    // ------------------------------------------------------------------
    // Seats
    // ------------------------------------------------------------------
    function seatClass(seat) {
        var selected = state.selected.indexOf(seat.seat_id) !== -1;

        if (seat.is_booked) {
            return 'bg-gray-400 border-gray-400 text-white/70 cursor-not-allowed';
        }

        if (selected) {
            return 'bg-lime border-lime text-forest shadow-card';
        }

        return 'bg-white border-gray-300 text-charcoal hover:border-lime';
    }

    function renderSeats() {
        var rowsEl = $('seat-rows');
        if (!rowsEl) { return; }

        var rows = {};

        state.seats.forEach(function (seat) {
            if (!rows[seat.row_label]) { rows[seat.row_label] = []; }
            rows[seat.row_label].push(seat);
        });

        var labels = Object.keys(rows).sort();

        rowsEl.innerHTML = labels.map(function (label) {
            var seats = rows[label].slice().sort(function (a, b) { return a.seat_number - b.seat_number; });
            var aisleAfter = Math.floor(seats.length / 2) - 1;

            var buttons = seats.map(function (seat, index) {
                var selected = state.selected.indexOf(seat.seat_id) !== -1;
                var gap = index === aisleAfter ? ' mr-3 sm:mr-4' : '';

                return '<button type="button" ' +
                    'class="seat h-9 w-9 shrink-0 rounded-lg border text-[10px] font-extrabold sm:h-10 sm:w-10' + gap + ' ' + seatClass(seat) + '" ' +
                    'data-seat-id="' + seat.seat_id + '" data-seat-code="' + window.NyUI.escapeHtml(seat.seat_code) + '" ' +
                    'data-aisle="' + (index === aisleAfter ? '1' : '0') + '" ' +
                    'data-seat-booked="' + (seat.is_booked ? '1' : '0') + '" ' +
                    'aria-pressed="' + (selected ? 'true' : 'false') + '" ' +
                    'aria-label="Kursi ' + window.NyUI.escapeHtml(seat.seat_code) + (seat.is_booked ? ', sudah terisi' : ', tersedia') + '" ' +
                    (seat.is_booked ? 'disabled ' : '') + '>' +
                    window.NyUI.escapeHtml(seat.seat_code) +
                '</button>';
            }).join('');

            return '<div class="flex items-center justify-center gap-1.5">' +
                '<span class="w-4 shrink-0 text-center text-[10px] font-bold text-gray-400">' + window.NyUI.escapeHtml(label) + '</span>' +
                '<div class="flex flex-wrap justify-center gap-1.5">' + buttons + '</div>' +
                '<span class="w-4 shrink-0 text-center text-[10px] font-bold text-gray-400">' + window.NyUI.escapeHtml(label) + '</span>' +
            '</div>';
        }).join('');
    }

    function applySeatPayload(data) {
        var empty = $('seat-empty');
        var loading = $('seat-loading');
        var map = $('seat-map');

        state.showtime = data.showtime;
        state.seats = data.seats || [];
        state.selected = state.selected.filter(function (id) {
            return state.seats.some(function (seat) { return seat.seat_id === id && !seat.is_booked; });
        });

        if (empty) { empty.classList.add('hidden'); }
        if (loading) { loading.classList.add('hidden'); }
        if (map) { map.classList.remove('hidden'); }

        setText('seat-caption', data.showtime.cinema_name + ' · ' + data.showtime.studio_name + ' · ' + data.showtime.start_time);
        renderSeats();
        renderSummary();
        renderShowtimes();
    }

    function loadSeats(showtimeId) {
        var empty = $('seat-empty');
        var loading = $('seat-loading');
        var map = $('seat-map');

        if (empty) { empty.classList.add('hidden'); }
        if (map) { map.classList.add('hidden'); }
        if (loading) { loading.classList.remove('hidden'); }

        return window.NyApi.get('api/showtimes/' + showtimeId + '/seats')
            .then(function (data) {
                applySeatPayload(data);
            })
            .catch(function (error) {
                if (loading) { loading.classList.add('hidden'); }
                if (empty) { empty.classList.remove('hidden'); }
                window.NyUI.toast(error.message, 'error');
            });
    }

    // ------------------------------------------------------------------
    // Summary
    // ------------------------------------------------------------------
    function renderSummary() {
        var showtime = state.showtime;
        var price = showtime ? Number(showtime.ticket_price) : 0;
        var total = price * state.selected.length;

        if (showtime) {
            setText('sum-movie', showtime.movie_title);
            setText('sum-studio', showtime.cinema_name + ' · ' + showtime.studio_name);
            setText('sum-time', window.NyUI.dateLabel(showtime.show_date) + ' · ' + showtime.start_time + ' WIB');
        }

        var seatsBox = $('sum-seats');
        if (seatsBox) {
            if (state.selected.length === 0) {
                seatsBox.innerHTML = '<span class="text-sm text-white/35">Belum ada kursi</span>';
            } else {
                seatsBox.innerHTML = state.selected.map(function (id) {
                    var seat = state.seats.filter(function (item) { return item.seat_id === id; })[0];
                    return '<span class="rounded-lg bg-lime px-2 py-1 text-[11px] font-extrabold text-forest">' +
                        window.NyUI.escapeHtml(seat ? seat.seat_code : '') + '</span>';
                }).join('');
            }
        }

        setText('sum-unit', money(price));
        setText('sum-count', String(state.selected.length));
        setText('sum-total', money(total));
        setText('seat-counter', state.selected.length + ' / ' + MAX_SEATS + ' kursi');

        var button = $('btn-book');
        if (button) {
            button.disabled = state.busy || !showtime || showtime.is_started || state.selected.length === 0;
        }

        var bar = $('mobile-bar');
        if (bar) {
            bar.classList.toggle('hidden', !showtime || !state.seatVisible);
        }

        setText('mobile-total', money(total));

        var mobileButton = $('mobile-book');
        if (mobileButton) {
            mobileButton.textContent = state.selected.length > 0 ? 'Bayar sekarang' : 'Pilih kursi';
        }
    }

    function paintSeat(button, selected) {
        var base = 'seat h-9 w-9 shrink-0 rounded-lg border text-[10px] font-extrabold sm:h-10 sm:w-10';
        var aisle = button.dataset.aisle === '1' ? ' mr-3 sm:mr-4' : '';

        button.className = base + aisle + ' ' + (selected
            ? 'bg-lime border-lime text-forest shadow-card'
            : 'bg-white border-gray-300 text-charcoal hover:border-lime');
        button.setAttribute('aria-pressed', selected ? 'true' : 'false');
    }

    function toggleSeat(button) {
        if (!state.showtime || state.showtime.is_started) { return; }

        var seatId = Number(button.dataset.seatId);
        if (button.dataset.seatBooked === '1') { return; }

        var index = state.selected.indexOf(seatId);

        if (index !== -1) {
            state.selected.splice(index, 1);
            paintSeat(button, false);
        } else {
            if (state.selected.length >= MAX_SEATS) {
                window.NyUI.toast('Maksimal ' + MAX_SEATS + ' kursi per transaksi.', 'error');
                return;
            }
            state.selected.push(seatId);
            paintSeat(button, true);
        }

        renderSummary();
    }

    // ------------------------------------------------------------------
    // Booking
    // ------------------------------------------------------------------
    function setBusy(busy) {
        state.busy = busy;
        var button = $('btn-book');

        if (!button) { return; }

        button.disabled = busy || state.selected.length === 0;
        var label = button.querySelector('[data-submit-label]');
        var spinner = button.querySelector('[data-submit-spinner]');

        if (label) { label.classList.toggle('hidden', busy); }
        if (spinner) { spinner.classList.toggle('hidden', !busy); }
    }

    function showTicket(booking) {
        setText('et-movie', booking.movie_title);
        setText('et-meta', booking.cinema_name + ' · ' + booking.studio_name + ' · ' +
            window.NyUI.dateLabel(booking.show_date) + ' ' + booking.start_time + ' WIB');
        setText('et-code', booking.booking_code);
        setText('et-total', money(booking.total_price));
        setText('et-seats', (booking.seat_codes || []).join(', '));

        var modal = $('eticket-modal');
        if (modal) {
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }
    }

    async function submitBooking() {
        if (!state.showtime) {
            window.NyUI.toast('Pilih jam tayang dulu.', 'error');
            return;
        }

        if (state.selected.length === 0) {
            window.NyUI.toast('Pilih minimal satu kursi.', 'error');
            return;
        }

        if (!window.NyApi.token()) {
            window.NyAuth.afterNextAuth(function () {
                submitBooking();
            });
            window.NyAuth.open('login', { message: 'Masuk dulu supaya kursimu bisa dikunci.' });
            return;
        }

        setBusy(true);

        try {
            var data = await window.NyApi.post('api/bookings', {
                showtime_id: state.showtime.showtime_id,
                seat_ids: state.selected
            });

            window.NyUI.toast('Tiket berhasil dipesan!', 'success');
            state.selected = [];
            showTicket(data.booking);
            await loadSeats(state.showtime.showtime_id);
            await loadShowtimes();
        } catch (error) {
            if (error.status === 409) {
                window.NyUI.toast(error.message, 'error');
                state.selected = [];
                await loadSeats(state.showtime.showtime_id);
                await loadShowtimes();
            } else {
                window.NyUI.toast(error.message, 'error');
            }
        } finally {
            setBusy(false);
            renderSummary();
        }
    }

    // ------------------------------------------------------------------
    // Events
    // ------------------------------------------------------------------
    document.addEventListener('click', function (event) {
        var dateButton = event.target.closest('[data-date]');
        if (dateButton) {
            state.date = dateButton.dataset.date;
            state.showtime = null;
            state.seats = [];
            state.selected = [];
            buildDateStrip();
            renderSummary();
            var empty = $('seat-empty');
            var map = $('seat-map');
            if (empty) { empty.classList.remove('hidden'); }
            if (map) { map.classList.add('hidden'); }
            setText('seat-caption', 'Pilih jam tayang untuk melihat kursi yang tersedia.');
            loadShowtimes();
            return;
        }

        var pill = event.target.closest('[data-showtime]');
        if (pill) {
            var id = Number(pill.dataset.showtime);
            var target = state.showtimes.filter(function (item) { return item.showtime_id === id; })[0];
            if (!target) { return; }

            state.showtime = target;
            state.selected = [];
            renderShowtimes();
            loadSeats(id).then(function () {
                var section = $('seat-section');
                if (section) { section.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            });
            return;
        }

        var seat = event.target.closest('[data-seat-id]');
        if (seat) {
            toggleSeat(seat);
            return;
        }

        if (event.target.closest('[data-reset-filters]')) {
            state.kecamatan = '';
            state.cinema = '';
            state.type = '';
            var kec = $('filter-kecamatan');
            var cin = $('filter-cinema');
            var typ = $('filter-type');
            if (kec) { kec.value = ''; }
            if (cin) { cin.value = ''; }
            if (typ) { typ.value = ''; }
            loadShowtimes();
            return;
        }

        if (event.target.closest('#showtime-list [data-retry]')) {
            loadShowtimes();
            return;
        }

        if (event.target.closest('[data-eticket-close]')) {
            var modal = $('eticket-modal');
            if (modal) {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }
            return;
        }

        if (event.target.closest('#btn-book')) {
            submitBooking();
            return;
        }

        if (event.target.closest('#mobile-book')) {
            if (state.selected.length > 0) {
                submitBooking();
            } else {
                var seatSection = $('seat-section');
                if (seatSection) { seatSection.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            }
        }
    });

    function resolveInitialShowtime() {
        var initId = Number(cfg.initialShowtime || 0);
        if (!initId) {
            return loadShowtimes();
        }

        // Fetch the target showtime directly so tomorrow/future showtimes switch `state.date` cleanly.
        return window.NyApi.get('api/showtimes/' + initId + '/seats')
            .then(function (data) {
                if (data && data.showtime && Number(data.showtime.movie_id) === Number(cfg.movieId)) {
                    state.date = data.showtime.show_date;
                    if (state.extraDates.indexOf(state.date) === -1) {
                        state.extraDates.push(state.date);
                    }
                    buildDateStrip();
                    return loadShowtimes().then(function () {
                        if (!data.showtime.is_started && data.showtime.seats_available > 0) {
                            applySeatPayload(data);
                        }
                    });
                }

                return loadShowtimes();
            })
            .catch(function () {
                return loadShowtimes();
            });
    }

    document.addEventListener('DOMContentLoaded', function () {
        window.NyUI.observeFade();
        buildDateStrip();
        renderSummary();

        ['filter-kecamatan', 'filter-cinema', 'filter-type'].forEach(function (id) {
            var select = $(id);
            if (!select) { return; }

            select.addEventListener('change', function (event) {
                if (id === 'filter-kecamatan') { state.kecamatan = event.target.value; }
                if (id === 'filter-cinema') { state.cinema = event.target.value; }
                if (id === 'filter-type') { state.type = event.target.value; }
                loadShowtimes();
            });
        });

        var seatSection = $('seat-section');
        if (seatSection && 'IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                state.seatVisible = entries[0].isIntersecting;
                renderSummary();
            }, { threshold: 0.05 }).observe(seatSection);
        } else {
            state.seatVisible = true;
        }

        var reload = $('reload-showtimes');
        if (reload) {
            reload.addEventListener('click', function () { loadShowtimes(); });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') { return; }
            var modal = $('eticket-modal');
            if (modal && !modal.classList.contains('hidden')) {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }
        });

        var studiosRequest = window.NyApi.get('api/studios')
            .then(function (data) {
                state.studios = data;
                fillFilters();
            })
            .catch(function () { /* filters stay empty, schedule still works */ });

        loadMovie();
        studiosRequest.then(resolveInitialShowtime);
    });
})();
