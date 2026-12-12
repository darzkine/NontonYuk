<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\MovieModel;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;

/**
 * Public catalogue endpoints: movies, showtimes, seat maps and studios.
 */
class BioskopController extends BaseApiController
{
    public function movies()
    {
        $search  = trim((string) ($this->request->getGet('search') ?? ''));
        $age     = trim((string) ($this->request->getGet('age_rating') ?? ''));
        $movieId = (int) ($this->request->getGet('movie_id') ?? 0);
        $limit   = (int) ($this->request->getGet('limit') ?? 12);

        $rows = (new MovieModel())->searchCatalog($search, $age, $movieId, $limit);

        return $this->ok([
            'movies' => array_map(fn (array $row): array => $this->presentMovie($row), $rows),
            'total'  => count($rows),
        ], 'Daftar film berhasil dimuat.');
    }

    public function showtimes()
    {
        $movieId    = (int) ($this->request->getGet('movie_id') ?? 0);
        $date       = trim((string) ($this->request->getGet('date') ?? ''));
        $kecamatan  = trim((string) ($this->request->getGet('kecamatan') ?? ''));
        $studioType = trim((string) ($this->request->getGet('studio_type') ?? ''));

        $now     = self::jakartaNow();
        $minDate = ($movieId === 0 && $date === '')
            ? $now->modify('-7 days')->format('Y-m-d')
            : null;

        $rows      = (new ShowtimeModel())->listPublic($movieId, $date, $kecamatan, $studioType, $minDate);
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
        $model = new ShowtimeModel();
        $row   = $model->findFromView($showtimeId);

        if ($row === null) {
            return $this->fail('Jadwal tidak ditemukan.', [], 404);
        }

        $showtime = $this->presentShowtime($row);
        $startsAt = self::startsAt((string) $row['show_date'], (string) $row['start_time']);

        $showtime['is_started'] = $startsAt <= self::jakartaNow();
        $showtime['starts_at']  = $startsAt->format(DATE_ATOM);

        $seats = $model->seatMap($showtimeId, (int) $row['studio_id']);

        $normalised = array_map(static fn (array $seat): array => [
            'seat_id'     => self::toInt($seat['seat_id']),
            'seat_code'   => (string) $seat['seat_code'],
            'row_label'   => (string) $seat['row_label'],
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
        $rows = (new StudioModel())->allOrdered();

        $studios = array_map(static fn (array $row): array => [
            'studio_id'   => self::toInt($row['studio_id']),
            'cinema_name' => (string) $row['cinema_name'],
            'kecamatan'   => (string) $row['kecamatan'],
            'address'     => (string) $row['address'],
            'studio_name' => (string) $row['studio_name'],
            'studio_type' => (string) $row['studio_type'],
            'capacity'    => self::toInt($row['capacity']),
            'base_price'  => self::toFloat($row['base_price']),
        ], $rows);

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
