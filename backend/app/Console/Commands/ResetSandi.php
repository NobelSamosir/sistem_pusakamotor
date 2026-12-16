<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Cadangan bila pemilik lupa kata sandi dan email tidak bisa menerima kode
 * (misalnya email belum diatur atau akun Gmail bermasalah). Dijalankan di laptop server.
 *
 *   php artisan sia:reset-sandi pemilik@gmail.com
 *   php artisan sia:reset-sandi pemilik@gmail.com --matikan-otp
 */
class ResetSandi extends Command
{
    protected $signature = 'sia:reset-sandi {email : Email akun} {--matikan-otp : Matikan juga kode OTP saat login}';

    protected $description = 'Atur ulang kata sandi akun dari terminal (cadangan bila lupa kata sandi)';

    public function handle(): int
    {
        $user = User::whereRaw('lower(email) = ?', [strtolower($this->argument('email'))])->first();
        if (! $user) {
            $this->error('Akun dengan email itu tidak ditemukan. Daftar email akun: '.User::pluck('email')->implode(', '));

            return self::FAILURE;
        }

        $sandi = (string) $this->secret('Kata sandi baru (minimal 8 karakter, tidak tampil saat diketik)');
        if (strlen($sandi) < 8) {
            $this->error('Kata sandi minimal 8 karakter. Tidak ada yang diubah.');

            return self::FAILURE;
        }
        if ($sandi !== (string) $this->secret('Ulangi kata sandi baru')) {
            $this->error('Kata sandi tidak sama. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $user->forceFill(['password' => Hash::make($sandi)] + ($this->option('matikan-otp') ? ['login_otp' => false] : []))->save();
        $user->tokens()->delete();
        $this->info("Kata sandi {$user->email} sudah diganti. Semua sesi login lama sudah keluar.");
        if ($this->option('matikan-otp')) {
            $this->info('Kode OTP saat login dimatikan. Nyalakan lagi lewat menu Pengaturan, Akun dan kata sandi.');
        }

        return self::SUCCESS;
    }
}
