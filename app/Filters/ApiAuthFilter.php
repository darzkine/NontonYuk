<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\Auth;
use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Bearer-token guard for `/api/*`.
 *
 * Only the SHA-256 hash of a token is stored in `public.users.api_token`,
 * so raw tokens never touch the database. Filter arguments enforce RBAC:
 * e.g. `apiauth:admin`.
 */
class ApiAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $header = trim($request->getHeaderLine('Authorization'));

        if (! preg_match('/^Bearer\s+([A-Fa-f0-9]{64})$/', $header, $matches)) {
            return $this->deny(401, 'Token tidak ditemukan. Silakan masuk terlebih dahulu.');
        }

        $users = new UserModel();
        $user  = $users->findByRawToken($matches[1]);

        if ($user === null) {
            return $this->deny(401, 'Sesi sudah berakhir. Silakan masuk kembali.');
        }

        $requiredRole = is_array($arguments) ? ($arguments[0] ?? null) : null;

        if ($requiredRole !== null && ($user['role'] ?? '') !== $requiredRole) {
            return $this->deny(403, 'Akses ditolak. Halaman ini hanya untuk ' . $requiredRole . '.');
        }

        Auth::set($user);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    private function deny(int $status, string $message): ResponseInterface
    {
        return Services::response()
            ->setStatusCode($status)
            ->setJSON([
                'status'  => false,
                'message' => $message,
                'errors'  => new \stdClass(),
            ]);
    }
}
