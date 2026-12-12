<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<section class="pb-16 pt-8">
    <div class="mx-auto max-w-7xl px-6 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <span class="badge-forest"><span class="h-1.5 w-1.5 rounded-full bg-lime"></span> Admin</span>
                <h1 class="mt-4 text-3xl font-extrabold leading-tight tracking-tight text-charcoal md:text-4xl">
                    Dashboard <span class="text-green-text">NontonYuk</span>
                </h1>
                <p class="mt-2 text-sm text-gray-500">Pantau penjualan, kelola film, jadwal, dan transaksi dari satu tempat.</p>
            </div>
            <p id="admin-today" class="text-xs font-semibold text-gray-400"></p>
        </div>

        <!-- Tabs -->
        <div class="mt-6 flex flex-wrap gap-1 rounded-full bg-white p-1.5 shadow-card ring-1 ring-black/5 sm:inline-flex">
            <button type="button" data-tab="overview" class="rounded-full px-4 py-2 text-sm font-bold transition">Ringkasan</button>
            <button type="button" data-tab="movies" class="rounded-full px-4 py-2 text-sm font-bold transition">Film</button>
            <button type="button" data-tab="showtimes" class="rounded-full px-4 py-2 text-sm font-bold transition">Jadwal</button>
            <button type="button" data-tab="bookings" class="rounded-full px-4 py-2 text-sm font-bold transition">Transaksi</button>
        </div>

        <!-- ======================= OVERVIEW ======================= -->
        <div id="panel-overview" class="mt-6 space-y-5">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-3xl bg-charcoal p-5 text-white shadow-card">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-white/40">Pendapatan</p>
                        <span class="grid h-8 w-8 place-items-center rounded-full bg-white/10 text-lime">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 5v14M8 9h5.5a2.5 2.5 0 0 1 0 5H10a2.5 2.5 0 0 0 0 5H16" stroke-linecap="round"/></svg>
                        </span>
                    </div>
                    <p id="stat-revenue" class="mt-4 text-2xl font-extrabold tracking-tight text-lime">Rp0</p>
                    <p class="mt-1 text-[11px] text-white/35">Transaksi berstatus PAID</p>
                </article>

                <article class="rounded-3xl bg-white p-5 shadow-card ring-1 ring-black/5">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-gray-400">Tiket terjual</p>
                        <span class="grid h-8 w-8 place-items-center rounded-full bg-lime-soft text-forest">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 9.5A1.5 1.5 0 0 1 5.5 8h13A1.5 1.5 0 0 1 20 9.5v1.3a2.2 2.2 0 0 0 0 4.4v1.3a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 16.5v-1.3a2.2 2.2 0 0 0 0-4.4V9.5Z"/></svg>
                        </span>
                    </div>
                    <p id="stat-tickets" class="mt-4 text-2xl font-extrabold tracking-tight text-charcoal">0</p>
                    <p class="mt-1 text-[11px] text-gray-400">Kursi pada transaksi PAID</p>
                </article>

                <article class="rounded-3xl bg-white p-5 shadow-card ring-1 ring-black/5">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-gray-400">Total film</p>
                        <span class="grid h-8 w-8 place-items-center rounded-full bg-lime-soft text-forest">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3.5" y="5" width="17" height="14" rx="2.5"/><path d="M8 5v14M16 5v14"/></svg>
                        </span>
                    </div>
                    <p id="stat-movies" class="mt-4 text-2xl font-extrabold tracking-tight text-charcoal">0</p>
                    <p class="mt-1 text-[11px] text-gray-400">Judul di katalog</p>
                </article>

                <article class="rounded-3xl bg-lime p-5 text-forest shadow-card">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-forest/60">Jadwal hari ini</p>
                        <span class="grid h-8 w-8 place-items-center rounded-full bg-forest text-lime">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="4" y="5.5" width="16" height="14" rx="2.5"/><path d="M8 3.5v4M16 3.5v4M4 10h16"/></svg>
                        </span>
                    </div>
                    <p id="stat-showtimes" class="mt-4 text-2xl font-extrabold tracking-tight">0</p>
                    <p class="mt-1 text-[11px] text-forest/60">Jam tayang aktif</p>
                </article>
            </div>

            <div class="grid gap-4 lg:grid-cols-[1.6fr_1fr]">
                <article class="rounded-3xl bg-white p-5 shadow-card ring-1 ring-black/5">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-extrabold tracking-tight text-charcoal">Pendapatan 7 hari terakhir</h2>
                            <p class="mt-1 text-[11px] text-gray-400">Semua bioskop, transaksi PAID</p>
                        </div>
                        <span id="chart-total" class="text-sm font-extrabold text-forest">Rp0</span>
                    </div>
                    <div id="revenue-chart" class="mt-6 flex h-40 items-stretch gap-2 sm:gap-4"></div>
                </article>

                <article class="rounded-3xl bg-white p-5 shadow-card ring-1 ring-black/5">
                    <h2 class="text-base font-extrabold tracking-tight text-charcoal">Aksi cepat</h2>
                    <div class="mt-4 space-y-2">
                        <button type="button" data-quick="movie" class="flex w-full items-center justify-between rounded-2xl bg-bg px-4 py-3 text-sm font-bold text-charcoal transition hover:bg-lime-soft/60">
                            Tambah film baru
                            <svg viewBox="0 0 24 24" class="h-4 w-4 text-forest" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                        </button>
                        <button type="button" data-quick="showtime" class="flex w-full items-center justify-between rounded-2xl bg-bg px-4 py-3 text-sm font-bold text-charcoal transition hover:bg-lime-soft/60">
                            Atur jadwal tayang
                            <svg viewBox="0 0 24 24" class="h-4 w-4 text-forest" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                        </button>
                    </div>
                    <a href="<?= base_url('/') ?>" class="btn-outline mt-4 w-full text-sm">Lihat halaman publik</a>
                </article>
            </div>
        </div>

        <!-- ========================= MOVIES ========================= -->
        <div id="panel-movies" class="mt-6 hidden">
            <div class="rounded-3xl bg-white p-5 shadow-card ring-1 ring-black/5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-extrabold tracking-tight text-charcoal">Manajemen film</h2>
                        <p id="movies-count-label" class="mt-1 text-[11px] text-gray-400">Tambah, ubah, atau hapus judul dari katalog.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input id="admin-movie-search" type="search" class="input-pill w-56 py-2 text-sm" placeholder="Cari judul film…" aria-label="Cari film di admin">
                        <button type="button" id="add-movie" class="btn-lime px-5 py-2.5 text-sm">Tambah film</button>
                    </div>
                </div>

                <div class="mt-5 max-h-[38rem] overflow-auto">
                    <table class="w-full min-w-[48rem] text-left text-sm">
                        <thead class="sticky top-0 bg-white">
                            <tr class="border-b border-gray-100 text-[10px] uppercase tracking-wider text-gray-400">
                                <th class="py-3 pr-3 font-bold">Film</th>
                                <th class="py-3 pr-3 font-bold">Rating</th>
                                <th class="py-3 pr-3 font-bold">Durasi</th>
                                <th class="py-3 pr-3 font-bold">Genre</th>
                                <th class="py-3 text-right font-bold">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="movies-table"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ======================== SHOWTIMES ======================== -->
        <div id="panel-showtimes" class="mt-6 hidden">
            <div class="grid gap-4 lg:grid-cols-[0.9fr_1.4fr]">
                <form id="showtime-form" class="rounded-3xl bg-white p-5 shadow-card ring-1 ring-black/5" novalidate>
                    <div class="flex items-center justify-between">
                        <h2 id="showtime-form-title" class="text-base font-extrabold tracking-tight text-charcoal">Tambah jadwal</h2>
                        <button type="button" id="showtime-cancel" class="hidden text-xs font-bold text-gray-400 hover:text-red-500">Batal edit</button>
                    </div>

                    <div class="mt-4 space-y-3">
                        <div>
                            <label for="sf-movie" class="mb-1 block text-xs font-semibold text-charcoal/60">Film</label>
                            <select id="sf-movie" class="input-pill" required><option value="">Pilih film</option></select>
                        </div>
                        <div>
                            <label for="sf-studio" class="mb-1 block text-xs font-semibold text-charcoal/60">Studio</label>
                            <select id="sf-studio" class="input-pill" required><option value="">Pilih studio</option></select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="sf-date" class="mb-1 block text-xs font-semibold text-charcoal/60">Tanggal</label>
                                <input id="sf-date" type="date" class="input-pill" required>
                            </div>
                            <div>
                                <label for="sf-time" class="mb-1 block text-xs font-semibold text-charcoal/60">Jam</label>
                                <input id="sf-time" type="time" class="input-pill" required>
                            </div>
                        </div>
                        <div>
                            <label for="sf-price" class="mb-1 block text-xs font-semibold text-charcoal/60">Harga tiket (Rp)</label>
                            <input id="sf-price" type="number" min="0" step="1000" class="input-pill" placeholder="45000" required>
                        </div>
                        <p id="showtime-form-error" class="hidden rounded-2xl bg-red-50 px-4 py-2.5 text-xs font-semibold text-red-600"></p>
                        <button type="submit" class="btn-lime w-full">
                            <span data-submit-label>Simpan jadwal</span>
                            <span data-submit-spinner class="hidden h-4 w-4 animate-spin rounded-full border-2 border-forest/30 border-t-forest"></span>
                        </button>
                        <p class="text-[11px] leading-relaxed text-gray-400">Jeda minimal 15 menit antar film dalam satu studio (termasuk jadwal lewat tengah malam).</p>
                    </div>
                </form>

                <div class="rounded-3xl bg-white p-5 shadow-card ring-1 ring-black/5">
                    <h2 class="text-base font-extrabold tracking-tight text-charcoal">Jadwal tayang</h2>
                    <p class="mt-1 text-[11px] text-gray-400">Urut dari tanggal terbaru.</p>
                    <div class="mt-4 max-h-[34rem] overflow-auto">
                        <table class="w-full min-w-[34rem] text-left text-sm">
                            <thead class="sticky top-0 bg-white">
                                <tr class="border-b border-gray-100 text-[10px] uppercase tracking-wider text-gray-400">
                                    <th class="py-3 pr-3 font-bold">Film / studio</th>
                                    <th class="py-3 pr-3 font-bold">Waktu</th>
                                    <th class="py-3 pr-3 font-bold">Harga</th>
                                    <th class="py-3 text-right font-bold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="showtimes-table"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ======================== BOOKINGS ======================== -->
        <div id="panel-bookings" class="mt-6 hidden">
            <div class="rounded-3xl bg-white p-5 shadow-card ring-1 ring-black/5">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 class="text-base font-extrabold tracking-tight text-charcoal">Transaksi</h2>
                        <p id="bookings-summary" class="mt-1 text-[11px] text-gray-400">Memuat…</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <input id="admin-search" type="search" class="input-pill w-52" placeholder="Cari kode / nama / email…" aria-label="Cari kode booking">
                        <input id="admin-date" type="date" class="input-pill w-40" aria-label="Filter tanggal transaksi">
                        <button type="button" id="admin-reset" class="btn-outline px-4 py-2 text-xs">Reset</button>
                    </div>
                </div>

                <div class="mt-5 overflow-x-auto">
                    <table class="w-full min-w-[56rem] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 text-[10px] uppercase tracking-wider text-gray-400">
                                <th class="py-3 pr-3 font-bold">Kode</th>
                                <th class="py-3 pr-3 font-bold">Pelanggan</th>
                                <th class="py-3 pr-3 font-bold">Film / jadwal</th>
                                <th class="py-3 pr-3 font-bold">Kursi</th>
                                <th class="py-3 pr-3 font-bold">Total</th>
                                <th class="py-3 text-right font-bold">Status / Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="bookings-table"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Movie modal -->
<div id="movie-modal" class="fixed inset-0 z-[85] hidden no-print" role="dialog" aria-modal="true" aria-labelledby="movie-modal-title">
    <div class="absolute inset-0 bg-charcoal/60 backdrop-blur-sm" data-movie-close></div>
    <div class="relative mx-auto mt-12 w-[94%] max-w-2xl px-1">
        <div class="max-h-[86vh] overflow-y-auto rounded-3xl bg-white p-6 shadow-soft">
            <div class="flex items-start justify-between">
                <div>
                    <span class="badge-lime">Katalog</span>
                    <h2 id="movie-modal-title" class="mt-2 text-xl font-extrabold tracking-tight text-charcoal">Tambah film</h2>
                </div>
                <button type="button" data-movie-close class="grid h-9 w-9 place-items-center rounded-full bg-bg text-charcoal/50 transition hover:text-forest" aria-label="Tutup">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke-linecap="round"/></svg>
                </button>
            </div>

            <form id="movie-form" class="mt-4 space-y-3" novalidate>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="mf-title" class="mb-1 block text-xs font-semibold text-charcoal/60">Judul film</label>
                        <input id="mf-title" class="input-pill" required>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="mf-original-title" class="mb-1 block text-xs font-semibold text-charcoal/60">Judul asli</label>
                        <input id="mf-original-title" class="input-pill" required>
                    </div>
                    <div>
                        <label for="mf-release" class="mb-1 block text-xs font-semibold text-charcoal/60">Tanggal rilis</label>
                        <input id="mf-release" type="date" class="input-pill" required>
                    </div>
                    <div>
                        <label for="mf-language" class="mb-1 block text-xs font-semibold text-charcoal/60">Bahasa</label>
                        <input id="mf-language" class="input-pill" placeholder="id / en" required>
                    </div>
                    <div>
                        <label for="mf-duration" class="mb-1 block text-xs font-semibold text-charcoal/60">Durasi (menit)</label>
                        <input id="mf-duration" type="number" min="1" max="599" class="input-pill" required>
                    </div>
                    <div>
                        <label for="mf-age" class="mb-1 block text-xs font-semibold text-charcoal/60">Rating usia</label>
                        <select id="mf-age" class="input-pill">
                            <option value="SU">SU</option>
                            <option value="R13+">R13+</option>
                            <option value="D17+">D17+</option>
                            <option value="D21+">D21+</option>
                        </select>
                    </div>
                    <div>
                        <label for="mf-vote" class="mb-1 block text-xs font-semibold text-charcoal/60">Rating (0-10)</label>
                        <input id="mf-vote" type="number" min="0" max="10" step="0.1" class="input-pill">
                    </div>
                    <div>
                        <label for="mf-votes" class="mb-1 block text-xs font-semibold text-charcoal/60">Jumlah vote</label>
                        <input id="mf-votes" type="number" min="0" class="input-pill">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="mf-popularity" class="mb-1 block text-xs font-semibold text-charcoal/60">Skor popularitas</label>
                        <input id="mf-popularity" type="number" min="0" step="0.01" class="input-pill" placeholder="100">
                    </div>
                    <div>
                        <label for="mf-poster" class="mb-1 block text-xs font-semibold text-charcoal/60">Poster path</label>
                        <input id="mf-poster" class="input-pill" placeholder="/posters/film.jpg">
                    </div>
                    <div>
                        <label for="mf-backdrop" class="mb-1 block text-xs font-semibold text-charcoal/60">Backdrop path</label>
                        <input id="mf-backdrop" class="input-pill" placeholder="/backdrops/film_bg.jpg">
                    </div>
                </div>

                <div>
                    <p class="mb-1 text-xs font-semibold text-charcoal/60">Genre</p>
                    <div id="mf-genres" class="flex flex-wrap gap-2"></div>
                </div>

                <div>
                    <label for="mf-overview" class="mb-1 block text-xs font-semibold text-charcoal/60">Sinopsis</label>
                    <textarea id="mf-overview" rows="3" class="input-pill rounded-2xl" required></textarea>
                </div>

                <p id="movie-form-error" class="hidden rounded-2xl bg-red-50 px-4 py-2.5 text-xs font-semibold text-red-600"></p>

                <div class="flex gap-2 pt-1">
                    <button type="submit" class="btn-lime flex-1">
                        <span data-submit-label>Simpan film</span>
                        <span data-submit-spinner class="hidden h-4 w-4 animate-spin rounded-full border-2 border-forest/30 border-t-forest"></span>
                    </button>
                    <button type="button" data-movie-close class="btn-outline px-5">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>window.NY_ADMIN = true;</script>
<script src="<?= base_url('assets/js/admin.js') ?>"></script>
<?= $this->endSection() ?>
