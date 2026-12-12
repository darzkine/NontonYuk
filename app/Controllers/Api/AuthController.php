<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Libraries\Auth;
use App\Models\UserModel;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Customer & Admin authentication endpoints:
 * - Constant-time bcrypt verification to prevent user-enumeration timing attacks.
 * - Dual rate-limiting (per IP and per email) on login + per-IP throttling on register.
 * - Case-insensitive email uniqueness enforcement on PostgreSQL.
 */
class AuthController extends BaseApiController
{
    private const LOGIN_MAX_ATTEMPTS    = 10;
    private const LOGIN_WINDOW_SECONDS  = 60;
    private const REG_MAX_ATTEMPTS      = 6;
    private const REG_WINDOW_SECONDS    = 60;

    /**
     * Precomputed cost-10 bcrypt hash evaluated whenever an unknown email is queried
     * so response latency stays uniform regardless of whether an email exists.
     */
    private const DUMMY_BCRYPT_HASH = '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy';

    public function register()
    {
        $raw = $this->payload();
        if ($this->malformedJson) {
            return $this->fail('Format JSON tidak valid.', [], 400);
        }

        $ipKey       = 'reg_ip_' . md5((string) $this->request->getIPAddress());
        $regAttempts = (int) (cache($ipKey) ?? 0);
        if ($regAttempts >= self::REG_MAX_ATTEMPTS) {
            return $this->fail('Terlalu banyak pendaftaran dari koneksi ini. Coba lagi dalam satu menit.', [], 429);
        }

        $data = [
            'full_name' => trim((string) ($raw['full_name'] ?? '')),
            'email'     => mb_strtolower(trim((string) ($raw['email'] ?? ''))),
            'password'  => (string) ($raw['password'] ?? ''),
            'phone'     => trim((string) ($raw['phone'] ?? '')),
        ];

        $rules = [
            'full_name' => ['label' => 'Nama lengkap', 'rules' => 'required|min_length[3]|max_length[100]'],
            'email'     => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[100]'],
            'password'  => ['label' => 'Kata sandi', 'rules' => 'required|min_length[8]|max_length[72]'],
            'phone'     => ['label' => 'Nomor HP', 'rules' => 'permit_empty|min_length[8]|max_length[20]|regex_match[/^[0-9+\-\s]+$/]'],
        ];

        if (! $this->validatePayload($data, $rules)) {
            return $this->fail('Data pendaftaran belum lengkap.', $this->validationErrors(), 422);
        }

        $users = new UserModel();

        if ($users->emailExists($data['email'])) {
            return $this->fail('Data pendaftaran belum lengkap.', [
                'email' => 'Email sudah terdaftar.',
            ], 422);
        }

        try {
            $now    = self::jakartaNow()->format('Y-m-d H:i:s');
            $userId = $users->createCustomer(
                $data['full_name'],
                $data['email'],
                $data['password'],
                $data['phone'] !== '' ? $data['phone'] : null,
                $now
            );

            cache()->save($ipKey, $regAttempts + 1, self::REG_WINDOW_SECONDS);

            $token = $users->issueToken($userId);

            return $this->created([
                'token' => $token,
                'user'  => [
                    'user_id'   => $userId,
                    'full_name' => $data['full_name'],
                    'email'     => $data['email'],
                    'role'      => 'customer',
                ],
            ], 'Selamat datang di NontonYuk! Akun kamu sudah aktif.');
        } catch (DatabaseException $e) {
            if (stripos($e->getMessage(), 'email') !== false || stripos($e->getMessage(), 'unique') !== false) {
                return $this->fail('Data pendaftaran belum lengkap.', [
                    'email' => 'Email sudah terdaftar.',
                ], 422);
            }

            log_message('error', 'AuthController::register DB error: {msg}', ['msg' => $e->getMessage()]);

            return $this->fail('Pendaftaran gagal diproses. Silakan coba lagi.', [], 500);
        }
    }

    public function login()
    {
        $raw = $this->payload();
        if ($this->malformedJson) {
            return $this->fail('Format JSON tidak valid.', [], 400);
        }

        $data = [
            'email'    => mb_strtolower(trim((string) ($raw['email'] ?? ''))),
            'password' => (string) ($raw['password'] ?? ''),
        ];

        $rules = [
            'email'    => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[100]'],
            'password' => ['label' => 'Kata sandi', 'rules' => 'required|max_length[72]'],
        ];

        if (! $this->validatePayload($data, $rules)) {
            return $this->fail('Email dan kata sandi wajib diisi.', $this->validationErrors(), 422);
        }

        $ipKey         = 'login_ip_' . md5((string) $this->request->getIPAddress());
        $emailKey      = 'login_em_' . md5($data['email']);
        $ipAttempts    = (int) (cache($ipKey) ?? 0);
        $emailAttempts = (int) (cache($emailKey) ?? 0);

        if ($ipAttempts >= self::LOGIN_MAX_ATTEMPTS || $emailAttempts >= self::LOGIN_MAX_ATTEMPTS) {
            return $this->fail('Terlalu banyak percobaan masuk. Coba lagi dalam satu menit.', [], 429);
        }

        $users = new UserModel();
        $user  = $users->findByEmail($data['email']);

        // Always execute bcrypt verification to mitigate user-enumeration timing attacks.
        $targetHash = $user !== null ? (string) $user['password_hash'] : self::DUMMY_BCRYPT_HASH;
        $passwordOk = password_verify($data['password'], $targetHash);

        if ($user === null || ! $passwordOk) {
            cache()->save($ipKey, $ipAttempts + 1, self::LOGIN_WINDOW_SECONDS);
            cache()->save($emailKey, $emailAttempts + 1, self::LOGIN_WINDOW_SECONDS);

            return $this->fail('Email atau kata sandi salah.', [], 401);
        }

        cache()->delete($ipKey);
        cache()->delete($emailKey);

        $token = $users->issueToken((int) $user['user_id']);

        return $this->ok([
            'token' => $token,
            'user'  => [
                'user_id'   => (int) $user['user_id'],
                'full_name' => (string) $user['full_name'],
                'email'     => (string) $user['email'],
                'role'      => (string) $user['role'],
            ],
        ], 'Berhasil masuk. Selamat menonton!');
    }

    public function logout()
    {
        $userId = Auth::id();
        if ($userId !== null) {
            (new UserModel())->revokeToken($userId);
        }

        return $this->ok(null, 'Kamu sudah keluar.');
    }

    public function me()
    {
        return $this->ok(['user' => Auth::user()], 'Sesi valid');
    }
}
