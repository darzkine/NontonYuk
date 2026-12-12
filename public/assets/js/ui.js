/**
 * Small UI toolkit: formatting, toasts, skeletons, safe poster URLs/fallbacks,
 * scroll animations and empty states.
 */
(function () {
    'use strict';

    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    var DAYS = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function rupiah(value) {
        var number = Math.round(Number(value) || 0);
        return 'Rp' + number.toLocaleString('id-ID');
    }

    function parseDate(value) {
        var parts = String(value).split('-');
        return new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]), 12, 0, 0);
    }

    function isoToday() {
        try {
            return new Intl.DateTimeFormat('en-CA', {
                timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit'
            }).format(new Date());
        } catch (error) {
            var now = new Date();
            return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        }
    }

    function dateLabel(value, style) {
        if (!value) { return ''; }
        var date = parseDate(value);
        var today = isoToday();
        var tomorrow = new Date(parseDate(today));
        tomorrow.setDate(tomorrow.getDate() + 1);
        var tomorrowIso = tomorrow.getFullYear() + '-' + String(tomorrow.getMonth() + 1).padStart(2, '0') + '-' + String(tomorrow.getDate()).padStart(2, '0');

        if (style === 'short') {
            return DAYS[date.getDay()] + ' ' + date.getDate() + ' ' + MONTHS[date.getMonth()];
        }

        if (value === today) { return 'Hari ini'; }
        if (value === tomorrowIso) { return 'Besok'; }

        return DAYS[date.getDay()] + ', ' + date.getDate() + ' ' + MONTHS[date.getMonth()];
    }

    function datetimeLabel(dateValue, timeValue) {
        return dateLabel(dateValue) + ' · ' + String(timeValue || '').slice(0, 5);
    }

    function toast(message, type) {
        var stack = document.getElementById('toast-stack');
        if (!stack) { return; }

        var kind = type || 'success';
        var palette = {
            success: { border: 'border-lime', icon: 'bg-lime text-forest', glyph: 'M5 12.5l4.5 4.5L19 7.5' },
            error: { border: 'border-red-400', icon: 'bg-red-500 text-white', glyph: 'M7 7l10 10M17 7L7 17' },
            info: { border: 'border-forest', icon: 'bg-forest text-lime', glyph: 'M12 9v7M12 6.2v.1' }
        }[kind] || { border: 'border-lime', icon: 'bg-lime text-forest', glyph: 'M5 12.5l4.5 4.5L19 7.5' };

        var el = document.createElement('div');
        el.className = 'pointer-events-auto flex items-start gap-3 rounded-2xl border-l-4 bg-white px-4 py-3 shadow-soft ' + palette.border;
        el.style.opacity = '0';
        el.style.transform = 'translateY(-8px)';
        el.style.transition = 'opacity .25s ease, transform .25s ease';
        el.setAttribute('role', 'status');
        el.innerHTML =
            '<span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full ' + palette.icon + '">' +
                '<svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">' +
                    '<path d="' + palette.glyph + '" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
            '</span>' +
            '<p class="flex-1 text-sm font-semibold leading-snug text-charcoal">' + escapeHtml(message) + '</p>' +
            '<button type="button" class="rounded-full p-1 text-charcoal/30 transition hover:text-charcoal" aria-label="Tutup notifikasi">' +
                '<svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke-linecap="round"/></svg>' +
            '</button>';

        stack.appendChild(el);

        requestAnimationFrame(function () {
            el.style.opacity = '1';
            el.style.transform = 'translateY(0)';
        });

        var timer = window.setTimeout(remove, 4500);

        function remove() {
            window.clearTimeout(timer);
            el.style.opacity = '0';
            el.style.transform = 'translateY(-8px)';
            window.setTimeout(function () {
                if (el.parentNode) { el.parentNode.removeChild(el); }
            }, 260);
        }

        el.querySelector('button').addEventListener('click', remove);
    }

    function skeletonGrid(target, count, className) {
        if (!target) { return; }
        var html = '';

        for (var i = 0; i < count; i++) {
            html +=
                '<div class="rounded-3xl bg-white p-3 shadow-card">' +
                    '<div class="skeleton aspect-[2/3] w-full"></div>' +
                    '<div class="mt-4 space-y-2 px-1 pb-1">' +
                        '<div class="skeleton h-4 w-3/4"></div>' +
                        '<div class="skeleton h-3 w-1/2"></div>' +
                        '<div class="skeleton mt-4 h-10 w-full rounded-full"></div>' +
                    '</div>' +
                '</div>';
        }

        target.className = className;
        target.innerHTML = html;
    }

    function posterUrl(path) {
        if (!path) { return ''; }
        var raw = String(path).trim();
        if (!raw || raw.indexOf('..') !== -1) { return ''; }
        if (/^(javascript|data|vbscript|file):/i.test(raw)) { return ''; }
        if (/^https:\/\//i.test(raw)) { return raw; }
        if (/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?\//i.test(raw)) { return raw; }
        if (/^[a-z][a-z0-9+.-]*:/i.test(raw)) { return ''; }
        return window.NyApi.BASE + raw.replace(/^\//, '');
    }

    /**
     * Poster <img> with a graceful gradient fallback (no broken icons ever).
     */
    function posterFrame(path, title, extraClass) {
        var url = posterUrl(path);
        var frameClass = 'relative overflow-hidden bg-gradient-to-br from-lime-300 via-green-500 to-forest ' + (extraClass || '');

        if (!url) {
            return '<div class="' + frameClass + '">' + posterPlaceholder(title) + '</div>';
        }

        return '<div class="' + frameClass + '">' +
            '<img src="' + escapeHtml(url) + '" alt="Poster ' + escapeHtml(title) + '" loading="lazy" data-title="' + escapeHtml(title) + '" ' +
                 'class="poster-img absolute inset-0 h-full w-full object-cover" onerror="window.nyPosterFallback(this)">' +
            '</div>';
    }

    function posterPlaceholder(title) {
        return '<div class="absolute inset-0 flex flex-col items-center justify-center gap-2 p-4 text-center">' +
            '<svg viewBox="0 0 24 24" class="h-9 w-9 text-white/80" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">' +
                '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M8 5v14M16 5v14M3 10h5M3 14h5M16 10h5M16 14h5"/></svg>' +
            '<span class="text-[11px] font-bold leading-tight text-white">' + escapeHtml(title) + '</span>' +
        '</div>';
    }

    window.nyPosterFallback = function (img) {
        var frame = img.parentElement;
        if (!frame || frame.dataset.fallback === '1') { return; }
        frame.dataset.fallback = '1';
        img.remove();
        frame.insertAdjacentHTML('beforeend', posterPlaceholder(img.dataset.title || 'Film'));
    };

    function observeFade(root) {
        var scope = root || document;
        var items = scope.querySelectorAll('.fade-up:not(.is-visible)');

        if (!('IntersectionObserver' in window)) {
            items.forEach(function (item) { item.classList.add('is-visible'); });
            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

        items.forEach(function (item) { observer.observe(item); });
    }

    function emptyState(options) {
        var opts = options || {};
        return '<div class="rounded-3xl border border-dashed border-gray-300 bg-white/60 px-6 py-14 text-center">' +
            '<div class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-lime-soft text-forest">' +
                '<svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">' +
                    '<path d="M4 9.5A1.5 1.5 0 0 1 5.5 8h13A1.5 1.5 0 0 1 20 9.5v1.3a2.2 2.2 0 0 0 0 4.4v1.3a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 16.5v-1.3a2.2 2.2 0 0 0 0-4.4V9.5Z"/>' +
                '</svg>' +
            '</div>' +
            '<h3 class="mt-4 text-lg font-extrabold tracking-tight text-charcoal">' + escapeHtml(opts.title || 'Belum ada data') + '</h3>' +
            '<p class="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-gray-500">' + escapeHtml(opts.description || '') + '</p>' +
            (opts.actionHtml ? '<div class="mt-5 flex justify-center">' + opts.actionHtml + '</div>' : '') +
        '</div>';
    }

    function errorState(target, message, retryLabel) {
        if (!target) { return; }
        target.innerHTML = '<div class="rounded-3xl border border-red-100 bg-red-50/70 px-6 py-10 text-center">' +
            '<p class="text-sm font-semibold text-red-600">' + escapeHtml(message || 'Gagal memuat data.') + '</p>' +
            '<button type="button" data-retry class="btn-outline mt-4 border-red-200 text-red-600">' + escapeHtml(retryLabel || 'Coba lagi') + '</button>' +
        '</div>';
    }

    function debounce(fn, delay) {
        var timer = null;
        return function () {
            var args = arguments;
            var context = this;
            window.clearTimeout(timer);
            timer = window.setTimeout(function () { fn.apply(context, args); }, delay || 300);
        };
    }

    window.NyUI = {
        escapeHtml: escapeHtml,
        rupiah: rupiah,
        dateLabel: dateLabel,
        datetimeLabel: datetimeLabel,
        isoToday: isoToday,
        parseDate: parseDate,
        toast: toast,
        skeletonGrid: skeletonGrid,
        posterFrame: posterFrame,
        posterPlaceholder: posterPlaceholder,
        posterUrl: posterUrl,
        observeFade: observeFade,
        emptyState: emptyState,
        errorState: errorState,
        debounce: debounce
    };
})();
