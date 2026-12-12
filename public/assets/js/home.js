/**
 * Landing page: hero preview, now showing grid, live schedule and studio cards.
 * Deduplicates concurrent `/api/showtimes` fetches on initial page load.
 */
(function () {
    'use strict';

    var state = {
        search: '',
        age: '',
        limit: 4,
        expanded: false,
        movies: [],
        showtimes: [],
        studios: null,
        scheduleDate: null,
        scheduleKecamatan: '',
        scheduleStudioType: '',
        showtimesPromise: null
    };

    var grid = document.getElementById('movie-grid');
    var loadMoreBtn = document.getElementById('load-more');

    function setText(id, value) {
        var el = document.getElementById(id);
        if (el) { el.textContent = value; }
    }

    function fetchShowtimesShared(forceRefresh) {
        if (!state.showtimesPromise || forceRefresh) {
            state.showtimesPromise = window.NyApi.get('api/showtimes')
                .then(function (data) {
                    state.showtimes = data.showtimes || [];
                    return state.showtimes;
                })
                .catch(function (err) {
                    state.showtimesPromise = null;
                    throw err;
                });
        }

        return state.showtimesPromise;
    }

    // ------------------------------------------------------------------
    // Hero + banner preview
    // ------------------------------------------------------------------
    function renderSeatChips(codes) {
        var wrap = document.getElementById('hero-seats');
        if (!wrap) { return; }

        if (!codes || codes.length === 0) {
            wrap.innerHTML = '<span class="rounded-lg bg-white/10 px-2 py-1 text-[11px] font-bold text-white/70">Pilih kursimu</span>';
            return;
        }

        wrap.innerHTML = codes.slice(0, 6).map(function (code) {
            return '<span class="rounded-lg bg-lime px-2 py-1 text-[11px] font-extrabold text-forest">' + window.NyUI.escapeHtml(code) + '</span>';
        }).join('');
    }

    function fillPreview(movie, showtime) {
        if (!movie || !showtime) { return; }

        setText('hero-movie-title', movie.title);
        setText('hero-studio', showtime.studio_name);
        setText('hero-time', window.NyUI.dateLabel(showtime.show_date, 'short') + ' · ' + showtime.start_time);
        setText('hero-total', window.NyUI.rupiah(showtime.ticket_price));

        var label = document.getElementById('hero-total-label');
        if (label) { label.textContent = 'Harga/tiket'; }

        renderSeatChips(null);
        setText('hero-code', 'TIX-\u2022\u2022\u2022\u2022\u2022\u2022-\u2022\u2022\u2022\u2022\u2022');

        setText('banner-movie', movie.title);
        setText('banner-meta', showtime.studio_name + ' · ' + showtime.start_time + ' · ' + window.NyUI.dateLabel(showtime.show_date));
        setText('banner-total', window.NyUI.rupiah(showtime.ticket_price));
        setText('banner-studio', showtime.studio_type);

        var bannerSeats = document.getElementById('banner-seats');
        if (bannerSeats) { bannerSeats.textContent = 'Pilih sendiri'; }
    }

    function fillTicketFromBooking(booking) {
        if (!booking) { return; }

        setText('hero-movie-title', booking.movie_title);
        setText('hero-studio', booking.studio_name);
        setText('hero-time', window.NyUI.dateLabel(booking.show_date, 'short') + ' · ' + booking.start_time);
        setText('hero-code', booking.booking_code);
        setText('hero-total', window.NyUI.rupiah(booking.total_price));
        renderSeatChips(booking.seat_codes);

        var label = document.getElementById('hero-total-label');
        if (label) { label.textContent = 'Total'; }

        setText('banner-movie', booking.movie_title);
        setText('banner-meta', booking.studio_name + ' · ' + booking.start_time + ' · ' + window.NyUI.dateLabel(booking.show_date));
        setText('banner-seats', (booking.seat_codes || []).join(', ') || '-');
        setText('banner-studio', booking.studio_type);
        setText('banner-total', window.NyUI.rupiah(booking.total_price));
    }

    function renderOccupancy(showtimes) {
        var wrap = document.getElementById('hero-occupancy');
        if (!wrap) { return; }

        var slice = showtimes.slice(0, 7);
        var bars = slice.map(function (showtime, index) {
            var capacity = showtime.total_capacity || 1;
            var ratio = Math.max(0.22, Math.min(1, showtime.seats_booked / capacity));
            var tone = index === slice.length - 1 ? 'bg-lime' : 'bg-forest/70';
            return '<span class="flex-1 rounded-sm ' + tone + '" style="height:' + Math.round(ratio * 100) + '%"></span>';
        });

        if (bars.length === 0) {
            bars = ['40', '55', '35', '70', '50'].map(function (height) {
                return '<span class="flex-1 rounded-sm bg-forest/20" style="height:' + height + '%"></span>';
            });
        }

        wrap.innerHTML = bars.join('');

        var seats = showtimes.reduce(function (total, item) { return total + (item.seats_booked || 0); }, 0);
        var capacity = showtimes.reduce(function (total, item) { return total + (item.total_capacity || 0); }, 0);
        var label = document.getElementById('hero-occupancy-label');

        if (label) {
            label.textContent = seats > 0 && capacity > 0
                ? Math.round((seats / capacity) * 100) + '% kursi terisi'
                : 'kursi masih banyak';
        }
    }

    function loadHero() {
        Promise.all([
            window.NyApi.get('api/movies?limit=4'),
            fetchShowtimesShared(false)
        ]).then(function (results) {
            var movies = results[0].movies || [];
            var showtimes = results[1] || [];
            var upcoming = showtimes.filter(function (item) { return !item.is_started; });
            var featured = upcoming.length > 0 ? upcoming[0] : showtimes[0];
            var movie = featured
                ? (movies.filter(function (item) { return item.movie_id === featured.movie_id; })[0] || { title: featured.movie_title })
                : movies[0];

            fillPreview(movie, featured);
            renderOccupancy(showtimes);

            if (window.NyApi.token()) {
                window.NyApi.get('api/my-bookings', { quietAuth: true })
                    .then(function (data) {
                        var activeBookings = (data.bookings || []).filter(function (b) { return b.payment_status !== 'CANCELLED'; });
                        if (activeBookings.length > 0) {
                            fillTicketFromBooking(activeBookings[0]);
                        }
                    })
                    .catch(function () { /* keep the public preview */ });
            }
        }).catch(function () {
            renderOccupancy([]);
        });
    }

    // ------------------------------------------------------------------
    // Now showing
    // ------------------------------------------------------------------
    function movieCard(movie) {
        var genres = (movie.genre_names || []).slice(0, 2).join(' · ') || 'Film';
        var vote = Number(movie.vote_average || 0).toFixed(1);
        var poster = window.NyUI.posterFrame(movie.poster_path, movie.title, 'aspect-[2/3] w-full rounded-2xl');

        return '<article class="fade-up group rounded-3xl bg-gradient-to-b from-lime-soft/70 to-white p-3 shadow-card ring-1 ring-black/5">' +
            '<div class="poster-zoom relative">' +
                poster +
                '<span class="absolute left-2 top-2 rounded-full bg-forest/90 px-2 py-1 text-[10px] font-extrabold tracking-wide text-lime">' + window.NyUI.escapeHtml(movie.age_rating) + '</span>' +
                '<span class="absolute right-2 top-2 rounded-full bg-white/90 px-2 py-1 text-[10px] font-bold text-forest">' + window.NyUI.escapeHtml(movie.duration_minutes) + ' mnt</span>' +
            '</div>' +
            '<div class="px-1.5 pb-1 pt-4">' +
                '<h3 class="line-clamp-1 text-[15px] font-extrabold tracking-tight text-charcoal">' + window.NyUI.escapeHtml(movie.title) + '</h3>' +
                '<p class="mt-1 line-clamp-1 text-[11px] font-medium text-gray-500">' + window.NyUI.escapeHtml(genres) + '</p>' +
                '<div class="mt-3 flex items-center justify-between text-[11px]">' +
                    '<span class="inline-flex items-center gap-1 font-bold text-forest">' +
                        '<svg viewBox="0 0 24 24" class="h-3.5 w-3.5 text-lime" fill="currentColor" aria-hidden="true"><path d="M12 3l2.6 5.6 6.1.7-4.5 4.1 1.2 6-5.4-3-5.4 3 1.2-6L3.3 9.3l6.1-.7L12 3Z"/></svg>' +
                        vote +
                    '</span>' +
                    '<span class="text-gray-400">' + Number(movie.vote_count || 0).toLocaleString('id-ID') + ' ulasan</span>' +
                '</div>' +
                '<a href="' + window.NyApi.BASE + 'booking/' + movie.movie_id + '" class="btn-lime mt-4 w-full py-2.5 text-[13px]">Pilih Jadwal</a>' +
            '</div>' +
        '</article>';
    }

    function loadMovies() {
        var params = ['limit=' + state.limit];

        if (state.search) { params.push('search=' + encodeURIComponent(state.search)); }
        if (state.age) { params.push('age_rating=' + encodeURIComponent(state.age)); }

        window.NyUI.skeletonGrid(grid, 4, 'mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4');

        window.NyApi.get('api/movies?' + params.join('&'))
            .then(function (data) {
                state.movies = data.movies || [];

                if (state.movies.length === 0) {
                    grid.className = 'mt-8';
                    grid.innerHTML = window.NyUI.emptyState({
                        title: 'Film tidak ditemukan',
                        description: 'Coba kata kunci lain atau reset filter untuk melihat semua film yang sedang tayang.',
                        actionHtml: '<button type="button" class="btn-lime" data-reset-movies>Lihat semua film</button>'
                    });
                    return;
                }

                grid.className = 'mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4';
                grid.innerHTML = state.movies.map(movieCard).join('');
                window.NyUI.observeFade(grid);
            })
            .catch(function (error) {
                grid.className = 'mt-8';
                window.NyUI.errorState(grid, error.message, 'Muat ulang film');
            });
    }

    // ------------------------------------------------------------------
    // Schedule
    // ------------------------------------------------------------------
    function scheduleChip(label, value, active) {
        return '<button type="button" class="' + (active ? 'chip is-active' : 'chip') + '" data-schedule-date="' + window.NyUI.escapeHtml(value) + '">' +
            window.NyUI.escapeHtml(label) + '</button>';
    }

    function renderSchedule() {
        var datesEl = document.getElementById('schedule-dates');
        var listEl = document.getElementById('schedule-list');

        if (!datesEl || !listEl) { return; }

        var showtimes = state.showtimes;

        if (!showtimes || showtimes.length === 0) {
            datesEl.innerHTML = '';
            listEl.innerHTML = window.NyUI.emptyState({
                title: 'Belum ada jadwal',
                description: 'Jadwal bioskop akan tampil di sini setelah admin menambahkan jam tayang.'
            });
            return;
        }

        var dates = showtimes.map(function (item) { return item.show_date; })
            .filter(function (value, index, array) { return array.indexOf(value) === index; })
            .sort();

        if (!state.scheduleDate || dates.indexOf(state.scheduleDate) === -1) {
            var firstUpcoming = showtimes.filter(function (item) { return !item.is_started; })[0];
            state.scheduleDate = firstUpcoming ? firstUpcoming.show_date : dates[0];
        }

        datesEl.innerHTML = dates.map(function (value) {
            return scheduleChip(window.NyUI.dateLabel(value), value, value === state.scheduleDate);
        }).join('');

        var filtered = showtimes.filter(function (item) {
            if (item.show_date !== state.scheduleDate) { return false; }
            if (state.scheduleKecamatan && item.kecamatan !== state.scheduleKecamatan) { return false; }
            if (state.scheduleStudioType && item.studio_type !== state.scheduleStudioType) { return false; }
            return true;
        });

        if (filtered.length === 0) {
            listEl.innerHTML = window.NyUI.emptyState({
                title: 'Tidak ada jadwal untuk filter ini',
                description: 'Coba pilih tanggal lain atau reset filter kecamatan dan tipe studio.',
                actionHtml: '<button type="button" class="btn-outline" data-reset-schedule>Reset filter</button>'
            });
            return;
        }

        var cinemas = {};

        filtered.forEach(function (item) {
            if (!cinemas[item.cinema_name]) {
                cinemas[item.cinema_name] = { kecamatan: item.kecamatan, studios: {} };
            }

            var cinema = cinemas[item.cinema_name];

            if (!cinema.studios[item.studio_name]) {
                cinema.studios[item.studio_name] = { type: item.studio_type, movies: {} };
            }

            var studio = cinema.studios[item.studio_name];

            if (!studio.movies[item.movie_title]) {
                studio.movies[item.movie_title] = {
                    movie_id: item.movie_id,
                    age_rating: item.age_rating,
                    duration: item.duration_minutes,
                    poster: item.poster_path,
                    times: []
                };
            }

            studio.movies[item.movie_title].times.push(item);
        });

        listEl.innerHTML = Object.keys(cinemas).map(function (cinemaName) {
            var cinema = cinemas[cinemaName];

            var studios = Object.keys(cinema.studios).map(function (studioName) {
                var studio = cinema.studios[studioName];

                var movies = Object.keys(studio.movies).map(function (movieTitle) {
                    var movie = studio.movies[movieTitle];

                    var times = movie.times.map(function (item) {
                        if (item.is_started || item.seats_available <= 0) {
                            var reason = item.seats_available <= 0 ? 'Kursi habis' : 'Sudah dimulai';
                            return '<span class="chip cursor-not-allowed opacity-40" aria-disabled="true" title="' + window.NyUI.escapeHtml(reason) + '">' + window.NyUI.escapeHtml(item.start_time) + '</span>';
                        }

                        return '<a class="chip" href="' + window.NyApi.BASE + 'booking/' + item.movie_id + '?showtime=' + item.showtime_id + '" title="' +
                            window.NyUI.escapeHtml(item.seats_available + ' kursi tersedia') + '">' +
                            window.NyUI.escapeHtml(item.start_time) + '</a>';
                    }).join('');

                    return '<div class="flex flex-wrap items-start gap-3 py-3 border-t border-gray-100 first:border-t-0 first:pt-0">' +
                        '<div class="w-full sm:w-52 shrink-0">' +
                            '<p class="text-sm font-bold text-charcoal">' + window.NyUI.escapeHtml(movieTitle) + '</p>' +
                            '<p class="mt-0.5 text-[11px] text-gray-500">' + window.NyUI.escapeHtml(movie.age_rating) + ' · ' +
                                movie.duration + ' mnt · ' + window.NyUI.rupiah(movie.times[0].ticket_price) + '</p>' +
                            '<p class="mt-1 text-[11px] font-semibold text-lime-700">' +
                                window.NyUI.escapeHtml(movie.times[0].seats_available + ' kursi tersedia') + '</p>' +
                        '</div>' +
                        '<div class="flex flex-1 flex-wrap gap-1.5">' + times + '</div>' +
                    '</div>';
                }).join('');

                return '<div class="mt-4">' +
                    '<div class="flex items-center gap-2">' +
                        '<span class="badge-lime">' + window.NyUI.escapeHtml(studioName) + '</span>' +
                        '<span class="text-[11px] font-semibold text-gray-400">' + window.NyUI.escapeHtml(studio.type) + '</span>' +
                    '</div>' +
                    '<div class="mt-2">' + movies + '</div>' +
                '</div>';
            }).join('');

            return '<article class="card-soft p-5 fade-up">' +
                '<div class="flex flex-wrap items-center justify-between gap-2">' +
                    '<div>' +
                        '<h3 class="text-base font-extrabold tracking-tight text-charcoal">' + window.NyUI.escapeHtml(cinemaName) + '</h3>' +
                        '<p class="mt-0.5 text-[11px] font-medium text-gray-500">' + window.NyUI.escapeHtml(cinema.kecamatan) + ' · Medan</p>' +
                    '</div>' +
                    '<span class="text-[11px] font-bold text-forest">' + window.NyUI.dateLabel(state.scheduleDate) + '</span>' +
                '</div>' + studios +
            '</article>';
        }).join('');

        window.NyUI.observeFade(listEl);
    }

    function loadSchedule(forceRefresh) {
        var listEl = document.getElementById('schedule-list');

        if (listEl) {
            listEl.innerHTML = '<div class="skeleton h-28 w-full"></div><div class="skeleton mt-3 h-28 w-full"></div>';
        }

        fetchShowtimesShared(Boolean(forceRefresh))
            .then(function () {
                renderSchedule();
            })
            .catch(function (error) {
                if (listEl) {
                    window.NyUI.errorState(listEl, error.message, 'Muat ulang jadwal');
                }
            });
    }

    // ------------------------------------------------------------------
    // Studios
    // ------------------------------------------------------------------
    function studioFacilities(type) {
        var map = {
            'Regular 2D': ['Kursi reguler nyaman', 'Layar 2D digital', 'Audio surround'],
            'The Premiere': ['Kursi recliner', 'Selimut & bantal', 'Layanan waiter'],
            'Macro XE': ['Layar raksasa', 'Audio 360 derajat', 'Kursi lega']
        };

        return map[type] || ['Proyektor digital', 'Audio surround', 'AC dingin'];
    }

    function renderStudios() {
        var wrap = document.getElementById('studio-grid');
        if (!wrap) { return; }

        var types = (state.studios && state.studios.studio_types) || [];

        if (types.length === 0) {
            wrap.innerHTML = window.NyUI.emptyState({ title: 'Data studio belum tersedia', description: 'Coba muat ulang halaman ini.' });
            return;
        }

        wrap.innerHTML = types.map(function (type, index) {
            var highlighted = index === 1;
            var facilities = studioFacilities(type.studio_type).map(function (item) {
                return '<li class="flex items-start gap-2 text-sm">' +
                    '<svg viewBox="0 0 24 24" class="mt-0.5 h-4 w-4 shrink-0 ' + (highlighted ? 'text-forest' : 'text-green-text') + '" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">' +
                        '<path d="m5 12.5 4.5 4.5L19 7.5" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
                    '<span class="' + (highlighted ? 'text-forest/80' : 'text-charcoal/70') + '">' + window.NyUI.escapeHtml(item) + '</span>' +
                '</li>';
            }).join('');

            return '<article class="fade-up flex flex-col rounded-3xl p-6 ' +
                    (highlighted ? 'bg-lime text-forest shadow-soft ring-1 ring-forest/10' : 'bg-white shadow-card ring-1 ring-black/5') + '">' +
                '<div class="flex items-center justify-between">' +
                    '<span class="' + (highlighted ? 'badge-forest' : 'badge-lime') + '">' + window.NyUI.escapeHtml(type.total_studios) + ' studio</span>' +
                    (highlighted ? '<span class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-forest/60">Favorit</span>' : '') +
                '</div>' +
                '<h3 class="mt-4 text-xl font-extrabold tracking-tight ' + (highlighted ? 'text-forest' : 'text-charcoal') + '">' + window.NyUI.escapeHtml(type.studio_type) + '</h3>' +
                '<p class="mt-1 text-sm ' + (highlighted ? 'text-forest/70' : 'text-gray-500') + '">' +
                    window.NyUI.escapeHtml((type.cinemas || []).join(' · ')) + '</p>' +
                '<div class="mt-4 flex items-baseline gap-1">' +
                    '<span class="text-xs font-semibold ' + (highlighted ? 'text-forest/60' : 'text-gray-400') + '">Mulai dari</span>' +
                    '<span class="text-2xl font-extrabold tracking-tight">' + window.NyUI.rupiah(type.min_price) + '</span>' +
                '</div>' +
                '<ul class="mt-5 space-y-2.5">' + facilities + '</ul>' +
                '<button type="button" class="btn-lime mt-6 w-full" data-studio-filter="' + window.NyUI.escapeHtml(type.studio_type) + '">Lihat jadwal</button>' +
            '</article>';
        }).join('');

        window.NyUI.observeFade(wrap);
    }

    function loadStudios() {
        window.NyApi.get('api/studios')
            .then(function (data) {
                state.studios = data;
                renderStudios();
            })
            .catch(function () {
                var wrap = document.getElementById('studio-grid');
                if (wrap) { window.NyUI.errorState(wrap, 'Gagal memuat data studio.', 'Muat ulang'); }
            });
    }

    // ------------------------------------------------------------------
    // Events
    // ------------------------------------------------------------------
    function scrollToSchedule() {
        var section = document.getElementById('jadwal');
        if (section) { section.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    }

    document.addEventListener('click', function (event) {
        var dateBtn = event.target.closest('[data-schedule-date]');
        if (dateBtn) {
            state.scheduleDate = dateBtn.dataset.scheduleDate;
            renderSchedule();
            return;
        }

        var resetSchedule = event.target.closest('[data-reset-schedule]');
        if (resetSchedule) {
            state.scheduleKecamatan = '';
            state.scheduleStudioType = '';
            renderSchedule();
            return;
        }

        var studioFilter = event.target.closest('[data-studio-filter]');
        if (studioFilter) {
            state.scheduleStudioType = studioFilter.dataset.studioFilter;
            scrollToSchedule();
            renderSchedule();
            return;
        }

        var resetMovies = event.target.closest('[data-reset-movies], #reset-movies');
        if (resetMovies) {
            state.search = '';
            state.age = '';
            state.limit = 4;
            state.expanded = false;
            var searchInput = document.getElementById('movie-search');
            var ageSelect = document.getElementById('age-filter');
            if (searchInput) { searchInput.value = ''; }
            if (ageSelect) { ageSelect.value = ''; }
            if (loadMoreBtn) { loadMoreBtn.classList.remove('hidden'); }
            loadMovies();
            return;
        }

        if (event.target.closest('#movie-grid [data-retry]')) {
            loadMovies();
            return;
        }

        if (event.target.closest('#schedule-list [data-retry]')) {
            loadSchedule(true);
            return;
        }

        if (event.target.closest('#studio-grid [data-retry]')) {
            loadStudios();
        }
    });

    document.addEventListener('ny:auth', function () {
        loadHero();
    });

    document.addEventListener('DOMContentLoaded', function () {
        window.NyUI.observeFade();

        var searchInput = document.getElementById('movie-search');
        var ageSelect = document.getElementById('age-filter');

        if (searchInput) {
            searchInput.addEventListener('input', window.NyUI.debounce(function (event) {
                state.search = event.target.value.trim();
                if (!state.expanded) { state.limit = 4; }
                loadMovies();
            }, 350));
        }

        if (ageSelect) {
            ageSelect.addEventListener('change', function (event) {
                state.age = event.target.value;
                loadMovies();
            });
        }

        if (loadMoreBtn) {
            loadMoreBtn.addEventListener('click', function () {
                state.expanded = true;
                state.limit = 300;
                loadMovies();
                loadMoreBtn.classList.add('hidden');
            });
        }

        Array.prototype.slice.call(document.querySelectorAll('[data-hero-filter]')).forEach(function (pill) {
            pill.addEventListener('click', function () {
                var kind = pill.dataset.heroFilter;
                var value = pill.dataset.value;

                if (kind === 'age_rating') {
                    state.age = value;
                    if (ageSelect) { ageSelect.value = value; }
                    loadMovies();
                    var section = document.getElementById('now-showing');
                    if (section) { section.scrollIntoView({ behavior: 'smooth' }); }
                    return;
                }

                if (kind === 'kecamatan') { state.scheduleKecamatan = value; }
                if (kind === 'studio_type') { state.scheduleStudioType = value; }

                scrollToSchedule();
                renderSchedule();
                window.NyUI.toast('Filter jadwal: ' + pill.textContent.trim(), 'info');
            });
        });

        loadHero();
        loadMovies();
        loadStudios();
        loadSchedule(false);
    });
})();
