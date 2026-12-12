<?php

use CodeIgniter\Router\RouteCollection;
use Config\Services;

/** @var RouteCollection $routes */

// ---------------------------------------------------------------
// Web pages (server-rendered shells; all data comes from /api/*)
// ---------------------------------------------------------------
$routes->get('/', 'WebController::index');
$routes->get('booking/(:num)', 'WebController::booking/$1');
$routes->get('my-tickets', 'WebController::myTickets');
$routes->get('admin', 'WebController::admin');

// ---------------------------------------------------------------
// REST API
// ---------------------------------------------------------------
$routes->group('api', ['namespace' => 'App\Controllers\Api'], static function (RouteCollection $routes): void {
    // Auth
    $routes->post('register', 'AuthController::register');
    $routes->post('login', 'AuthController::login');
    $routes->post('logout', 'AuthController::logout', ['filter' => 'apiauth']);
    $routes->get('me', 'AuthController::me', ['filter' => 'apiauth']);

    // Public catalogue
    $routes->get('movies', 'BioskopController::movies');
    $routes->get('showtimes', 'BioskopController::showtimes');
    $routes->get('showtimes/(:num)/seats', 'BioskopController::seats/$1');
    $routes->get('studios', 'BioskopController::studios');

    // Customer bookings
    $routes->post('bookings', 'BookingController::create', ['filter' => 'apiauth']);
    $routes->post('bookings/(:num)/cancel', 'BookingController::cancel/$1', ['filter' => 'apiauth']);
    $routes->get('my-bookings', 'BookingController::index', ['filter' => 'apiauth']);

    // Admin only
    $routes->group('admin', ['filter' => 'apiauth:admin'], static function (RouteCollection $routes): void {
        $routes->get('dashboard', 'AdminController::dashboard');

        $routes->get('movies', 'AdminController::movies');
        $routes->post('movies', 'AdminController::createMovie');
        $routes->put('movies/(:num)', 'AdminController::updateMovie/$1');
        $routes->delete('movies/(:num)', 'AdminController::deleteMovie/$1');

        $routes->get('showtimes', 'AdminController::showtimes');
        $routes->post('showtimes', 'AdminController::createShowtime');
        $routes->put('showtimes/(:num)', 'AdminController::updateShowtime/$1');
        $routes->delete('showtimes/(:num)', 'AdminController::deleteShowtime/$1');

        $routes->get('bookings', 'AdminController::bookings');
        $routes->post('bookings/(:num)/cancel', 'AdminController::cancelBooking/$1');
    });
});

// Consistent JSON 404 envelope for unknown `/api/*` endpoints (CI4 expects string/echo from 404 closure)
$routes->set404Override(static function (?string $message = null): string {
    $request  = Services::request();
    $response = Services::response();
    $path     = ltrim($request->getUri()->getPath(), '/');

    if (str_starts_with($path, 'index.php/')) {
        $path = substr($path, strlen('index.php/'));
    }

    $response->setStatusCode(404);

    if ($path === 'api' || str_starts_with($path, 'api/')) {
        $response->setContentType('application/json', 'UTF-8');

        return (string) json_encode([
            'status'  => false,
            'message' => 'Endpoint API tidak ditemukan.',
            'errors'  => new \stdClass(),
        ], JSON_UNESCAPED_UNICODE);
    }

    return view('errors/html/error_404', ['message' => $message ?? 'Halaman tidak ditemukan.']);
});
