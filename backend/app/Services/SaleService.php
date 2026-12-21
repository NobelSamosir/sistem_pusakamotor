<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\CustomerDeposit;
use App\Models\JournalEntry;
use App\Models\Motorcycle;
use App\Models\Sale;
use App\Models\VehicleCost;
use Illuminate\Support\Facades\DB;

/**
 * Penjualan unit, tunai atau kredit lewat leasing.
 *
 * Jurnal pendapatan (satu jurnal, debit bisa lebih dari satu baris):
 *   Dr Kas                        uang yang diterima hari ini
 *   Dr Uang Muka Pelanggan        tanda jadi yang sudah dibayar sebelumnya (jika ada)
 *   Dr Piutang Pembiayaan         sisa harga yang akan dicairkan leasing (kredit)
 *   Dr Persediaan Kendaraan       nilai tukar motor lama pelanggan (tukar tambah, jika ada)
 *      Cr Pendapatan Penjualan Kendaraan   harga jual
 * Bila nilai tukar lebih besar dari sisa yang harus dibayar, showroom membayar selisihnya (Cr Kas).
 * Jurnal HPP: Dr HPP / Cr Persediaan Kendaraan
 */
class SaleService
{
    public function __construct(private JournalService $journal, private HppService $hpp, private PurchaseService $purchases) {}

    /**
     * @param array $data motorcycle_id, customer_id, sale_date, sale_price, sale_type (tunai|kredit),
     *                    leasing_company?, down_payment?, deposit_id?, payment_method?, notes?,
     *                    trade_in? = [motorcycle => data motor lama, value, supplier_id, recommendation_id?]
     */
    public function create(array $data, ?int $userId = null): Sale
    {
        return DB::transaction(function () use ($data, $userId) {
            $motorcycle = Motorcycle::whereKey($data['motorcycle_id'])->lockForUpdate()->firstOrFail();

            if ($motorcycle->sale()->exists() || ! $motorcycle->isInShowroom()) {
                throw new BusinessRuleException("Motor ini tidak bisa dijual (status: {$motorcycle->status}).");
            }

            if (! $motorcycle->purchase()->exists()) {
                throw new BusinessRuleException('Motor belum memiliki data pembelian, HPP tidak bisa dihitung.');
            }

            $salePrice = Money::of($data['sale_price'] ?? 0);
            if (! $salePrice->isPositive()) {
                throw new BusinessRuleException('Harga jual harus lebih dari 0.');
            }

            // Uang muka (tanda jadi) yang masih aktif untuk motor ini
            $deposit = CustomerDeposit::where('motorcycle_id', $motorcycle->id)
                ->where('status', CustomerDeposit::AKTIF)->lockForUpdate()->first();
            if ($deposit && (int) $deposit->customer_id !== (int) $data['customer_id']) {
                throw new BusinessRuleException("Motor ini sudah dipesan pelanggan lain ({$deposit->deposit_number}). Kembalikan atau hanguskan uang mukanya terlebih dahulu.");
            }
            // Uang muka yang dibayar sebelum unitnya ada (motor dicari dulu ke showroom lain)
            if (! $deposit && ! empty($data['deposit_id'])) {
                $deposit = CustomerDeposit::whereKey($data['deposit_id'])->lockForUpdate()->first();
                if (! $deposit || $deposit->status !== CustomerDeposit::AKTIF) {
                    throw new BusinessRuleException('Uang muka yang dipilih sudah tidak aktif.');
                }
                if ($deposit->motorcycle_id && (int) $deposit->motorcycle_id !== (int) $motorcycle->id) {
                    throw new BusinessRuleException("Uang muka {$deposit->deposit_number} terikat ke unit lain.");
                }
                if ((int) $deposit->customer_id !== (int) $data['customer_id']) {
                    throw new BusinessRuleException("Uang muka {$deposit->deposit_number} milik pelanggan lain.");
                }
            }
            $depositAmt = $deposit ? Money::of($deposit->amount) : Money::of(0);

            // Tukar tambah: nilai motor lama pelanggan dipakai sebagai sebagian pembayaran
            $tradeIn = Money::of(0);
            if (! empty($data['trade_in'])) {
                $tradeIn = Money::of($data['trade_in']['value'] ?? 0);
                if (! $tradeIn->isPositive()) {
                    throw new BusinessRuleException('Nilai tukar motor lama harus lebih dari 0.');
                }
            }

            // Tunai atau kredit
            $type = $data['sale_type'] ?? Sale::TUNAI;
            $downPayment = null;
            $financed = Money::of(0);
            if ($type === Sale::KREDIT) {
                if (empty($data['leasing_company'])) {
                    throw new BusinessRuleException('Nama perusahaan pembiayaan (leasing) wajib diisi untuk penjualan kredit.');
                }
                $downPayment = Money::of($data['down_payment'] ?? 0);
                if ($downPayment->isNegative() || $downPayment->isGreaterThanOrEqualTo($salePrice)) {
                    throw new BusinessRuleException('Uang muka (DP) kredit harus lebih dari atau sama dengan 0 dan lebih kecil dari harga jual.');
                }
                if ($downPayment->isLessThan($depositAmt->plus($tradeIn))) {
                    throw new BusinessRuleException($tradeIn->isPositive()
                        ? 'DP kredit lebih kecil dari tanda jadi ditambah nilai tukar motor lama. Nilai tukar dihitung sebagai bagian dari DP.'
                        : 'DP kredit lebih kecil dari tanda jadi yang sudah dibayar pelanggan.');
                }
                $financed = $salePrice->minus($downPayment);
                $cashNow = $downPayment->minus($depositAmt)->minus($tradeIn);
            } else {
                $type = Sale::TUNAI;
                if ($depositAmt->isGreaterThan($salePrice)) {
                    throw new BusinessRuleException('Tanda jadi lebih besar dari harga jual.');
                }
                // Bisa minus bila nilai tukar lebih besar dari sisa harga: showroom membayar selisihnya
                $cashNow = $salePrice->minus($depositAmt)->minus($tradeIn);
            }

            $hpp = $this->hpp->forMotorcycle($motorcycle);
            $grossProfit = $salePrice->minus($hpp);

            $date = $data['sale_date'];
            $sale = Sale::create([
                'sale_number' => DocumentNumber::next(Sale::class, 'sale_number', 'PJ', $date),
                'motorcycle_id' => $motorcycle->id,
                'customer_id' => $data['customer_id'],
                'user_id' => $userId,
                'sale_date' => $date,
                'sale_price' => Money::str($salePrice),
                'hpp_amount' => Money::str($hpp),
                'gross_profit' => Money::str($grossProfit),
                'cash_account' => $cashAccount = Account::cash($data['cash_account'] ?? null),
                'payment_method' => $cashAccount === Account::KAS ? 'tunai' : 'transfer',
                'notes' => $data['notes'] ?? null,
                'sale_type' => $type,
                'leasing_company' => $type === Sale::KREDIT ? $data['leasing_company'] : null,
                'down_payment' => $downPayment ? Money::str($downPayment) : null,
                'financed_amount' => $type === Sale::KREDIT ? Money::str($financed) : null,
                'disbursement_status' => $type === Sale::KREDIT ? 'menunggu' : null,
                'deposit_applied' => Money::str($depositAmt),
                'trade_in_value' => Money::str($tradeIn),
            ]);

            // Motor lama masuk stok sebagai pembelian (tanpa jurnal pembelian sendiri)
            $oldMotor = null;
            if ($tradeIn->isPositive()) {
                $oldMotor = $this->purchases->create($data['trade_in']['motorcycle'], [
                    'supplier_id' => $data['trade_in']['supplier_id'],
                    'purchase_date' => $date,
                    'purchase_price' => Money::str($tradeIn),
                    'trade_in_sale_id' => $sale->id,
                    'notes' => "Tukar tambah dari penjualan {$sale->sale_number}",
                ], $userId, $data['trade_in']['recommendation_id'] ?? null)->motorcycle;
            }

            $motorcycle->update(['status' => Motorcycle::STATUS_TERJUAL]);
            $deposit?->update(['status' => CustomerDeposit::DIPAKAI, 'sale_id' => $sale->id, 'closed_at' => $date, 'motorcycle_id' => $motorcycle->id]);

            $label = "{$motorcycle->brand} {$motorcycle->model} {$motorcycle->year} ({$motorcycle->frame_number})";
            $lines = [];
            if ($cashNow->isPositive()) {
                $lines[] = ['account' => $cashAccount, 'debit' => Money::str($cashNow)];
            }
            if ($oldMotor) {
                $lines[] = ['account' => Account::PERSEDIAAN, 'debit' => Money::str($tradeIn),
                    'memo' => "Tukar tambah {$oldMotor->vehicle_code} {$oldMotor->brand} {$oldMotor->model} {$oldMotor->year}"];
            }
            if ($depositAmt->isPositive()) {
                $lines[] = ['account' => Account::UANG_MUKA, 'debit' => Money::str($depositAmt), 'memo' => $deposit->deposit_number];
            }
            if ($financed->isPositive()) {
                $lines[] = ['account' => Account::PIUTANG_LEASING, 'debit' => Money::str($financed), 'memo' => $data['leasing_company']];
            }
            $lines[] = ['account' => Account::PENDAPATAN, 'credit' => $sale->sale_price];
            if ($cashNow->isNegative()) {
                $lines[] = ['account' => $cashAccount, 'credit' => Money::str($cashNow->negated()), 'memo' => 'Selisih tukar tambah dibayar ke pelanggan'];
            }

            $jenis = $type === Sale::KREDIT ? "kredit ({$data['leasing_company']})" : 'tunai';
            $tt = $oldMotor ? " dengan tukar tambah {$oldMotor->vehicle_code}" : '';
            $this->journal->post($date, "Penjualan {$jenis} {$label}{$tt}",
                JournalEntry::REF_SALE, $sale->id, $lines, $userId);

            $this->journal->post($date, "HPP penjualan {$label}", JournalEntry::REF_SALE, $sale->id, [
                ['account' => Account::HPP, 'debit' => $sale->hpp_amount],
                ['account' => Account::PERSEDIAAN, 'credit' => $sale->hpp_amount],
            ], $userId);

            return $sale;
        });
    }

    /**
     * Hapus (batalkan) penjualan yang salah input: jurnal penjualan, HPP, pencairan, dan
     * komisi leasing dihapus; motor kembali ke stok; uang muka yang terpakai aktif kembali.
     */
    public function delete(Sale $sale): void
    {
        // Motor tukar tambah ikut dihapus, asal belum punya transaksi lain
        $trade = $sale->tradeIn()->with('motorcycle')->first();
        if ($trade) {
            $old = $trade->motorcycle;
            $kode = "Motor tukar tambah {$old->vehicle_code}";
            if ($old->sale()->exists()) {
                throw new BusinessRuleException("{$kode} sudah dijual lagi. Hapus penjualan motor itu terlebih dahulu.");
            }
            if ($old->deposits()->exists()) {
                throw new BusinessRuleException("{$kode} sudah punya uang muka. Hapus uang mukanya terlebih dahulu.");
            }
            if (VehicleCost::where('motorcycle_id', $old->id)->exists()) {
                throw new BusinessRuleException("{$kode} sudah punya biaya kendaraan. Hapus biayanya terlebih dahulu.");
            }
        }

        DB::transaction(function () use ($sale, $trade) {
            foreach ([JournalEntry::REF_SALE, JournalEntry::REF_LEASING_DISBURSEMENT, JournalEntry::REF_LEASING_COMMISSION] as $ref) {
                $this->journal->deleteForReference($ref, $sale->id);
            }
            $deposit = CustomerDeposit::where('sale_id', $sale->id)->first();
            $deposit?->update(['status' => CustomerDeposit::AKTIF, 'sale_id' => null, 'closed_at' => null]);

            Motorcycle::whereKey($sale->motorcycle_id)->update([
                'status' => $deposit ? Motorcycle::STATUS_DIPESAN : Motorcycle::STATUS_TERSEDIA,
            ]);
            if ($trade) {
                $this->purchases->delete($trade, true);
            }
            $sale->delete();
        });
    }
}
