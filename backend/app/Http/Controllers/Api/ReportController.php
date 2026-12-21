<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function stock(): JsonResponse
    {
        return response()->json($this->reports->stock());
    }

    public function purchasesSales(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return response()->json($this->reports->purchasesSales($from, $to));
    }

    public function incomeStatement(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return response()->json($this->reports->incomeStatement($from, $to));
    }

    public function balanceSheet(Request $request): JsonResponse
    {
        // ?date= (tanggal neraca) &from= (awal periode laba berjalan, default awal tahun)
        $data = $request->validate(['date' => ['nullable', 'date'], 'from' => ['nullable', 'date']]);
        $date = $data['date'] ?? now()->toDateString();
        if (isset($data['from']) && $data['from'] > $date) {
            $data['from'] = $date;
        }

        return response()->json($this->reports->balanceSheet($date, $data['from'] ?? null));
    }

    /** Laporan perubahan modal ?from=&to= */
    public function equityChanges(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return response()->json($this->reports->equityChanges($from, $to));
    }

    public function cashFlow(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return response()->json($this->reports->cashFlow($from, $to));
    }

    /** Buku besar ?from=&to=&account= (kosong = semua akun) */
    public function generalLedger(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $code = $request->validate(['account' => ['nullable', 'exists:accounts,account_code']])['account'] ?? null;

        return response()->json($this->reports->generalLedger($from, $to, $code));
    }

    public function trialBalance(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return response()->json($this->reports->trialBalance($from, $to));
    }

    public function predictionAccuracy(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);

        return response()->json($this->reports->predictionAccuracy($from, $to));
    }

    /** Periode default: bulan berjalan. */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return [
            $data['from'] ?? now()->startOfMonth()->toDateString(),
            $data['to'] ?? now()->endOfMonth()->toDateString(),
        ];
    }
}
