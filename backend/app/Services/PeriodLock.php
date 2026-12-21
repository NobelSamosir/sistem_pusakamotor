<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Tutup buku per bulan. Jurnal bertanggal sampai locked_until tidak bisa ditambah, diubah,
 * atau dihapus, sehingga laporan bulan yang sudah ditutup tidak berubah lagi.
 * Kesalahan di bulan tertutup dikoreksi lewat jurnal umum di bulan yang masih terbuka.
 */
class PeriodLock
{
    public const KEY = 'locked_until';

    public static function lockedUntil(): ?string
    {
        $v = Setting::get(self::KEY);

        return $v ? substr((string) $v, 0, 10) : null;
    }

    public static function isLocked(?string $date): bool
    {
        $until = self::lockedUntil();

        return $until !== null && $date !== null && substr($date, 0, 10) <= $until;
    }

    public static function ensureOpen(?string $date): void
    {
        if (self::isLocked($date)) {
            throw new BusinessRuleException('Buku sudah ditutup sampai '.self::label(self::lockedUntil())
                .'. Transaksi tanggal '.date('d/m/Y', strtotime($date)).' tidak bisa ditambah, diubah, atau dihapus. Catat koreksinya lewat jurnal umum di bulan berjalan.');
        }
    }

    /** Tutup buku sampai akhir bulan $month (YYYY-MM). Bulan itu harus sudah berakhir. */
    public static function close(string $month): string
    {
        $end = Carbon::createFromFormat('Y-m-d', $month.'-01')->endOfMonth()->toDateString();
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        if ($end >= $today) {
            throw new BusinessRuleException('Bulan '.self::label($end).' belum berakhir, jadi belum bisa ditutup.');
        }
        $until = self::lockedUntil();
        if ($until && $end <= $until) {
            throw new BusinessRuleException('Bulan '.self::label($end).' sudah ditutup.');
        }
        Setting::put(self::KEY, $end);

        return $end;
    }

    /** Buka kembali bulan terakhir yang ditutup. */
    public static function reopen(): ?string
    {
        $until = self::lockedUntil();
        if (! $until) {
            throw new BusinessRuleException('Belum ada bulan yang ditutup.');
        }
        $prev = Carbon::parse($until)->startOfMonth()->subDay()->toDateString();
        $first = \App\Models\JournalEntry::min('entry_date');
        $value = $first && $prev >= substr((string) $first, 0, 10) ? $prev : null;
        Setting::put(self::KEY, $value);

        return $value;
    }

    public static function label(?string $date): string
    {
        if (! $date) {
            return '-';
        }
        $bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $d = Carbon::parse($date);

        return $bulan[$d->month - 1].' '.$d->year;
    }
}
