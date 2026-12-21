<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\JournalEntry;
use App\Services\BackupService;
use App\Services\GeneralJournalService;
use App\Services\PeriodLock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Saldo awal, tutup buku, riwayat aktivitas, dan cadangan data. */
class AccountingController extends Controller
{
    public function opening(GeneralJournalService $service): JsonResponse
    {
        return response()->json($service->opening());
    }

    public function saveOpening(Request $request, GeneralJournalService $service): JsonResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'cash' => ['nullable', 'numeric', 'min:0'],
            'supplies' => ['nullable', 'numeric', 'min:0'],
            'banks' => ['nullable', 'array'],
            'banks.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        return response()->json($service->saveOpening($data['entry_date'], $data['cash'] ?? 0, $data['supplies'] ?? 0, $request->user()->id, $data['banks'] ?? []));
    }

    /** Status tutup buku dan daftar bulan yang bisa ditutup. */
    public function periodLock(): JsonResponse
    {
        $until = PeriodLock::lockedUntil();
        $first = JournalEntry::min('entry_date');
        $today = Carbon::now('Asia/Jakarta');
        $months = [];
        if ($first) {
            $m = Carbon::parse($until ? Carbon::parse($until)->addDay() : $first)->startOfMonth();
            while ($m->copy()->endOfMonth()->lt($today->copy()->startOfDay())) {
                $months[] = ['value' => $m->format('Y-m'), 'label' => PeriodLock::label($m->toDateString())];
                $m->addMonth();
            }
        }

        return response()->json([
            'locked_until' => $until,
            'locked_label' => $until ? PeriodLock::label($until) : null,
            'closable' => $months,
        ]);
    }

    public function closePeriod(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        PeriodLock::close($data['month']);

        return $this->periodLock();
    }

    public function reopenPeriod(): JsonResponse
    {
        PeriodLock::reopen();

        return $this->periodLock();
    }

    /** Riwayat aktivitas ?from=&to=&page= */
    public function activityLogs(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $tz = 'Asia/Jakarta';

        return response()->json(
            ActivityLog::with('user:id,name')
                ->when($data['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v, $tz)->startOfDay()->utc()))
                ->when($data['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', Carbon::parse($v, $tz)->endOfDay()->utc()))
                ->orderByDesc('id')
                ->paginate(25)
        );
    }

    /** Unduh cadangan seluruh data (ZIP berisi data.json dan gambar). */
    public function backup(Request $request, BackupService $backup): BinaryFileResponse
    {
        [$path, $name] = $backup->make();
        ActivityLog::record('Unduh', 'Cadangan data', $name, null, $request->user()->id);

        return response()->download($path, $name)->deleteFileAfterSend(true);
    }

    public function lastBackup(): JsonResponse
    {
        $last = ActivityLog::where('module', 'Cadangan data')->latest('id')->first();

        return response()->json(['last' => $last?->created_at?->toIso8601String()]);
    }
}
