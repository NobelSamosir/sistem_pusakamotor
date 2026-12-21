<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JournalEntry;
use App\Services\CapitalService;
use App\Services\GeneralJournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JournalController extends Controller
{
    /** Jurnal umum per periode beserta barisnya. */
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            JournalEntry::with('lines.account:id,account_code,account_name')
                ->when($request->query('from'), fn ($q, $v) => $q->where('entry_date', '>=', $v))
                ->when($request->query('to'), fn ($q, $v) => $q->where('entry_date', '<=', $v))
                ->orderBy('entry_date')->orderBy('id')
                ->paginate($request->integer('per_page', 50))
        );
    }

    /** Jurnal manual setoran modal: Dr Kas / Cr Modal Pemilik. */
    public function storeCapital(Request $request, CapitalService $service): JsonResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'cash_account' => ['nullable', 'string', 'max:4'],
        ]);

        $entry = $service->deposit(
            $data['entry_date'],
            $data['amount'],
            $data['description'] ?? 'Setoran modal pemilik',
            $request->user()->id,
            $data['cash_account'] ?? null,
        );

        return response()->json($entry->load('lines.account'), 201);
    }

    /** Prive: pengambilan uang pribadi pemilik, Dr Prive / Cr Kas. */
    public function storeWithdrawal(Request $request, CapitalService $service): JsonResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'cash_account' => ['nullable', 'string', 'max:4'],
        ]);

        $entry = $service->withdraw(
            $data['entry_date'],
            $data['amount'],
            $data['description'] ?? 'Pengambilan pribadi pemilik (prive)',
            $request->user()->id,
            $data['cash_account'] ?? null,
        );

        return response()->json($entry->load('lines.account'), 201);
    }

    /** Pindah dana antara kas dan bank: Dr akun tujuan / Cr akun asal. */
    public function storeTransfer(Request $request, CapitalService $service): JsonResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'cash_account' => ['required', 'string', 'max:4'],
            'to_account' => ['required', 'string', 'max:4'],
        ], ['cash_account.required' => 'Pilih akun asal.', 'to_account.required' => 'Pilih akun tujuan.']);

        $entry = $service->transfer($data['entry_date'], $data['cash_account'], $data['to_account'], $data['amount'], $data['description'] ?? null, $request->user()->id);

        return response()->json($entry->load('lines.account'), 201);
    }

    /** Jurnal umum manual untuk koreksi atau penyesuaian (banyak baris, wajib seimbang). */
    public function storeGeneral(Request $request, GeneralJournalService $service): JsonResponse
    {
        $data = $this->generalRules($request);

        return response()->json($service->create($data['entry_date'], $data['description'], $data['lines'], $request->user()->id)->load('lines.account'), 201);
    }

    /** Ubah jurnal manual: setoran modal, prive, atau jurnal umum. */
    public function updateManual(Request $request, JournalEntry $journal, CapitalService $capital, GeneralJournalService $general): JsonResponse
    {
        if ($journal->reference_type === JournalEntry::REF_GENERAL) {
            $data = $this->generalRules($request);

            return response()->json($general->update($journal, $data['entry_date'], $data['description'], $data['lines'], $request->user()->id)->load('lines.account'));
        }

        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'cash_account' => ['nullable', 'string', 'max:4'],
            'to_account' => ['nullable', 'string', 'max:4'],
        ]);

        return response()->json($capital->updateEntry($journal, $data['entry_date'], $data['amount'], $data['description'] ?? null, $request->user()->id, $data['cash_account'] ?? null, $data['to_account'] ?? null)->load('lines.account'));
    }

    /** Hapus jurnal manual: setoran modal, prive, atau jurnal umum. */
    public function destroyManual(JournalEntry $journal, CapitalService $service): JsonResponse
    {
        $service->deleteEntry($journal);

        return response()->json(['message' => 'Jurnal sudah dihapus.']);
    }

    private function generalRules(Request $request): array
    {
        return $request->validate([
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:20'],
            'lines.*.account_code' => ['nullable', 'string'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
        ], [
            'description.required' => 'Keterangan jurnal wajib diisi.',
            'lines.min' => 'Jurnal umum minimal dua baris akun.',
        ]);
    }
}
