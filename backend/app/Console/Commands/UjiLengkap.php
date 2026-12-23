<?php

namespace App\Console\Commands;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LoginCode;
use App\Models\MasterOption;
use App\Models\OperatingExpense;
use App\Models\Motorcycle;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Models\Supplier;
use App\Models\VehicleCostBatch;
use App\Services\BackupService;
use App\Services\CapitalService;
use App\Services\GeneralJournalService;
use App\Services\PeriodLock;
use App\Services\DocumentServiceService;
use App\Services\DepositService;
use App\Services\Dss\DssRules;
use App\Services\HppService;
use App\Services\LeasingService;
use App\Services\MediaService;
use App\Services\IntegrityCheck;
use App\Services\OtpService;
use App\Mail\KodeOtpMail;
use App\Services\Money;
use App\Services\OperatingExpenseService;
use App\Services\PurchaseService;
use App\Services\ReportService;
use App\Services\SaleService;
use App\Services\SupplyService;
use App\Services\VehicleCostService;
use Illuminate\Console\Command;
use App\Http\Controllers\Api\AuthController;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Uji lengkap transaksi perluasan: kredit leasing (komisi, bonus), uang muka (dengan atau tanpa unit),
 * pembelian dengan potongan, perlengkapan, jasa lain, prive.
 * Memakai tanggal Januari 2099 dan selisih neraca terhadap kondisi awal, jadi aman dijalankan
 * di database yang sudah berisi data. Semua data uji di-rollback.
 */
class UjiLengkap extends Command
{
    protected $signature = 'sia:uji-lengkap';

    protected $description = 'Uji transaksi kredit, uang muka, pembelian, perlengkapan, jasa lain, dan prive (otomatis di-rollback)';

    public function handle(): int
    {
        $hasil = [];
        $ok = 0;
        $fail = 0;
        $cek = function (string $nama, $aktual, $harapan) use (&$hasil, &$ok, &$fail) {
            $lulus = (string) $aktual === (string) $harapan;
            $lulus ? $ok++ : $fail++;
            $hasil[] = [$lulus ? 'LULUS' : 'GAGAL', $nama, (string) $aktual, (string) $harapan];
        };
        $tolak = function (string $nama, callable $f) use (&$hasil, &$ok, &$fail) {
            try {
                $f();
                $fail++;
                $hasil[] = ['GAGAL', $nama, 'diterima', 'ditolak'];
            } catch (BusinessRuleException $e) {
                $ok++;
                $hasil[] = ['LULUS', $nama, 'ditolak', 'ditolak'];
            }
        };
        $S = fn ($c) => app($c);
        $m = fn ($frame, $brand, $model, $year) => ['frame_number' => $frame, 'engine_number' => "E$frame", 'brand' => $brand, 'model' => $model, 'year' => $year,
            'transmission' => 'Otomatis', 'engine_capacity' => '110-125 cc', 'body_type' => 'Scooter', 'mileage' => 12000, 'ownership_status' => 'Ke-1', 'has_bpkb' => true, 'has_stnk' => true];

        $startId = (int) JournalEntry::max('id');
        DB::beginTransaction();

        try {
            // Kondisi awal: data asli showroom tidak boleh memengaruhi hasil uji.
            $bs0 = $S(ReportService::class)->balanceSheet('2099-01-31');
            $st0 = $S(ReportService::class)->stock();
            $sup0 = $S(SupplyService::class)->balance(); // saldo perlengkapan asli showroom
            $dl = fn ($bs, $grp, $key) => Money::str(Money::of($bs[$grp][$key])->minus(Money::of($bs0[$grp][$key])));

            $budi = Supplier::create(['supplier_name' => 'UJI Budi']);
            $maju = Supplier::create(['supplier_name' => 'UJI Showroom Maju']);
            $andi = Customer::create(['customer_name' => 'UJI Andi']); $sari = Customer::create(['customer_name' => 'UJI Sari']); $rina = Customer::create(['customer_name' => 'UJI Rina']);

            $S(CapitalService::class)->deposit('2099-01-01', 100000000);
            // Pembelian cukup satu harga: dibayar ke penjual 15 jt; pajak 500 rb dicatat lewat Biaya Kendaraan
            $tolak('Harga beli nol ditolak', fn() => $S(PurchaseService::class)->create($m('UJIXSALAH1', 'Honda', 'Vario', 2022), ['supplier_id' => $budi->id, 'purchase_date' => '2099-01-02', 'purchase_price' => 0]));
            $pv = $S(PurchaseService::class)->create($m('UJIXVARIO1', 'Honda', 'Vario', 2022), ['supplier_id' => $budi->id, 'purchase_date' => '2099-01-02', 'purchase_price' => 15000000]);
            $vario = $pv->motorcycle;
            $cek('Pembelian: harga beli tersimpan', $pv->purchase_price, '15000000.00');
            $cek('Pembelian: jurnal sebesar yang dibayar', $dl($S(ReportService::class)->balanceSheet('2099-01-02'), 'assets', 'inventory'), '15000000.00');
            // Biaya banyak item dalam satu input: satu kelompok, satu jurnal majemuk
            $tolak('Biaya tanpa item', fn() => $S(VehicleCostService::class)->createBatch(['motorcycle_id' => $vario->id, 'cost_date' => '2099-01-03', 'items' => []]));
            $tolak('Biaya dengan nominal nol', fn() => $S(VehicleCostService::class)->createBatch(['motorcycle_id' => $vario->id, 'cost_date' => '2099-01-03', 'items' => [['cost_category' => 'servis', 'amount' => 0, 'hpp_included' => true]]]));
            $bk = $S(VehicleCostService::class)->createBatch(['motorcycle_id' => $vario->id, 'cost_date' => '2099-01-03', 'items' => [
                ['cost_category' => 'servis', 'description' => 'Servis besar', 'amount' => 600000, 'hpp_included' => true],
                ['cost_category' => 'cat_body', 'description' => 'Cat ulang di bengkel', 'amount' => 300000, 'hpp_included' => true],
                ['cost_category' => 'administrasi', 'description' => 'Pajak tahunan', 'amount' => 450000, 'hpp_included' => true],
            ]]);
            $jbk = fn () => JournalEntry::with('lines')->where('reference_type', JournalEntry::REF_VEHICLE_COST_BATCH)->where('reference_id', $bk->id)->get();
            $cek('Biaya banyak item: satu jurnal', $jbk()->count(), 1);
            $cek('Biaya banyak item: 3 baris debit + 1 baris kredit', $jbk()->first()->lines->count(), 4);
            $S(VehicleCostService::class)->update($bk->items->firstWhere('cost_category', 'administrasi'), ['cost_date' => '2099-01-04', 'cost_category' => 'administrasi', 'description' => 'Pajak tahunan', 'amount' => 500000, 'hpp_included' => true]);
            $cek('Ubah satu item: jurnal kelompok ikut berubah', Money::str(Money::of($jbk()->first()->lines->sum('credit'))), '1400000.00');
            $cek('Ubah satu item: tetap satu jurnal', $jbk()->count(), 1);
            // Perlengkapan metode fisik: beli 10 kaleng cat (Rp100.000/kaleng)
            MasterOption::create(['group' => 'barang_perlengkapan', 'value' => 'uji_cat_semprot', 'label' => 'UJI Cat semprot', 'unit' => 'kaleng', 'is_active' => true]);
            MasterOption::create(['group' => 'barang_perlengkapan', 'value' => 'uji_stok_lama', 'label' => 'UJI Stok lama', 'unit' => 'set', 'is_active' => true]);
            $tolak('Perlengkapan: barang di luar data master', fn() => $S(SupplyService::class)->purchase(['purchase_date' => '2099-01-03', 'item' => 'barang_asing', 'quantity' => 1, 'amount' => 10000]));
            $tolak('Perlengkapan: jumlah nol', fn() => $S(SupplyService::class)->purchase(['purchase_date' => '2099-01-03', 'item' => 'uji_cat_semprot', 'quantity' => 0, 'amount' => 10000]));
            $sp1 = $S(SupplyService::class)->purchase(['purchase_date' => '2099-01-03', 'item' => 'uji_cat_semprot', 'quantity' => 10, 'vendor' => 'Toko Jaya', 'amount' => 1000000]);
            $cek('Perlengkapan: satuan mengikuti data master', $sp1->unit, 'kaleng');
            $cek('Perlengkapan: saldo bertambah', Money::str($S(SupplyService::class)->balance()->minus($sup0)), '1000000.00');
            // Pemakaian hanya dicatat jumlahnya: tanpa jurnal dan tidak masuk HPP
            $jSebelum = JournalEntry::count();
            $S(SupplyService::class)->recordUsage(['usage_date' => '2099-01-04', 'item' => 'uji_cat_semprot', 'quantity' => 3, 'motorcycle_id' => $vario->id, 'notes' => 'Cat ulang spakbor']);
            $tolak('Pemakaian jumlah nol', fn() => $S(SupplyService::class)->recordUsage(['usage_date' => '2099-01-04', 'item' => 'uji_cat_semprot', 'quantity' => 0]));
            $cek('Pemakaian: tanpa jurnal', JournalEntry::count() - $jSebelum, 0);
            $cek('Pemakaian: saldo perlengkapan tetap', Money::str($S(SupplyService::class)->balance()->minus($sup0)), '1000000.00');
            $cek('HPP Vario (beli+servis+cat+pajak)', (string)$S(HppService::class)->forMotorcycle($vario->fresh()), '16400000.00');
            $beat = $S(PurchaseService::class)->create($m('UJIXBEAT1', 'Honda', 'Beat', 2020), ['supplier_id' => $budi->id, 'purchase_date' => '2099-01-05', 'purchase_price' => 10000000])->motorcycle;
            // Hapus item terakhir dalam kelompok: kelompok dan jurnalnya ikut terhapus
            $bb = $S(VehicleCostService::class)->createBatch(['motorcycle_id' => $beat->id, 'cost_date' => '2099-01-05', 'items' => [['cost_category' => 'servis', 'amount' => 200000, 'hpp_included' => true]]]);
            $cek('HPP Beat setelah biaya', (string)$S(HppService::class)->forMotorcycle($beat->fresh()), '10200000.00');
            $S(VehicleCostService::class)->delete($bb->items->first());
            $cek('Hapus item terakhir: kelompok terhapus', var_export(VehicleCostBatch::find($bb->id), true), 'NULL');
            $cek('Hapus item terakhir: jurnal terhapus', JournalEntry::where('reference_type', JournalEntry::REF_VEHICLE_COST_BATCH)->where('reference_id', $bb->id)->count(), 0);
            $cek('HPP Beat kembali', (string)$S(HppService::class)->forMotorcycle($beat->fresh()), '10000000.00');

            // Uang muka Andi untuk Vario
            $umAndi = $S(DepositService::class)->create(['motorcycle_id' => $vario->id, 'customer_id' => $andi->id, 'deposit_date' => '2099-01-06', 'amount' => 1000000]);
            $cek('Status Vario setelah uang muka', $vario->fresh()->status, 'dipesan');
            $tolak('Uang muka kedua untuk motor yang sama', fn() => $S(DepositService::class)->create(['motorcycle_id' => $vario->id, 'customer_id' => $sari->id, 'deposit_date' => '2099-01-06', 'amount' => 500000]));
            $tolak('Jual motor yang dipesan Andi ke Sari', fn() => $S(SaleService::class)->create(['motorcycle_id' => $vario->id, 'customer_id' => $sari->id, 'sale_date' => '2099-01-07', 'sale_price' => 18500000]));
            $tolak('Kredit tanpa nama leasing', fn() => $S(SaleService::class)->create(['motorcycle_id' => $vario->id, 'customer_id' => $andi->id, 'sale_date' => '2099-01-07', 'sale_price' => 18500000, 'sale_type' => 'kredit', 'down_payment' => 3500000]));
            $tolak('DP kredit lebih kecil dari tanda jadi', fn() => $S(SaleService::class)->create(['motorcycle_id' => $vario->id, 'customer_id' => $andi->id, 'sale_date' => '2099-01-07', 'sale_price' => 18500000, 'sale_type' => 'kredit', 'leasing_company' => 'Adira Finance', 'down_payment' => 500000]));

            // Jual Vario kredit ke Andi lewat Adira
            $sv = $S(SaleService::class)->create(['motorcycle_id' => $vario->id, 'customer_id' => $andi->id, 'sale_date' => '2099-01-08', 'sale_price' => 18500000,
              'sale_type' => 'kredit', 'leasing_company' => 'Adira Finance', 'down_payment' => 3500000]);
            $cek('Kredit: dibiayai leasing', $sv->financed_amount, '15000000.00');
            $cek('Kredit: tanda jadi terpakai', $sv->deposit_applied, '1000000.00');
            $cek('Kredit: status pencairan', $sv->disbursement_status, 'menunggu');
            $cek('Kredit: laba kotor', $sv->gross_profit, '2100000.00');
            $cek('Uang muka Andi jadi dipakai', $umAndi->fresh()->status, 'dipakai');
            $bsMid = $S(ReportService::class)->balanceSheet('2099-01-08');
            $cek('Neraca tgl 8: piutang leasing', $dl($bsMid, 'assets', 'leasing_receivable'), '15000000.00');
            $cek('Neraca tgl 8 seimbang', var_export($bsMid['is_balanced'], true), 'true');
            // Dana cair bersama komisi (nominal diisi bebas)
            $S(LeasingService::class)->disburse($sv, '2099-01-11', null, 750000);
            $cek('Komisi tercatat saat pencairan', $sv->fresh()->leasing_commission, '750000.00');
            $tolak('Pencairan dua kali', fn() => $S(LeasingService::class)->disburse($sv->fresh(), '2099-01-12'));
            $tolak('Komisi dua kali', fn() => $S(LeasingService::class)->recordCommission($sv->fresh(), '2099-01-12', 100000));
            $tolak('Bonus nol', fn() => $S(DocumentServiceService::class)->create(['service_date' => '2099-01-20', 'service_type' => 'bonus_leasing', 'amount_received' => 0, 'amount_paid' => 0]));
            $S(DocumentServiceService::class)->create(['service_date' => '2099-01-20', 'service_type' => 'bonus_leasing', 'description' => 'Adira Finance target 2026', 'amount_received' => 1000000, 'amount_paid' => 0]);

            // Uang muka sebelum unit ada: Sari pesan PCX, unit dibeli dari showroom lain
            $tolak('Uang muka tanpa unit dan tanpa keterangan', fn() => $S(DepositService::class)->create(['customer_id' => $sari->id, 'deposit_date' => '2099-01-12', 'amount' => 2000000]));
            $umSari = $S(DepositService::class)->create(['customer_id' => $sari->id, 'unit_description' => 'Honda PCX 2021 hitam', 'deposit_date' => '2099-01-12', 'amount' => 2000000]);
            $cek('Uang muka tanpa unit: motor kosong', var_export($umSari->motorcycle_id, true), 'NULL');
            $pcx = $S(PurchaseService::class)->create($m('UJIXPCX1', 'Honda', 'PCX', 2021), ['supplier_id' => $maju->id, 'purchase_date' => '2099-01-13', 'purchase_price' => 25000000])->motorcycle;
            $tolak('Uang muka Sari dipakai pelanggan lain', fn() => $S(SaleService::class)->create(['motorcycle_id' => $pcx->id, 'customer_id' => $rina->id, 'sale_date' => '2099-01-14', 'sale_price' => 28000000, 'deposit_id' => $umSari->id]));
            $sp = $S(SaleService::class)->create(['motorcycle_id' => $pcx->id, 'customer_id' => $sari->id, 'sale_date' => '2099-01-14', 'sale_price' => 28000000, 'deposit_id' => $umSari->id]);
            $cek('PCX: uang muka terpakai', $sp->deposit_applied, '2000000.00');
            $cek('PCX: laba kotor', $sp->gross_profit, '3000000.00');
            $cek('Uang muka Sari terkait ke PCX', $umSari->fresh()->motorcycle_id, $pcx->id);

            // Uang muka Rina untuk Beat lalu hangus; uang muka Andi tanpa unit lalu dikembalikan
            $umRina = $S(DepositService::class)->create(['motorcycle_id' => $beat->id, 'customer_id' => $rina->id, 'deposit_date' => '2099-01-14', 'amount' => 500000]);
            $S(DepositService::class)->forfeit($umRina, '2099-01-20');
            $cek('Beat kembali tersedia setelah uang muka hangus', $beat->fresh()->status, 'tersedia');
            $tolak('Hanguskan uang muka dua kali', fn() => $S(DepositService::class)->forfeit($umRina->fresh(), '2099-01-20'));
            $umAndi2 = $S(DepositService::class)->create(['customer_id' => $andi->id, 'unit_description' => 'Yamaha NMAX', 'deposit_date' => '2099-01-15', 'amount' => 300000]);
            $S(DepositService::class)->refund($umAndi2, '2099-01-16');
            $cek('Uang muka tanpa unit dikembalikan', $umAndi2->fresh()->status, 'dikembalikan');

            // Pengantaran pinjaman ke bank: hanya komisi
            $jp = $S(DocumentServiceService::class)->create(['service_date' => '2099-01-18', 'service_type' => 'pengantaran_pinjaman', 'description' => 'Dana tunai BPKB Adira', 'amount_received' => 400000, 'amount_paid' => 0]);
            $cek('Pengantaran pinjaman: komisi', $jp->fee, '400000.00');

            // Prive, beban, perlengkapan umum
            $tolak('Prive melebihi kas', fn() => $S(CapitalService::class)->withdraw('2099-01-21', 999999999999));
            $S(CapitalService::class)->withdraw('2099-01-21', 2000000, 'Keperluan rumah');
            $S(OperatingExpenseService::class)->create(['expense_date' => '2099-01-22', 'category' => 'listrik', 'amount' => 300000]);
            $S(OperatingExpenseService::class)->create(['expense_date' => '2099-01-22', 'category' => 'lainnya', 'description' => 'Kain lap dan sabun', 'amount' => 100000, 'source' => 'perlengkapan']);
            $cek('Beban tidak lagi memakai stok perlengkapan', OperatingExpense::latest('id')->first()->source, 'kas');
            $cek('Beban: saldo perlengkapan tetap', Money::str($S(SupplyService::class)->balance()->minus($sup0)), '1000000.00');

            // Hitung fisik akhir bulan: catatan sisa 7 kaleng, fisik tinggal 6 kaleng (nilai 600 rb)
            $est = collect($S(SupplyService::class)->estimates('2099-01-30'))->firstWhere('item', 'uji_cat_semprot');
            $cek('Hitung fisik: rincian awal + beli - pakai', "{$est['opening_quantity']} + {$est['purchased_quantity']} - {$est['used_quantity']}", '0.00 + 10.00 - 3.00');
            $cek('Hitung fisik: perkiraan sisa menurut catatan', $est['estimated_quantity'], '7.00');
            $cek('Hitung fisik: harga satuan terakhir', $est['unit_price'], '100000.00');
            $tolak('Hitung fisik: nilai sisa melebihi saldo buku', fn() => $S(SupplyService::class)->count(['count_date' => '2099-01-30', 'items' => [
                ['item' => 'uji_cat_semprot', 'quantity' => 6], ['item' => 'uji_stok_lama', 'quantity' => 1, 'value' => Money::str($sup0->plus(Money::of(500000)))]]]));
            // Saldo perlengkapan lama milik showroom dianggap masih utuh supaya hasil uji tidak bergantung data asli
            $hf = $S(SupplyService::class)->count(['count_date' => '2099-01-30', 'items' => [
                ['item' => 'uji_cat_semprot', 'quantity' => 6], ['item' => 'uji_stok_lama', 'quantity' => 1, 'value' => Money::str($sup0)]]]);
            $cek('Hitung fisik: nilai sisa 6 x 100 rb (+ stok lama)', Money::str(Money::of($hf->counted_value)->minus($sup0)), '600000.00');
            $cek('Hitung fisik: beban perlengkapan', $hf->expense_amount, '400000.00');
            $jhf = JournalEntry::with('lines.account')->where('reference_type', JournalEntry::REF_SUPPLY_COUNT)->where('reference_id', $hf->id)->first();
            $cek('Hitung fisik: jurnal Dr Beban Perlengkapan', $jhf->lines->firstWhere('debit', '>', 0)->account->account_code, Account::BEBAN_PERLENGKAPAN);
            $cek('Hitung fisik: jurnal Cr Perlengkapan', $jhf->lines->firstWhere('credit', '>', 0)->account->account_code, Account::PERLENGKAPAN);
            $tolak('Hitung fisik dua kali dalam sebulan', fn() => $S(SupplyService::class)->count(['count_date' => '2099-01-31', 'items' => [['item' => 'uji_cat_semprot', 'quantity' => 6]]]));
            $tolak('Pembelian perlengkapan di bulan yang sudah dihitung', fn() => $S(SupplyService::class)->purchase(['purchase_date' => '2099-01-25', 'item' => 'uji_cat_semprot', 'quantity' => 1, 'amount' => 100000]));
            $tolak('Hapus pembelian di bulan yang sudah dihitung', fn() => $S(SupplyService::class)->delete($sp1->fresh()));

            // ===== Laporan akhir bulan
            $R = $S(ReportService::class);
            $is = $R->incomeStatement('2099-01-01', '2099-01-30');
            $cek('LR pendapatan penjualan', $is['revenue'], '46500000.00');
            $cek('LR HPP', $is['cogs'], '41400000.00');
            $cek('LR komisi leasing', $is['other_income']['leasing_commission'], '750000.00');
            $cek('LR pendapatan lain (hangus + pinjaman + bonus)', $is['other_income']['other'], '1900000.00');
            $cek('LR total beban (operasional 400 rb + perlengkapan 400 rb)', $is['operating_expense'], '800000.00');
            $cek('LR beban perlengkapan dari hitung fisik', collect($is['expense_accounts'])->firstWhere('code', Account::BEBAN_PERLENGKAPAN)['amount'] ?? '-', '400000.00');
            $cek('LR rincian Beban Operasional = akun 6101', Money::str(collect($is['operating_expense_detail'])->reduce(fn ($t, $d) => $t->plus(Money::of($d['amount'])), Money::of(0))), collect($is['expense_accounts'])->firstWhere('code', Account::BEBAN_OPERASIONAL)['amount'] ?? '-');
            $cek('LR laba bersih', $is['net_profit'], '6950000.00');
            $bs = $R->balanceSheet('2099-01-30');
            $cek('Neraca kas', $dl($bs, 'assets', 'cash'), '94350000.00');
            $cek('Neraca piutang leasing', $dl($bs, 'assets', 'leasing_receivable'), '0.00');
            $cek('Neraca persediaan (Beat)', $dl($bs, 'assets', 'inventory'), '10000000.00');
            $cek('Neraca perlengkapan = nilai sisa fisik', $dl($bs, 'assets', 'supplies'), '600000.00');
            $cek('Neraca total aset', $dl($bs, 'assets', 'total'), '104950000.00');
            $cek('Neraca kewajiban', $dl($bs, 'liabilities', 'total'), '0.00');
            $cek('Neraca prive', $dl($bs, 'equity', 'prive'), '2000000.00');
            $cek('Neraca total ekuitas', $dl($bs, 'equity', 'total'), '104950000.00');
            $cek('Neraca seimbang', var_export($bs['is_balanced'], true), 'true');
            $cek('Neraca: laba periode berjalan = laba bersih laba rugi', $bs['equity']['current_profit'], $is['net_profit']);
            $ec = $R->equityChanges('2099-01-01', '2099-01-30');
            $cek('Perubahan modal: setoran modal', $ec['capital_contributions'], '100000000.00');
            $cek('Perubahan modal: laba bersih = laba rugi', $ec['net_profit'], $is['net_profit']);
            $cek('Perubahan modal: prive', $ec['prive'], '2000000.00');
            $cek('Perubahan modal: modal akhir = ekuitas neraca', var_export($ec['matches_balance_sheet'], true), 'true');
            $cf = $R->cashFlow('2099-01-01', '2099-01-30');
            $cek('AK penerimaan penjualan', $cf['operating']['sales_receipts'], '28500000.00');
            $cek('AK pencairan leasing', $cf['operating']['leasing_disbursements'], '15000000.00');
            $cek('AK komisi leasing', $cf['operating']['leasing_commissions'], '750000.00');
            $cek('AK uang muka', $cf['operating']['customer_deposits'], '3500000.00');
            $cek('AK pendapatan lain (jasa, bonus)', $cf['operating']['document_services'], '1400000.00');
            $cek('AK perlengkapan', $cf['operating']['supply_purchases'], '-1000000.00');
            $cek('AK operasi bersih', $cf['operating']['net'], '-3650000.00');
            $cek('AK prive', $cf['financing']['owner_withdrawals'], '-2000000.00');
            $cek('AK kas akhir = neraca', $cf['closing_cash'], $bs['assets']['cash_and_bank']);
            $st = $R->stock();
            $cek('Stok milik showroom (tambahan)', $st['total_units'] - $st0['total_units'], 1);
            $ps = $R->purchasesSales('2099-01-01', '2099-01-30');
            $cek('Laporan jual: 2 penjualan', $ps['totals']['sale_count'], 2);
            $cek('Laporan beli: harga beli', collect($ps['purchases'])->firstWhere('frame_number', 'UJIXVARIO1')->purchase_price, '15000000.00');
            // Kode rekening tambahan dari menu Pengaturan: kategori Gaji diarahkan ke akun baru
            Account::create(['account_code' => '6190', 'account_name' => 'UJI Beban Gaji', 'account_type' => 'beban', 'normal_balance' => 'debit', 'is_active' => true]);
            MasterOption::where('group', 'kategori_beban')->where('value', 'gaji')->update(['account_code' => '6190']);
            $S(OperatingExpenseService::class)->create(['expense_date' => '2099-02-02', 'category' => 'gaji', 'amount' => 1500000]);
            $isG = $R->incomeStatement('2099-02-01', '2099-02-28');
            $cek('Akun tambahan: muncul di laba rugi', collect($isG['expense_accounts'])->firstWhere('code', '6190')['amount'] ?? '-', '1500000.00');
            $cek('Akun tambahan: ikut total beban', $isG['operating_expense'], '1500000.00');
            $bsG = $R->balanceSheet('2099-02-28', '2099-02-01');
            $cek('Akun tambahan: neraca tetap seimbang', var_export($bsG['is_balanced'], true), 'true');
            $cek('Akun tambahan: laba berjalan = laba bersih', $bsG['equity']['current_profit'], $isG['net_profit']);
            $cek('Akun tambahan: modal akhir = neraca', var_export($R->equityChanges('2099-02-01', '2099-02-28')['matches_balance_sheet'], true), 'true');

            // Aturan DSS: untung dihitung dari modal, prediksi kurang andal menjadi "Perlu cek manual"
            $ra = DssRules::purchase('17437597', '0.15', '500000', null, '500000');
            $cek('DSS beli tanpa harga penawaran: status', $ra['decision_status'], DssRules::ACUAN_BELI);
            $cek('DSS beli tanpa harga penawaran: harga maksimal', $ra['max_purchase_price'], '15163127.82');
            $cek('DSS beli tanpa harga penawaran: tanpa rekomendasi', var_export($ra['recommended_price'], true), 'NULL');
            $rj = DssRules::sale('17437597', '22373575', '18000000', '0.15');
            $cek('DSS jual: untung dari modal sama dengan PL', $rj['expected_margin'], '0.1500');
            $cek('DSS: prediksi di atas Rp50 juta perlu cek manual', var_export(DssRules::needsManualCheck([['kode' => 'segmen_harga_tinggi']]), true), 'true');
            $cek('DSS: kategori baru perlu cek manual', var_export(DssRules::needsManualCheck([['kode' => 'kategori_baru:model']]), true), 'true');
            $cek('DSS: prediksi di bawah Rp10 juta tetap otomatis', var_export(DssRules::needsManualCheck([['kode' => 'segmen_harga_rendah']]), true), 'false');
            $rm = DssRules::manualCheck(DssRules::purchase('58544318', '0.15', '1000000', '70000000'));
            $cek('DSS: status menjadi Perlu cek manual', $rm['decision_status'], DssRules::PERLU_CEK_MANUAL);
            $cek('DSS: hitungan otomatis tetap disimpan', $rm['automatic_status'], DssRules::TIDAK_DISARANKAN);

            // Batas harga Perlu cek manual (Rp50 juta)
            $cek('DSS: prediksi 70 jt (di atas 50 jt) perlu cek manual', var_export(DssRules::needsManualCheck([], '70000000', DssRules::MANUAL_CHECK_ABOVE), true), 'true');
            $cek('DSS: prediksi 45 jt (di bawah 50 jt) tetap otomatis', var_export(DssRules::needsManualCheck([], '45000000', DssRules::MANUAL_CHECK_ABOVE), true), 'false');
            $cek('DSS: merek/model baru tetap cek manual walau di bawah batas', var_export(DssRules::needsManualCheck([['kode' => 'kategori_baru:model']], '10000000', DssRules::MANUAL_CHECK_ABOVE), true), 'true');

            $cek('DSS: motor lebih tua dari data latih perlu cek manual', var_export(DssRules::needsManualCheck([['kode' => 'kategori_baru:year']], '5000000', DssRules::MANUAL_CHECK_ABOVE), true), 'true');

            // Profil showroom
            Setting::put('showroom_address', 'Jl. Uji No. 1');
            Setting::put('showroom_phone', '0812-0000-0000');
            $cek('Profil showroom: alamat dan telepon tersimpan', Setting::profile()['showroom_address'].' | '.Setting::profile()['showroom_phone'], 'Jl. Uji No. 1 | 0812-0000-0000');

            // Foto motor (disimpan di disk uji, bukan folder asli)
            Storage::fake('local');
            $png = tempnam(sys_get_temp_dir(), 'uji');
            file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
            $vf = $S(MediaService::class)->saveMotorPhoto($vario->fresh(), new UploadedFile($png, 'vario.png', 'image/png', null, true));
            $cek('Foto motor: nama file mengikuti kode motor', str_starts_with(basename($vf->photo_path), $vario->vehicle_code.'-') ? 'ya' : 'tidak', 'ya');
            $cek('Foto motor: file tersimpan', Storage::disk('local')->exists($vf->photo_path) ? 'ya' : 'tidak', 'ya');
            $cek('Foto motor: alamat gambar tersedia', str_starts_with((string) $vf->photo_url, '/api/media/motor/'.$vario->id) ? 'ya' : 'tidak', 'ya');
            $lama = $vf->photo_path;
            $S(MediaService::class)->deleteMotorPhoto($vf);
            $cek('Foto motor: dihapus beserta filenya', var_export($vf->fresh()->photo_url, true).' | '.(Storage::disk('local')->exists($lama) ? 'ada' : 'hilang'), 'NULL | hilang');

            // Ganti kata sandi (akun uji, ikut dibatalkan di akhir)
            $u = User::create(['role_id' => User::query()->value('role_id'), 'name' => 'UJI Pemilik', 'email' => 'uji-sandi@pusakamotor.test', 'password' => Hash::make('sandilama123'), 'is_active' => true]);
            $ganti = function (array $isi) use ($u) {
                $req = Request::create('/api/me/password', 'PUT', $isi);
                $req->setUserResolver(fn () => $u);
                try {
                    app(AuthController::class)->changePassword($req);

                    return 'diterima';
                } catch (ValidationException $e) {
                    return 'ditolak';
                }
            };
            $cek('Kata sandi: lama salah ditolak', $ganti(['current_password' => 'salah123', 'password' => 'sandibaru123', 'password_confirmation' => 'sandibaru123']), 'ditolak');
            $cek('Kata sandi: kurang dari 8 karakter ditolak', $ganti(['current_password' => 'sandilama123', 'password' => 'pendek', 'password_confirmation' => 'pendek']), 'ditolak');
            $cek('Kata sandi: ulangan tidak sama ditolak', $ganti(['current_password' => 'sandilama123', 'password' => 'sandibaru123', 'password_confirmation' => 'sandibaru999']), 'ditolak');
            $cek('Kata sandi: berhasil diganti', $ganti(['current_password' => 'sandilama123', 'password' => 'sandibaru123', 'password_confirmation' => 'sandibaru123']), 'diterima');
            $cek('Kata sandi: sandi baru bisa dipakai', Hash::check('sandibaru123', $u->fresh()->password) ? 'ya' : 'tidak', 'ya');

            // OTP lewat email dan lupa kata sandi (email tidak benar-benar dikirim)
            Mail::fake();
            $kode = fn () => Mail::sent(KodeOtpMail::class)->last()?->code;
            $auth = function (string $aksi, array $isi, ?User $siapa = null) {
                $req = Request::create('/api/uji', 'POST', $isi);
                $req->setUserResolver(fn () => $siapa);
                try {
                    $res = app(AuthController::class)->{$aksi}($req, ...(in_array($aksi, ['updateMe', 'toggleOtp', 'changePassword'], true) ? [] : [app(OtpService::class)]));

                    return ['diterima', $res->getData(true)];
                } catch (ValidationException|BusinessRuleException $e) {
                    return ['ditolak', $e->getMessage()];
                }
            };
            $cek('OTP: daftar email dengan kata sandi salah ditolak', $auth('requestEmailCode', ['email' => 'uji-otp@contoh.test', 'current_password' => 'salah123'], $u)[0], 'ditolak');
            $cek('OTP: kode verifikasi dikirim ke email baru', $auth('requestEmailCode', ['email' => 'uji-otp@contoh.test', 'current_password' => 'sandibaru123'], $u)[0].' ke '.Mail::sent(KodeOtpMail::class)->last()?->to[0]['address'], 'diterima ke uji-otp@contoh.test');
            $cek('OTP: kode disimpan dalam bentuk hash', LoginCode::where('user_id', $u->id)->latest('id')->value('code_hash') !== $kode() ? 'ya' : 'tidak', 'ya');
            $cek('OTP: minta kode lagi sebelum 60 detik ditolak', $auth('requestEmailCode', ['email' => 'uji-otp@contoh.test', 'current_password' => 'sandibaru123'], $u)[0], 'ditolak');
            $cek('OTP: kode verifikasi email salah ditolak', $auth('verifyEmail', ['email' => 'uji-otp@contoh.test', 'code' => $kode() === '000000' ? '111111' : '000000'], $u)[0], 'ditolak');
            $auth('verifyEmail', ['email' => 'uji-otp@contoh.test', 'code' => $kode()], $u);
            $u->refresh();
            $cek('OTP: email terverifikasi dan OTP aktif', $u->email.' | '.var_export($u->login_otp, true), 'uji-otp@contoh.test | true');

            $l1 = $auth('login', ['email' => 'uji-otp@contoh.test', 'password' => 'sandibaru123']);
            $cek('OTP login: kata sandi benar belum dapat token, diminta kode', isset($l1[1]['token']) ? 'dapat token' : ($l1[1]['otp_required'] ?? false ? 'diminta kode' : 'lain'), 'diminta kode');
            $cek('OTP login: email disamarkan', $l1[1]['email'] ?? '-', 'uj***@contoh.test');
            $cek('OTP login: kode salah ditolak', $auth('verifyLoginOtp', ['challenge' => $l1[1]['challenge'], 'code' => $kode() === '000000' ? '111111' : '000000'])[0], 'ditolak');
            $l2 = $auth('verifyLoginOtp', ['challenge' => $l1[1]['challenge'], 'code' => $kode()]);
            $cek('OTP login: kode benar mendapat token', isset($l2[1]['token']) ? 'dapat token' : 'tidak', 'dapat token');
            $cek('OTP login: token berlaku 12 jam', (string) round(now()->diffInMinutes($u->tokens()->latest('id')->first()->expires_at) / 60), '12');
            $cek('OTP login: kode yang sama tidak bisa dipakai lagi', $auth('verifyLoginOtp', ['challenge' => $l1[1]['challenge'], 'code' => $kode()])[0], 'ditolak');
            $l3 = $auth('login', ['email' => 'uji-otp@contoh.test', 'password' => 'sandibaru123']);
            LoginCode::where('user_id', $u->id)->where('purpose', 'login')->whereNull('used_at')->update(['expires_at' => now()->subMinute()]);
            $cek('OTP login: kode kedaluwarsa ditolak', $auth('verifyLoginOtp', ['challenge' => $l3[1]['challenge'], 'code' => $kode()])[0], 'ditolak');
            $l4 = $auth('login', ['email' => 'uji-otp@contoh.test', 'password' => 'sandibaru123']);
            $benar = $kode();
            foreach (range(1, 5) as $_) {
                $auth('verifyLoginOtp', ['challenge' => $l4[1]['challenge'], 'code' => $benar === '000000' ? '111111' : '000000']);
            }
            $cek('OTP login: setelah 5 kali salah, kode benar pun ditolak', $auth('verifyLoginOtp', ['challenge' => $l4[1]['challenge'], 'code' => $benar])[0], 'ditolak');
            $cek('OTP: mematikan OTP tanpa kata sandi benar ditolak', $auth('toggleOtp', ['enabled' => false, 'current_password' => 'salah123'], $u)[0], 'ditolak');

            // Lupa kata sandi
            $jumlahEmail = Mail::sent(KodeOtpMail::class)->count();
            $f0 = $auth('forgotPassword', ['email' => 'tidak-ada@contoh.test']);
            $cek('Lupa sandi: email tidak terdaftar tetap dijawab sama, tanpa email', $f0[0].' | '.(Mail::sent(KodeOtpMail::class)->count() - $jumlahEmail), 'diterima | 0');
            $f1 = $auth('forgotPassword', ['email' => 'uji-otp@contoh.test']);
            $cek('Lupa sandi: jawaban sama untuk email terdaftar', $f1[1]['message'] === $f0[1]['message'] ? 'sama' : 'beda', 'sama');
            $cek('Lupa sandi: kode dikirim ke email akun', Mail::sent(KodeOtpMail::class)->last()?->purpose, 'reset');
            $cek('Lupa sandi: kode salah ditolak', $auth('resetPassword', ['email' => 'uji-otp@contoh.test', 'code' => $kode() === '000000' ? '111111' : '000000', 'password' => 'SandiReset2026', 'password_confirmation' => 'SandiReset2026'])[0], 'ditolak');
            $cek('Lupa sandi: kode benar dan sandi baru disimpan', $auth('resetPassword', ['email' => 'uji-otp@contoh.test', 'code' => $kode(), 'password' => 'SandiReset2026', 'password_confirmation' => 'SandiReset2026'])[0], 'diterima');
            $cek('Lupa sandi: masuk dengan sandi baru, semua sesi lama keluar', (Hash::check('SandiReset2026', $u->fresh()->password) ? 'sandi baru' : 'sandi lama').' | sesi '.$u->tokens()->count(), 'sandi baru | sesi 0');

            // Tukar tambah (Maret 2099): motor A dijual 20 jt, motor lama pelanggan dinilai 8 jt, tambah tunai 12 jt
            $ttA = $S(PurchaseService::class)->create($m('UJITTA1', 'Honda', 'Scoopy', 2022), ['supplier_id' => $budi->id, 'purchase_date' => '2099-03-01', 'purchase_price' => 15000000])->motorcycle;
            $lama = $m('UJITTLAMA1', 'Honda', 'Beat', 2018);
            $baris = function (Sale $s) {
                $e = JournalEntry::with('lines.account')->where('reference_type', JournalEntry::REF_SALE)->where('reference_id', $s->id)->orderBy('id')->first();
                return $e->lines->map(fn ($l) => $l->account->account_code.(Money::of($l->debit)->isPositive() ? ' D ' : ' K ').Money::str(Money::of($l->debit)->plus(Money::of($l->credit))))->sort()->implode(', ');
            };
            $tolak('Tukar tambah: nilai tukar nol', fn() => $S(SaleService::class)->create(['motorcycle_id' => $ttA->id, 'customer_id' => $rina->id, 'sale_date' => '2099-03-02', 'sale_price' => 20000000,
                'trade_in' => ['motorcycle' => $lama, 'value' => 0, 'supplier_id' => $budi->id]]));
            $tolak('Tukar tambah kredit: DP lebih kecil dari nilai tukar', fn() => $S(SaleService::class)->create(['motorcycle_id' => $ttA->id, 'customer_id' => $rina->id, 'sale_date' => '2099-03-02', 'sale_price' => 20000000,
                'sale_type' => 'kredit', 'leasing_company' => 'Adira Finance', 'down_payment' => 5000000, 'trade_in' => ['motorcycle' => $lama, 'value' => 8000000, 'supplier_id' => $budi->id]]));
            $rinaJual = Supplier::create(['supplier_name' => 'UJI Rina']);
            $tt1 = $S(SaleService::class)->create(['motorcycle_id' => $ttA->id, 'customer_id' => $rina->id, 'sale_date' => '2099-03-02', 'sale_price' => 20000000,
                'trade_in' => ['motorcycle' => $lama, 'value' => 8000000, 'supplier_id' => $rinaJual->id]]);
            $pLama = $tt1->tradeIn()->with('motorcycle')->first();
            $cek('Tukar tambah: nilai tukar tersimpan di penjualan', $tt1->trade_in_value, '8000000.00');
            $cek('Tukar tambah: motor lama masuk stok dengan kode PM', ($pLama && str_starts_with($pLama->motorcycle->vehicle_code, 'PM-') ? 'ya' : 'tidak').' | '.$pLama?->motorcycle->status, 'ya | '.Motorcycle::STATUS_TERSEDIA);
            $cek('Tukar tambah: pembelian motor lama tercatat "tukar_tambah" seharga nilai tukar', $pLama?->payment_method.' | '.$pLama?->purchase_price, 'tukar_tambah | 8000000.00');
            $cek('Tukar tambah: motor lama tanpa jurnal pembelian sendiri', JournalEntry::where('reference_type', JournalEntry::REF_PURCHASE)->where('reference_id', $pLama->id)->count(), 0);
            $cek('Tukar tambah: jurnal penjualan Kas 12 jt + Persediaan 8 jt = Pendapatan 20 jt', $baris($tt1), '1101 D 12000000.00, 1201 D 8000000.00, 4101 K 20000000.00');
            $cek('Tukar tambah: HPP motor lama = nilai tukar', (string) $S(HppService::class)->forMotorcycle($pLama->motorcycle), '8000000.00');
            $cek('Tukar tambah: arus kas Maret hanya uang tunai 12 jt', $S(ReportService::class)->cashFlow('2099-03-01', '2099-03-31')['operating']['sales_receipts'], '12000000.00');
            $cek('Tukar tambah: tidak ada masalah jurnal pembelian', collect($S(IntegrityCheck::class)->problems())->where('jenis', 'Pembelian')->count(), 0);
            $tolak('Tukar tambah: pembelian motor lama tidak bisa diubah langsung', fn() => $S(PurchaseService::class)->update($pLama->fresh(), ['supplier_id' => $rinaJual->id, 'purchase_date' => '2099-03-02', 'purchase_price' => 9000000]));
            $tolak('Tukar tambah: pembelian motor lama tidak bisa dihapus langsung', fn() => $S(PurchaseService::class)->delete($pLama->fresh()));
            $bLama = $S(VehicleCostService::class)->create(['motorcycle_id' => $pLama->motorcycle_id, 'cost_date' => '2099-03-03', 'cost_category' => 'servis', 'amount' => 200000, 'hpp_included' => true]);
            $tolak('Tukar tambah: penjualan tidak bisa dihapus bila motor lama sudah diberi biaya', fn() => $S(SaleService::class)->delete($tt1->fresh()));
            $S(VehicleCostService::class)->delete($bLama);
            $S(SaleService::class)->delete($tt1->fresh());
            $cek('Tukar tambah dihapus: motor lama ikut terhapus, motor A kembali ke stok', (Motorcycle::where('frame_number', 'UJITTLAMA1')->exists() ? 'masih ada' : 'terhapus').' | '.$ttA->fresh()->status, 'terhapus | '.Motorcycle::STATUS_TERSEDIA);

            // Nilai tukar lebih besar dari harga jual: showroom membayar selisihnya
            $tt2 = $S(SaleService::class)->create(['motorcycle_id' => $ttA->id, 'customer_id' => $rina->id, 'sale_date' => '2099-03-04', 'sale_price' => 10000000,
                'trade_in' => ['motorcycle' => $lama, 'value' => 12000000, 'supplier_id' => $rinaJual->id]]);
            $cek('Tukar tambah: selisih 2 jt dibayar showroom (Kas kredit)', $baris($tt2), '1101 K 2000000.00, 1201 D 12000000.00, 4101 K 10000000.00');
            $S(SaleService::class)->delete($tt2->fresh());

            // Kredit: DP 10 jt termasuk motor lama 8 jt, tunai 2 jt, leasing 10 jt
            $tt3 = $S(SaleService::class)->create(['motorcycle_id' => $ttA->id, 'customer_id' => $rina->id, 'sale_date' => '2099-03-05', 'sale_price' => 20000000,
                'sale_type' => 'kredit', 'leasing_company' => 'Adira Finance', 'down_payment' => 10000000,
                'trade_in' => ['motorcycle' => $lama, 'value' => 8000000, 'supplier_id' => $rinaJual->id]]);
            $cek('Tukar tambah kredit: Kas 2 jt + Persediaan 8 jt + Piutang 10 jt = Pendapatan 20 jt', $baris($tt3), '1101 D 2000000.00, 1102 D 10000000.00, 1201 D 8000000.00, 4101 K 20000000.00');

            // ---------------- Revisi: saldo awal, jurnal umum, buku besar, neraca saldo, tutup buku (April 2099)
            Setting::put(PeriodLock::KEY, null);
            $R = fn () => $S(ReportService::class);
            $pAwal = $S(PurchaseService::class)->create($m('UJIAWAL1', 'Yamaha', 'NMAX', 2021), ['supplier_id' => $budi->id, 'purchase_date' => '2099-04-01', 'purchase_price' => 10000000, 'payment_method' => 'saldo_awal']);
            $lines = fn (JournalEntry $e) => $e->lines()->with('account')->get()->map(fn ($l) => $l->account->account_code.(Money::of($l->debit)->isPositive() ? ' D ' : ' K ').Money::str(Money::of($l->debit)->plus(Money::of($l->credit))))->sort()->implode(', ');
            $jAwal = JournalEntry::where('reference_type', JournalEntry::REF_PURCHASE)->where('reference_id', $pAwal->id)->first();
            $cek('Stok awal: Persediaan / Modal, tanpa kas', $lines($jAwal), '1201 D 10000000.00, 3101 K 10000000.00');
            $S(GeneralJournalService::class)->saveOpening('2099-04-01', 5000000, 1000000);
            $S(GeneralJournalService::class)->saveOpening('2099-04-01', 7000000, 1000000);
            $op = JournalEntry::where('reference_type', JournalEntry::REF_OPENING)->get();
            $cek('Saldo awal: satu jurnal, Kas + Perlengkapan = Modal', $op->count().' | '.$lines($op->first()), '1 | 1101 D 7000000.00, 1301 D 1000000.00, 3101 K 8000000.00');
            $cek('Saldo awal: motor stok awal terhitung', $S(GeneralJournalService::class)->opening()['motor_units'] >= 1 ? 'ya' : 'tidak', 'ya');

            $gj = $S(GeneralJournalService::class);
            $tolak('Jurnal umum: tidak seimbang ditolak', fn () => $gj->create('2099-04-10', 'Uji', [['account_code' => '6101', 'debit' => 100], ['account_code' => '1101', 'credit' => 90]]));
            $tolak('Jurnal umum: satu baris ditolak', fn () => $gj->create('2099-04-10', 'Uji', [['account_code' => '6101', 'debit' => 100]]));
            $tolak('Jurnal umum: akun persediaan ditolak', fn () => $gj->create('2099-04-10', 'Uji', [['account_code' => '1201', 'debit' => 100], ['account_code' => '1101', 'credit' => 100]]));
            $tolak('Jurnal umum: debit dan kredit di satu baris ditolak', fn () => $gj->create('2099-04-10', 'Uji', [['account_code' => '6101', 'debit' => 100, 'credit' => 100], ['account_code' => '1101', 'credit' => 100]]));
            $ju = $gj->create('2099-04-10', 'Koreksi beban listrik belum dicatat', [['account_code' => '6101', 'debit' => 250000], ['account_code' => '1101', 'credit' => 250000]]);
            $ju = $gj->update($ju, '2099-04-10', 'Koreksi beban listrik belum dicatat', [['account_code' => '6101', 'debit' => 300000], ['account_code' => '1101', 'credit' => 300000]]);
            $cek('Jurnal umum: diubah jadi 300 rb', $lines($ju), '1101 K 300000.00, 6101 D 300000.00');

            $cf = $R()->cashFlow('2099-04-01', '2099-04-30');
            $bsA = $R()->balanceSheet('2099-04-30', '2099-04-01');
            $cek('Arus kas: saldo awal kas di aktivitas pendanaan', $cf['financing']['opening_balance'], '7000000.00');
            $cek('Arus kas: koreksi jurnal umum ikut dihitung', $cf['operating']['general_adjustments'], '-300000.00');
            $cek('Arus kas: stok awal tidak mengurangi kas', $cf['operating']['motorcycle_purchases'], '0.00');
            $cek('Arus kas: kas akhir = kas dan bank di neraca', $cf['closing_cash'], $bsA['assets']['cash_and_bank']);
            $bb = $R()->generalLedger('2099-04-01', '2099-04-30', '1101')['ledgers'][0];
            $cek('Buku besar Kas: saldo akhir = kas di neraca', $bb['closing'], $bsA['assets']['cash']);
            $cek('Buku besar Kas: saldo awal = kas akhir Maret', $bb['opening'], $R()->balanceSheet('2099-03-31')['assets']['cash']);
            $semua = $R()->generalLedger('2099-04-01', '2099-04-30')['ledgers'];
            $cek('Buku besar semua akun: total debit = total kredit', Money::str(collect($semua)->reduce(fn ($t, $l) => $t->plus(Money::of($l['total_debit'])), Money::of(0))), Money::str(collect($semua)->reduce(fn ($t, $l) => $t->plus(Money::of($l['total_credit'])), Money::of(0))));
            $nsA = $R()->trialBalance('2099-04-01', '2099-04-30');
            $cek('Neraca saldo April seimbang', $nsA['is_balanced'] ? 'ya' : 'tidak', 'ya');
            $cek('Neraca saldo: Kas sama dengan neraca', collect($nsA['rows'])->firstWhere('code', '1101')['debit'] ?? '-', $bsA['assets']['cash']);
            $cek('Neraca saldo: beban April memuat koreksi', collect($nsA['rows'])->firstWhere('code', '6101')['debit'] ?? '-', '300000.00');
            $cek('Neraca saldo Maret seimbang', $R()->trialBalance('2099-03-01', '2099-03-31')['is_balanced'] ? 'ya' : 'tidak', 'ya');

            // Tutup buku sampai April 2099
            $tolak('Tutup buku: bulan yang belum berakhir ditolak', fn () => PeriodLock::close(now()->format('Y-m')));
            Setting::put(PeriodLock::KEY, '2099-04-30');
            $tolak('Tutup buku: tambah beban di April ditolak', fn () => $S(OperatingExpenseService::class)->create(['expense_date' => '2099-04-20', 'category' => 'listrik', 'amount' => 50000]));
            $tolak('Tutup buku: hapus jurnal umum April ditolak', fn () => $S(CapitalService::class)->deleteEntry($ju->fresh()));
            $tolak('Tutup buku: ubah saldo awal ditolak', fn () => $gj->saveOpening('2099-04-01', 1, 0));
            $tolak('Tutup buku: hapus pembelian stok awal ditolak', fn () => $S(PurchaseService::class)->delete($pAwal->fresh()));
            $tolak('Tutup buku: catat pembelian bertanggal April ditolak', fn () => $S(PurchaseService::class)->create($m('UJIKUNCI1', 'Honda', 'Beat', 2020), ['supplier_id' => $budi->id, 'purchase_date' => '2099-04-29', 'purchase_price' => 5000000]));
            $mei = $S(OperatingExpenseService::class)->create(['expense_date' => '2099-05-02', 'category' => 'listrik', 'amount' => 50000]);
            $cek('Tutup buku: transaksi Mei tetap bisa', $mei->exists ? 'ya' : 'tidak', 'ya');
            $cek('Tutup buku: motor stok awal tetap ada', Motorcycle::where('frame_number', 'UJIAWAL1')->exists() ? 'ya' : 'tidak', 'ya');
            $cek('Buka kembali: kunci mundur satu bulan', PeriodLock::reopen(), '2099-03-31');
            $S(CapitalService::class)->deleteEntry($ju->fresh());
            $cek('Buka kembali: jurnal umum April bisa dihapus', JournalEntry::whereKey($ju->id)->exists() ? 'masih ada' : 'terhapus', 'terhapus');
            Setting::put(PeriodLock::KEY, null);

            // Akurasi prediksi: motor ttA terjual 20 jt (5 Maret 2099), prediksi 19 jt, rentang 17 sampai 21 jt
            $mlId = DB::table('ml_models')->value('id');
            if ($mlId) {
                DB::table('price_predictions')->insert(['motorcycle_id' => $ttA->id, 'ml_model_id' => $mlId, 'input_snapshot' => '{}',
                    'predicted_price' => 19000000, 'lower_bound' => 17000000, 'upper_bound' => 21000000, 'created_at' => '2099-03-04 10:00:00', 'updated_at' => '2099-03-04 10:00:00']);
                $ak = $R()->predictionAccuracy('2099-03-01', '2099-03-31');
                $row = collect($ak['rows'])->firstWhere('motorcycle_id', $ttA->id);
                $cek('Akurasi prediksi: selisih dan persen error', ($row['difference'] ?? '-').' | '.($row['error_pct'] ?? '-').' | '.(($row['in_range'] ?? false) ? 'dalam rentang' : 'luar'), '1000000.00 | 0.05 | dalam rentang');
                $cek('Akurasi prediksi: MAPE dan akurasi', $ak['summary']['mape'].' | '.$ak['summary']['accuracy'], '0.05 | 0.95');
            }

            // Cadangan data: urutan tabel dan pulihkan ulang
            $urut = $S(BackupService::class)->tables();
            $cek('Cadangan: tabel induk sebelum tabel anak', (array_search('journal_entries', $urut) < array_search('journal_lines', $urut) && array_search('motorcycles', $urut) < array_search('purchases', $urut)) ? 'ya' : 'tidak', 'ya');
            [$file] = $S(BackupService::class)->make();
            $jl = JournalLine::count();
            $mc = Motorcycle::count();
            $hasilPulih = $S(BackupService::class)->restore($file);
            @unlink($file);
            $cek('Cadangan: pulihkan mengembalikan jumlah baris yang sama', JournalLine::count().' | '.Motorcycle::count(), "{$jl} | {$mc}");
            $cek('Cadangan: neraca tetap seimbang setelah dipulihkan', $R()->balanceSheet('2099-04-30')['is_balanced'] ? 'ya' : 'tidak', 'ya');

            // ---------------- Akun bank (Juni 2099)
            Setting::put(PeriodLock::KEY, null);
            $bank = \App\Models\Account::firstOrCreate(['account_code' => '1199'], ['account_name' => 'Bank Uji', 'account_type' => 'aset', 'normal_balance' => 'debit', 'is_bank' => true, 'is_active' => true]);
            $bk = $bank->account_code;
            $cek('Akun bank masuk daftar kas dan bank', in_array($bk, \App\Models\Account::cashCodes(), true) ? 'ya' : 'tidak', 'ya');
            $cs = $S(CapitalService::class);
            $jm = $cs->deposit('2099-06-01', 10000000, 'Setoran modal ke bank', null, $bk);
            $cek('Setoran modal ke bank: Bank / Modal', $lines($jm), "{$bk} D 10000000.00, 3101 K 10000000.00");
            $tolak('Akun kas tidak dikenal ditolak', fn () => $cs->deposit('2099-06-01', 1000, 'x', null, '4101'));
            $pBank = $S(PurchaseService::class)->create($m('UJIBANK1', 'Honda', 'Genio', 2021), ['supplier_id' => $budi->id, 'purchase_date' => '2099-06-02', 'purchase_price' => 5000000, 'cash_account' => $bk]);
            $cek('Pembelian lewat bank: Persediaan / Bank, metode transfer', $lines(JournalEntry::where('reference_type', 'purchase')->where('reference_id', $pBank->id)->first()).' | '.$pBank->payment_method, "{$bk} K 5000000.00, 1201 D 5000000.00 | transfer");
            $S(PurchaseService::class)->update($pBank->fresh(), ['supplier_id' => $budi->id, 'purchase_date' => '2099-06-02', 'purchase_price' => 5000000]);
            $cek('Ubah pembelian tanpa pilih akun: tetap lewat bank', $lines(JournalEntry::where('reference_type', 'purchase')->where('reference_id', $pBank->id)->first()), "{$bk} K 5000000.00, 1201 D 5000000.00");
            $sBank = $S(SaleService::class)->create(['motorcycle_id' => $pBank->motorcycle_id, 'customer_id' => $andi->id, 'sale_date' => '2099-06-03', 'sale_price' => 7000000, 'cash_account' => $bk]);
            $cek('Penjualan diterima di bank', JournalEntry::where('reference_type', 'sale')->where('reference_id', $sBank->id)->get()->flatMap->lines->first(fn ($l) => Money::of($l->debit)->isPositive() && $l->account->account_code === $bk) ? 'ya' : 'tidak', 'ya');
            $exBank = $S(OperatingExpenseService::class)->create(['expense_date' => '2099-06-04', 'category' => 'listrik', 'amount' => 400000, 'cash_account' => $bk]);
            $cek('Beban dibayar dari bank', $exBank->cash_account, $bk);
            $tolak('Pindah dana ke akun yang sama ditolak', fn () => $cs->transfer('2099-06-05', $bk, $bk, 1000));
            $tolak('Pindah dana melebihi saldo bank ditolak', fn () => $cs->transfer('2099-06-05', $bk, '1101', 999999999));
            $tr = $cs->transfer('2099-06-05', $bk, '1101', 2000000, null, null);
            $cek('Pindah dana bank ke kas: Kas / Bank', $lines($tr), "1101 D 2000000.00, {$bk} K 2000000.00");
            $tolak('Prive dari bank melebihi saldo ditolak', fn () => $cs->withdraw('2099-06-06', 999999999, 'x', null, $bk));
            $pv = $cs->withdraw('2099-06-06', 100000, 'Prive dari bank', null, $bk);
            $pv = $cs->updateEntry($pv, '2099-06-06', 150000, 'Prive dari bank');
            $cek('Ubah prive: akun bank tetap', $lines($pv), "{$bk} K 150000.00, 3102 D 150000.00");
            $cfJ = $R()->cashFlow('2099-06-01', '2099-06-30');
            $bsJ = $R()->balanceSheet('2099-06-30', '2099-06-01');
            $saldoBank = collect($bsJ['assets']['accounts'])->firstWhere('code', $bk)['amount'] ?? '-';
            $cek('Neraca: saldo bank tampil terpisah', $saldoBank, '9450000.00');
            $kode = collect($bsJ['assets']['accounts'])->pluck('code');
            $cek('Neraca: akun bank tampil sebelum piutang', $kode->search($bk) < $kode->search('1102') ? 'ya' : 'tidak', 'ya');
            $cek('Arus kas: kas akhir = kas dan bank di neraca (Juni)', $cfJ['closing_cash'], $bsJ['assets']['cash_and_bank']);
            $cek('Arus kas: pindah dana tidak mengubah total kas', Money::str(Money::of($cfJ['closing_cash'])->minus(Money::of($cfJ['opening_cash']))), $cfJ['net_change']);
            $cek('Arus kas: setoran modal ke bank terhitung', $cfJ['financing']['capital_contributions'], '10000000.00');
            $cek('Arus kas: rincian saldo akhir per akun', collect($cfJ['closing_by_account'])->firstWhere('code', $bk)['amount'] ?? '-', '9450000.00');
            $cek('Buku besar bank: saldo akhir', $R()->generalLedger('2099-06-01', '2099-06-30', $bk)['ledgers'][0]['closing'], '9450000.00');
            $cek('Neraca saldo Juni seimbang (dengan bank)', $R()->trialBalance('2099-06-01', '2099-06-30')['is_balanced'] ? 'ya' : 'tidak', 'ya');
            $op = $S(GeneralJournalService::class)->saveOpening('2099-06-01', 1000000, 0, null, [$bk => 3000000]);
            $cek('Saldo awal bank', collect($op['banks'])->firstWhere('code', $bk)['amount'] ?? '-', '3000000.00');
            $cek('Saldo awal: Kas + Bank = Modal', $lines(JournalEntry::where('reference_type', 'opening')->first()), "1101 D 1000000.00, {$bk} D 3000000.00, 3101 K 4000000.00");
            $tolak('Saldo awal: akun bukan bank ditolak', fn () => $S(GeneralJournalService::class)->saveOpening('2099-06-01', 0, 0, null, ['4101' => 1000]));

            // Riwayat aktivitas lewat API (middleware): simpan jurnal umum lalu cek catatannya
            $owner = User::where('is_active', true)->orderBy('id')->first();
            $token = $owner->createToken('uji-aktivitas')->plainTextToken;
            $req = Request::create('/api/journals/general', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => "Bearer {$token}", 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
                json_encode(['entry_date' => '2099-05-03', 'description' => 'UJI aktivitas', 'lines' => [['account_code' => '6101', 'debit' => 1000], ['account_code' => '1101', 'credit' => 1000]]]));
            $res = app(\Illuminate\Contracts\Http\Kernel::class)->handle($req);
            $num = json_decode($res->getContent(), true)['journal_number'] ?? null;
            $log = \App\Models\ActivityLog::latest('id')->first();
            $cek('Riwayat aktivitas: simpan jurnal umum tercatat', $res->getStatusCode().' | '.$log?->action.' | '.$log?->module.' | '.($log?->reference === $num ? 'nomor cocok' : $log?->reference), '201 | Tambah | Jurnal umum | nomor cocok');
            $req = Request::create('/api/journals/general', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => "Bearer {$token}", 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
                json_encode(['entry_date' => '2099-05-03', 'description' => 'UJI gagal', 'lines' => [['account_code' => '6101', 'debit' => 1000], ['account_code' => '1101', 'credit' => 999]]]));
            $jumlahLog = \App\Models\ActivityLog::count();
            $res = app(\Illuminate\Contracts\Http\Kernel::class)->handle($req);
            $cek('Riwayat aktivitas: simpan yang gagal tidak dicatat', $res->getStatusCode().' | '.(\App\Models\ActivityLog::count() - $jumlahLog), '422 | 0');

            $cek('Total debit = total kredit (seluruh jurnal)', Money::str(Money::of(JournalLine::sum('debit'))), Money::str(Money::of(JournalLine::sum('credit'))));
            foreach (JournalEntry::with('lines')->where('id', '>', $startId)->get() as $e) {
              $cek("Jurnal {$e->journal_number} seimbang", Money::of($e->lines->sum('debit'))->minus(Money::of($e->lines->sum('credit')))->isZero() ? 'ya' : 'tidak', 'ya');
            }
        } finally {
            DB::rollBack();
        }

        $this->table(['Hasil', 'Pengujian', 'Aktual', 'Harapan'], $hasil);
        $this->line('');
        $fail === 0
            ? $this->info("Semua {$ok} pengujian LULUS. Data uji sudah dibatalkan (rollback), database tetap bersih.")
            : $this->error("{$fail} pengujian GAGAL dari ".($ok + $fail).'.');

        return $fail === 0 ? self::SUCCESS : self::FAILURE;
    }
}
