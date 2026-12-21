<?php

namespace App\Http\Controllers\Api;

use App\Models\Customer;
use App\Models\MasterOption;
use App\Http\Controllers\Controller;
use App\Models\Motorcycle;
use App\Models\Sale;
use App\Services\SaleService;
use App\Services\PartyResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            Sale::with(['motorcycle:id,vehicle_code,frame_number,brand,model,year', 'customer:id,customer_name',
                'tradeIn:id,trade_in_sale_id,motorcycle_id', 'tradeIn.motorcycle:id,vehicle_code,brand,model,year'])
                ->when($request->query('from'), fn ($q, $v) => $q->where('sale_date', '>=', $v))
                ->when($request->query('to'), fn ($q, $v) => $q->where('sale_date', '<=', $v))
                ->when($request->query('sale_type'), fn ($q, $v) => $q->where('sale_type', $v))
                ->when($request->query('disbursement_status'), fn ($q, $v) => $q->where('disbursement_status', $v))
                ->orderByDesc('sale_date')->orderByDesc('id')
                ->paginate($request->integer('per_page', 20))
        );
    }

    public function store(Request $request, SaleService $service, PartyResolver $parties): JsonResponse
    {
        // Tukar tambah: data motor lama divalidasi sama seperti form pembelian
        $tradeInRules = [];
        if ($request->filled('trade_in')) {
            $request->merge(['trade_in' => array_merge($request->input('trade_in', []), [
                'motorcycle' => array_merge($request->input('trade_in.motorcycle', []), [
                    'frame_number' => Motorcycle::normalizeNumber($request->input('trade_in.motorcycle.frame_number')),
                    'engine_number' => Motorcycle::normalizeNumber($request->input('trade_in.motorcycle.engine_number')),
                ]),
            ])]);
            $tradeInRules = MotorcycleRules::rules(null, 'trade_in.motorcycle.') + [
                'trade_in.motorcycle' => ['required', 'array'],
                'trade_in.value' => ['required', 'numeric', 'gt:0'],
                'trade_in.recommendation_id' => ['nullable', 'exists:price_recommendations,id'],
            ];
        }

        $data = $request->validate($tradeInRules + [
            'motorcycle_id' => ['required', 'exists:motorcycles,id'],
            // customer_id dipakai bila pembeli sudah membayar uang muka; selain itu identitas diisi di form (buyer)
            'customer_id' => ['nullable', 'required_without:buyer', 'exists:customers,id'],
            'sale_date' => ['required', 'date'],
            'sale_price' => ['required', 'numeric', 'gt:0'],
            'sale_type' => ['nullable', 'in:tunai,kredit'],
            'leasing_company' => ['required_if:sale_type,kredit', 'nullable', 'string', 'max:100', MasterOption::rule('leasing')],
            'down_payment' => ['required_if:sale_type,kredit', 'nullable', 'numeric', 'min:0'],
            'deposit_id' => ['nullable', 'exists:customer_deposits,id'],
            'payment_method' => ['nullable', 'in:tunai,transfer'],
            'cash_account' => ['nullable', 'string', 'max:4'],
            'notes' => ['nullable', 'string'],
            'trade_in' => ['nullable', 'array'],
        ] + PartyResolver::rules('buyer.', 'customers', false), [
            'trade_in.value.gt' => 'Nilai tukar motor lama harus lebih dari 0.',
            'trade_in.motorcycle.frame_number.unique' => 'Nomor rangka motor lama sudah terdaftar di sistem.',
            'trade_in.motorcycle.engine_number.unique' => 'Nomor mesin motor lama sudah terdaftar di sistem.',
        ]);

        $sale = DB::transaction(function () use ($data, $service, $parties, $request) {
            if (empty($data['customer_id'])) {
                $data['customer_id'] = $parties->customer($data['buyer'])->id;
            }
            // Pembeli yang menyerahkan motor lama dicatat juga sebagai penjual motor itu
            if (! empty($data['trade_in'])) {
                $c = Customer::findOrFail($data['customer_id']);
                $data['trade_in']['supplier_id'] = $parties->supplier([
                    'name' => $c->customer_name, 'phone' => $c->phone, 'id_number' => $c->id_number,
                    'address' => $c->address, 'type' => $c->customer_type === 'dealer' ? 'dealer' : 'perorangan',
                ])->id;
            }

            return $service->create($data, $request->user()->id);
        });

        return response()->json($sale->load(['motorcycle', 'customer', 'tradeIn.motorcycle']), 201);
    }

    /** Hapus penjualan yang salah input; motor kembali ke stok dan uang muka aktif kembali. */
    public function destroy(Sale $sale, SaleService $service): JsonResponse
    {
        $service->delete($sale);

        return response()->json(['message' => 'Penjualan dan jurnalnya sudah dihapus. Motor kembali ke stok.']);
    }
}
