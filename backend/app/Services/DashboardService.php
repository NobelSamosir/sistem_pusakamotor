<?php

namespace App\Services;

use App\Models\Motorcycle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Ringkasan untuk halaman Dashboard (Gambar 3.20). */
class DashboardService
{
    public function __construct(private ReportService $reports) {}

    public function summary(?string $today = null): array
    {
        $now = $today ? Carbon::parse($today) : Carbon::today();
        $monthStart = $now->copy()->startOfMonth()->toDateString();
        $monthEnd = $now->copy()->endOfMonth()->toDateString();

        $statusCounts = Motorcycle::query()
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $income = $this->reports->incomeStatement($monthStart, $monthEnd);
        $balance = $this->reports->balanceSheet($now->toDateString());
        $stock = $this->reports->stock();

        // Grafik 12 bulan terakhir
        $start = $now->copy()->startOfMonth()->subMonths(11)->toDateString();
        $salesByMonth = DB::table('sales')->where('sale_date', '>=', $start)
            ->selectRaw("to_char(sale_date, 'YYYY-MM') as month, COUNT(*) as units, SUM(sale_price) as amount")
            ->groupBy('month')->get()->keyBy('month');
        $purchasesByMonth = DB::table('purchases')->where('purchase_date', '>=', $start)->where('payment_method', '!=', 'saldo_awal')
            ->selectRaw("to_char(purchase_date, 'YYYY-MM') as month, COUNT(*) as units, SUM(purchase_price) as amount")
            ->groupBy('month')->get()->keyBy('month');

        // Laba bersih per bulan dari akun nominal (pendapatan - HPP - beban)
        $profitByMonth = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.entry_date', '>=', $start)
            ->whereIn('a.account_type', ['pendapatan', 'beban_pokok', 'beban'])
            ->groupByRaw("to_char(e.entry_date, 'YYYY-MM')")
            ->selectRaw("to_char(e.entry_date, 'YYYY-MM') as month, SUM(l.credit) - SUM(l.debit) as profit")
            ->pluck('profit', 'month');

        $chart = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = $now->copy()->startOfMonth()->subMonths($i)->format('Y-m');
            $chart[] = [
                'month' => $m,
                'sales_units' => (int) ($salesByMonth[$m]->units ?? 0),
                'sales_amount' => Money::str(Money::of($salesByMonth[$m]->amount ?? 0)),
                'purchase_units' => (int) ($purchasesByMonth[$m]->units ?? 0),
                'purchase_amount' => Money::str(Money::of($purchasesByMonth[$m]->amount ?? 0)),
                'net_profit' => Money::str(Money::of($profitByMonth[$m] ?? 0)),
            ];
        }

        return [
            'month' => $now->format('Y-m'),
            'motorcycles' => [
                'total' => (int) $statusCounts->sum(),
                'tersedia' => (int) ($statusCounts[Motorcycle::STATUS_TERSEDIA] ?? 0),
                'perbaikan' => (int) ($statusCounts[Motorcycle::STATUS_PERBAIKAN] ?? 0),
                'dipesan' => (int) ($statusCounts[Motorcycle::STATUS_DIPESAN] ?? 0),
                'terjual' => (int) ($statusCounts[Motorcycle::STATUS_TERJUAL] ?? 0),
            ],
            'outstanding' => [
                'leasing_receivable' => $balance['assets']['leasing_receivable'],
                'leasing_waiting' => DB::table('sales')->where('disbursement_status', 'menunggu')->count(),
                'customer_deposits' => $balance['liabilities']['customer_deposits'],
                'deposits_unlinked' => DB::table('customer_deposits')->where('status', 'aktif')->whereNull('motorcycle_id')->count(),
                'cash' => $balance['assets']['cash_and_bank'],
                'cash_only' => $balance['assets']['cash'],
                'bank' => $balance['assets']['bank'],
                'supplies' => $balance['assets']['supplies'],
            ],
            'this_month' => [
                'purchase_units' => DB::table('purchases')->whereBetween('purchase_date', [$monthStart, $monthEnd])->where('payment_method', '!=', 'saldo_awal')->count(),
                'purchase_amount' => Money::str(Money::of(DB::table('purchases')->whereBetween('purchase_date', [$monthStart, $monthEnd])->where('payment_method', '!=', 'saldo_awal')->sum('purchase_price'))),
                'gross_profit' => $income['gross_profit'],
                'sale_units' => DB::table('sales')->whereBetween('sale_date', [$monthStart, $monthEnd])->count(),
                'sale_amount' => $income['revenue'],
                'net_profit' => $income['net_profit'],
            ],
            'chart' => $chart,
            'inventory' => $balance['assets']['inventory'],
            'stock_age' => $this->stockAge($stock),
            'oldest_stock' => collect($stock['items'])->sortByDesc('days_in_stock')->take(5)->values(),
            'alerts' => $this->alerts($now, $stock, $balance),
            'accuracy' => $this->reports->predictionAccuracy($now->copy()->subMonths(11)->startOfMonth()->toDateString(), $now->toDateString())['summary'],
            'latest_motorcycles' => Motorcycle::latest('id')->limit(5)
                ->get(['id', 'vehicle_code', 'brand', 'model', 'year', 'status']),
            'latest_sales' => DB::table('sales as s')->join('motorcycles as m', 'm.id', '=', 's.motorcycle_id')
                ->orderByDesc('s.sale_date')->orderByDesc('s.id')->limit(5)
                ->get(['s.sale_number', 's.sale_date', 's.sale_type', 'm.id as motorcycle_id', 'm.brand', 'm.model', 's.sale_price', 's.gross_profit']),
        ];
    }

    /** Jumlah unit di showroom menurut lama di stok. */
    private function stockAge(array $stock): array
    {
        $items = collect($stock['items']);

        return [
            ['label' => '0 - 30 hari', 'units' => $items->where('days_in_stock', '<=', 30)->count(), 'tone' => 'emerald'],
            ['label' => '31 - 60 hari', 'units' => $items->whereBetween('days_in_stock', [31, 60])->count(), 'tone' => 'amber'],
            ['label' => 'Lebih dari 60 hari', 'units' => $items->where('days_in_stock', '>', 60)->count(), 'tone' => 'rose'],
        ];
    }

    /** Hal yang perlu ditindaklanjuti pemilik. tone: rose (penting), amber (perhatian), sky (info). */
    private function alerts(Carbon $now, array $stock, array $balance): array
    {
        $out = [];
        foreach ($balance['assets']['accounts'] as $a) {
            if (in_array($a['code'], \App\Models\Account::cashCodes(), true) && (float) $a['amount'] < 0) {
                $out[] = ['tone' => 'rose', 'text' => "Saldo {$a['name']} minus", 'link' => '/laporan'];
            }
        }
        if (! $balance['is_balanced']) {
            $out[] = ['tone' => 'rose', 'text' => 'Neraca tidak seimbang', 'link' => '/laporan'];
        }
        $problems = count(app(IntegrityCheck::class)->problems());
        if ($problems > 0) {
            $out[] = ['tone' => 'rose', 'text' => "{$problems} data transaksi dan jurnal tidak sinkron", 'link' => '/jurnal'];
        }
        $old = collect($stock['items'])->where('days_in_stock', '>', 60)->count();
        if ($old > 0) {
            $out[] = ['tone' => 'amber', 'text' => "{$old} motor lebih dari 60 hari belum terjual", 'link' => '/rekomendasi'];
        }
        $leasing = DB::table('sales')->where('disbursement_status', 'menunggu')
            ->where('sale_date', '<', $now->copy()->subDays(14)->toDateString())->count();
        if ($leasing > 0) {
            $out[] = ['tone' => 'amber', 'text' => "{$leasing} piutang leasing lebih dari 14 hari belum cair", 'link' => '/leasing'];
        }
        $deposits = DB::table('customer_deposits')->where('status', 'aktif')
            ->where('deposit_date', '<', $now->copy()->subDays(30)->toDateString())->count();
        if ($deposits > 0) {
            $out[] = ['tone' => 'amber', 'text' => "{$deposits} uang muka lebih dari 30 hari belum diselesaikan", 'link' => '/uang-muka'];
        }
        $lastMonthEnd = $now->copy()->startOfMonth()->subDay()->toDateString();
        $until = PeriodLock::lockedUntil();
        if ((! $until || $until < $lastMonthEnd) && DB::table('journal_entries')->where('entry_date', '<=', $lastMonthEnd)->exists()) {
            $out[] = ['tone' => 'sky', 'text' => 'Buku '.PeriodLock::label($lastMonthEnd).' belum ditutup', 'link' => '/tutup-buku'];
        }
        if (! DB::table('supply_counts')->where('period', substr($lastMonthEnd, 0, 7))->exists()
            && DB::table('supply_purchases')->where('purchase_date', '<=', $lastMonthEnd)->exists()) {
            $out[] = ['tone' => 'sky', 'text' => 'Hitung fisik perlengkapan '.PeriodLock::label($lastMonthEnd).' belum dicatat', 'link' => '/perlengkapan'];
        }

        return $out;
    }
}
