<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Akun bank terpisah dari kas. Setiap transaksi yang memakai uang menyimpan akun kas/bank
 * yang dipakai (cash_account). Data lama tetap 1101 Kas karena memang dijurnal ke kas.
 */
return new class extends Migration
{
    private const TABLES = ['purchases', 'vehicle_cost_batches', 'sales', 'operating_expenses', 'customer_deposits', 'document_services', 'supply_purchases'];

    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->boolean('is_bank')->default(false)->after('normal_balance');
        });
        foreach (self::TABLES as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->string('cash_account', 4)->default('1101');
            });
        }

        DB::table('accounts')->where('account_code', '1101')->where('account_name', 'Kas (tunai dan transfer)')
            ->update(['account_name' => 'Kas', 'updated_at' => now()]);

        // Akun bank awal: Bank BRI di kode kosong pertama 1103 sampai 1109
        if (! DB::table('accounts')->where('is_bank', true)->exists()) {
            $used = DB::table('accounts')->pluck('account_code')->all();
            foreach (range(1103, 1109) as $code) {
                if (! in_array((string) $code, $used, true)) {
                    DB::table('accounts')->insert([
                        'account_code' => (string) $code, 'account_name' => 'Bank BRI', 'account_type' => 'aset',
                        'normal_balance' => 'debit', 'is_bank' => true, 'is_active' => true,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    break;
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn('cash_account'));
        }
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('is_bank'));
    }
};
