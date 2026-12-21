<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Motorcycle;
use App\Models\PricePrediction;
use App\Models\PriceRecommendation;
use App\Models\Purchase;
use App\Models\VehicleCost;
use Illuminate\Support\Facades\DB;

/**
 * Pembelian unit: simpan motor + pembelian + jurnal (Dr Persediaan / Cr Kas)
 * dalam SATU transaksi database. Pembelian cukup satu harga, yaitu uang yang dibayar
 * ke penjual. Biaya pajak atau perbaikan dicatat lewat Biaya Kendaraan saat dibayar
 * (masuk HPP). Kolom agreed_price dan deduction_notes hanya tersisa untuk data lama.
 */
class PurchaseService
{
    public function __construct(private JournalService $journal) {}

    /**
     * @param array $motor    data motorcycles (frame_number, engine_number, brand, model, year, ...)
     * @param array $purchase supplier_id, purchase_date (Y-m-d), purchase_price (yang dibayar ke penjual),
     *                        payment_method?, notes?, trade_in_sale_id? (motor lama dari tukar tambah:
     *                        tanpa jurnal pembelian, karena sudah masuk jurnal penjualannya)
     */
    public function create(array $motor, array $purchase, ?int $userId = null, ?int $recommendationId = null): Purchase
    {
        $motor['frame_number'] = Motorcycle::normalizeNumber($motor['frame_number'] ?? null);
        $motor['engine_number'] = Motorcycle::normalizeNumber($motor['engine_number'] ?? null);

        if (Motorcycle::where('frame_number', $motor['frame_number'])->exists()) {
            throw new BusinessRuleException("Nomor rangka {$motor['frame_number']} sudah terdaftar.");
        }
        if (Motorcycle::where('engine_number', $motor['engine_number'])->exists()) {
            throw new BusinessRuleException("Nomor mesin {$motor['engine_number']} sudah terdaftar.");
        }
        if (! Money::of($purchase['purchase_price'] ?? 0)->isPositive()) {
            throw new BusinessRuleException('Harga beli harus lebih dari 0.');
        }

        return DB::transaction(function () use ($motor, $purchase, $userId, $recommendationId) {
            $date = $purchase['purchase_date'];

            $motorcycle = Motorcycle::create($motor + [
                'vehicle_code' => DocumentNumber::next(Motorcycle::class, 'vehicle_code', 'PM', $date),
                'status' => Motorcycle::STATUS_TERSEDIA,
            ]);

            $record = Purchase::create([
                'purchase_number' => DocumentNumber::next(Purchase::class, 'purchase_number', 'PB', $date),
                'motorcycle_id' => $motorcycle->id,
                'supplier_id' => $purchase['supplier_id'],
                'trade_in_sale_id' => $purchase['trade_in_sale_id'] ?? null,
                'user_id' => $userId,
                'purchase_date' => $date,
                'purchase_price' => Money::str(Money::of($purchase['purchase_price'])),
                'payment_method' => ! empty($purchase['trade_in_sale_id']) ? 'tukar_tambah' : self::method($purchase),
                'cash_account' => Account::cash($purchase['cash_account'] ?? null),
                'notes' => $purchase['notes'] ?? null,
            ]);

            // Motor tukar tambah tidak dibayar dengan kas: persediaannya dicatat di jurnal penjualan
            if (! $record->trade_in_sale_id) {
                $this->postJournal($record, $motorcycle, $userId);
            }

            // Tautkan hasil DSS beli (yang dibuat sebelum motor tercatat) ke motor baru
            if ($recommendationId) {
                $rec = PriceRecommendation::find($recommendationId);
                if ($rec && $rec->recommendation_type === 'beli') {
                    $rec->update(['motorcycle_id' => $motorcycle->id]);
                    PricePrediction::whereKey($rec->price_prediction_id)->update(['motorcycle_id' => $motorcycle->id]);
                }
            }

            return $record->load('motorcycle');
        });
    }

    /**
     * Ubah data pembelian (penjual, tanggal, harga beli, catatan). Karakteristik motor
     * diubah lewat data motor. Jurnal pembelian dihapus lalu dibuat ulang dengan angka baru.
     */
    public function update(Purchase $record, array $purchase, ?int $userId = null): Purchase
    {
        $motorcycle = $record->motorcycle;
        if ($record->trade_in_sale_id) {
            throw new BusinessRuleException('Pembelian ini berasal dari tukar tambah penjualan '.$record->tradeInSale?->sale_number.'. Nilai tukarnya mengikuti penjualan itu, jadi bila salah, hapus penjualannya lalu catat ulang.');
        }
        if (! $motorcycle->isInShowroom()) {
            throw new BusinessRuleException('Pembelian motor yang sudah terjual tidak bisa diubah karena HPP-nya sudah dipakai di penjualan. Hapus penjualannya terlebih dahulu bila memang salah.');
        }
        if (! Money::of($purchase['purchase_price'] ?? 0)->isPositive()) {
            throw new BusinessRuleException('Harga beli harus lebih dari 0.');
        }

        return DB::transaction(function () use ($record, $purchase, $motorcycle, $userId) {
            $record->update([
                'supplier_id' => $purchase['supplier_id'],
                'purchase_date' => $purchase['purchase_date'],
                'purchase_price' => Money::str(Money::of($purchase['purchase_price'])),
                'agreed_price' => null,
                'deduction_notes' => null,
                'payment_method' => self::method($purchase + ['cash_account' => $record->cash_account]),
                'cash_account' => Account::cash($purchase['cash_account'] ?? $record->cash_account),
                'notes' => $purchase['notes'] ?? null,
            ]);

            $this->journal->deleteForReference(JournalEntry::REF_PURCHASE, $record->id);
            $this->postJournal($record, $motorcycle, $userId);

            return $record->fresh(['motorcycle', 'supplier']);
        });
    }

    /** Metode bayar: stok awal, tunai (Kas), atau transfer (akun bank). */
    private static function method(array $p): string
    {
        if (($p['payment_method'] ?? null) === 'saldo_awal') {
            return 'saldo_awal';
        }

        return Account::cash($p['cash_account'] ?? null) === Account::KAS ? 'tunai' : 'transfer';
    }

    /**
     * Pembelian biasa: Dr Persediaan / Cr Kas atau Bank.
     * Stok awal (motor yang sudah ada sebelum memakai sistem): Dr Persediaan / Cr Modal, tanpa kas keluar.
     */
    private function postJournal(Purchase $record, Motorcycle $motorcycle, ?int $userId): void
    {
        $awal = $record->payment_method === 'saldo_awal';
        $this->journal->post(
            $record->purchase_date->toDateString(),
            ($awal ? 'Stok awal ' : 'Pembelian ')."{$motorcycle->brand} {$motorcycle->model} {$motorcycle->year} ({$motorcycle->frame_number})",
            JournalEntry::REF_PURCHASE,
            $record->id,
            [
                ['account' => Account::PERSEDIAAN, 'debit' => $record->purchase_price],
                ['account' => $awal ? Account::MODAL : $record->cash_account, 'credit' => $record->purchase_price],
            ],
            $userId,
        );
    }

    /** Hapus pembelian beserta data motor dan jurnalnya. Hanya bila motor belum punya transaksi lain. */
    public function delete(Purchase $record, bool $fromSale = false): void
    {
        $motorcycle = $record->motorcycle;
        if ($record->trade_in_sale_id && ! $fromSale) {
            throw new BusinessRuleException('Motor ini masuk lewat tukar tambah penjualan '.$record->tradeInSale?->sale_number.'. Hapus penjualannya bila tukar tambah itu salah input.');
        }
        if ($motorcycle->sale()->exists()) {
            throw new BusinessRuleException('Motor ini sudah terjual. Hapus penjualannya terlebih dahulu.');
        }
        if ($motorcycle->deposits()->exists()) {
            throw new BusinessRuleException('Motor ini punya data uang muka. Hapus uang mukanya terlebih dahulu.');
        }
        if (VehicleCost::where('motorcycle_id', $motorcycle->id)->exists()) {
            throw new BusinessRuleException('Motor ini punya biaya kendaraan. Hapus biayanya terlebih dahulu di menu Biaya Kendaraan.');
        }

        DB::transaction(function () use ($record, $motorcycle) {
            $this->journal->deleteForReference(JournalEntry::REF_PURCHASE, $record->id);
            PriceRecommendation::where('motorcycle_id', $motorcycle->id)->update(['motorcycle_id' => null]);
            PricePrediction::where('motorcycle_id', $motorcycle->id)->update(['motorcycle_id' => null]);
            $record->delete();
            $motorcycle->delete();
        });
    }
}
