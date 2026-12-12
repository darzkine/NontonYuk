<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Domain model for `public.movies`, `public.genres` and `public.movie_genres`.
 */
class MovieModel extends Model
{
    protected $table            = 'movies';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'title',
        'original_title',
        'release_date',
        'original_language',
        'duration_minutes',
        'age_rating',
        'vote_average',
        'vote_count',
        'popularity',
        'poster_path',
        'backdrop_path',
        'overview',
    ];

    public const VALID_AGE_RATINGS = ['SU', 'R13+', 'D17+', 'D21+'];

    /**
     * Searches the 3NF reporting view `v_movies_lengkap_3nf`.
     *
     * @return list<array<string, mixed>>
     */
    public function searchCatalog(string $search = '', string $ageRating = '', int $movieId = 0, int $limit = 12): array
    {
        $safeLimit = $limit > 0 ? min($limit, 300) : 12;

        $sql    = 'SELECT * FROM public.v_movies_lengkap_3nf WHERE 1 = 1';
        $params = [];

        if ($movieId > 0) {
            $sql     .= ' AND movie_id = ?';
            $params[] = $movieId;
        }

        if ($search !== '') {
            $sql     .= ' AND (title ILIKE ? OR original_title ILIKE ?)';
            $needle   = '%' . $search . '%';
            $params[] = $needle;
            $params[] = $needle;
        }

        if (in_array($ageRating, self::VALID_AGE_RATINGS, true)) {
            $sql     .= ' AND age_rating = ?';
            $params[] = $ageRating;
        }

        $sql     .= ' ORDER BY popularity DESC, title ASC LIMIT ?';
        $params[] = $safeLimit;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allCatalogOrderedByTitle(): array
    {
        return $this->db->query(
            'SELECT * FROM public.v_movies_lengkap_3nf ORDER BY title ASC'
        )->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allGenres(): array
    {
        return $this->db->table('genres')
            ->select('genre_id, genre_name, genre_description')
            ->orderBy('genre_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findCatalogRow(int $movieId): ?array
    {
        $row = $this->db->table('v_movies_lengkap_3nf')
            ->where('movie_id', $movieId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBasic(int $movieId): ?array
    {
        $row = $this->db->table($this->table)
            ->select('id, title, duration_minutes, popularity')
            ->where('id', $movieId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Validates that `$genreIds` is a non-empty list of existing `genres.genre_id`.
     *
     * @param mixed $genreIds
     */
    public function validateGenreIds($genreIds): ?string
    {
        if (! is_array($genreIds) || $genreIds === []) {
            return 'Pilih minimal satu genre.';
        }

        $uniqueIds = array_values(array_unique(array_filter(
            array_map('intval', $genreIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($uniqueIds === []) {
            return 'Pilih minimal satu genre yang valid.';
        }

        $found = $this->db->table('genres')
            ->whereIn('genre_id', $uniqueIds)
            ->countAllResults();

        if ($found !== count($uniqueIds)) {
            return 'Ada genre yang tidak dikenal.';
        }

        return null;
    }

    /**
     * Inserts a movie and synchronises its `movie_genres` rows inside one explicit transaction.
     *
     * @param array<string, mixed> $columns
     * @param list<int>            $genreIds
     */
    public function createWithGenres(array $columns, array $genreIds): int
    {
        $this->db->transException(true);
        $this->db->transBegin();

        try {
            $this->db->table($this->table)->insert($columns);
            $movieId = (int) $this->db->insertID();

            $this->syncGenresInternal($movieId, $genreIds);
            $this->db->transCommit();

            return $movieId;
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Updates a movie and optionally synchronises its `movie_genres` rows atomically.
     *
     * @param array<string, mixed> $columns
     * @param list<int>|null       $genreIds
     */
    public function updateWithGenres(int $movieId, array $columns, ?array $genreIds = null): void
    {
        $this->db->transException(true);
        $this->db->transBegin();

        try {
            $this->db->table($this->table)
                ->where('id', $movieId)
                ->update($columns);

            if ($genreIds !== null) {
                $this->syncGenresInternal($movieId, $genreIds);
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    public function countShowtimesForMovie(int $movieId): int
    {
        return (int) $this->db->table('showtimes')
            ->where('movie_id', $movieId)
            ->countAllResults();
    }

    public function deleteMovieById(int $movieId): void
    {
        $this->db->table($this->table)->where('id', $movieId)->delete();
    }

    /**
     * @param array<int, mixed> $genreIds
     */
    private function syncGenresInternal(int $movieId, array $genreIds): void
    {
        $this->db->table('movie_genres')->where('movie_id', $movieId)->delete();

        $rows = [];
        foreach (array_unique(array_map('intval', $genreIds)) as $genreId) {
            if ($genreId > 0) {
                $rows[] = [
                    'movie_id' => $movieId,
                    'genre_id' => $genreId,
                ];
            }
        }

        if ($rows !== []) {
            $this->db->table('movie_genres')->insertBatch($rows);
        }
    }
}
