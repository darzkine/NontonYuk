<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\ShowtimeModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Keeps the demo schedule aligned with "today" in Asia/Jakarta.
 *
 * Uses `ShowtimeModel::createAtomic()` so cross-midnight overlap checks and
 * studio row locks apply consistently between CLI and Admin API.
 */
class RefreshSchedule extends BaseCommand
{
    protected $group       = 'NontonYuk';
    protected $name        = 'nontonyuk:schedule';
    protected $description = 'Adds today/tomorrow showtimes and removes past ones without bookings.';
    protected $usage       = 'nontonyuk:schedule [--days 3]';
    protected $options     = [
        '--days' => 'How many days ahead to guarantee (default: 3).',
    ];

    /**
     * @var list<array{0: string, 1: string, 2: int, 3: string, 4: int}>
     */
    private const TEMPLATE = [
        ['Agak Laen 2: Misi Medan', 'CP-Studio 1', 0, '14:30', 45000],
        ['Agak Laen 2: Misi Medan', 'CP-Studio 1', 0, '19:15', 50000],
        ['Dune: Part Two', 'CP-Premiere 1', 0, '16:00', 100000],
        ['Dune: Part Two', 'CP-Premiere 1', 0, '20:00', 100000],
        ['Avengers: Secret Wars', 'CGV-Regular 1', 0, '13:00', 40000],
        ['Avengers: Secret Wars', 'CGV-Regular 1', 0, '18:45', 40000],
        ['Pengabdi Setan 3: Komuni', 'SUN-MacroXE', 0, '16:30', 50000],
        ['Pengabdi Setan 3: Komuni', 'SUN-MacroXE', 0, '21:00', 55000],
        ['Agak Laen 2: Misi Medan', 'CGV-Regular 1', 1, '15:00', 40000],
        ['Avengers: Secret Wars', 'CGV-Regular 1', 1, '18:45', 40000],
        ['Avengers: Secret Wars', 'CP-Studio 1', 1, '14:00', 45000],
        ['Agak Laen 2: Misi Medan', 'CP-Studio 1', 1, '19:15', 50000],
        ['Pengabdi Setan 3: Komuni', 'SUN-MacroXE', 1, '20:00', 55000],
        ['Dune: Part Two', 'CP-Premiere 1', 1, '16:00', 100000],
        ['Dune: Part Two', 'CP-Premiere 1', 2, '18:00', 100000],
        ['Agak Laen 2: Misi Medan', 'SUN-MacroXE', 2, '19:00', 55000],
        ['Pengabdi Setan 3: Komuni', 'CGV-Regular 1', 2, '20:30', 40000],
    ];

    public function run(array $params)
    {
        $db            = db_connect();
        $showtimeModel = new ShowtimeModel();
        $days          = max(1, (int) (CLI::getOption('days') ?? 3));
        $today         = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));

        $db->query(
            'DELETE FROM public.showtimes sh
             WHERE sh.show_date < ?
               AND NOT EXISTS (SELECT 1 FROM public.bookings b WHERE b.showtime_id = sh.showtime_id)',
            [$today->format('Y-m-d')]
        );

        CLI::write('Jadwal lampau tanpa transaksi dihapus: ' . $db->affectedRows(), 'yellow');

        $movies  = $this->loadMoviesByTitle($db);
        $studios = $this->keyed($db, 'studios', 'studio_name', 'studio_id');
        $created = 0;

        foreach (self::TEMPLATE as [$movieTitle, $studioName, $offset, $time, $price]) {
            if ($offset >= $days) {
                continue;
            }

            if (! isset($movies[$movieTitle], $studios[$studioName])) {
                continue;
            }

            $date      = $today->modify('+' . $offset . ' day')->format('Y-m-d');
            $movieInfo = $movies[$movieTitle];
            $studioId  = $studios[$studioName];

            $exists = $db->table('showtimes')
                ->where('studio_id', $studioId)
                ->where('show_date', $date)
                ->where('start_time', $time . ':00')
                ->countAllResults();

            if ($exists > 0) {
                continue;
            }

            $result = $showtimeModel->createAtomic([
                'movie_id'     => $movieInfo['id'],
                'studio_id'    => $studioId,
                'show_date'    => $date,
                'start_time'   => $time . ':00',
                'ticket_price' => $price,
            ], $movieInfo['duration_minutes']);

            if (! $result['ok']) {
                CLI::write('  dilewati (bentrok): ' . $movieTitle . ' ' . $date . ' ' . $time, 'dark_gray');
                continue;
            }

            $created++;
        }

        CLI::write('Jadwal baru ditambahkan: ' . $created, 'green');
        CLI::write('Rentang jadwal sekarang: ' . $this->range($db), 'light_gray');
    }

    /**
     * @param \CodeIgniter\Database\BaseConnection $db
     *
     * @return array<string, array{id: int, duration_minutes: int}>
     */
    private function loadMoviesByTitle($db): array
    {
        $rows = $db->table('movies')->select('id, title, duration_minutes')->get()->getResultArray();
        $map  = [];

        foreach ($rows as $row) {
            $map[(string) $row['title']] = [
                'id'               => (int) $row['id'],
                'duration_minutes' => (int) $row['duration_minutes'],
            ];
        }

        return $map;
    }

    /**
     * @param \CodeIgniter\Database\BaseConnection $db
     *
     * @return array<string, int>
     */
    private function keyed($db, string $table, string $column, string $keyColumn): array
    {
        $rows = $db->table($table)->select($keyColumn . ', ' . $column)->get()->getResultArray();
        $map  = [];

        foreach ($rows as $row) {
            $map[(string) $row[$column]] = (int) $row[$keyColumn];
        }

        return $map;
    }

    /**
     * @param \CodeIgniter\Database\BaseConnection $db
     */
    private function range($db): string
    {
        $row = $db->query(
            'SELECT min(show_date) AS first_day, max(show_date) AS last_day, count(*) AS total FROM public.showtimes'
        )->getRowArray();

        return sprintf('%s .. %s (%d jadwal)', $row['first_day'] ?? '-', $row['last_day'] ?? '-', (int) ($row['total'] ?? 0));
    }
}
