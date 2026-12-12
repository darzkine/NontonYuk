<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Domain model for `public.users`.
 *
 * Centralises case-insensitive email lookups and SHA-256 hashed Bearer tokens.
 */
class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'user_id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'full_name',
        'email',
        'password_hash',
        'phone',
        'role',
        'api_token',
        'created_at',
    ];

    /**
     * Case-insensitive email lookup backed by `idx_users_email_lower`.
     *
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $normalised = mb_strtolower(trim($email));

        $row = $this->db->query(
            'SELECT user_id, full_name, email, phone, role, password_hash
             FROM public.users
             WHERE LOWER(email) = LOWER(?)
             LIMIT 1',
            [$normalised]
        )->getRowArray();

        if ($row === null) {
            return null;
        }

        $row['user_id'] = (int) $row['user_id'];

        return $row;
    }

    public function emailExists(string $email): bool
    {
        $normalised = mb_strtolower(trim($email));

        $row = $this->db->query(
            'SELECT 1 FROM public.users WHERE LOWER(email) = LOWER(?) LIMIT 1',
            [$normalised]
        )->getRowArray();

        return $row !== null;
    }

    /**
     * Resolves an active user by raw 64-hex Bearer token.
     *
     * @return array<string, mixed>|null
     */
    public function findByRawToken(string $rawToken): ?array
    {
        $tokenHash = hash('sha256', $rawToken);

        $row = $this->db->table($this->table)
            ->select('user_id, full_name, email, phone, role')
            ->where('api_token', $tokenHash)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return null;
        }

        $row['user_id'] = (int) $row['user_id'];

        return $row;
    }

    /**
     * Creates a new customer row and returns the new `user_id`.
     */
    public function createCustomer(string $fullName, string $email, string $rawPassword, ?string $phone, string $createdAt): int
    {
        $this->db->table($this->table)->insert([
            'full_name'     => trim($fullName),
            'email'         => mb_strtolower(trim($email)),
            'password_hash' => password_hash($rawPassword, PASSWORD_BCRYPT),
            'phone'         => ($phone !== null && trim($phone) !== '') ? trim($phone) : null,
            'role'          => 'customer',
            'created_at'    => $createdAt,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * Generates a 64-character hex token and stores only its SHA-256 hash.
     */
    public function issueToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));

        $this->db->table($this->table)
            ->where('user_id', $userId)
            ->update(['api_token' => hash('sha256', $token)]);

        return $token;
    }

    public function revokeToken(int $userId): void
    {
        $this->db->table($this->table)
            ->where('user_id', $userId)
            ->update(['api_token' => null]);
    }
}
