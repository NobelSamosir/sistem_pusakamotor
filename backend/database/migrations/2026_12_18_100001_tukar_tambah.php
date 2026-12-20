<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tukar tambah: pelanggan menyerahkan motor lamanya sebagai sebagian pembayaran.
 *  - sales.trade_in_value      nilai tukar motor lama
 *  - purchases.trade_in_sale_id pembelian motor lama yang berasal dari penjualan tersebut
 * Motor lama masuk stok lewat jurnal penjualan (Dr Persediaan), bukan lewat jurnal pembelian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('trade_in_value', 15, 2)->default(0)->after('deposit_applied');
        });
        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('trade_in_sale_id')->nullable()->after('supplier_id')->constrained('sales')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trade_in_sale_id');
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('trade_in_value');
        });
    }
};
