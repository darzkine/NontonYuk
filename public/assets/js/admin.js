/**
 * Admin dashboard: stats, movie CRUD (preserving popularity + search across 204+ titles),
 * showtime CRUD, transaction logs, and atomic booking cancellation.
 */
(function () {
    'use strict';

    var state = {
        movies: [],
        movieQuery: '',
        genres: [],
        showtimes: [],
        studios: [],
        editingMovie: null,
        editingShowtime: null,
        bookings: [],
        tab: 'overview',
        loaded: { dashboard: false, movies: false, showtimes: false, studios: false }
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

    function shortMoney(value) {
        var number = Number(value) || 0;
        if (number >= 1000000) { return 'Rp' + (number / 1000000).toFixed(1).replace('.0', '') + ' jt'; }
        if (number >= 1000) { return 'Rp' + Math.round(number / 1000) + ' rb'; }
        return 'Rp' + number;
    }

    function dayLabel(iso) {
        var date = window.NyUI.parseDate(iso);
        return ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'][date.getDay()];
    }

    // ------------------------------------------------------------------
    // Tabs
    // ------------------------------------------------------------------
    function switchTab(tab) {
        state.tab = tab;

        ['overview', 'movies', 'showtimes', 'bookings'].forEach(function (name) {
            var panel = $('panel-' + name);
            if (panel) { panel.classList.toggle('hidden', name !== tab); }
        });

        Array.prototype.slice.call(document.querySelectorAll('[data-tab]')).forEach(function (button) {
            var active = button.dataset.tab === tab;
            button.className = 'rounded-full px-4 py-2 text-sm font-bold transition ' +
                (active ? 'bg-forest text-white shadow-card' : 'text-charcoal/60 hover:text-forest');
        });

        if (tab === 'overview' && !state.loaded.dashboard) {
            state.loaded.dashboard = true;
            loadDashboard();
        }

        if (tab === 'movies' && !state.loaded.movies) {
            state.loaded.movies = true;
            loadMovies();
        }

        if (tab === 'showtimes') {
            if (!state.loaded.movies) { state.loaded.movies = true; loadMovies(); }
            if (!state.loaded.studios) { state.loaded.studios = true; loadStudios(); }
            if (!state.loaded.showtimes) { state.loaded.showtimes = true; loadShowtimes(); }
        }

        if (tab === 'bookings') { loadBookings(); }
    }

    // ------------------------------------------------------------------
    // Overview
    // ------------------------------------------------------------------
    function renderChart(series) {
        var chart = $('revenue-chart');
        if (!chart) { return; }

        var max = series.reduce(function (acc, item) { return Math.max(acc, item.revenue); }, 0);
        var total = series.reduce(function (acc, item) { return acc + item.revenue; }, 0);

        setText('chart-total', money(total));

        chart.innerHTML = series.map(function (item) {
            var ratio = max > 0 ? item.revenue / max : 0;
            var height = Math.max(6, Math.round(ratio * 100));
            var tone = item.revenue === max && max > 0 ? 'bg-lime' : 'bg-forest/15';

            return '<div class="flex h-full flex-1 flex-col items-center justify-end gap-2" title="' +
                    window.NyUI.escapeHtml(window.NyUI.dateLabel(item.date) + ': ' + money(item.revenue)) + '">' +
                '<span class="text-[10px] font-bold text-charcoal/50">' + shortMoney(item.revenue) + '</span>' +
                '<div class="w-full rounded-t-lg ' + tone + '" style="height:' + height + '%"></div>' +
                '<span class="text-[10px] font-semibold text-gray-400">' + dayLabel(item.date) + '</span>' +
            '</div>';
        }).join('');
    }

    function loadDashboard() {
        return window.NyApi.get('api/admin/dashboard')
            .then(function (data) {
                setText('stat-revenue', money(data.stats.revenue));
                setText('stat-tickets', String(data.stats.tickets_sold));
                setText('stat-movies', String(data.stats.total_movies));
                setText('stat-showtimes', String(data.stats.today_showtimes));
                setText('admin-today', 'Hari ini ' + window.NyUI.dateLabel(data.today, 'short') + ' · WIB');
                renderChart(data.revenue_7_days || []);
            })
            .catch(function (error) {
                window.NyUI.toast(error.message, 'error');
            });
    }

    // ------------------------------------------------------------------
    // Movies
    // ------------------------------------------------------------------
    function movieRow(movie) {
        var poster = window.NyUI.posterFrame(movie.poster_path, movie.title, 'aspect-[2/3] w-10 rounded-md');

        return '<tr class="border-b border-gray-50 align-middle">' +
            '<td class="py-3 pr-3">' +
                '<div class="flex items-center gap-3">' +
                    '<div class="w-10 shrink-0">' + poster + '</div>' +
                    '<div class="min-w-0">' +
                        '<p class="truncate text-sm font-bold text-charcoal">' + window.NyUI.escapeHtml(movie.title) + '</p>' +
                        '<p class="truncate text-[11px] text-gray-400">' + window.NyUI.escapeHtml(movie.original_title) + '</p>' +
                    '</div>' +
                '</div>' +
            '</td>' +
            '<td class="py-3 pr-3"><span class="badge-lime">' + window.NyUI.escapeHtml(movie.age_rating) + '</span></td>' +
            '<td class="py-3 pr-3 text-sm text-charcoal/70">' + movie.duration_minutes + ' mnt</td>' +
            '<td class="py-3 pr-3 text-[11px] text-gray-500">' + window.NyUI.escapeHtml((movie.genre_names || []).join(', ')) + '</td>' +
            '<td class="py-3 text-right whitespace-nowrap">' +
                '<button type="button" data-edit-movie="' + movie.movie_id + '" class="rounded-full px-3 py-1.5 text-xs font-bold text-forest transition hover:bg-lime-soft">Edit</button>' +
                '<button type="button" data-delete-movie="' + movie.movie_id + '" class="rounded-full px-3 py-1.5 text-xs font-bold text-red-500 transition hover:bg-red-50">Hapus</button>' +
            '</td>' +
        '</tr>';
    }

    function renderMoviesTable() {
        var table = $('movies-table');
        if (!table) { return; }

        var needle = state.movieQuery.toLowerCase();
        var filtered = state.movies.filter(function (movie) {
            if (!needle) { return true; }
            return String(movie.title).toLowerCase().indexOf(needle) !== -1 ||
                String(movie.original_title).toLowerCase().indexOf(needle) !== -1 ||
                String((movie.genre_names || []).join(' ')).toLowerCase().indexOf(needle) !== -1;
        });

        setText(
            'movies-count-label',
            filtered.length + ' dari ' + state.movies.length + ' film di katalog.'
        );

        table.innerHTML = filtered.length > 0
            ? filtered.map(movieRow).join('')
            : '<tr><td colspan="5" class="py-8 text-center text-sm text-gray-400">Tidak ada film yang cocok dengan pencarian.</td></tr>';
    }

    function loadMovies() {
        return window.NyApi.get('api/admin/movies')
            .then(function (data) {
                state.movies = data.movies || [];
                state.genres = data.genres || [];

                renderMoviesTable();

                var select = $('sf-movie');
                if (select) {
                    var current = select.value;
                    select.innerHTML = '<option value="">Pilih film</option>' + state.movies.map(function (movie) {
                        return '<option value="' + movie.movie_id + '">' + window.NyUI.escapeHtml(movie.title) + '</option>';
                    }).join('');
                    if (current) { select.value = current; }
                }

                renderGenreCheckboxes();
            })
            .catch(function (error) {
                window.NyUI.toast(error.message, 'error');
            });
    }

    function renderGenreCheckboxes(selected) {
        var wrap = $('mf-genres');
        if (!wrap) { return; }

        var chosen = (selected || []).map(Number);

        wrap.innerHTML = state.genres.map(function (genre) {
            var active = chosen.indexOf(Number(genre.genre_id)) !== -1;
            return '<button type="button" class="chip' + (active ? ' is-active' : '') + '" data-genre="' + genre.genre_id + '" aria-pressed="' + (active ? 'true' : 'false') + '">' +
                window.NyUI.escapeHtml(genre.genre_name) + '</button>';
        }).join('');
    }

    function setFormLoading(form, loading) {
        if (!form) { return; }
        var button = form.querySelector('button[type="submit"]');
        if (!button) { return; }
        var label = button.querySelector('[data-submit-label]');
        var spinner = button.querySelector('[data-submit-spinner]');
        button.disabled = loading;
        if (label) { label.classList.toggle('hidden', loading); }
        if (spinner) { spinner.classList.toggle('hidden', !loading); }
    }

    function resetSubmitState(form) {
        if (!form) { return; }
        var button = form.querySelector('button[type="submit"]');
        if (!button) { return; }
        var label = button.querySelector('[data-submit-label]');
        var spinner = button.querySelector('[data-submit-spinner]');
        button.disabled = false;
        if (label) { label.classList.remove('hidden'); }
        if (spinner) { spinner.classList.add('hidden'); }
    }

    function showFormError(id, message) {
        var el = $(id);
        if (!el) { return; }

        if (!message) {
            el.classList.add('hidden');
            el.textContent = '';
            return;
        }

        el.textContent = message;
        el.classList.remove('hidden');
    }

    function openMovieModal(movie) {
        state.editingMovie = movie ? Number(movie.movie_id) : null;

        setText('movie-modal-title', movie ? 'Ubah film' : 'Tambah film');

        var fields = {
            'mf-title': movie ? movie.title : '',
            'mf-original-title': movie ? movie.original_title : '',
            'mf-release': movie ? movie.release_date : window.NyUI.isoToday(),
            'mf-language': movie ? movie.original_language : 'id',
            'mf-duration': movie ? movie.duration_minutes : '',
            'mf-age': movie ? movie.age_rating : 'R13+',
            'mf-vote': movie ? movie.vote_average : '0',
            'mf-votes': movie ? movie.vote_count : '0',
            'mf-popularity': movie ? movie.popularity : '100',
            'mf-poster': movie ? movie.poster_path : '',
            'mf-backdrop': movie ? movie.backdrop_path : '',
            'mf-overview': movie ? movie.overview : ''
        };

        Object.keys(fields).forEach(function (id) {
            var el = $(id);
            if (el) { el.value = fields[id]; }
        });

        resetSubmitState($('movie-form'));
        renderGenreCheckboxes(movie ? movie.genre_ids : []);
        showFormError('movie-form-error', '');

        if (state.genres.length === 0) {
            var wrap = $('mf-genres');
            if (wrap) {
                wrap.innerHTML = '<span class="skeleton h-8 w-24 rounded-full"></span><span class="skeleton h-8 w-20 rounded-full"></span>';
            }

            loadMovies().then(function () {
                renderGenreCheckboxes(movie ? movie.genre_ids : []);
            });
        }

        var modal = $('movie-modal');
        if (modal) {
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeMovieModal() {
        var modal = $('movie-modal');
        if (modal) {
            modal.classList.add('hidden');
            document.body.style.overflow = '';
        }
        state.editingMovie = null;
    }

    async function submitMovie(event) {
        event.preventDefault();

        var form = event.currentTarget;
        var genreIds = Array.prototype.slice.call(form.querySelectorAll('[data-genre][aria-pressed="true"]')).map(function (button) {
            return Number(button.dataset.genre);
        });

        var popInput = $('mf-popularity');
        var popularityVal = popInput && popInput.value !== '' ? Number(popInput.value) : 0;

        var payload = {
            title: $('mf-title').value.trim(),
            original_title: $('mf-original-title').value.trim(),
            release_date: $('mf-release').value,
            original_language: $('mf-language').value.trim(),
            duration_minutes: Number($('mf-duration').value || 0),
            age_rating: $('mf-age').value,
            vote_average: Number($('mf-vote').value || 0),
            vote_count: Number($('mf-votes').value || 0),
            popularity: popularityVal,
            keep_zero_popularity: popularityVal === 0,
            poster_path: $('mf-poster').value.trim(),
            backdrop_path: $('mf-backdrop').value.trim(),
            overview: $('mf-overview').value.trim(),
            genre_ids: genreIds
        };

        showFormError('movie-form-error', '');
        setFormLoading(form, true);

        try {
            if (state.editingMovie) {
                await window.NyApi.put('api/admin/movies/' + state.editingMovie, payload);
                window.NyUI.toast('Film berhasil diperbarui.', 'success');
            } else {
                await window.NyApi.post('api/admin/movies', payload);
                window.NyUI.toast('Film berhasil ditambahkan.', 'success');
            }

            setFormLoading(form, false);
            closeMovieModal();
            await Promise.all([loadMovies(), loadDashboard()]);
        } catch (error) {
            var details = error.errors && Object.keys(error.errors).length > 0
                ? Object.keys(error.errors).map(function (key) { return error.errors[key]; }).join(' ')
                : error.message;
            showFormError('movie-form-error', details);
        } finally {
            setFormLoading(form, false);
        }
    }

    async function deleteMovie(id) {
        var movie = state.movies.filter(function (item) { return Number(item.movie_id) === Number(id); })[0];
        if (!movie) { return; }

        if (!window.confirm('Hapus film "' + movie.title + '" dari katalog?')) { return; }

        try {
            await window.NyApi.del('api/admin/movies/' + id);
            window.NyUI.toast('Film berhasil dihapus.', 'success');
            await Promise.all([loadMovies(), loadDashboard(), loadShowtimes()]);
        } catch (error) {
            window.NyUI.toast(error.message, 'error');
        }
    }

    // ------------------------------------------------------------------
    // Showtimes
    // ------------------------------------------------------------------
    function showtimeRow(showtime) {
        return '<tr class="border-b border-gray-50">' +
            '<td class="py-3 pr-3">' +
                '<p class="text-sm font-bold text-charcoal">' + window.NyUI.escapeHtml(showtime.movie_title) + '</p>' +
                '<p class="text-[11px] text-gray-400">' + window.NyUI.escapeHtml(showtime.cinema_name) + ' · ' +
                    window.NyUI.escapeHtml(showtime.studio_name) + '</p>' +
            '</td>' +
            '<td class="py-3 pr-3 text-sm text-charcoal/70">' +
                window.NyUI.escapeHtml(window.NyUI.dateLabel(showtime.show_date)) +
                '<span class="block text-[11px] font-bold text-forest">' + window.NyUI.escapeHtml(showtime.start_time) + '</span>' +
            '</td>' +
            '<td class="py-3 pr-3 text-sm text-charcoal/70">' + money(showtime.ticket_price) +
                (showtime.bookings_count > 0
                    ? '<span class="block text-[10px] font-semibold text-lime-700">' + showtime.bookings_count + ' tiket aktif</span>'
                    : '') +
            '</td>' +
            '<td class="py-3 text-right whitespace-nowrap">' +
                '<button type="button" data-edit-showtime="' + showtime.showtime_id + '" class="rounded-full px-3 py-1.5 text-xs font-bold text-forest transition hover:bg-lime-soft">Edit</button>' +
                '<button type="button" data-delete-showtime="' + showtime.showtime_id + '" class="rounded-full px-3 py-1.5 text-xs font-bold text-red-500 transition hover:bg-red-50">Hapus</button>' +
            '</td>' +
        '</tr>';
    }

    function loadShowtimes() {
        return window.NyApi.get('api/admin/showtimes')
            .then(function (data) {
                state.showtimes = data.showtimes || [];

                var table = $('showtimes-table');
                if (table) {
                    table.innerHTML = state.showtimes.length > 0
                        ? state.showtimes.map(showtimeRow).join('')
                        : '<tr><td colspan="4" class="py-8 text-center text-sm text-gray-400">Belum ada jadwal.</td></tr>';
                }
            })
            .catch(function (error) {
                window.NyUI.toast(error.message, 'error');
            });
    }

    function loadStudios() {
        return window.NyApi.get('api/studios')
            .then(function (data) {
                state.studios = data.studios || [];

                var select = $('sf-studio');
                if (!select) { return; }

                select.innerHTML = '<option value="">Pilih studio</option>' + state.studios.map(function (studio) {
                    return '<option value="' + studio.studio_id + '">' +
                        window.NyUI.escapeHtml(studio.cinema_name + ' — ' + studio.studio_name) + '</option>';
                }).join('');
            })
            .catch(function () { /* the form stays usable with the current options */ });
    }

    function resetShowtimeForm() {
        state.editingShowtime = null;
        resetSubmitState($('showtime-form'));
        setText('showtime-form-title', 'Tambah jadwal');
        showFormError('showtime-form-error', '');

        ['sf-movie', 'sf-studio', 'sf-price'].forEach(function (id) {
            var el = $(id);
            if (el) { el.value = ''; }
        });

        var date = $('sf-date');
        var time = $('sf-time');
        if (date) { date.value = window.NyUI.isoToday(); }
        if (time) { time.value = ''; }

        var cancel = $('showtime-cancel');
        if (cancel) { cancel.classList.add('hidden'); }
    }

    function editShowtime(id) {
        var showtime = state.showtimes.filter(function (item) { return Number(item.showtime_id) === Number(id); })[0];
        if (!showtime) { return; }

        state.editingShowtime = Number(id);
        setText('showtime-form-title', 'Ubah jadwal');
        showFormError('showtime-form-error', '');

        $('sf-movie').value = String(showtime.movie_id);
        $('sf-studio').value = String(showtime.studio_id);
        $('sf-date').value = showtime.show_date;
        $('sf-time').value = showtime.start_time;
        $('sf-price').value = String(showtime.ticket_price);

        var cancel = $('showtime-cancel');
        if (cancel) { cancel.classList.remove('hidden'); }

        var panel = $('panel-showtimes');
        if (panel) { panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    }

    async function submitShowtime(event) {
        event.preventDefault();

        var form = event.currentTarget;
        var payload = {
            movie_id: Number($('sf-movie').value || 0),
            studio_id: Number($('sf-studio').value || 0),
            show_date: $('sf-date').value,
            start_time: $('sf-time').value,
            ticket_price: Number($('sf-price').value || 0)
        };

        showFormError('showtime-form-error', '');
        setFormLoading(form, true);

        try {
            if (state.editingShowtime) {
                await window.NyApi.put('api/admin/showtimes/' + state.editingShowtime, payload);
                window.NyUI.toast('Jadwal berhasil diperbarui.', 'success');
            } else {
                await window.NyApi.post('api/admin/showtimes', payload);
                window.NyUI.toast('Jadwal berhasil ditambahkan.', 'success');
            }

            setFormLoading(form, false);
            resetShowtimeForm();
            await Promise.all([loadShowtimes(), loadDashboard()]);
        } catch (error) {
            showFormError('showtime-form-error', error.message);
        } finally {
            setFormLoading(form, false);
        }
    }

    async function deleteShowtime(id) {
        var showtime = state.showtimes.filter(function (item) { return Number(item.showtime_id) === Number(id); })[0];
        if (!showtime) { return; }

        if (!window.confirm('Hapus jadwal "' + showtime.movie_title + '" pada ' + showtime.show_date + ' ' + showtime.start_time + '?')) { return; }

        try {
            await window.NyApi.del('api/admin/showtimes/' + id);
            window.NyUI.toast('Jadwal berhasil dihapus.', 'success');
            await Promise.all([loadShowtimes(), loadDashboard()]);
            if (state.editingShowtime === Number(id)) { resetShowtimeForm(); }
        } catch (error) {
            window.NyUI.toast(error.message, 'error');
        }
    }

    // ------------------------------------------------------------------
    // Bookings
    // ------------------------------------------------------------------
    function bookingRow(booking) {
        var status = booking.payment_status === 'PAID'
            ? 'bg-lime text-forest'
            : (booking.payment_status === 'CANCELLED' ? 'bg-red-100 text-red-600' : 'bg-amber-100 text-amber-700');

        var cancelAction = booking.payment_status !== 'CANCELLED' && booking.booking_id
            ? '<button type="button" data-admin-cancel-booking="' + booking.booking_id + '" ' +
                'data-booking-code="' + window.NyUI.escapeHtml(booking.booking_code) + '" ' +
                'class="ml-2 rounded-full px-2.5 py-1 text-[11px] font-bold text-red-500 transition hover:bg-red-50">Batalkan</button>'
            : '';

        return '<tr class="border-b border-gray-50">' +
            '<td class="py-3 pr-3">' +
                '<p class="font-mono text-[12px] font-bold text-forest">' + window.NyUI.escapeHtml(booking.booking_code) + '</p>' +
                '<p class="text-[10px] text-gray-400">' + window.NyUI.escapeHtml(String(booking.booking_time).slice(0, 16)) + '</p>' +
            '</td>' +
            '<td class="py-3 pr-3">' +
                '<p class="text-sm font-semibold text-charcoal">' + window.NyUI.escapeHtml(booking.customer_name) + '</p>' +
                '<p class="text-[11px] text-gray-400">' + window.NyUI.escapeHtml(booking.customer_email) + '</p>' +
            '</td>' +
            '<td class="py-3 pr-3">' +
                '<p class="text-sm text-charcoal">' + window.NyUI.escapeHtml(booking.movie_title) + '</p>' +
                '<p class="text-[11px] text-gray-400">' + window.NyUI.escapeHtml(booking.cinema_name) + ' · ' +
                    window.NyUI.escapeHtml(window.NyUI.dateLabel(booking.show_date)) + ' ' + window.NyUI.escapeHtml(booking.start_time) + '</p>' +
            '</td>' +
            '<td class="py-3 pr-3 text-sm text-charcoal/70">' + window.NyUI.escapeHtml((booking.seat_codes || []).join(', ') || '—') + '</td>' +
            '<td class="py-3 pr-3 text-sm font-bold text-charcoal">' + money(booking.total_price) + '</td>' +
            '<td class="py-3 text-right whitespace-nowrap">' +
                '<span class="rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wider ' + status + '">' +
                    window.NyUI.escapeHtml(booking.payment_status) + '</span>' +
                cancelAction +
            '</td>' +
        '</tr>';
    }

    function loadBookings() {
        var params = [];
        var date = $('admin-date') ? $('admin-date').value : '';
        var search = $('admin-search') ? $('admin-search').value.trim() : '';

        if (date) { params.push('date=' + encodeURIComponent(date)); }
        if (search) { params.push('search=' + encodeURIComponent(search)); }

        var table = $('bookings-table');
        if (table) {
            table.innerHTML = '<tr><td colspan="6" class="py-6 text-center text-sm text-gray-400">Memuat transaksi…</td></tr>';
        }

        return window.NyApi.get('api/admin/bookings' + (params.length ? '?' + params.join('&') : ''))
            .then(function (data) {
                state.bookings = data.bookings || [];

                if (table) {
                    table.innerHTML = state.bookings.length > 0
                        ? state.bookings.map(bookingRow).join('')
                        : '<tr><td colspan="6" class="py-8 text-center text-sm text-gray-400">Tidak ada transaksi untuk filter ini.</td></tr>';
                }

                setText('bookings-summary', state.bookings.length + ' transaksi · pendapatan ' + money(data.summary.revenue));
            })
            .catch(function (error) {
                if (table) {
                    table.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-sm text-red-500">' +
                        window.NyUI.escapeHtml(error.message) + '</td></tr>';
                }
            });
    }

    async function cancelBookingAdmin(bookingId, code) {
        if (!window.confirm('Batalkan transaksi "' + code + '" dan lepaskan kursinya?')) {
            return;
        }

        try {
            await window.NyApi.post('api/admin/bookings/' + bookingId + '/cancel', {});
            window.NyUI.toast('Transaksi ' + code + ' dibatalkan dan kursi telah dikembalikan.', 'success');
            await Promise.all([loadBookings(), loadDashboard(), loadShowtimes()]);
        } catch (error) {
            window.NyUI.toast(error.message, 'error');
        }
    }

    // ------------------------------------------------------------------
    // Events
    // ------------------------------------------------------------------
    document.addEventListener('click', function (event) {
        var tab = event.target.closest('[data-tab]');
        if (tab) {
            switchTab(tab.dataset.tab);
            return;
        }

        if (event.target.closest('[data-movie-close]')) {
            closeMovieModal();
            return;
        }

        if (event.target.closest('#add-movie') || event.target.closest('[data-quick="movie"]')) {
            switchTab('movies');
            openMovieModal(null);
            return;
        }

        if (event.target.closest('[data-quick="showtime"]')) {
            switchTab('showtimes');
            resetShowtimeForm();
            return;
        }

        var editMovie = event.target.closest('[data-edit-movie]');
        if (editMovie) {
            var movie = state.movies.filter(function (item) {
                return Number(item.movie_id) === Number(editMovie.dataset.editMovie);
            })[0];
            if (movie) { openMovieModal(movie); }
            return;
        }

        var deleteMovieButton = event.target.closest('[data-delete-movie]');
        if (deleteMovieButton) {
            deleteMovie(deleteMovieButton.dataset.deleteMovie);
            return;
        }

        var editShowtimeButton = event.target.closest('[data-edit-showtime]');
        if (editShowtimeButton) {
            editShowtime(editShowtimeButton.dataset.editShowtime);
            return;
        }

        var deleteShowtimeButton = event.target.closest('[data-delete-showtime]');
        if (deleteShowtimeButton) {
            deleteShowtime(deleteShowtimeButton.dataset.deleteShowtime);
            return;
        }

        var cancelBookingButton = event.target.closest('[data-admin-cancel-booking]');
        if (cancelBookingButton) {
            cancelBookingAdmin(
                Number(cancelBookingButton.dataset.adminCancelBooking),
                cancelBookingButton.dataset.bookingCode || ''
            );
            return;
        }

        if (event.target.closest('#showtime-cancel')) {
            resetShowtimeForm();
            return;
        }

        if (event.target.closest('#admin-reset')) {
            if ($('admin-search')) { $('admin-search').value = ''; }
            if ($('admin-date')) { $('admin-date').value = ''; }
            loadBookings();
            return;
        }

        var genreButton = event.target.closest('[data-genre]');
        if (genreButton) {
            var pressed = genreButton.getAttribute('aria-pressed') === 'true';
            genreButton.setAttribute('aria-pressed', pressed ? 'false' : 'true');
            genreButton.classList.toggle('is-active', !pressed);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            var modal = $('movie-modal');
            if (modal && !modal.classList.contains('hidden')) {
                closeMovieModal();
            }
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        window.NyUI.observeFade();

        var movieForm = $('movie-form');
        if (movieForm) { movieForm.addEventListener('submit', submitMovie); }

        var showtimeForm = $('showtime-form');
        if (showtimeForm) { showtimeForm.addEventListener('submit', submitShowtime); }

        var movieSearch = $('admin-movie-search');
        if (movieSearch) {
            movieSearch.addEventListener('input', window.NyUI.debounce(function (event) {
                state.movieQuery = event.target.value.trim();
                renderMoviesTable();
            }, 200));
        }

        var search = $('admin-search');
        if (search) {
            search.addEventListener('input', window.NyUI.debounce(loadBookings, 350));
        }

        var dateFilter = $('admin-date');
        if (dateFilter) { dateFilter.addEventListener('change', loadBookings); }

        var dateInput = $('sf-date');
        if (dateInput) { dateInput.value = window.NyUI.isoToday(); }

        if (!window.NyApi.token()) {
            window.sessionStorage.setItem('ny_open_login', '1');
            window.location.href = window.NyApi.BASE;
            return;
        }

        window.NyApi.get('api/me')
            .then(function (data) {
                if (!data.user || data.user.role !== 'admin') {
                    window.NyUI.toast('Halaman ini khusus admin.', 'error');
                    window.setTimeout(function () { window.location.href = window.NyApi.BASE; }, 900);
                    return;
                }

                switchTab('overview');
            })
            .catch(function () {
                window.location.href = window.NyApi.BASE;
            });
    });
})();
