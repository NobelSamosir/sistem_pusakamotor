<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi dosen: perlengkapan memakai metode fisik dengan satuan.
 *  - Pembelian: barang, jumlah, satuan, harga. Jurnal Dr Perlengkapan / Cr Kas (tetap).
 *  - Pemakaian: hanya dicatat jumlah dan satuannya, tanpa jurnal dan tidak masuk HPP.
 *  - Akhir bulan: hitung fisik sisa barang, lalu Dr Beban Perlengkapan / Cr Perlengkapan
 *    sebesar saldo buku dikurangi nilai sisa fisik.
 * Pembelian lama (tanpa barang/jumlah) tetap tersimpan apa adanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        $pg = DB::getDriverName() === 'pgsql';

        Schema::table('supply_purchases', function (Blueprint $table) {
            $table->string('item', 100)->nullable()->after('purchase_date');
            $table->decimal('quantity', 12, 2)->nullable()->after('item');
            $table->string('unit', 20)->nullable()->after('quantity');
        });
        Schema::table('supply_purchases', function (Blueprint $table) {
            $table->string('description')->nullable()->change();
        });

        Schema::create('supply_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('usage_date');
            $table->string('item', 100);
            $table->decimal('quantity', 12, 2);
            $table->string('unit', 20);
            $table->foreignId('motorcycle_id')->nullable()->constrained('motorcycles')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->index(['item', 'usage_date']);
        });

        Schema::create('supply_counts', function (Blueprint $table) {
            $table->id();
            $table->string('count_number', 20)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('count_date');
            $table->char('period', 7)->unique();              // YYYY-MM, satu hitung fisik per bulan
            $table->decimal('book_value', 15, 2);             // saldo akun Perlengkapan sebelum penyesuaian
            $table->decimal('counted_value', 15, 2);          // nilai sisa fisik
            $table->decimal('expense_amount', 15, 2);         // book_value - counted_value
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('supply_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_count_id')->constrained('supply_counts')->cascadeOnDelete();
            $table->string('item', 100);
            $table->decimal('estimated_quantity', 12, 2)->nullable(); // perkiraan sisa menurut catatan
            $table->decimal('quantity', 12, 2);                       // sisa hasil hitung fisik
            $table->string('unit', 20);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('value', 15, 2);
        });

        if ($pg) {
            DB::statement('ALTER TABLE supply_usages ADD CONSTRAINT supply_usages_quantity_check CHECK (quantity > 0)');
            DB::statement('ALTER TABLE supply_counts ADD CONSTRAINT supply_counts_value_check CHECK (counted_value >= 0 AND expense_amount >= 0)');
            DB::statement('ALTER TABLE supply_count_items ADD CONSTRAINT supply_count_items_check CHECK (quantity >= 0 AND value >= 0)');
        }

        DB::table('accounts')->updateOrInsert(
            ['account_code' => '6102'],
            ['account_name' => 'Beban Perlengkapan', 'account_type' => 'beban', 'normal_balance' => 'debit',
             'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_count_items');
        Schema::dropIfExists('supply_counts');
        Schema::dropIfExists('supply_usages');
        Schema::table('supply_purchases', function (Blueprint $table) {
            $table->dropColumn(['item', 'quantity', 'unit']);
        });
    }
};
