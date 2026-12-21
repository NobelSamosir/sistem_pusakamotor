<?php

namespace App\Console\Commands;

use App\Models\Account;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Mengosongkan semua data yang pernah diinput supaya sistem bisa diuji dari awal.
 *
 *   php artisan sia:kosongkan-data
 *
 * Yang dihapus: motor, penjual, pembeli, pembelian, biaya, penjualan, uang muka,
 * pembayaran piutang, beban, pendapatan lain, perlengkapan, prediksi, rekomendasi DSS,
 * semua jurnal (termasuk setoran modal, prive, jurnal umum, saldo awal), riwayat aktivitas, dan tutup buku.
 * Data master dikembalikan ke isi awal dan akun tambahan dihapus
 * (pakai --simpan-master bila keduanya ingin dipertahankan).
 * Yang tetap: akun login, akun inti, pengaturan showroom, dan data model ML.
 * Sebelum dihapus, semua isi tabel disalin ke storage/app/cadangan/<waktu>/,
 * dan foto motor dipindah ke folder foto_motor di dalamnya.
 */
class KosongkanData extends Command
{
    protected $signature = 'sia:kosongkan-data {--simpan-master : Data master dan akun tambahan tidak diubah}';

    protected $description = 'Hapus semua data transaksi (dengan cadangan) supaya sistem kembali kosong';

    /** Tabel data input, urutan anak dulu baru induk. */
    private const TABEL = [
        'journal_lines' => 'Baris jurnal',
        'journal_entries' => 'Jurnal (termasuk modal dan prive)',
        'vehicle_costs' => 'Biaya kendaraan',
        'vehicle_cost_batches' => 'Kelompok biaya kendaraan',
        'sales' => 'Penjualan',
        'purchases' => 'Pembelian',
        'customer_deposits' => 'Uang muka',
        'document_services' => 'Pendapatan lain',
        'operating_expenses' => 'Beban operasional',
        'supply_count_items' => 'Rincian hitung fisik perlengkapan',
        'supply_counts' => 'Hitung fisik perlengkapan',
        'supply_usages' => 'Pemakaian perlengkapan',
        'supply_purchases' => 'Pembelian perlengkapan',
        'price_recommendations' => 'Rekomendasi DSS',
        'price_predictions' => 'Prediksi harga',
        'motorcycles' => 'Motor',
        'customers' => 'Pembeli',
        'suppliers' => 'Penjual',
        'activity_logs' => 'Riwayat aktivitas',
    ];

    public function handle(): int
    {
        $simpanMaster = (bool) $this->option('simpan-master');
        $tabel = array_filter(self::TABEL, fn ($t) => Schema::hasTable($t), ARRAY_FILTER_USE_KEY);

        $baris = [];
        foreach ($tabel as $t => $label) {
            $baris[] = [$label, $t, DB::table($t)->count()];
        }
        $akunTambahan = Account::whereNotIn('account_code', Account::CORE)->orderBy('account_code')->get();
        $this->table(['Data', 'Tabel', 'Jumlah baris'], $baris);
        if ($simpanMaster) {
            $this->line('Data master dan akun tambahan TIDAK diubah (--simpan-master).');
        } else {
            $this->line('Data master (dropdown) dikembalikan ke isi awal.');
            $this->line('Akun tambahan yang dihapus: '.($akunTambahan->isEmpty() ? 'tidak ada'
                : $akunTambahan->map(fn ($a) => "{$a->account_code} {$a->account_name}")->implode(', ')));
        }
        $this->line('Yang tetap: akun login, akun inti, pengaturan showroom, dan data model ML.');
        $this->newLine();
        $this->warn('Data di atas akan DIHAPUS PERMANEN dari database '.config('database.connections.'.config('database.default').'.host').'.');

        if ($this->ask('Ketik HAPUS (huruf besar) untuk melanjutkan') !== 'HAPUS') {
            $this->info('Dibatalkan. Tidak ada data yang dihapus.');

            return self::SUCCESS;
        }

        // 1. Cadangan dulu
        $folder = storage_path('app/cadangan/'.now()->format('Ymd_His'));
        File::ensureDirectoryExists($folder);
        $cadangan = array_keys($tabel);
        if (! $simpanMaster) {
            $cadangan = array_merge($cadangan, ['master_options', 'accounts']);
        }
        foreach ($cadangan as $t) {
            File::put("{$folder}/{$t}.json", DB::table($t)->orderBy(DB::raw('1'))->get()->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
        $this->info("Cadangan tersimpan di {$folder}");

        // 2. Hapus
        DB::transaction(function () use ($tabel, $simpanMaster) {
            if (DB::getDriverName() === 'pgsql') {
                // Satu perintah untuk semua tabel; nomor urut ID kembali dari 1
                DB::statement('TRUNCATE TABLE '.implode(', ', array_keys($tabel)).' RESTART IDENTITY');
            } else {
                foreach (array_keys($tabel) as $t) {
                    DB::table($t)->delete();
                }
            }

            \App\Models\Setting::put(\App\Services\PeriodLock::KEY, null);

            if (! $simpanMaster) {
                Account::whereNotIn('account_code', Account::CORE)->delete();
                DB::table('master_options')->delete();
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement("SELECT setval(pg_get_serial_sequence('master_options', 'id'), 1, false)");
                }
                (new MasterDataSeeder)->run();
            }
        });

        // 3. Foto motor ikut dipindah ke folder cadangan
        $foto = storage_path('app/private/media/motor');
        if (File::isDirectory($foto) && count(File::files($foto)) > 0) {
            File::moveDirectory($foto, "{$folder}/foto_motor");
            $this->info('Foto motor dipindah ke '.$folder.DIRECTORY_SEPARATOR.'foto_motor');
        }

        $sisa = collect(array_keys($tabel))->sum(fn ($t) => DB::table($t)->count());
        $this->info($sisa === 0 ? 'Selesai. Semua data input sudah kosong, sistem siap diuji dari awal.' : "Masih ada {$sisa} baris tersisa, periksa lagi.");

        return self::SUCCESS;
    }
}
