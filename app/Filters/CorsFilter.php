<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Controlled CORS layer for `/api/*`.
 *
 * - Same-origin browser requests work without wildcard `*`.
 * - Cross-origin clients are permitted only when matching `cors.allowedOrigins`
 *   in `.env` (comma-separated) or local development origins in non-production.
 */
class CorsFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $this->isApiPath($request)) {
            return null;
        }

        $response      = Services::response();
        $allowedOrigin = $this->resolveAllowedOrigin($request);

        if ($allowedOrigin !== null) {
            $response->setHeader('Access-Control-Allow-Origin', $allowedOrigin);
            if ($allowedOrigin !== '*') {
                $response->setHeader('Vary', 'Origin');
            }
        }

        $response->setHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, X-Requested-With, Accept');
        $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
        $response->setHeader('Access-Control-Max-Age', '86400');

        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            return $response->setStatusCode(204);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (! $this->isApiPath($request)) {
            return null;
        }

        $allowedOrigin = $this->resolveAllowedOrigin($request);
        if ($allowedOrigin !== null) {
            $response->setHeader('Access-Control-Allow-Origin', $allowedOrigin);
            if ($allowedOrigin !== '*') {
                $response->setHeader('Vary', 'Origin');
            }
        }

        return $response;
    }

    private function isApiPath(RequestInterface $request): bool
    {
        $path = ltrim($request->getUri()->getPath(), '/');
        if (str_starts_with($path, 'index.php/')) {
            $path = substr($path, strlen('index.php/'));
        }

        return $path === 'api' || str_starts_with($path, 'api/');
    }

    private function resolveAllowedOrigin(RequestInterface $request): ?string
    {
        $origin = trim($request->getHeaderLine('Origin'));
        if ($origin === '') {
            return null;
        }

        $configured = trim((string) env('cors.allowedOrigins', ''));
        if ($configured === '*') {
            return '*';
        }

        $whitelist = array_values(array_filter(array_map('trim', explode(',', $configured))));

        $appOrigin = $this->extractOrigin((string) config('App')->baseURL);
        if ($appOrigin !== null) {
            $whitelist[] = $appOrigin;
        }

        if (in_array($origin, $whitelist, true)) {
            return $origin;
        }

        // In development/testing, permit localhost / 127.0.0.1 origins on any port.
        if (ENVIRONMENT !== 'production' && preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $origin) === 1) {
            return $origin;
        }

        return null;
    }

    private function extractOrigin(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return $parts['scheme'] . '://' . $parts['host'] . $port;
    }
}
