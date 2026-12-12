<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Libraries\Auth;
use App\Models\BookingModel;

/**
 * Customer booking flow: atomic seat reservation, ticket listing, and
 * ownership-verified ticket cancellation before showtime starts.
 */
class BookingController extends BaseApiController
{
    public function create()
    {
        $input = $this->payload();
        if ($this->malformedJson) {
            return $this->fail('Format JSON tidak valid.', [], 400);
        }

        $showtimeId = (int) ($input['showtime_id'] ?? 0);
        $rawSeats   = $input['seat_ids'] ?? null;
        $errors     = [];

        if ($showtimeId <= 0) {
            $errors['showtime_id'] = 'Jadwal wajib dipilih.';
        }

        if (! is_array($rawSeats) || $rawSeats === []) {
            $errors['seat_ids'] = 'Pilih minimal satu kursi.';
        }

        if ($errors !== []) {
            return $this->fail('Data pesanan belum lengkap.', $errors, 422);
        }

        $seatIds = array_values(array_unique(array_filter(
            array_map(static fn ($val): int => is_numeric($val) ? (int) $val : 0, $rawSeats),
            static fn (int $id): bool => $id > 0
        )));

        if ($seatIds === []) {
            return $this->fail('Data pesanan belum lengkap.', [
                'seat_ids' => 'Kursi yang dipilih tidak valid.',
            ], 422);
        }

        if (count($seatIds) > BookingModel::MAX_SEATS) {
            return $this->fail('Terlalu banyak kursi.', [
                'seat_ids' => 'Maksimal ' . BookingModel::MAX_SEATS . ' kursi dalam satu transaksi.',
            ], 422);
        }

        $user = Auth::user();
        if ($user === null) {
            return $this->fail('Sesi tidak valid. Silakan masuk kembali.', [], 401);
        }

        $result = (new BookingModel())->createAtomic($showtimeId, $seatIds, $user, self::jakartaNow());

        if (! $result['ok']) {
            return $this->fail(
                $result['message'] ?? 'Pesanan gagal diproses.',
                $result['errors'] ?? [],
                $result['status'] ?? 422,
                $result['extra'] ?? []
            );
        }

        return $this->created([
            'booking' => $result['booking'],
        ], 'Tiket berhasil dipesan. Sampai jumpa di bioskop!');
    }

    public function index()
    {
        $userId = Auth::id();
        if ($userId === null) {
            return $this->fail('Sesi tidak valid. Silakan masuk kembali.', [], 401);
        }

        $now  = self::jakartaNow();
        $rows = (new BookingModel())->listForUser($userId);

        $bookings = array_map(static function (array $row) use ($now): array {
            $startsAt      = self::startsAt((string) $row['show_date'], (string) $row['start_time']);
            $paymentStatus = (string) $row['payment_status'];

            return [
                'booking_id'       => self::toInt($row['booking_id']),
                'booking_code'     => (string) $row['booking_code'],
                'booking_time'     => (string) $row['booking_time'],
                'total_price'      => self::toFloat($row['total_price']),
                'payment_status'   => $paymentStatus,
                'customer_name'    => (string) $row['customer_name'],
                'customer_email'   => (string) $row['customer_email'],
                'movie_title'      => (string) $row['movie_title'],
                'poster_path'      => (string) $row['poster_path'],
                'age_rating'       => (string) $row['age_rating'],
                'duration_minutes' => self::toInt($row['duration_minutes']),
                'cinema_name'      => (string) $row['cinema_name'],
                'kecamatan'        => (string) $row['kecamatan'],
                'studio_name'      => (string) $row['studio_name'],
                'studio_type'      => (string) $row['studio_type'],
                'show_date'        => (string) $row['show_date'],
                'start_time'       => substr((string) $row['start_time'], 0, 5),
                'seat_codes'       => self::toList($row['seat_codes'] ?? null),
                'seat_count'       => self::toInt($row['seat_count']),
                'is_cancellable'   => $paymentStatus !== 'CANCELLED' && $startsAt > $now,
            ];
        }, $rows);

        return $this->ok(['bookings' => $bookings], 'Tiket kamu berhasil dimuat.');
    }

    public function cancel(int $bookingId)
    {
        $userId = Auth::id();
        if ($userId === null) {
            return $this->fail('Sesi tidak valid. Silakan masuk kembali.', [], 401);
        }

        $result = (new BookingModel())->cancelAtomic($bookingId, $userId, Auth::isAdmin(), self::jakartaNow());

        if (! $result['ok']) {
            return $this->fail(
                $result['message'] ?? 'Gagal membatalkan tiket.',
                [],
                $result['status'] ?? 422
            );
        }

        return $this->ok([
            'booking_id'   => $result['booking_id'],
            'booking_code' => $result['booking_code'],
        ], 'Tiket berhasil dibatalkan dan kursi telah dikembalikan.');
    }
}
