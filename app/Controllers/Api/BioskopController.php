<?php

namespace App\Controllers\Api;

/**
 * Public catalogue: movies, showtimes, seat maps and studios.
 */
class BioskopController extends BaseApiController
{
    public function movies()
    {
        $db     = db_connect();
        $search  = trim((string) ($this->request->getGet('search') ?? ''));
        $age     = trim((string) ($this->request->getGet('age_rating') ?? ''));
        $movieId = (int) ($this->request->getGet('movie_id') ?? 0);
        $limit   = (int) ($this->request->getGet('limit') ?? 12);

        $limit = $limit > 0 ? min($limit, 300) : 12;

        $sql    = 'SELECT * FROM public.v_movies_lengkap_3nf WHERE 1 = 1';
        $params = [];

        if ($movieId > 0) {
            $sql .= ' AND movie_id = ?';
            $params[] = $movieId;
        }

        if ($search !== '') {
            $sql .= ' AND (title ILIKE ? OR original_title ILIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        if (in_array($age, ['SU', 'R13+', 'D17+', 'D21+'], true)) {
            $sql .= ' AND age_rating = ?';
            $params[] = $age;
        }

        $sql .= ' ORDER BY popularity DESC, title ASC LIMIT ?';
        $params[] = $limit;

        $rows = $db->query($sql, $params)->getResultArray();

        return $this->ok([
            'movies' => array_map(fn (array $row) => $this->presentMovie($row), $rows),
            'total'  => count($rows),
        ], 'Daftar film berhasil dimuat.');
    }

    public function showtimes()
    {
        $db     = db_connect();
        $sql    = 'SELECT * FROM public.v_jadwal_bioskop_medan WHERE 1 = 1';
        $params = [];

        $movieId = (int) ($this->request->getGet('movie_id') ?? 0);

        if ($movieId > 0) {
            $sql .= ' AND movie_id = ?';
            $params[] = $movieId;
        }

        $date = trim((string) ($this->request->getGet('date') ?? ''));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $sql .= ' AND show_date = ?';
            $params[] = $date;
        }

        $kecamatan = trim((string) ($this->request->getGet('kecamatan') ?? ''));

        if ($kecamatan !== '') {
            $sql .= ' AND kecamatan = ?';
            $params[] = $kecamatan;
        }

        $studioType = trim((string) ($this->request->getGet('studio_type') ?? ''));

        if ($studioType !== '') {
            $sql .= ' AND studio_type = ?';
            $params[] = $studioType;
        }

        $sql .= ' ORDER BY show_date ASC, start_time ASC, cinema_name ASC';

        $rows     = $db->query($sql, $params)->getResultArray();
        $now      = self::jakartaNow();
        $showtimes = [];

        foreach ($rows as $row) {
            $showtime = $this->presentShowtime($row);
            $startsAt = self::startsAt((string) $row['show_date'], (string) $row['start_time']);

            $showtime['is_started'] = $startsAt <= $now;
            $showtime['starts_at']  = $startsAt->format(DATE_ATOM);

            $showtimes[] = $showtime;
        }

        return $this->ok(['showtimes' => $showtimes], 'Jadwal berhasil dimuat.');
    }

    public function seats(int $showtimeId)
    {
        $db  = db_connect();
        $row = $db->table('v_jadwal_bioskop_medan')
            ->where('showtime_id', $showtimeId)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return $this->fail('Jadwal tidak ditemukan.', [], 404);
        }

        $showtime = $this->presentShowtime($row);
        $startsAt = self::startsAt((string) $row['show_date'], (string) $row['start_time']);

        $showtime['is_started'] = $startsAt <= self::jakartaNow();
        $showtime['starts_at']  = $startsAt->format(DATE_ATOM);

        $seats = $db->query(
            'SELECT se.seat_id, se.seat_code, se.row_label, se.seat_number,
                    CASE WHEN bs.booking_seat_id IS NULL THEN false ELSE true END AS is_booked
             FROM public.seats se
             LEFT JOIN public.booking_seats bs
                    ON bs.seat_id = se.seat_id AND bs.showtime_id = ?
             WHERE se.studio_id = ?
             ORDER BY se.row_label ASC, se.seat_number ASC',
            [$showtimeId, $row['studio_id']]
        )->getResultArray();

        $normalised = array_map(static fn (array $seat) => [
            'seat_id'     => self::toInt($seat['seat_id']),
            'seat_code'   => $seat['seat_code'],
            'row_label'   => $seat['row_label'],
            'seat_number' => self::toInt($seat['seat_number']),
            'is_booked'   => self::toBool($seat['is_booked']),
        ], $seats);

        return $this->ok([
            'showtime' => $showtime,
            'seats'    => $normalised,
        ], 'Denah kursi berhasil dimuat.');
    }

    public function studios()
    {
        $rows = db_connect()->table('studios')
            ->select('studio_id, cinema_name, kecamatan, address, studio_name, studio_type, capacity, base_price')
            ->orderBy('cinema_name', 'ASC')
            ->get()
            ->getResultArray();

        $studios = array_map(static fn (array $row) => [
            'studio_id'   => self::toInt($row['studio_id']),
            'cinema_name' => $row['cinema_name'],
            'kecamatan'   => $row['kecamatan'],
            'address'     => $row['address'],
            'studio_name' => $row['studio_name'],
            'studio_type' => $row['studio_type'],
            'capacity'    => self::toInt($row['capacity']),
            'base_price'  => self::toFloat($row['base_price']),
        ], $rows);

        // Aggregated view for the "Promo & Studio" cards, cheapest price wins.
        $types = [];

        foreach ($studios as $studio) {
            $type = $studio['studio_type'];

            if (! isset($types[$type])) {
                $types[$type] = [
                    'studio_type'   => $type,
                    'min_price'     => $studio['base_price'],
                    'total_studios' => 0,
                    'total_seats'   => 0,
                    'cinemas'       => [],
                ];
            }

            $types[$type]['min_price'] = min($types[$type]['min_price'], $studio['base_price']);
            $types[$type]['total_studios']++;
            $types[$type]['total_seats'] += $studio['capacity'];

            if (! in_array($studio['cinema_name'], $types[$type]['cinemas'], true)) {
                $types[$type]['cinemas'][] = $studio['cinema_name'];
            }
        }

        $cinemas = array_values(array_unique(array_column($studios, 'cinema_name')));
        sort($cinemas);

        $kecamatan = array_values(array_unique(array_column($studios, 'kecamatan')));
        sort($kecamatan);

        return $this->ok([
            'studios'      => $studios,
            'studio_types' => array_values($types),
            'cinemas'      => $cinemas,
            'kecamatan'    => $kecamatan,
        ], 'Data studio berhasil dimuat.');
    }
}
