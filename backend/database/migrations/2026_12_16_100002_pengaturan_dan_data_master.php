<?php

use Database\Seeders\MasterDataSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi dosen: dropdown yang isinya bisa ditambah pengguna (menu Pengaturan).
 *
 * master_options menyimpan semua isi dropdown dalam satu tabel, dibedakan kolom `group`:
 *   merek, model (parent = merek), leasing, kategori_biaya, kategori_beban (+ akun),
 *   jenis_pendapatan (+ akun), satuan, barang_perlengkapan (+ satuan).
 * `value` adalah teks yang disimpan di transaksi, `label` yang tampil di layar.
 * settings menyimpan pengaturan umum (nama dan lokasi showroom, PL default).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_options', function (Blueprint $table) {
            $table->id();
            $table->string('group', 30)->index();
            $table->string('value', 100);
            $table->string('label', 150);
            $table->string('parent', 100)->default('');
            $table->string('unit', 20)->nullable();
            $table->string('account_code', 10)->nullable();
            $table->boolean('ml_known')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['group', 'parent', 'value']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Jenis pendapatan lain sekarang bisa ditambah pengguna, jadi daftar tetap di database dilepas
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE document_services DROP CONSTRAINT IF EXISTS document_services_type_check');
        }

        (new MasterDataSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('master_options');
    }
};
