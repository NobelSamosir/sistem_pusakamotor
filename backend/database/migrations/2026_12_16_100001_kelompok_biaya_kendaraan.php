<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi dosen: biaya kendaraan bisa diinput banyak item sekaligus.
 * Satu kali input = satu kelompok (BK-tahun-nomor) dengan satu jurnal majemuk.
 * Biaya lama tetap tanpa kelompok (batch_id kosong) dan memakai jurnal per item.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_cost_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_number', 20)->unique();
            $table->foreignId('motorcycle_id')->constrained('motorcycles')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('cost_date');
            $table->timestamps();
        });

        Schema::table('vehicle_costs', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('motorcycle_id')
                ->constrained('vehicle_cost_batches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_costs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
        });
        Schema::dropIfExists('vehicle_cost_batches');
    }
};
