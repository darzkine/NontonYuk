<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Model;

/**
 * Domain model for `public.bookings` and `public.booking_seats`.
 *
 * Guarantees race-free seat reservation via explicit PostgreSQL `FOR UPDATE`
 * row locking on `public.showtimes`, authoritative in-lock validation, and
 * atomic seat release on booking cancellation.
 */
class BookingModel extends Model
{
    protected $table            = 'bookings';
    protected $primaryKey       = 'booking_id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'booking_code',
        'user_id',
        'showtime_id',
        'customer_name',
        'customer_email',
        'booking_time',
        'total_price',
        'payment_status',
    ];

    public const MAX_SEATS = 6;

    /**
     * Atomically locks the showtime row, validates schedule & seats inside the lock,
     * inserts the booking and its seats, and commits.
     *
     * @param list<int>            $seatIds
     * @param array<string, mixed> $user
     *
     * @return array{ok: bool, status?: int, message?: string, errors?: array<string, string>, extra?: array<string, mixed>, booking?: array<string, mixed>}
     */
    public function createAtomic(int $showtimeId, array $seatIds, array $user, \DateTimeImmutable $now): array
    {
        $zone = new \DateTimeZone('Asia/Jakarta');

        $this->db->transException(true);
        $this->db->transBegin();

        try {
            // 1. Lock the showtime row FIRST and read authoritative price/studio/time inside the lock.
            $showtime = $this->db->query(
                'SELECT sh.showtime_id, sh.show_date, sh.start_time, sh.ticket_price, sh.studio_id,
                        m.title, m.poster_path, m.age_rating, m.duration_minutes,
                        st.cinema_name, st.kecamatan, st.studio_name, st.studio_type
                 FROM public.showtimes sh
                 JOIN public.movies m ON m.id = sh.movie_id
                 JOIN public.studios st ON st.studio_id = sh.studio_id
                 WHERE sh.showtime_id = ?
                 FOR UPDATE OF sh',
                [$showtimeId]
            )->getRowArray();

            if ($showtime === null) {
                $this->db->transRollback();

                return [
                    'ok'      => false,
                    'status'  => 404,
                    'message' => 'Jadwal tidak ditemukan.',
                    'errors'  => [],
                ];
            }

            // 2. Re-verify start time inside the lock so late requests never slip through.
            $startsAt = new \DateTimeImmutable(
                trim((string) $showtime['show_date']) . ' ' . substr(trim((string) $showtime['start_time']), 0, 8),
                $zone
            );

            if ($startsAt <= $now) {
                $this->db->transRollback();

                return [
                    'ok'      => false,
                    'status'  => 422,
                    'message' => 'Jadwal ini sudah dimulai.',
                    'errors'  => ['showtime_id' => 'Pilih jadwal yang belum dimulai.'],
                ];
            }

            // 3. Verify every requested seat belongs to the locked showtime's studio.
            $seats = $this->db->table('seats')
                ->select('seat_id, seat_code, row_label, seat_number')
                ->where('studio_id', (int) $showtime['studio_id'])
                ->whereIn('seat_id', $seatIds)
                ->orderBy('row_label', 'ASC')
                ->orderBy('seat_number', 'ASC')
                ->get()
                ->getResultArray();

            if (count($seats) !== count($seatIds)) {
                $this->db->transRollback();

                return [
                    'ok'      => false,
                    'status'  => 422,
                    'message' => 'Kursi tidak sesuai studio.',
                    'errors'  => ['seat_ids' => 'Sebagian kursi bukan milik studio jadwal ini.'],
                ];
            }

            // 4. Clean up any stale booking_seats left behind by legacy CANCELLED bookings, then check conflicts.
            $this->db->query(
                "DELETE FROM public.booking_seats bs
                 USING public.bookings b
                 WHERE bs.booking_id = b.booking_id
                   AND bs.showtime_id = ?
                   AND b.payment_status = 'CANCELLED'",
                [$showtimeId]
            );

            $conflicts = $this->db->table('booking_seats bs')
                ->select('se.seat_code')
                ->join('seats se', 'se.seat_id = bs.seat_id')
                ->join('bookings b', 'b.booking_id = bs.booking_id', 'left')
                ->where('bs.showtime_id', $showtimeId)
                ->whereIn('bs.seat_id', $seatIds)
                ->groupStart()
                    ->where('b.booking_id IS NULL')
                    ->orWhere('b.payment_status <>', 'CANCELLED')
                ->groupEnd()
                ->orderBy('se.row_label', 'ASC')
                ->orderBy('se.seat_number', 'ASC')
                ->get()
                ->getResultArray();

            if ($conflicts !== []) {
                $codes = array_values(array_unique(array_column($conflicts, 'seat_code')));
                $this->db->transRollback();

                return [
                    'ok'      => false,
                    'status'  => 409,
                    'message' => 'Kursi ' . implode(', ', $codes) . ' baru saja dipesan orang lain.',
                    'errors'  => ['seat_ids' => 'Silakan pilih kursi lain.'],
                    'extra'   => ['conflicts' => $codes],
                ];
            }

            // 5. Insert booking & seat allocations.
            $unitPrice = (float) $showtime['ticket_price'];
            $total     = round($unitPrice * count($seats), 2);
            $code      = $this->generateUniqueCode($now);
            $bookedAt  = $now->format('Y-m-d H:i:s');

            $this->db->table($this->table)->insert([
                'booking_code'   => $code,
                'user_id'        => (int) $user['user_id'],
                'showtime_id'    => $showtimeId,
                'customer_name'  => (string) $user['full_name'],
                'customer_email' => (string) $user['email'],
                'booking_time'   => $bookedAt,
                'total_price'    => $total,
                'payment_status' => 'PAID',
            ]);

            $bookingId = (int) $this->db->insertID();

            $seatRows = [];
            foreach ($seats as $seat) {
                $seatRows[] = [
                    'booking_id'  => $bookingId,
                    'showtime_id' => $showtimeId,
                    'seat_id'     => (int) $seat['seat_id'],
                ];
            }

            $this->db->table('booking_seats')->insertBatch($seatRows);
            $this->db->transCommit();

            return [
                'ok'      => true,
                'booking' => [
                    'booking_id'       => $bookingId,
                    'booking_code'     => $code,
                    'booking_time'     => $bookedAt,
                    'movie_title'      => (string) $showtime['title'],
                    'poster_path'      => (string) $showtime['poster_path'],
                    'age_rating'       => (string) $showtime['age_rating'],
                    'duration_minutes' => (int) $showtime['duration_minutes'],
                    'cinema_name'      => (string) $showtime['cinema_name'],
                    'kecamatan'        => (string) $showtime['kecamatan'],
                    'studio_name'      => (string) $showtime['studio_name'],
                    'studio_type'      => (string) $showtime['studio_type'],
                    'show_date'        => (string) $showtime['show_date'],
                    'start_time'       => substr((string) $showtime['start_time'], 0, 5),
                    'seat_codes'       => array_column($seats, 'seat_code'),
                    'seat_count'       => count($seats),
                    'unit_price'       => $unitPrice,
                    'total_price'      => $total,
                    'payment_status'   => 'PAID',
                    'customer_name'    => (string) $user['full_name'],
                    'customer_email'   => (string) $user['email'],
                ],
            ];
        } catch (DatabaseException $e) {
            $this->db->transRollback();

            if (stripos($e->getMessage(), 'uq_showtime_seat') !== false) {
                return [
                    'ok'      => false,
                    'status'  => 409,
                    'message' => 'Kursi yang kamu pilih baru saja dipesan orang lain.',
                    'errors'  => ['seat_ids' => 'Silakan muat ulang denah dan pilih kursi lain.'],
                ];
            }

            log_message('error', 'BookingModel::createAtomic DB error: {msg}', ['msg' => $e->getMessage()]);

            return [
                'ok'      => false,
                'status'  => 500,
                'message' => 'Pesanan gagal diproses. Silakan coba lagi.',
                'errors'  => [],
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'BookingModel::createAtomic error: {msg}', ['msg' => $e->getMessage()]);

            return [
                'ok'      => false,
                'status'  => 500,
                'message' => 'Pesanan gagal diproses. Silakan coba lagi.',
                'errors'  => [],
            ];
        }
    }

    /**
     * Atomically cancels a booking, enforces ownership (anti-IDOR), and releases
     * its `booking_seats` rows so the seats become bookable again immediately.
     *
     * @return array{ok: bool, status?: int, message?: string, booking_id?: int, booking_code?: string}
     */
    public function cancelAtomic(int $bookingId, ?int $actorUserId, bool $isAdmin, \DateTimeImmutable $now): array
    {
        $zone = new \DateTimeZone('Asia/Jakarta');

        $this->db->transException(true);
        $this->db->transBegin();

        try {
            $booking = $this->db->query(
                'SELECT b.booking_id, b.booking_code, b.user_id, b.showtime_id, b.payment_status,
                        sh.show_date, sh.start_time
                 FROM public.bookings b
                 JOIN public.showtimes sh ON sh.showtime_id = b.showtime_id
                 WHERE b.booking_id = ?
                 FOR UPDATE OF b',
                [$bookingId]
            )->getRowArray();

            if ($booking === null) {
                $this->db->transRollback();

                return [
                    'ok'      => false,
                    'status'  => 404,
                    'message' => 'Transaksi tidak ditemukan.',
                ];
            }

            // Anti-IDOR: customers may only cancel their own bookings.
            if (! $isAdmin && ((int) ($booking['user_id'] ?? 0) !== (int) $actorUserId)) {
                $this->db->transRollback();

                return [
                    'ok'      => false,
                    'status'  => 403,
                    'message' => 'Kamu tidak berhak membatalkan tiket milik pengguna lain.',
                ];
            }

            if ($booking['payment_status'] === 'CANCELLED') {
                $this->db->transRollback();

                return [
                    'ok'      => false,
                    'status'  => 409,
                    'message' => 'Tiket ini sudah dibatalkan sebelumnya.',
                ];
            }

            if (! $isAdmin) {
                $startsAt = new \DateTimeImmutable(
                    trim((string) $booking['show_date']) . ' ' . substr(trim((string) $booking['start_time']), 0, 8),
                    $zone
                );

                if ($startsAt <= $now) {
                    $this->db->transRollback();

                    return [
                        'ok'      => false,
                        'status'  => 422,
                        'message' => 'Tiket tidak bisa dibatalkan karena jam tayang sudah dimulai.',
                    ];
                }
            }

            // Lock the showtime row as well so seat release is serialised with concurrent bookings.
            $this->db->query(
                'SELECT showtime_id FROM public.showtimes WHERE showtime_id = ? FOR UPDATE',
                [(int) $booking['showtime_id']]
            );

            $this->db->table('booking_seats')
                ->where('booking_id', $bookingId)
                ->delete();

            $this->db->table($this->table)
                ->where('booking_id', $bookingId)
                ->update(['payment_status' => 'CANCELLED']);

            $this->db->transCommit();

            return [
                'ok'           => true,
                'booking_id'   => $bookingId,
                'booking_code' => (string) $booking['booking_code'],
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'BookingModel::cancelAtomic error: {msg}', ['msg' => $e->getMessage()]);

            return [
                'ok'      => false,
                'status'  => 500,
                'message' => 'Gagal membatalkan transaksi. Silakan coba lagi.',
            ];
        }
    }

    /**
     * Customer's own bookings ordered newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function listForUser(int $userId): array
    {
        return $this->db->query(
            "SELECT b.booking_id, b.booking_code, b.booking_time, b.total_price, b.payment_status,
                    b.customer_name, b.customer_email,
                    sh.show_date, sh.start_time,
                    m.title AS movie_title, m.poster_path, m.age_rating, m.duration_minutes,
                    st.cinema_name, st.kecamatan, st.studio_name, st.studio_type,
                    string_agg(se.seat_code, ', ' ORDER BY se.row_label, se.seat_number) AS seat_codes,
                    count(bs.booking_seat_id) AS seat_count
             FROM public.bookings b
             JOIN public.showtimes sh ON sh.showtime_id = b.showtime_id
             JOIN public.movies m ON m.id = sh.movie_id
             JOIN public.studios st ON st.studio_id = sh.studio_id
             LEFT JOIN public.booking_seats bs ON bs.booking_id = b.booking_id
             LEFT JOIN public.seats se ON se.seat_id = bs.seat_id
             WHERE b.user_id = ?
             GROUP BY b.booking_id, sh.show_date, sh.start_time, m.title, m.poster_path,
                      m.age_rating, m.duration_minutes, st.cinema_name, st.kecamatan,
                      st.studio_name, st.studio_type
             ORDER BY b.booking_time DESC",
            [$userId]
        )->getResultArray();
    }

    /**
     * Admin booking history with index-friendly date range filtering.
     *
     * @return list<array<string, mixed>>
     */
    public function listForAdmin(string $date = '', string $search = '', int $limit = 300): array
    {
        $safeLimit = max(1, min($limit, 1000));

        $sql = "SELECT b.booking_id, b.booking_code, b.booking_time, b.customer_name, b.customer_email,
                       b.total_price, b.payment_status,
                       sh.show_date, sh.start_time,
                       m.title AS movie_title,
                       st.cinema_name, st.studio_name,
                       string_agg(se.seat_code, ', ' ORDER BY se.row_label, se.seat_number) AS seat_codes,
                       count(bs.booking_seat_id) AS seat_count
                FROM public.bookings b
                JOIN public.showtimes sh ON sh.showtime_id = b.showtime_id
                JOIN public.movies m ON m.id = sh.movie_id
                JOIN public.studios st ON st.studio_id = sh.studio_id
                LEFT JOIN public.booking_seats bs ON bs.booking_id = b.booking_id
                LEFT JOIN public.seats se ON se.seat_id = bs.seat_id
                WHERE 1 = 1";

        $params = [];

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            // Index-friendly timestamp range instead of `b.booking_time::date = ?`
            $sql     .= ' AND b.booking_time >= ?::timestamp AND b.booking_time < (?::date + 1)::timestamp';
            $params[] = $date . ' 00:00:00';
            $params[] = $date;
        }

        if ($search !== '') {
            $sql     .= ' AND (b.booking_code ILIKE ? OR b.customer_name ILIKE ? OR b.customer_email ILIKE ?)';
            $needle   = '%' . $search . '%';
            $params[] = $needle;
            $params[] = $needle;
            $params[] = $needle;
        }

        $sql     .= ' GROUP BY b.booking_id, sh.show_date, sh.start_time, m.title, st.cinema_name, st.studio_name
                      ORDER BY b.booking_time DESC
                      LIMIT ?';
        $params[] = $safeLimit;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * Aggregated dashboard KPIs and 7-day revenue series.
     *
     * @return array{revenue: float, tickets_sold: int, total_movies: int, today_showtimes: int, chart: list<array{day: string, revenue: string}>}
     */
    public function dashboardSummary(string $today): array
    {
        $revenue = (float) ($this->db->query(
            "SELECT COALESCE(SUM(total_price), 0) AS total FROM public.bookings WHERE payment_status = 'PAID'"
        )->getRowArray()['total'] ?? 0);

        $tickets = (int) ($this->db->query(
            "SELECT COUNT(*) AS total
             FROM public.booking_seats bs
             JOIN public.bookings b ON b.booking_id = bs.booking_id
             WHERE b.payment_status = 'PAID'"
        )->getRowArray()['total'] ?? 0);

        $totalMovies = (int) $this->db->table('movies')->countAllResults();

        $todayShowtimes = (int) $this->db->table('showtimes')
            ->where('show_date', $today)
            ->countAllResults();

        $chart = $this->db->query(
            "SELECT d::date AS day, COALESCE(SUM(b.total_price), 0) AS revenue
             FROM generate_series((?)::date - 6, (?)::date, interval '1 day') AS d
             LEFT JOIN public.bookings b
                    ON b.payment_status = 'PAID'
                   AND b.booking_time >= d::timestamp
                   AND b.booking_time < (d + interval '1 day')::timestamp
             GROUP BY d
             ORDER BY d ASC",
            [$today, $today]
        )->getResultArray();

        return [
            'revenue'         => $revenue,
            'tickets_sold'    => $tickets,
            'total_movies'    => $totalMovies,
            'today_showtimes' => $todayShowtimes,
            'chart'           => $chart,
        ];
    }

    private function generateUniqueCode(\DateTimeImmutable $now): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxIdx   = strlen($alphabet) - 1;
        $prefix   = 'TIX-' . $now->format('Ymd') . '-';

        for ($attempt = 0; $attempt < 12; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < 5; $i++) {
                $suffix .= $alphabet[random_int(0, $maxIdx)];
            }

            $code = $prefix . $suffix;

            if ($this->db->table($this->table)->where('booking_code', $code)->countAllResults() === 0) {
                return $code;
            }
        }

        return $prefix . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }
}
