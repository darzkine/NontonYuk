<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Domain model for `public.showtimes`, seat availability maps, and studio
 * overlap detection (including cross-midnight screenings and row-level studio locks).
 */
class ShowtimeModel extends Model
{
    protected $table            = 'showtimes';
    protected $primaryKey       = 'showtime_id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'movie_id',
        'studio_id',
        'show_date',
        'start_time',
        'ticket_price',
    ];

    public const CLEANUP_MINUTES = 15;

    /**
     * Public showtimes list backed by `public.v_jadwal_bioskop_medan`.
     *
     * @return list<array<string, mixed>>
     */
    public function listPublic(
        int $movieId = 0,
        string $date = '',
        string $kecamatan = '',
        string $studioType = '',
        ?string $minDateIfUnfiltered = null
    ): array {
        $sql    = 'SELECT * FROM public.v_jadwal_bioskop_medan WHERE 1 = 1';
        $params = [];

        if ($movieId > 0) {
            $sql     .= ' AND movie_id = ?';
            $params[] = $movieId;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $sql     .= ' AND show_date = ?';
            $params[] = $date;
        } elseif ($minDateIfUnfiltered !== null) {
            $sql     .= ' AND show_date >= ?';
            $params[] = $minDateIfUnfiltered;
        }

        if ($kecamatan !== '') {
            $sql     .= ' AND kecamatan = ?';
            $params[] = $kecamatan;
        }

        if ($studioType !== '') {
            $sql     .= ' AND studio_type = ?';
            $params[] = $studioType;
        }

        $sql .= ' ORDER BY show_date ASC, start_time ASC, cinema_name ASC LIMIT 500';

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findFromView(int $showtimeId): ?array
    {
        $row = $this->db->table('v_jadwal_bioskop_medan')
            ->where('showtime_id', $showtimeId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Returns all seats for `$studioId` with `is_booked` computed only from
     * non-cancelled bookings on `$showtimeId`.
     *
     * @return list<array<string, mixed>>
     */
    public function seatMap(int $showtimeId, int $studioId): array
    {
        return $this->db->query(
            "SELECT se.seat_id, se.seat_code, se.row_label, se.seat_number,
                    CASE WHEN active_bs.booking_seat_id IS NULL THEN false ELSE true END AS is_booked
             FROM public.seats se
             LEFT JOIN (
                 SELECT bs.booking_seat_id, bs.seat_id
                 FROM public.booking_seats bs
                 LEFT JOIN public.bookings b ON b.booking_id = bs.booking_id
                 WHERE bs.showtime_id = ?
                   AND (b.booking_id IS NULL OR b.payment_status <> 'CANCELLED')
             ) active_bs ON active_bs.seat_id = se.seat_id
             WHERE se.studio_id = ?
             ORDER BY se.row_label ASC, se.seat_number ASC",
            [$showtimeId, $studioId]
        )->getResultArray();
    }

    /**
     * Admin listing with active booking counts.
     *
     * @return list<array<string, mixed>>
     */
    public function listForAdmin(int $limit = 300): array
    {
        $safeLimit = max(1, min($limit, 1000));

        return $this->db->query(
            "SELECT sh.showtime_id, sh.show_date, sh.start_time, sh.ticket_price,
                    sh.movie_id, sh.studio_id,
                    m.title AS movie_title, m.duration_minutes, m.age_rating, m.poster_path,
                    st.cinema_name, st.kecamatan, st.studio_name, st.studio_type,
                    (SELECT count(*) FROM public.bookings b
                     WHERE b.showtime_id = sh.showtime_id AND b.payment_status <> 'CANCELLED') AS bookings_count,
                    (SELECT count(*) FROM public.bookings b
                     WHERE b.showtime_id = sh.showtime_id) AS total_bookings_count
             FROM public.showtimes sh
             JOIN public.movies m ON m.id = sh.movie_id
             JOIN public.studios st ON st.studio_id = sh.studio_id
             ORDER BY sh.show_date DESC, sh.start_time ASC
             LIMIT ?",
            [$safeLimit]
        )->getResultArray();
    }

    /**
     * Detects any overlapping screening in the same studio across `[date - 1, date + 1]`
     * so late-night screenings crossing midnight (`23:00` -> `01:30`) are never missed.
     *
     * @return array{movie_title: string, show_date: string, start_time: string, end_time: string}|null
     */
    public function findOverlap(
        int $studioId,
        string $date,
        string $startTime,
        int $durationMinutes,
        ?int $ignoreShowtimeId = null
    ): ?array {
        $sql = 'SELECT sh.showtime_id, sh.show_date, sh.start_time, m.title, m.duration_minutes
                FROM public.showtimes sh
                JOIN public.movies m ON m.id = sh.movie_id
                WHERE sh.studio_id = ?
                  AND sh.show_date BETWEEN (?::date - 1) AND (?::date + 1)';

        $params = [$studioId, $date, $date];

        if ($ignoreShowtimeId !== null) {
            $sql     .= ' AND sh.showtime_id <> ?';
            $params[] = $ignoreShowtimeId;
        }

        $rows  = $this->db->query($sql, $params)->getResultArray();
        $zone  = new \DateTimeZone('Asia/Jakarta');
        $start = new \DateTimeImmutable(trim($date) . ' ' . substr(trim($startTime), 0, 8), $zone);
        $end   = $start->modify('+' . ($durationMinutes + self::CLEANUP_MINUTES) . ' minutes');

        foreach ($rows as $row) {
            $otherDate  = trim((string) $row['show_date']);
            $otherTime  = substr(trim((string) $row['start_time']), 0, 8);
            $otherStart = new \DateTimeImmutable($otherDate . ' ' . $otherTime, $zone);
            $otherEnd   = $otherStart->modify('+' . ((int) $row['duration_minutes'] + self::CLEANUP_MINUTES) . ' minutes');

            if ($start < $otherEnd && $otherStart < $end) {
                return [
                    'movie_title' => (string) $row['title'],
                    'show_date'   => $otherDate,
                    'start_time'  => substr($otherTime, 0, 5),
                    'end_time'    => $otherEnd->format('H:i'),
                ];
            }
        }

        return null;
    }

    /**
     * Atomically locks the target studio row, checks for overlaps, and creates a showtime.
     *
     * @param array<string, mixed> $payload
     *
     * @return array{ok: bool, showtime_id?: int, conflict?: array<string, string>}
     */
    public function createAtomic(array $payload, int $durationMinutes): array
    {
        $studioId = (int) $payload['studio_id'];

        $this->db->transException(true);
        $this->db->transBegin();

        try {
            // Serialise concurrent schedule edits for the same studio.
            $lockedStudio = $this->db->query(
                'SELECT studio_id FROM public.studios WHERE studio_id = ? FOR UPDATE',
                [$studioId]
            )->getRowArray();

            if ($lockedStudio === null) {
                $this->db->transRollback();

                return ['ok' => false, 'reason' => 'studio_not_found'];
            }

            $conflict = $this->findOverlap(
                $studioId,
                (string) $payload['show_date'],
                (string) $payload['start_time'],
                $durationMinutes
            );

            if ($conflict !== null) {
                $this->db->transRollback();

                return ['ok' => false, 'reason' => 'overlap', 'conflict' => $conflict];
            }

            $this->db->table($this->table)->insert($payload);
            $newId = (int) $this->db->insertID();
            $this->db->transCommit();

            return ['ok' => true, 'showtime_id' => $newId];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Atomically locks studio & showtime rows, prevents studio/movie mutations
     * when active bookings already exist, checks overlaps, and updates the showtime.
     *
     * @param array<string, mixed> $payload
     *
     * @return array{ok: bool, reason?: string, conflict?: array<string, string>, active_bookings?: int}
     */
    public function updateAtomic(int $showtimeId, array $payload, int $durationMinutes): array
    {
        $newStudioId = (int) $payload['studio_id'];

        $this->db->transException(true);
        $this->db->transBegin();

        try {
            $existing = $this->db->query(
                'SELECT showtime_id, movie_id, studio_id, show_date, start_time, ticket_price
                 FROM public.showtimes
                 WHERE showtime_id = ?
                 FOR UPDATE',
                [$showtimeId]
            )->getRowArray();

            if ($existing === null) {
                $this->db->transRollback();

                return ['ok' => false, 'reason' => 'not_found'];
            }

            // Lock target studio (in deterministic ID order if studio changes).
            $studiosToLock = array_values(array_unique([(int) $existing['studio_id'], $newStudioId]));
            sort($studiosToLock);
            foreach ($studiosToLock as $sid) {
                $this->db->query('SELECT studio_id FROM public.studios WHERE studio_id = ? FOR UPDATE', [$sid]);
            }

            $activeBookings = (int) $this->db->query(
                "SELECT COUNT(*) AS cnt FROM public.bookings
                 WHERE showtime_id = ? AND payment_status <> 'CANCELLED'",
                [$showtimeId]
            )->getRowArray()['cnt'];

            // Prevent cross-studio seat corruption when seats have already been sold!
            if ($activeBookings > 0 && (int) $existing['studio_id'] !== $newStudioId) {
                $this->db->transRollback();

                return [
                    'ok'              => false,
                    'reason'          => 'has_active_bookings_studio_locked',
                    'active_bookings' => $activeBookings,
                ];
            }

            $conflict = $this->findOverlap(
                $newStudioId,
                (string) $payload['show_date'],
                (string) $payload['start_time'],
                $durationMinutes,
                $showtimeId
            );

            if ($conflict !== null) {
                $this->db->transRollback();

                return ['ok' => false, 'reason' => 'overlap', 'conflict' => $conflict];
            }

            $this->db->table($this->table)
                ->where('showtime_id', $showtimeId)
                ->update($payload);

            $this->db->transCommit();

            return ['ok' => true];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Deletes a showtime only when no booking records reference it.
     *
     * @return array{ok: bool, reason?: string, bookings_count?: int}
     */
    public function deleteAtomic(int $showtimeId): array
    {
        $this->db->transException(true);
        $this->db->transBegin();

        try {
            $existing = $this->db->query(
                'SELECT showtime_id FROM public.showtimes WHERE showtime_id = ? FOR UPDATE',
                [$showtimeId]
            )->getRowArray();

            if ($existing === null) {
                $this->db->transRollback();

                return ['ok' => false, 'reason' => 'not_found'];
            }

            $bookings = (int) $this->db->table('bookings')
                ->where('showtime_id', $showtimeId)
                ->countAllResults();

            if ($bookings > 0) {
                $this->db->transRollback();

                return [
                    'ok'             => false,
                    'reason'         => 'has_bookings',
                    'bookings_count' => $bookings,
                ];
            }

            $this->db->table($this->table)->where('showtime_id', $showtimeId)->delete();
            $this->db->transCommit();

            return ['ok' => true];
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }
}
