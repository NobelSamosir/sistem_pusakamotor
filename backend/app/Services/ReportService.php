<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\MasterOption;
use App\Models\Motorcycle;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lima laporan SIA. Laporan keuangan (laba rugi, neraca, arus kas)
 * dihitung dari journal_lines, sehingga selalu konsisten dengan jurnal.
 */
class ReportService
{
    /* ------------------------------------------------------------------ */
    /* 1. Laporan stok kendaraan                                           */
    /* ------------------------------------------------------------------ */
    public function stock(): array
    {
        $rows = DB::table('motorcycles as m')
            ->join('purchases as p', 'p.motorcycle_id', '=', 'm.id')
            ->leftJoin('vehicle_costs as c', function ($join) {
                $join->on('c.motorcycle_id', '=', 'm.id')->where('c.hpp_included', true);
            })
            ->whereIn('m.status', Motorcycle::STATUS_DI_SHOWROOM)
            ->groupBy('m.id', 'm.vehicle_code', 'm.frame_number', 'm.brand', 'm.model', 'm.year', 'm.color', 'm.status', 'p.purchase_date', 'p.purchase_price')
            ->orderBy('p.purchase_date')
            ->selectRaw('m.id, m.vehicle_code, m.frame_number, m.brand, m.model, m.year, m.color, m.status,
                p.purchase_date, p.purchase_price, COALESCE(SUM(c.amount), 0) as hpp_costs')
            ->get();

        $today = Carbon::today();
        $items = $rows->map(function ($r) use ($today) {
            $hpp = Money::of($r->purchase_price)->plus(Money::of($r->hpp_costs));

            return [
                'id' => $r->id,
                'vehicle_code' => $r->vehicle_code,
                'frame_number' => $r->frame_number,
                'unit' => "{$r->brand} {$r->model} {$r->year}",
                'color' => $r->color,
                'status' => $r->status,
                'purchase_date' => $r->purchase_date,
                'purchase_price' => Money::str(Money::of($r->purchase_price)),
                'hpp_costs' => Money::str(Money::of($r->hpp_costs)),
                'hpp' => Money::str($hpp),
                'days_in_stock' => (int) Carbon::parse($r->purchase_date)->diffInDays($today),
            ];
        })->values();


        return [
            'items' => $items,
            'total_units' => $items->count(),
            'total_hpp' => Money::str($items->reduce(fn ($t, $i) => $t->plus(Money::of($i['hpp'])), Money::of(0))),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* 2. Laporan pembelian dan penjualan                                  */
    /* ------------------------------------------------------------------ */
    public function purchasesSales(string $from, string $to): array
    {
        $purchases = DB::table('purchases as p')
            ->join('motorcycles as m', 'm.id', '=', 'p.motorcycle_id')
            ->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->whereBetween('p.purchase_date', [$from, $to])
            ->orderBy('p.purchase_date')->orderBy('p.id')
            ->selectRaw("p.purchase_number, p.purchase_date, m.vehicle_code, m.frame_number,
                m.brand || ' ' || m.model || ' ' || m.year as unit, s.supplier_name, p.purchase_price, p.payment_method")
            ->get();

        $sales = DB::table('sales as s')
            ->join('motorcycles as m', 'm.id', '=', 's.motorcycle_id')
            ->join('customers as c', 'c.id', '=', 's.customer_id')
            ->whereBetween('s.sale_date', [$from, $to])
            ->orderBy('s.sale_date')->orderBy('s.id')
            ->selectRaw("s.sale_number, s.sale_date, m.vehicle_code, m.frame_number,
                m.brand || ' ' || m.model || ' ' || m.year as unit, c.customer_name,
                s.sale_price, s.hpp_amount, s.gross_profit, s.sale_type, s.leasing_company, s.trade_in_value")
            ->get()
            ->map(function ($r) {
                $profit = Money::of($r->gross_profit);
                $r->markup = Money::of($r->hpp_amount)->isZero() ? null
                    : (string) $profit->dividedBy(Money::of($r->hpp_amount), 4, \Brick\Math\RoundingMode::HALF_UP);
                $r->margin = (string) $profit->dividedBy(Money::of($r->sale_price), 4, \Brick\Math\RoundingMode::HALF_UP);

                return $r;
            });

        $sum = fn ($rows, $col) => Money::str($rows->reduce(fn ($t, $r) => $t->plus(Money::of($r->$col)), Money::of(0)));

        return [
            'period' => ['from' => $from, 'to' => $to],
            'purchases' => $purchases,
            'sales' => $sales,
            'totals' => [
                'purchase_count' => $purchases->count(),
                'purchase_amount' => $sum($purchases, 'purchase_price'),
                'sale_count' => $sales->count(),
                'sale_amount' => $sum($sales, 'sale_price'),
                'hpp_amount' => $sum($sales, 'hpp_amount'),
                'gross_profit' => $sum($sales, 'gross_profit'),
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* 3. Laporan laba rugi                                                */
    /* ------------------------------------------------------------------ */
    public function incomeStatement(string $from, string $to): array
    {
        $b = $this->balances($to, $from);
        $acc = $this->accounts();

        $revenue = $b[Account::PENDAPATAN];
        $cogs = $this->sumType($b, $acc, 'beban_pokok');
        $grossProfit = $revenue->minus($cogs);

        // Pendapatan lain: semua akun pendapatan selain penjualan kendaraan (termasuk akun tambahan pengguna)
        $otherAccounts = $this->lines($b, $acc, 'pendapatan', [Account::PENDAPATAN], [Account::KOMISI_LEASING, Account::PENDAPATAN_LAIN]);
        $otherTotal = $this->sumType($b, $acc, 'pendapatan')->minus($revenue);
        // Beban: semua akun beban (Beban Operasional, Beban Perlengkapan, dan akun tambahan pengguna)
        $expenseAccounts = $this->lines($b, $acc, 'beban', [], [Account::BEBAN_OPERASIONAL]);
        $expense = $this->sumType($b, $acc, 'beban');
        $netProfit = $grossProfit->plus($otherTotal)->minus($expense);

        return [
            'period' => ['from' => $from, 'to' => $to],
            'revenue' => Money::str($revenue),
            'cogs' => Money::str($cogs),
            'gross_profit' => Money::str($grossProfit),
            'other_income' => [
                'leasing_commission' => Money::str($b[Account::KOMISI_LEASING]),
                'other' => Money::str($b[Account::PENDAPATAN_LAIN]),
                'total' => Money::str($otherTotal),
            ],
            'other_income_accounts' => $otherAccounts,
            'expense_accounts' => $expenseAccounts,
            'operating_expense' => Money::str($expense), // total semua akun beban
            'operating_expense_detail' => $this->operatingExpenseDetail($from, $to),
            'net_profit' => Money::str($netProfit),
        ];
    }

    /**
     * Rincian akun Beban Operasional (6101) per sumber: kategori beban operasional
     * dan biaya kendaraan yang tidak masuk HPP.
     * Jumlah seluruh rincian sama dengan saldo akun pada periode yang sama.
     *
     * @return array<int, array{label: string, amount: string}>
     */
    public function operatingExpenseDetail(string $from, string $to): array
    {
        $kategori = MasterOption::group('kategori_beban')->pluck('label', 'value');

        $rows = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoin('operating_expenses as o', function ($join) {
                $join->on('o.id', '=', 'e.reference_id')
                    ->where('e.reference_type', '=', JournalEntry::REF_OPERATING_EXPENSE);
            })
            ->where('a.account_code', Account::BEBAN_OPERASIONAL)
            ->whereBetween('e.entry_date', [$from, $to])
            ->groupBy('e.reference_type', 'o.category')
            ->selectRaw('e.reference_type, o.category, SUM(l.debit) - SUM(l.credit) as amount')
            ->get();

        $detail = [];
        foreach ($rows as $r) {
            $label = match ($r->reference_type) {
                JournalEntry::REF_OPERATING_EXPENSE => $kategori[$r->category] ?? ucfirst((string) $r->category),
                JournalEntry::REF_VEHICLE_COST, JournalEntry::REF_VEHICLE_COST_BATCH => 'Biaya kendaraan yang tidak masuk HPP',
                default => 'Lainnya',
            };
            $detail[$label] = ($detail[$label] ?? Money::of(0))->plus(Money::of($r->amount));
        }

        return collect($detail)
            ->filter(fn ($v) => ! $v->isZero())
            ->sortByDesc(fn ($v) => (float) (string) $v)
            ->map(fn ($v, $label) => ['label' => $label, 'amount' => Money::str($v)])
            ->values()
            ->all();
    }

    /* ------------------------------------------------------------------ */
    /* 4. Laporan neraca per tanggal                                       */
    /* ------------------------------------------------------------------ */
    /**
     * Neraca per $date. Ekuitas dipisah menjadi laba ditahan (sebelum $from) dan laba periode
     * berjalan ($from sampai $date), sehingga laba periode berjalan SAMA dengan laba bersih di
     * laporan laba rugi periode yang sama. $from default: awal tahun dari $date.
     */
    public function balanceSheet(string $date, ?string $from = null): array
    {
        $from ??= substr($date, 0, 4).'-01-01';
        $b = $this->balances($date);
        $acc = $this->accounts();

        $assets = $this->sumType($b, $acc, 'aset');
        $cashCodes = Account::cashCodes();
        $liabilities = $this->sumType($b, $acc, 'kewajiban');

        $capital = $b[Account::MODAL];
        $prive = $b[Account::PRIVE];
        $otherEquity = $this->lines($b, $acc, 'ekuitas', [Account::MODAL, Account::PRIVE]);
        $otherEquityTotal = $this->sumEquity($b, $acc, [Account::MODAL, Account::PRIVE]);

        $currentProfit = Money::of($this->incomeStatement($from, $date)['net_profit']);
        $retained = $this->profitOf($b, $acc)->minus($currentProfit); // laba sebelum awal periode
        $equity = $capital->plus($otherEquityTotal)->minus($prive)->plus($retained)->plus($currentProfit);

        return [
            'date' => $date,
            'period_from' => $from,
            'assets' => [
                'cash' => Money::str($b[Account::KAS]),
                'bank' => Money::str($bank = array_reduce(array_slice($cashCodes, 1), fn ($t, $c) => $t->plus($b[$c] ?? Money::of(0)), Money::of(0))),
                'cash_and_bank' => Money::str($b[Account::KAS]->plus($bank)),
                'leasing_receivable' => Money::str($b[Account::PIUTANG_LEASING]),
                'inventory' => Money::str($b[Account::PERSEDIAAN]),
                'supplies' => Money::str($b[Account::PERLENGKAPAN]),
                // Kas dan bank ditampilkan paling atas, lalu aset lain menurut kode
                'accounts' => collect($this->lines($b, $acc, 'aset', [], [...Account::cashCodes(true), Account::PIUTANG_LEASING, Account::PERSEDIAAN, Account::PERLENGKAPAN]))
                    ->sortBy(fn ($l) => (in_array($l['code'], $cashCodes, true) ? '0' : '1').$l['code'])->values()->all(),
                'total' => Money::str($assets),
            ],
            'liabilities' => [
                'customer_deposits' => Money::str($b[Account::UANG_MUKA]),
                'accounts' => $this->lines($b, $acc, 'kewajiban', [], [Account::UANG_MUKA]),
                'total' => Money::str($liabilities),
            ],
            'equity' => [
                'capital' => Money::str($capital),
                'other' => $otherEquity,
                'prive' => Money::str($prive),
                'retained_profit' => Money::str($retained),
                'current_profit' => Money::str($currentProfit),
                'total' => Money::str($equity),
            ],
            'liabilities_and_equity' => Money::str($liabilities->plus($equity)),
            'is_balanced' => $assets->isEqualTo($liabilities->plus($equity)),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* 4b. Laporan perubahan modal                                         */
    /* ------------------------------------------------------------------ */
    /**
     * Modal awal (per sehari sebelum $from) + setoran modal + laba bersih - prive = modal akhir.
     * Modal akhir sama dengan total ekuitas neraca per $to, dan laba bersihnya sama dengan
     * laba bersih laporan laba rugi periode yang sama.
     */
    public function equityChanges(string $from, string $to): array
    {
        $before = Carbon::parse($from)->subDay()->toDateString();
        $opening = Money::of($this->balanceSheet($before, $from)['equity']['total']);
        $period = $this->balances($to, $from);
        $acc = $this->accounts();

        $contributions = $period[Account::MODAL]->plus($this->sumEquity($period, $acc, [Account::MODAL, Account::PRIVE]));
        $netProfit = Money::of($this->incomeStatement($from, $to)['net_profit']);
        $prive = $period[Account::PRIVE];
        $closing = $opening->plus($contributions)->plus($netProfit)->minus($prive);
        $neraca = Money::of($this->balanceSheet($to, $from)['equity']['total']);

        return [
            'period' => ['from' => $from, 'to' => $to],
            'opening_equity' => Money::str($opening),
            'capital_contributions' => Money::str($contributions),
            'net_profit' => Money::str($netProfit),
            'prive' => Money::str($prive),
            'closing_equity' => Money::str($closing),
            'matches_balance_sheet' => $closing->isEqualTo($neraca),
        ];
    }

    /** Akun beserta nama dan golongannya, urut kode. */
    private function accounts(): Collection
    {
        // toBase(): koleksi biasa, supaya kunci kode akun tetap terjaga saat except()
        return Account::orderBy('account_code')->get(['account_code', 'account_name', 'account_type', 'normal_balance', 'is_active'])
            ->keyBy('account_code')->toBase();
    }

    private function sumType(array $b, Collection $acc, string $type): BigDecimal
    {
        return $acc->where('account_type', $type)->keys()
            ->reduce(fn ($t, $code) => $t->plus($b[$code] ?? Money::of(0)), Money::of(0));
    }

    /** Total akun ekuitas selain yang dikecualikan (akun bersaldo normal debit mengurangi). */
    private function sumEquity(array $b, Collection $acc, array $except): BigDecimal
    {
        return $acc->where('account_type', 'ekuitas')->except($except)
            ->reduce(fn ($t, $a) => $a->normal_balance === 'debit'
                ? $t->minus($b[$a->account_code] ?? Money::of(0))
                : $t->plus($b[$a->account_code] ?? Money::of(0)), Money::of(0));
    }

    /** Laba dari seluruh akun nominal pada kumpulan saldo. */
    private function profitOf(array $b, Collection $acc): BigDecimal
    {
        return $this->sumType($b, $acc, 'pendapatan')
            ->minus($this->sumType($b, $acc, 'beban_pokok'))
            ->minus($this->sumType($b, $acc, 'beban'));
    }

    /**
     * Baris per akun untuk laporan. Akun yang saldonya nol dan bukan akun utama tidak ditampilkan.
     * @return array<int, array{code: string, name: string, amount: string}>
     */
    private function lines(array $b, Collection $acc, string $type, array $except = [], array $alwaysShow = []): array
    {
        return $acc->where('account_type', $type)->except($except)
            ->filter(fn ($a, $code) => in_array((string) $code, $alwaysShow, true) || ! ($b[$code] ?? Money::of(0))->isZero())
            ->map(fn ($a, $code) => ['code' => (string) $code, 'name' => $a->account_name, 'amount' => Money::str($b[$code] ?? Money::of(0))])
            ->values()->all();
    }

    /* ------------------------------------------------------------------ */
    /* 5. Laporan arus kas (metode langsung)                               */
    /* ------------------------------------------------------------------ */
    public function cashFlow(string $from, string $to): array
    {
        $openingDate = Carbon::parse($from)->subDay()->toDateString();
        // Kas dan setara kas: akun Kas ditambah semua akun bank
        $cashCodes = Account::cashCodes();
        $openingBal = $this->balances($openingDate);
        $opening = array_reduce($cashCodes, fn ($t, $c) => $t->plus($openingBal[$c] ?? Money::of(0)), Money::of(0));

        $flows = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('a.account_code', $cashCodes)
            ->whereBetween('e.entry_date', [$from, $to])
            ->groupBy('e.reference_type')
            ->selectRaw('e.reference_type, SUM(l.debit) - SUM(l.credit) as net')
            ->pluck('net', 'reference_type');

        $get = fn (string $type) => Money::of($flows[$type] ?? 0);

        $operating = [
            'sales_receipts' => $get(JournalEntry::REF_SALE),
            'leasing_disbursements' => $get(JournalEntry::REF_LEASING_DISBURSEMENT),
            'leasing_commissions' => $get(JournalEntry::REF_LEASING_COMMISSION),
            'document_services' => $get(JournalEntry::REF_DOCUMENT_SERVICE),
            'customer_deposits' => $get(JournalEntry::REF_DEPOSIT),
            'motorcycle_purchases' => $get(JournalEntry::REF_PURCHASE),
            'vehicle_costs' => $get(JournalEntry::REF_VEHICLE_COST)->plus($get(JournalEntry::REF_VEHICLE_COST_BATCH)),
            'supply_purchases' => $get(JournalEntry::REF_SUPPLY_PURCHASE),
            'operating_expenses' => $get(JournalEntry::REF_OPERATING_EXPENSE),
            'general_adjustments' => $get(JournalEntry::REF_GENERAL),
        ];
        $netOperating = array_reduce($operating, fn ($t, $v) => $t->plus($v), Money::of(0));
        $financing = [
            'capital_contributions' => $get(JournalEntry::REF_MANUAL),
            'owner_withdrawals' => $get(JournalEntry::REF_PRIVE),
            'opening_balance' => $get(JournalEntry::REF_OPENING),
        ];
        $netFinancing = array_reduce($financing, fn ($t, $v) => $t->plus($v), Money::of(0));
        $netChange = $netOperating->plus($netFinancing);

        $closingBal = $this->balances($to);
        $accNames = $this->accounts();

        return [
            'period' => ['from' => $from, 'to' => $to],
            'operating' => array_map(fn ($v) => Money::str($v), $operating) + ['net' => Money::str($netOperating)],
            'financing' => array_map(fn ($v) => Money::str($v), $financing) + ['net' => Money::str($netFinancing)],
            'net_change' => Money::str($netChange),
            'opening_cash' => Money::str($opening),
            'closing_cash' => Money::str($opening->plus($netChange)),
            'closing_by_account' => collect($cashCodes)->map(fn ($c) => ['code' => $c, 'name' => $accNames[$c]->account_name ?? $c, 'amount' => Money::str($closingBal[$c] ?? Money::of(0))])
                ->filter(fn ($r) => $r['code'] === Account::KAS || (float) $r['amount'] != 0 || ($accNames[$r['code']]->is_active ?? false))->values()->all(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* 6. Buku besar                                                       */
    /* ------------------------------------------------------------------ */
    /**
     * Buku besar per akun: saldo awal (sebelum $from), mutasi debit/kredit, dan saldo berjalan
     * menurut saldo normal akun. $code kosong = semua akun yang punya saldo atau mutasi.
     */
    public function generalLedger(string $from, string $to, ?string $code = null): array
    {
        $acc = $this->accounts();
        $opening = $this->balances(Carbon::parse($from)->subDay()->toDateString());
        $codes = $code ? [$code] : $acc->keys()->map(fn ($c) => (string) $c)->all();

        $lines = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('a.account_code', $codes)
            ->whereBetween('e.entry_date', [$from, $to])
            ->orderBy('e.entry_date')->orderBy('e.id')->orderBy('l.id')
            ->get(['a.account_code', 'e.entry_date', 'e.journal_number', 'e.description', 'l.memo', 'l.debit', 'l.credit'])
            ->groupBy('account_code');

        $ledgers = [];
        foreach ($codes as $c) {
            $a = $acc[$c] ?? null;
            if (! $a) {
                continue;
            }
            $rows = $lines[$c] ?? collect();
            $start = $opening[$c] ?? Money::of(0);
            if (! $code && $rows->isEmpty() && $start->isZero()) {
                continue;
            }
            $debitNormal = $a->normal_balance === 'debit';
            $saldo = $start;
            $td = Money::of(0);
            $tc = Money::of(0);
            $items = [];
            foreach ($rows as $r) {
                $d = Money::of($r->debit);
                $k = Money::of($r->credit);
                $td = $td->plus($d);
                $tc = $tc->plus($k);
                $saldo = $debitNormal ? $saldo->plus($d)->minus($k) : $saldo->plus($k)->minus($d);
                $items[] = [
                    'date' => substr((string) $r->entry_date, 0, 10),
                    'journal_number' => $r->journal_number,
                    'description' => $r->memo ? "{$r->description} ({$r->memo})" : $r->description,
                    'debit' => Money::str($d),
                    'credit' => Money::str($k),
                    'balance' => Money::str($saldo),
                ];
            }
            $ledgers[] = [
                'code' => $c,
                'name' => $a->account_name,
                'normal_balance' => $a->normal_balance,
                'opening' => Money::str($start),
                'rows' => $items,
                'total_debit' => Money::str($td),
                'total_credit' => Money::str($tc),
                'closing' => Money::str($saldo),
            ];
        }

        return [
            'period' => ['from' => $from, 'to' => $to],
            'account' => $code,
            'accounts' => $acc->map(fn ($a, $c) => ['code' => (string) $c, 'name' => $a->account_name])->values(),
            'ledgers' => $ledgers,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* 7. Neraca saldo                                                     */
    /* ------------------------------------------------------------------ */
    /**
     * Neraca saldo periode $from sampai $to: akun riil (aset, kewajiban, ekuitas) per $to,
     * akun nominal (pendapatan, beban) hanya mutasi periode ini, ditambah laba ditahan
     * sebelum $from supaya total debit sama dengan total kredit.
     */
    public function trialBalance(string $from, string $to): array
    {
        $acc = $this->accounts();
        $real = $this->balances($to);
        $period = $this->balances($to, $from);
        $retained = $this->profitOf($this->balances(Carbon::parse($from)->subDay()->toDateString()), $acc);
        $nominal = ['pendapatan', 'beban_pokok', 'beban'];

        $rows = [];
        $add = function (string $code, string $name, BigDecimal $amount, bool $debitNormal) use (&$rows) {
            if ($amount->isZero()) {
                return;
            }
            $debitSide = $debitNormal xor $amount->isNegative();
            $abs = $amount->abs();
            $rows[] = ['code' => $code, 'name' => $name,
                'debit' => Money::str($debitSide ? $abs : Money::of(0)),
                'credit' => Money::str($debitSide ? Money::of(0) : $abs)];
        };

        $retainedDone = false;
        foreach ($acc as $code => $a) {
            $code = (string) $code;
            $isNominal = in_array($a->account_type, $nominal, true);
            if ($isNominal && ! $retainedDone) {
                $add('', 'Laba ditahan (sebelum periode)', $retained, false);
                $retainedDone = true;
            }
            $add($code, $a->account_name, $isNominal ? $period[$code] : $real[$code], $a->normal_balance === 'debit');
        }
        if (! $retainedDone) {
            $add('', 'Laba ditahan (sebelum periode)', $retained, false);
        }

        $td = array_reduce($rows, fn ($t, $r) => $t->plus(Money::of($r['debit'])), Money::of(0));
        $tc = array_reduce($rows, fn ($t, $r) => $t->plus(Money::of($r['credit'])), Money::of(0));

        return [
            'period' => ['from' => $from, 'to' => $to],
            'rows' => $rows,
            'total_debit' => Money::str($td),
            'total_credit' => Money::str($tc),
            'is_balanced' => $td->isEqualTo($tc),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* 8. Akurasi prediksi harga                                           */
    /* ------------------------------------------------------------------ */
    /**
     * Membandingkan prediksi harga model (prediksi terakhir sebelum motor terjual)
     * dengan harga jual nyata. MAPE = rata-rata |harga jual - prediksi| / harga jual.
     */
    public function predictionAccuracy(string $from, string $to): array
    {
        $sales = DB::table('sales as s')
            ->join('motorcycles as m', 'm.id', '=', 's.motorcycle_id')
            ->whereBetween('s.sale_date', [$from, $to])
            ->orderBy('s.sale_date')->orderBy('s.id')
            ->get(['s.id', 's.sale_number', 's.sale_date', 's.sale_price', 'm.id as motorcycle_id', 'm.vehicle_code',
                DB::raw("m.brand || ' ' || m.model || ' ' || m.year as unit")]);

        $rows = [];
        $without = 0;
        $sumAbs = 0.0;
        $sumPct = 0.0;
        $sumSigned = 0.0;
        $inRange = 0;
        foreach ($sales as $s) {
            $p = DB::table('price_predictions')->where('motorcycle_id', $s->motorcycle_id)
                ->where('created_at', '<', Carbon::parse($s->sale_date)->addDay()->toDateString())
                ->orderByDesc('created_at')->orderByDesc('id')
                ->first(['predicted_price', 'lower_bound', 'upper_bound']);
            if (! $p) {
                $without++;

                continue;
            }
            $actual = (float) $s->sale_price;
            $pred = (float) $p->predicted_price;
            $diff = $actual - $pred;
            $pct = $actual > 0 ? abs($diff) / $actual : 0;
            $ok = $actual >= (float) $p->lower_bound && $actual <= (float) $p->upper_bound;
            $sumAbs += abs($diff);
            $sumPct += $pct;
            $sumSigned += $diff;
            $inRange += $ok ? 1 : 0;
            $rows[] = [
                'motorcycle_id' => $s->motorcycle_id,
                'vehicle_code' => $s->vehicle_code,
                'unit' => $s->unit,
                'sale_number' => $s->sale_number,
                'sale_date' => $s->sale_date,
                'predicted_price' => Money::str(Money::of($p->predicted_price)),
                'lower_bound' => Money::str(Money::of($p->lower_bound)),
                'upper_bound' => Money::str(Money::of($p->upper_bound)),
                'sale_price' => Money::str(Money::of($s->sale_price)),
                'difference' => Money::str(Money::of(round($diff, 2))),
                'error_pct' => round($pct, 4),
                'in_range' => $ok,
            ];
        }
        $n = count($rows);

        return [
            'period' => ['from' => $from, 'to' => $to],
            'rows' => $rows,
            'summary' => [
                'evaluated' => $n,
                'without_prediction' => $without,
                'mae' => $n ? Money::str(Money::of(round($sumAbs / $n, 2))) : null,
                'mape' => $n ? round($sumPct / $n, 4) : null,
                'accuracy' => $n ? round(1 - $sumPct / $n, 4) : null,
                'bias' => $n ? Money::str(Money::of(round($sumSigned / $n, 2))) : null,
                'in_range' => $inRange,
                'in_range_pct' => $n ? round($inRange / $n, 4) : null,
            ],
        ];
    }

    /**
     * Saldo setiap akun (sesuai saldo normal) sampai $to, opsional mulai $from.
     *
     * @return array<string, \Brick\Math\BigDecimal> kunci = kode akun
     */
    public function balances(string $to, ?string $from = null): array
    {
        $rows = DB::table('accounts as a')
            ->leftJoin('journal_lines as l', 'l.account_id', '=', 'a.id')
            ->leftJoin('journal_entries as e', function ($join) use ($to, $from) {
                $join->on('e.id', '=', 'l.journal_entry_id')->where('e.entry_date', '<=', $to);
                if ($from) {
                    $join->where('e.entry_date', '>=', $from);
                }
            })
            ->groupBy('a.account_code', 'a.normal_balance')
            ->selectRaw('a.account_code, a.normal_balance,
                COALESCE(SUM(CASE WHEN e.id IS NOT NULL THEN l.debit END), 0) as debit,
                COALESCE(SUM(CASE WHEN e.id IS NOT NULL THEN l.credit END), 0) as credit')
            ->get();

        $result = [];
        foreach ($rows as $r) {
            $debit = Money::of($r->debit);
            $credit = Money::of($r->credit);
            $result[$r->account_code] = $r->normal_balance === 'debit' ? $debit->minus($credit) : $credit->minus($debit);
        }
        foreach ([Account::KAS, Account::PIUTANG_LEASING, Account::PERSEDIAAN, Account::PERLENGKAPAN,
            Account::UANG_MUKA, Account::MODAL, Account::PRIVE, Account::PENDAPATAN,
            Account::KOMISI_LEASING, Account::PENDAPATAN_LAIN, Account::HPP,
            Account::BEBAN_OPERASIONAL] as $code) {
            $result[$code] ??= Money::of(0);
        }

        return $result;
    }
}
