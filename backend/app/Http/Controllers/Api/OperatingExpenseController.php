<?php

namespace App\Http\Controllers\Api;

use App\Models\MasterOption;
use App\Http\Controllers\Controller;
use App\Models\OperatingExpense;
use App\Services\OperatingExpenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperatingExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            OperatingExpense::query()
                ->when($request->query('from'), fn ($q, $v) => $q->where('expense_date', '>=', $v))
                ->when($request->query('to'), fn ($q, $v) => $q->where('expense_date', '<=', $v))
                ->orderByDesc('expense_date')->orderByDesc('id')
                ->paginate($request->integer('per_page', 20))
        );
    }

    public function store(Request $request, OperatingExpenseService $service): JsonResponse
    {
        return response()->json($service->create($this->rules($request), $request->user()->id), 201);
    }

    public function update(Request $request, OperatingExpense $operatingExpense, OperatingExpenseService $service): JsonResponse
    {
        return response()->json($service->update($operatingExpense, $this->rules($request), $request->user()->id));
    }

    public function destroy(OperatingExpense $operatingExpense, OperatingExpenseService $service): JsonResponse
    {
        $service->delete($operatingExpense);

        return response()->json(['message' => 'Beban dan jurnalnya sudah dihapus.']);
    }

    private function rules(Request $request): array
    {
        return $request->validate([
            'expense_date' => ['required', 'date'],
            'category' => ['required', MasterOption::rule('kategori_beban')],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'cash_account' => ['nullable', 'string', 'max:4'],
        ]);
    }
}
