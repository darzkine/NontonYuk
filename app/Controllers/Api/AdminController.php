<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Libraries\Auth;
use App\Models\BookingModel;
use App\Models\MovieModel;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Admin endpoints: dashboard KPIs, movie CRUD, race-safe showtime CRUD with
 * cross-midnight overlap detection, transaction listing, and booking cancellation.
 */
class AdminController extends BaseApiController
{
    public function dashboard()
    {
        $today   = self::jakartaNow()->format('Y-m-d');
        $summary = (new BookingModel())->dashboardSummary($today);

        $series = array_map(static fn (array $row): array => [
            'date'    => (string) $row['day'],
            'revenue' => self::toFloat($row['revenue']),
        ], $summary['chart']);

        return $this->ok([
            'stats' => [
                'revenue'         => $summary['revenue'],
                'tickets_sold'    => $summary['tickets_sold'],
                'total_movies'    => $summary['total_movies'],
                'today_showtimes' => $summary['today_showtimes'],
            ],
            'revenue_7_days' => $series,
            'today'          => $today,
        ], 'Ringkasan dashboard berhasil dimuat.');
    }

    // -----------------------------------------------------------------
    // Movies
    // -----------------------------------------------------------------

    public function movies()
    {
        $model  = new MovieModel();
        $rows   = $model->allCatalogOrderedByTitle();
        $genres = $model->allGenres();

        return $this->ok([
            'movies' => array_map(fn (array $row): array => $this->presentMovie($row), $rows),
            'genres' => array_map(static fn (array $row): array => [
                'genre_id'          => self::toInt($row['genre_id']),
                'genre_name'        => (string) $row['genre_name'],
                'genre_description' => (string) $row['genre_description'],
            ], $genres),
        ], 'Daftar film berhasil dimuat.');
    }

    public function createMovie()
    {
        $raw = $this->payload();
        if ($this->malformedJson) {
            return $this->fail('Format JSON tidak valid.', [], 400);
        }

        $model = new MovieModel();
        [$data, $errors] = $this->normaliseAndValidateMovie($raw, $model, true, null);

        if ($errors !== []) {
            return $this->fail('Data film belum lengkap.', $errors, 422);
        }

        try {
            $movieId = $model->createWithGenres($data, array_map('intval', (array) $raw['genre_ids']));
            $created = $model->findCatalogRow($movieId);

            return $this->created([
                'movie' => $created !== null ? $this->presentMovie($created) : null,
            ], 'Film berhasil ditambahkan.');
        } catch (\Throwable $e) {
            log_message('error', 'AdminController::createMovie error: {msg}', ['msg' => $e->getMessage()]);

            return $this->fail('Gagal menyimpan film. Silakan coba lagi.', [], 500);
        }
    }

    public function updateMovie($id = null)
    {
        $movieId = (int) $id;
        $raw     = $this->payload();
        if ($this->malformedJson) {
            return $this->fail('Format JSON tidak valid.', [], 400);
        }

        $model    = new MovieModel();
        $existing = $model->findCatalogRow($movieId);

        if ($existing === null) {
            return $this->fail('Film tidak ditemukan.', [], 404);
        }

        $requireGenres   = array_key_exists('genre_ids', $raw);
        [$data, $errors] = $this->normaliseAndValidateMovie($raw, $model, $requireGenres, $existing);

        if ($errors !== []) {
            return $this->fail('Data film belum lengkap.', $errors, 422);
        }

        try {
            $genreIds = $requireGenres ? array_map('intval', (array) $raw['genre_ids']) : null;
            $model->updateWithGenres($movieId, $data, $genreIds);
            $updated = $model->findCatalogRow($movieId);

            return $this->ok([
                'movie' => $updated !== null ? $this->presentMovie($updated) : null,
            ], 'Film berhasil diperbarui.');
        } catch (\Throwable $e) {
            log_message('error', 'AdminController::updateMovie error: {msg}', ['msg' => $e->getMessage()]);

            return $this->fail('Gagal memperbarui film. Silakan coba lagi.', [], 500);
        }
    }

    public function deleteMovie($id = null)
    {
        $movieId = (int) $id;
        $model   = new MovieModel();

        if ($model->findCatalogRow($movieId) === null) {
            return $this->fail('Film tidak ditemukan.', [], 404);
        }

        $showtimes = $model->countShowtimesForMovie($movieId);

        if ($showtimes > 0) {
            return $this->fail(
                'Film ini masih punya ' . $showtimes . ' jadwal. Hapus jadwalnya terlebih dahulu.',
                ['movie_id' => 'Masih ada jadwal aktif.'],
                409
            );
        }

        $model->deleteMovieById($movieId);

        return $this->ok(['movie_id' => $movieId], 'Film berhasil dihapus.');
    }

    // -----------------------------------------------------------------
    // Showtimes
    // -----------------------------------------------------------------

    public function showtimes()
    {
        $rows = (new ShowtimeModel())->listForAdmin(400);

        $showtimes = array_map(static fn (array $row): array => [
            'showtime_id'          => self::toInt($row['showtime_id']),
            'movie_id'             => self::toInt($row['movie_id']),
            'studio_id'            => self::toInt($row['studio_id']),
            'movie_title'          => (string) $row['movie_title'],
            'duration_minutes'     => self::toInt($row['duration_minutes']),
            'age_rating'           => (string) $row['age_rating'],
            'poster_path'          => (string) $row['poster_path'],
            'cinema_name'          => (string) $row['cinema_name'],
            'kecamatan'            => (string) $row['kecamatan'],
            'studio_name'          => (string) $row['studio_name'],
            'studio_type'          => (string) $row['studio_type'],
            'show_date'            => (string) $row['show_date'],
            'start_time'           => substr((string) $row['start_time'], 0, 5),
            'ticket_price'         => self::toFloat($row['ticket_price']),
            'bookings_count'       => self::toInt($row['bookings_count']),
            'total_bookings_count' => self::toInt($row['total_bookings_count'] ?? $row['bookings_count']),
        ], $rows);

        return $this->ok(['showtimes' => $showtimes], 'Daftar jadwal berhasil dimuat.');
    }

    public function createShowtime()
    {
        $input = $this->payload();
        if ($this->malformedJson) {
            return $this->fail('Format JSON tidak valid.', [], 400);
        }

        $prepared = $this->prepareShowtime($input);
        if ($prepared instanceof ResponseInterface) {
            return $prepared;
        }

        [$movie, $studio, $payload] = $prepared;

        try {
            $result = (new ShowtimeModel())->createAtomic($payload, (int) $movie['duration_minutes']);

            if (! $result['ok']) {
                if (($result['reason'] ?? '') === 'overlap' && isset($result['conflict'])) {
                    return $this->overlapResponse($result['conflict']);
                }

                return $this->fail('Studio tidak ditemukan.', ['studio_id' => 'Studio tidak valid.'], 422);
            }

            return $this->created([
                'showtime_id' => $result['showtime_id'],
                'show_date'   => $payload['show_date'],
                'start_time'  => substr((string) $payload['start_time'], 0, 5),
                'movie_title' => (string) $movie['title'],
                'studio_name' => (string) $studio['studio_name'],
            ], 'Jadwal berhasil ditambahkan.');
        } catch (\Throwable $e) {
            log_message('error', 'AdminController::createShowtime error: {msg}', ['msg' => $e->getMessage()]);

            return $this->fail('Gagal menyimpan jadwal. Silakan coba lagi.', [], 500);
        }
    }

    public function updateShowtime($id = null)
    {
        $showtimeId = (int) $id;
        $input      = $this->payload();
        if ($this->malformedJson) {
            return $this->fail('Format JSON tidak valid.', [], 400);
        }

        $prepared = $this->prepareShowtime($input);
        if ($prepared instanceof ResponseInterface) {
            return $prepared;
        }

        [$movie, $studio, $payload] = $prepared;

        try {
            $result = (new ShowtimeModel())->updateAtomic($showtimeId, $payload, (int) $movie['duration_minutes']);

            if (! $result['ok']) {
                $reason = $result['reason'] ?? '';

                if ($reason === 'not_found') {
                    return $this->fail('Jadwal tidak ditemukan.', [], 404);
                }

                if ($reason === 'has_active_bookings_studio_locked') {
                    return $this->fail(
                        'Studio tidak dapat diubah karena jadwal ini sudah memiliki ' . ($result['active_bookings'] ?? 1) . ' tiket aktif.',
                        ['studio_id' => 'Batalkan tiket aktif terlebih dahulu jika ingin memindahkan studio.'],
                        409
                    );
                }

                if ($reason === 'overlap' && isset($result['conflict'])) {
                    return $this->overlapResponse($result['conflict']);
                }

                return $this->fail('Gagal memperbarui jadwal.', [], 422);
            }

            return $this->ok([
                'showtime_id' => $showtimeId,
                'show_date'   => $payload['show_date'],
                'start_time'  => substr((string) $payload['start_time'], 0, 5),
                'movie_title' => (string) $movie['title'],
                'studio_name' => (string) $studio['studio_name'],
            ], 'Jadwal berhasil diperbarui.');
        } catch (\Throwable $e) {
            log_message('error', 'AdminController::updateShowtime error: {msg}', ['msg' => $e->getMessage()]);

            return $this->fail('Gagal memperbarui jadwal. Silakan coba lagi.', [], 500);
        }
    }

    public function deleteShowtime($id = null)
    {
        $showtimeId = (int) $id;

        try {
            $result = (new ShowtimeModel())->deleteAtomic($showtimeId);

            if (! $result['ok']) {
                if (($result['reason'] ?? '') === 'not_found') {
                    return $this->fail('Jadwal tidak ditemukan.', [], 404);
                }

                $count = (int) ($result['bookings_count'] ?? 1);

                return $this->fail(
                    'Jadwal ini sudah punya ' . $count . ' riwayat transaksi sehingga tidak bisa dihapus.',
                    ['showtime_id' => 'Riwayat transaksi dijaga agar laporan keuangan tetap akurat.'],
                    409
                );
            }

            return $this->ok(['showtime_id' => $showtimeId], 'Jadwal berhasil dihapus.');
        } catch (\Throwable $e) {
            log_message('error', 'AdminController::deleteShowtime error: {msg}', ['msg' => $e->getMessage()]);

            return $this->fail('Gagal menghapus jadwal. Silakan coba lagi.', [], 500);
        }
    }

    // -----------------------------------------------------------------
    // Transactions
    // -----------------------------------------------------------------

    public function bookings()
    {
        $date   = trim((string) ($this->request->getGet('date') ?? ''));
        $search = trim((string) ($this->request->getGet('search') ?? ''));

        $rows = (new BookingModel())->listForAdmin($date, $search, 300);

        $bookings = array_map(static fn (array $row): array => [
            'booking_id'     => self::toInt($row['booking_id']),
            'booking_code'   => (string) $row['booking_code'],
            'booking_time'   => (string) $row['booking_time'],
            'customer_name'  => (string) $row['customer_name'],
            'customer_email' => (string) $row['customer_email'],
            'total_price'    => self::toFloat($row['total_price']),
            'payment_status' => (string) $row['payment_status'],
            'movie_title'    => (string) $row['movie_title'],
            'cinema_name'    => (string) $row['cinema_name'],
            'studio_name'    => (string) $row['studio_name'],
            'show_date'      => (string) $row['show_date'],
            'start_time'     => substr((string) $row['start_time'], 0, 5),
            'seat_codes'     => self::toList($row['seat_codes'] ?? null),
            'seat_count'     => self::toInt($row['seat_count']),
        ], $rows);

        $revenue = 0.0;
        foreach ($bookings as $booking) {
            if ($booking['payment_status'] === 'PAID') {
                $revenue += $booking['total_price'];
            }
        }

        return $this->ok([
            'bookings' => $bookings,
            'summary'  => [
                'total_transactions' => count($bookings),
                'revenue'            => $revenue,
            ],
        ], 'Transaksi berhasil dimuat.');
    }

    public function cancelBooking($id = null)
    {
        $bookingId = (int) $id;
        $result    = (new BookingModel())->cancelAtomic($bookingId, Auth::id(), true, self::jakartaNow());

        if (! $result['ok']) {
            return $this->fail(
                $result['message'] ?? 'Gagal membatalkan transaksi.',
                [],
                $result['status'] ?? 422
            );
        }

        return $this->ok([
            'booking_id'   => $result['booking_id'],
            'booking_code' => $result['booking_code'],
        ], 'Transaksi berhasil dibatalkan dan kursi telah dikembalikan.');
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * Normalises movie payload, preserves existing `popularity` when not explicitly edited,
     * blocks unsafe image paths, and validates all fields + genre references.
     *
     * @param array<string, mixed>      $raw
     * @param array<string, mixed>|null $existing
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function normaliseAndValidateMovie(array $raw, MovieModel $model, bool $requireGenres, ?array $existing): array
    {
        $defaultPopularity = $existing !== null ? (float) ($existing['popularity'] ?? 0) : 0.0;
        $rawPopularity     = array_key_exists('popularity', $raw) && $raw['popularity'] !== null && $raw['popularity'] !== ''
            ? (float) $raw['popularity']
            : $defaultPopularity;

        // If an older client sent popularity=0 during edit without intending to wipe an existing score, keep existing score unless explicitly negative/overridden.
        if ($existing !== null && $rawPopularity === 0.0 && $defaultPopularity > 0.0 && ! isset($raw['keep_zero_popularity'])) {
            $rawPopularity = $defaultPopularity;
        }

        $data = [
            'title'             => trim((string) ($raw['title'] ?? '')),
            'original_title'    => trim((string) ($raw['original_title'] ?? '')),
            'release_date'      => trim((string) ($raw['release_date'] ?? '')),
            'original_language' => trim((string) ($raw['original_language'] ?? '')),
            'duration_minutes'  => isset($raw['duration_minutes']) && $raw['duration_minutes'] !== '' ? (string) (int) $raw['duration_minutes'] : '',
            'age_rating'        => trim((string) ($raw['age_rating'] ?? '')),
            'vote_average'      => isset($raw['vote_average']) && $raw['vote_average'] !== '' ? (string) (float) $raw['vote_average'] : '0',
            'vote_count'        => isset($raw['vote_count']) && $raw['vote_count'] !== '' ? (string) (int) $raw['vote_count'] : '0',
            'popularity'        => (string) $rawPopularity,
            'poster_path'       => trim((string) ($raw['poster_path'] ?? '')),
            'backdrop_path'     => trim((string) ($raw['backdrop_path'] ?? '')),
            'overview'          => trim((string) ($raw['overview'] ?? '')),
        ];

        $rules = [
            'title'             => ['label' => 'Judul film', 'rules' => 'required|max_length[255]'],
            'original_title'    => ['label' => 'Judul asli', 'rules' => 'required|max_length[255]'],
            'release_date'      => ['label' => 'Tanggal rilis', 'rules' => 'required|valid_date[Y-m-d]'],
            'original_language' => ['label' => 'Bahasa', 'rules' => 'required|max_length[10]'],
            'duration_minutes'  => ['label' => 'Durasi', 'rules' => 'required|integer|greater_than[0]|less_than[600]'],
            'age_rating'        => ['label' => 'Rating usia', 'rules' => 'required|in_list[SU,R13+,D17+,D21+]'],
            'vote_average'      => ['label' => 'Rating', 'rules' => 'permit_empty|numeric|greater_than[-0.001]|less_than[10.001]'],
            'vote_count'        => ['label' => 'Jumlah vote', 'rules' => 'permit_empty|is_natural'],
            'popularity'        => ['label' => 'Popularitas', 'rules' => 'permit_empty|numeric|greater_than[-0.001]'],
            'poster_path'       => ['label' => 'Poster', 'rules' => 'permit_empty|max_length[255]'],
            'backdrop_path'     => ['label' => 'Backdrop', 'rules' => 'permit_empty|max_length[255]'],
            'overview'          => ['label' => 'Sinopsis', 'rules' => 'required|min_length[20]'],
        ];

        $errors = [];

        if (! $this->validatePayload($data, $rules)) {
            $errors = $this->validationErrors();
        }

        foreach (['poster_path' => 'Poster', 'backdrop_path' => 'Backdrop'] as $field => $label) {
            $val = $data[$field];
            if ($val !== '' && ! $this->isSafeMediaPath($val)) {
                $errors[$field] = $label . ' harus berupa path lokal (/posters/... atau /backdrops/...) atau URL HTTPS gambar yang aman.';
            }
        }

        if ($requireGenres) {
            $genreError = $model->validateGenreIds($raw['genre_ids'] ?? null);
            if ($genreError !== null) {
                $errors['genre_ids'] = $genreError;
            }
        }

        $columns = [
            'title'             => $data['title'],
            'original_title'    => $data['original_title'],
            'release_date'      => $data['release_date'],
            'original_language' => $data['original_language'],
            'duration_minutes'  => (int) $data['duration_minutes'],
            'age_rating'        => $data['age_rating'],
            'vote_average'      => (float) $data['vote_average'],
            'vote_count'        => (int) $data['vote_count'],
            'popularity'        => (float) $data['popularity'],
            'poster_path'       => $data['poster_path'],
            'backdrop_path'     => $data['backdrop_path'],
            'overview'          => $data['overview'],
        ];

        return [$columns, $errors];
    }

    private function isSafeMediaPath(string $path): bool
    {
        if (str_contains($path, '..') || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return false;
        }

        if (str_starts_with($path, '/')) {
            return preg_match('#^/[A-Za-z0-9_\-./]+$#', $path) === 1;
        }

        if (str_starts_with($path, 'https://')) {
            return filter_var($path, FILTER_VALIDATE_URL) !== false;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>}|ResponseInterface
     */
    private function prepareShowtime(array $input)
    {
        $data = [
            'movie_id'     => isset($input['movie_id']) ? (string) (int) $input['movie_id'] : '',
            'studio_id'    => isset($input['studio_id']) ? (string) (int) $input['studio_id'] : '',
            'show_date'    => trim((string) ($input['show_date'] ?? '')),
            'start_time'   => substr(trim((string) ($input['start_time'] ?? '')), 0, 5),
            'ticket_price' => isset($input['ticket_price']) ? (string) $input['ticket_price'] : '',
        ];

        $rules = [
            'movie_id'     => ['label' => 'Film', 'rules' => 'required|integer|greater_than[0]'],
            'studio_id'    => ['label' => 'Studio', 'rules' => 'required|integer|greater_than[0]'],
            'show_date'    => ['label' => 'Tanggal', 'rules' => 'required|valid_date[Y-m-d]'],
            'start_time'   => ['label' => 'Jam tayang', 'rules' => 'required|regex_match[/^([01][0-9]|2[0-3]):[0-5][0-9]$/]'],
            'ticket_price' => ['label' => 'Harga tiket', 'rules' => 'required|numeric|greater_than[0]'],
        ];

        if (! $this->validatePayload($data, $rules)) {
            return $this->fail('Data jadwal belum lengkap.', $this->validationErrors(), 422);
        }

        $movie  = (new MovieModel())->findBasic((int) $data['movie_id']);
        $studio = (new StudioModel())->findBasic((int) $data['studio_id']);
        $errors = [];

        if ($movie === null) {
            $errors['movie_id'] = 'Film tidak ditemukan.';
        }

        if ($studio === null) {
            $errors['studio_id'] = 'Studio tidak ditemukan.';
        }

        if ($errors !== []) {
            return $this->fail('Data jadwal belum lengkap.', $errors, 422);
        }

        return [$movie, $studio, [
            'movie_id'     => (int) $movie['id'],
            'studio_id'    => (int) $studio['studio_id'],
            'show_date'    => $data['show_date'],
            'start_time'   => $data['start_time'] . ':00',
            'ticket_price' => round((float) $data['ticket_price'], 2),
        ]];
    }

    /**
     * @param array<string, string> $conflict
     */
    private function overlapResponse(array $conflict): ResponseInterface
    {
        return $this->fail(
            sprintf(
                'Jadwal bentrok dengan "%s" (%s %s-%s). Beri jeda minimal %d menit antar film.',
                $conflict['movie_title'],
                $conflict['show_date'] ?? '',
                $conflict['start_time'],
                $conflict['end_time'],
                ShowtimeModel::CLEANUP_MINUTES
            ),
            ['start_time' => 'Pilih jam lain atau studio berbeda.'],
            409
        );
    }
}
