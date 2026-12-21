<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MasterOption;
use App\Models\SupplyCount;
use App\Models\SupplyPurchase;
use App\Models\SupplyUsage;
use App\Services\Money;
use App\Services\SupplyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Perlengkapan metode fisik: pembelian, catatan pemakaian, dan hitung fisik akhir bulan. */
class SupplyController extends Controller
{
    public function index(SupplyService $supplies): JsonResponse
    {
        $labels = MasterOption::group('barang_perlengkapan')->pluck('label', 'value');
        $label = fn ($v) => $labels[$v] ?? $v;
        $today = now('Asia/Jakarta')->toDateString(); // tanggal WIB, bukan UTC

        return response()->json([
            'balance' => Money::str($supplies->balance()),
            'last_count_date' => $supplies->lastCountDate(),
            'stock' => $supplies->estimates($today),
            'purchases' => SupplyPurchase::orderByDesc('purchase_date')->orderByDesc('id')->limit(100)->get()
                ->map(fn ($p) => $p->toArray() + ['item_label' => $p->item ? $label($p->item) : null]),
            'usages' => SupplyUsage::with('motorcycle:id,vehicle_code,brand,model')->orderByDesc('usage_date')->orderByDesc('id')->limit(100)->get()
                ->map(fn ($u) => $u->toArray() + ['item_label' => $label($u->item)]),
            'counts' => SupplyCount::with('items')->orderByDesc('count_date')->limit(24)->get()
                ->map(fn ($c) => $c->toArray() + ['items_label' => $c->items->map(fn ($i) => $label($i->item))]),
        ]);
    }

    /* Pembelian */
    public function store(Request $request, SupplyService $supplies): JsonResponse
    {
        return response()->json($supplies->purchase($this->purchaseRules($request), $request->user()->id), 201);
    }

    public function update(Request $request, SupplyPurchase $supply, SupplyService $supplies): JsonResponse
    {
        return response()->json($supplies->update($supply, $this->purchaseRules($request), $request->user()->id));
    }

    public function destroy(SupplyPurchase $supply, SupplyService $supplies): JsonResponse
    {
        $supplies->delete($supply);

        return response()->json(['message' => 'Pembelian perlengkapan dan jurnalnya sudah dihapus.']);
    }

    /* Pemakaian */
    public function storeUsage(Request $request, SupplyService $supplies): JsonResponse
    {
        return response()->json($supplies->recordUsage($this->usageRules($request), $request->user()->id), 201);
    }

    public function updateUsage(Request $request, SupplyUsage $usage, SupplyService $supplies): JsonResponse
    {
        return response()->json($supplies->recordUsage($this->usageRules($request), $request->user()->id, $usage));
    }

    public function destroyUsage(SupplyUsage $usage, SupplyService $supplies): JsonResponse
    {
        $supplies->deleteUsage($usage);

        return response()->json(['message' => 'Catatan pemakaian dihapus.']);
    }

    /* Hitung fisik */
    public function countPreview(Request $request, SupplyService $supplies): JsonResponse
    {
        $date = $request->validate(['date' => ['required', 'date']])['date'];

        return response()->json([
            'date' => $date,
            'book_value' => Money::str($supplies->balance($date)),
            'last_count_date' => $supplies->lastCountDate(),
            'items' => $supplies->estimates($date),
        ]);
    }

    public function storeCount(Request $request, SupplyService $supplies): JsonResponse
    {
        $data = $request->validate([
            'count_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item' => ['required', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.value' => ['nullable', 'numeric', 'min:0'],
        ]);

        return response()->json($supplies->count($data, $request->user()->id), 201);
    }

    public function destroyCount(SupplyCount $count, SupplyService $supplies): JsonResponse
    {
        $supplies->deleteCount($count);

        return response()->json(['message' => 'Hitung fisik dan jurnal penyesuaiannya sudah dihapus.']);
    }

    private function purchaseRules(Request $request): array
    {
        return $request->validate([
            'purchase_date' => ['required', 'date'],
            'item' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'vendor' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'cash_account' => ['nullable', 'string', 'max:4'],
        ]);
    }

    private function usageRules(Request $request): array
    {
        return $request->validate([
            'usage_date' => ['required', 'date'],
            'item' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'motorcycle_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
