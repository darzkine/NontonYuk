-- ============================================================================
-- NontonYuk — Incremental Audit Hardening Patch (Idempotent for live Supabase)
-- Adds case-insensitive email uniqueness, composite booking-showtime FK,
-- performance indexes, and cancelled-booking awareness on v_jadwal_bioskop_medan.
-- ============================================================================

BEGIN;

-- 1. Case-insensitive email uniqueness & performance indexes
CREATE UNIQUE INDEX IF NOT EXISTS idx_users_email_lower ON public.users (LOWER(email));
CREATE INDEX IF NOT EXISTS idx_movies_popularity_title ON public.movies (popularity DESC, title ASC);
CREATE INDEX IF NOT EXISTS idx_movies_age_popularity ON public.movies (age_rating, popularity DESC);
CREATE INDEX IF NOT EXISTS idx_seats_studio_order ON public.seats (studio_id, row_label, seat_number);
CREATE INDEX IF NOT EXISTS idx_bookings_status_time ON public.bookings (payment_status, booking_time DESC);

-- 2. Prevent exact duplicate showtime slot in the same studio
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'uq_studio_showtime_slot'
    ) THEN
        ALTER TABLE public.showtimes
            ADD CONSTRAINT uq_studio_showtime_slot UNIQUE (studio_id, show_date, start_time);
    END IF;
END $$;

-- 3. Composite consistency between bookings(booking_id, showtime_id) and booking_seats
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'uq_booking_showtime_pair'
    ) THEN
        ALTER TABLE public.bookings
            ADD CONSTRAINT uq_booking_showtime_pair UNIQUE (booking_id, showtime_id);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'fk_booking_seats_booking_showtime'
    ) THEN
        ALTER TABLE public.booking_seats
            ADD CONSTRAINT fk_booking_seats_booking_showtime
            FOREIGN KEY (booking_id, showtime_id)
            REFERENCES public.bookings(booking_id, showtime_id)
            ON UPDATE CASCADE ON DELETE CASCADE;
    END IF;
END $$;

-- 4. Update v_jadwal_bioskop_medan so CANCELLED bookings never count as occupied seats
CREATE OR REPLACE VIEW public.v_jadwal_bioskop_medan AS
SELECT
    sh.showtime_id, sh.show_date, sh.start_time,
    m.id AS movie_id, m.title AS movie_title, m.age_rating, m.duration_minutes, m.poster_path,
    st.studio_id, st.cinema_name, st.kecamatan, st.studio_name, st.studio_type,
    sh.ticket_price,
    st.capacity AS total_capacity,
    count(bs.booking_seat_id) FILTER (WHERE b.booking_id IS NULL OR b.payment_status <> 'CANCELLED') AS seats_booked,
    GREATEST(0, st.capacity - count(bs.booking_seat_id) FILTER (WHERE b.booking_id IS NULL OR b.payment_status <> 'CANCELLED')) AS seats_available
FROM public.showtimes sh
JOIN public.movies m ON sh.movie_id = m.id
JOIN public.studios st ON sh.studio_id = st.studio_id
LEFT JOIN public.booking_seats bs ON sh.showtime_id = bs.showtime_id
LEFT JOIN public.bookings b ON b.booking_id = bs.booking_id
GROUP BY sh.showtime_id, m.id, st.studio_id
ORDER BY sh.show_date, sh.start_time;

ALTER VIEW public.v_jadwal_bioskop_medan SET (security_invoker = true);

COMMIT;
