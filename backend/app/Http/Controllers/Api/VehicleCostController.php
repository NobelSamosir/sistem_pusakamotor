<?php

namespace App\Http\Controllers\Api;

use Closure;
use App\Http\Controllers\Controller;
use App\Models\MasterOption;
use App\Models\VehicleCost;
use App\Services\VehicleCostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VehicleCostController extends Controller
{
    /** ?motorcycle_id=1&from=&to= */
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            VehicleCost::with(['motorcycle:id,vehicle_code,frame_number,brand,model,year', 'batch:id,batch_number'])
                ->when($request->query('motorcycle_id'), fn ($q, $v) => $q->where('motorcycle_id', $v))
                ->when($request->query('from'), fn ($q, $v) => $q->where('cost_date', '>=', $v))
                ->when($request->query('to'), fn ($q, $v) => $q->where('cost_date', '<=', $v))
                ->orderByDesc('cost_date')->orderByDesc('id')
                ->paginate($request->integer('per_page', 20))
        );
    }

    /**
     * Satu kali input, beberapa item biaya untuk satu motor (satu jurnal majemuk).
     * Body: { motorcycle_id, cost_date, items: [{ cost_category, description?, amount, hpp_included }, ...] }
     */
    public function store(Request $request, VehicleCostService $service): JsonResponse
    {
        $data = $request->validate([
            'motorcycle_id' => ['required', 'exists:motorcycles,id'],
            'cost_date' => ['required', 'date'],
            'cash_account' => ['nullable', 'string', 'max:4'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.cost_category' => ['required', $this->categoryRule()],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.amount' => ['required', 'numeric', 'gt:0'],
            'items.*.hpp_included' => ['required', 'boolean'],
        ]);

        return response()->json($service->createBatch($data, $request->user()->id), 201);
    }

    /** Ubah satu item biaya; jurnal kelompoknya dibuat ulang. */
    public function update(Request $request, VehicleCost $vehicleCost, VehicleCostService $service): JsonResponse
    {
        return response()->json($service->update($vehicleCost, $request->validate($this->rules()), $request->user()->id));
    }

    public function destroy(VehicleCost $vehicleCost, VehicleCostService $service): JsonResponse
    {
        $service->delete($vehicleCost);

        return response()->json(['message' => 'Biaya dihapus dan jurnalnya disesuaikan.']);
    }

    private function rules(): array
    {
        return [
            'cost_date' => ['required', 'date'],
            'cost_category' => ['required', $this->categoryRule()],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'hpp_included' => ['required', 'boolean'],
            'cash_account' => ['nullable', 'string', 'max:4'],
        ];
    }

    /** Kategori diambil dari data master (menu Pengaturan). */
    private function categoryRule(): Closure
    {
        return MasterOption::rule('kategori_biaya');
    }
}
