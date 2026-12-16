<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Isi awal dropdown (data master) dan pengaturan umum. Aman dijalankan berulang:
 * data yang sudah ada tidak ditimpa, sehingga perubahan pengguna tetap tersimpan.
 */
class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $rows = [];
        $add = function (string $group, string $value, ?string $label = null, array $extra = []) use (&$rows, $now) {
            $rows[] = array_merge([
                'group' => $group, 'value' => $value, 'label' => $label ?? $value, 'parent' => '',
                'unit' => null, 'account_code' => null, 'ml_known' => false, 'is_active' => true,
                'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now,
            ], $extra);
        };

        // Merek dan model dari data latih ML (ejaan sama persis dengan kategori model)
        $known = require __DIR__.'/data_merek_model.php';
        foreach ($known as $brand => $models) {
            $add('merek', $brand, null, ['ml_known' => true]);
            foreach ($models as $model => $isKnown) {
                $add('model', $model, null, ['parent' => $brand, 'ml_known' => $isKnown]);
            }
        }
        // Merek dan model yang sudah tercatat di data motor showroom
        foreach (DB::table('motorcycles')->select('brand', 'model')->distinct()->get() as $m) {
            $add('merek', $m->brand, null, ['ml_known' => isset($known[$m->brand])]);
            $add('model', $m->model, null, ['parent' => $m->brand, 'ml_known' => (bool) ($known[$m->brand][$m->model] ?? false)]);
        }

        // Perusahaan leasing: yang pernah dipakai, atau daftar awal yang umum
        $leasing = DB::table('sales')->whereNotNull('leasing_company')->distinct()->pluck('leasing_company')->all();
        foreach ($leasing ?: ['Adira Finance', 'FIF Group', 'BAF (Bussan Auto Finance)', 'WOM Finance', 'Mandiri Utama Finance'] as $l) {
            $add('leasing', $l);
        }

        $i = 0;
        foreach (['servis' => 'Servis', 'sparepart' => 'Sparepart', 'cat_body' => 'Cat dan body', 'administrasi' => 'Administrasi/pajak', 'lainnya' => 'Lainnya'] as $v => $l) {
            $add('kategori_biaya', $v, $l, ['sort_order' => ++$i]);
        }
        $i = 0;
        foreach (['listrik' => 'Listrik', 'gaji' => 'Gaji', 'sewa' => 'Sewa', 'iklan' => 'Iklan', 'kebersihan' => 'Kebersihan dan ATK', 'lainnya' => 'Lainnya'] as $v => $l) {
            $add('kategori_beban', $v, $l, ['account_code' => '6101', 'sort_order' => ++$i]);
        }
        $i = 0;
        foreach ([
            'perpanjang_stnk' => 'Perpanjang STNK', 'pajak_tahunan' => 'Pajak tahunan', 'balik_nama' => 'Balik nama',
            'mutasi' => 'Mutasi', 'pengantaran_pinjaman' => 'Komisi pengantaran pinjaman', 'bonus_leasing' => 'Bonus leasing',
            'lainnya' => 'Lainnya',
        ] as $v => $l) {
            $add('jenis_pendapatan', $v, $l, ['account_code' => '4203', 'sort_order' => ++$i]);
        }
        $i = 0;
        foreach (['ml' => 'ml', 'liter' => 'liter', 'gram' => 'gram', 'kg' => 'kg', 'pcs' => 'pcs', 'botol' => 'botol', 'kaleng' => 'kaleng', 'lembar' => 'lembar', 'meter' => 'meter', 'set' => 'set'] as $v => $l) {
            $add('satuan', $v, $l, ['sort_order' => ++$i]);
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('master_options')->insertOrIgnore($chunk);
        }

        // Pengaturan umum, nilai awal dari .env
        foreach ([
            'showroom_name' => 'Pusaka Motor',
            'showroom_city' => config('pusaka.kota'),
            'showroom_province' => config('pusaka.provinsi'),
            'default_markup' => (string) config('pusaka.default_markup'),
        ] as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
        }
    }
}
