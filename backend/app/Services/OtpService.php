<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Mail\KodeOtpMail;
use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Kode OTP lewat email.
 *  - login : setelah email dan kata sandi benar, kode dikirim ke email akun (berlaku 5 menit)
 *  - reset : lupa kata sandi (berlaku 10 menit)
 *  - email : membuktikan email baru bisa menerima kode sebelum dipakai untuk OTP (berlaku 10 menit)
 * Kode 6 angka, sekali pakai, maksimal 5 kali salah. Yang disimpan hanya hash-nya.
 */
class OtpService
{
    public const LOGIN = 'login';
    public const RESET = 'reset';
    public const EMAIL = 'email';

    public const MINUTES = [self::LOGIN => 5, self::RESET => 10, self::EMAIL => 10];
    public const MAX_ATTEMPTS = 5;
    public const RESEND_SECONDS = 60;

    /**
     * Buat dan kirim kode. Mengembalikan challenge (penanda sesi verifikasi) untuk dikirim balik oleh browser.
     * $cooldown: kode baru untuk tujuan yang sama baru boleh diminta setelah 60 detik.
     */
    public function send(User $user, string $purpose, string $email, bool $cooldown = true): string
    {
        $last = LoginCode::where('user_id', $user->id)->where('purpose', $purpose)->whereNull('used_at')->latest('id')->first();
        if ($cooldown && $last && $last->created_at->gt(now()->subSeconds(self::RESEND_SECONDS))) {
            $tunggu = self::RESEND_SECONDS - (int) $last->created_at->diffInSeconds(now());
            throw new BusinessRuleException('Tunggu '.max($tunggu, 1).' detik sebelum meminta kode baru.');
        }
        // Kode lama untuk tujuan yang sama tidak berlaku lagi
        LoginCode::where('user_id', $user->id)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challenge = Str::random(64);
        $row = LoginCode::create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'email' => $email,
            'code_hash' => $this->hash($code),
            'challenge_hash' => hash('sha256', $challenge),
            'expires_at' => now()->addMinutes(self::MINUTES[$purpose]),
        ]);

        try {
            Mail::to($email)->send(new KodeOtpMail($code, $purpose, $user->name, self::MINUTES[$purpose]));
        } catch (\Throwable $e) {
            $row->delete();
            report($e);
            throw new BusinessRuleException('Kode gagal dikirim ke email. Periksa pengaturan email pengirim (MAIL_...) di file .env dan koneksi internet, lalu coba lagi.');
        }

        return $challenge;
    }

    /** Cari kode dari challenge yang dibawa browser. */
    public function byChallenge(?string $challenge, string $purpose): ?LoginCode
    {
        if (! $challenge) {
            return null;
        }

        return LoginCode::with('user')->where('challenge_hash', hash('sha256', $challenge))->where('purpose', $purpose)->first();
    }

    /** Kode terakhir yang belum dipakai untuk akun dan tujuan tertentu. */
    public function latest(User $user, string $purpose, ?string $email = null): ?LoginCode
    {
        return LoginCode::where('user_id', $user->id)->where('purpose', $purpose)->whereNull('used_at')
            ->when($email, fn ($q) => $q->whereRaw('lower(email) = ?', [Str::lower($email)]))
            ->latest('id')->first();
    }

    /** Periksa kode; bila benar kode ditandai sudah dipakai. Melempar ValidationException bila salah. */
    public function verify(?LoginCode $row, string $code): void
    {
        $gagal = fn (string $pesan) => throw ValidationException::withMessages(['code' => $pesan]);
        if (! $row || $row->used_at) {
            $gagal('Kode tidak berlaku lagi. Minta kode baru.');
        }
        if ($row->expires_at->isPast()) {
            $gagal('Kode sudah kedaluwarsa. Minta kode baru.');
        }
        if ($row->attempts >= self::MAX_ATTEMPTS) {
            $gagal('Terlalu banyak percobaan salah. Minta kode baru.');
        }
        if (! hash_equals($row->code_hash, $this->hash(trim($code)))) {
            $row->increment('attempts');
            $sisa = self::MAX_ATTEMPTS - $row->attempts;
            $gagal($sisa > 0 ? "Kode salah. Sisa {$sisa} kali percobaan." : 'Kode salah dan sudah 5 kali percobaan. Minta kode baru.');
        }
        $row->forceFill(['used_at' => now()])->save();
    }

    /** Contoh: pemilik.showroom@gmail.com menjadi pe***@gmail.com */
    public static function mask(string $email): string
    {
        [$nama, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::substr($nama, 0, 2).'***@'.$domain;
    }

    /** Email belum diatur (MAIL_MAILER=log): kode hanya ditulis di storage/logs/laravel.log. */
    public static function viaLog(): bool
    {
        return config('mail.default') === 'log';
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
