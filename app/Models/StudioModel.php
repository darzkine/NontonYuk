<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Domain model for `public.studios`.
 */
class StudioModel extends Model
{
    protected $table            = 'studios';
    protected $primaryKey       = 'studio_id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'cinema_name',
        'kecamatan',
        'address',
        'studio_name',
        'studio_type',
        'capacity',
        'base_price',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function allOrdered(): array
    {
        return $this->db->table($this->table)
            ->select('studio_id, cinema_name, kecamatan, address, studio_name, studio_type, capacity, base_price')
            ->orderBy('cinema_name', 'ASC')
            ->orderBy('studio_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBasic(int $studioId): ?array
    {
        $row = $this->db->table($this->table)
            ->select('studio_id, cinema_name, studio_name, capacity')
            ->where('studio_id', $studioId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }
}
