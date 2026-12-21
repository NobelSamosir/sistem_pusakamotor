<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

/**
 * Memulihkan data dari file cadangan yang diunduh di menu Pengaturan > Cadangan data.
 *
 *   php artisan sia:pulihkan-cadangan "C:\Users\...\Downloads\cadangan-pusaka-motor-2026-12-21-090000.zip"
 *
 * Seluruh data yang ada sekarang diganti dengan isi file cadangan.
 */
class PulihkanCadangan extends Command
{
    protected $signature = 'sia:pulihkan-cadangan {file : Lokasi file .zip atau .json hasil unduhan cadangan}';

    protected $description = 'Pulihkan seluruh data dari file cadangan';

    public function handle(BackupService $backup): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("File tidak ditemukan: {$file}");

            return self::FAILURE;
        }
        $this->warn('Semua data di database '.config('database.connections.'.config('database.default').'.host').' akan DIGANTI dengan isi file cadangan.');
        if ($this->ask('Ketik PULIHKAN (huruf besar) untuk melanjutkan') !== 'PULIHKAN') {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        try {
            $hasil = $backup->restore($file);
        } catch (\Throwable $e) {
            $this->error('Gagal memulihkan: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->table(['Tabel', 'Jumlah baris'], collect($hasil['tables'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->info("Selesai. Cadangan tanggal {$hasil['created_at']} dipulihkan, {$hasil['media']} file gambar dikembalikan.");
        $this->line('Silakan masuk ulang ke aplikasi.');

        return self::SUCCESS;
    }
}
