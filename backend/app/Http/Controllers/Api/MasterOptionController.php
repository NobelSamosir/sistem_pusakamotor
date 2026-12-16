<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\MasterOption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Data master untuk isi dropdown (menu Pengaturan). Pilihan yang sudah dipakai transaksi
 * tidak bisa dihapus, hanya dinonaktifkan, supaya data lama tetap terbaca.
 */
class MasterOptionController extends Controller
{
    /** Tempat setiap grup dipakai di transaksi: [tabel, kolom nilai, kolom induk?] */
    private const USAGE = [
        'merek' => [['motorcycles', 'brand']],
        'model' => [['motorcycles', 'model', 'brand']],
        'leasing' => [['sales', 'leasing_company']],
        'kategori_biaya' => [['vehicle_costs', 'cost_category']],
        'kategori_beban' => [['operating_expenses', 'category']],
        'jenis_pendapatan' => [['document_services', 'service_type']],
        'satuan' => [['master_options', 'unit']], // dipakai barang perlengkapan
        'barang_perlengkapan' => [['supply_purchases', 'item'], ['supply_usages', 'item']],
    ];

    /** Semua pilihan aktif, dikelompokkan per grup, untuk dropdown di form. */
    public function options(): JsonResponse
    {
        $rows = MasterOption::active()->orderBy('sort_order')->orderBy('label')->get(['group', 'value', 'label', 'parent', 'unit', 'account_code', 'ml_known']);

        return response()->json(collect(array_keys(MasterOption::GROUPS))->mapWithKeys(
            fn ($g) => [$g => $rows->where('group', $g)->values()]
        ));
    }

    /** Daftar lengkap satu grup (aktif dan nonaktif) untuk menu Pengaturan. ?group= */
    public function index(Request $request): JsonResponse
    {
        $group = $request->validate(['group' => ['required', Rule::in(array_keys(MasterOption::GROUPS))]])['group'];
        $rows = MasterOption::group($group)->orderBy('parent')->orderBy('sort_order')->orderBy('label')->get();

        return response()->json($rows->map(fn ($o) => $o->toArray() + ['is_used' => $this->isUsed($o)]));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'group' => ['required', Rule::in(array_keys(MasterOption::GROUPS))],
            'label' => ['required', 'string', 'max:100'],
            'parent' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'string', 'max:20'],
            'account_code' => ['nullable', 'string', 'max:10'],
        ]);
        $group = $data['group'];
        $label = trim(preg_replace('/\s+/', ' ', $data['label']));
        $parent = trim((string) ($data['parent'] ?? ''));

        if ($group === 'model' && ! MasterOption::findActive('merek', $parent)) {
            throw new BusinessRuleException('Pilih merek yang sudah ada untuk model baru ini.');
        }
        if ($group === 'barang_perlengkapan' && ! MasterOption::findActive('satuan', $data['unit'] ?? null)) {
            throw new BusinessRuleException('Pilih satuan untuk barang perlengkapan ini.');
        }
        $this->checkAccount($group, $data['account_code'] ?? null);

        $value = in_array($group, MasterOption::CODED, true) ? Str::slug($label, '_') : $label;
        if ($value === '') {
            throw new BusinessRuleException('Nama pilihan tidak boleh kosong.');
        }
        $exists = MasterOption::group($group)->where('parent', $group === 'model' ? $parent : '')
            ->whereRaw('LOWER(value) = ?', [mb_strtolower($value)])->first();
        if ($exists) {
            throw new BusinessRuleException("\"{$exists->label}\" sudah ada".($exists->is_active ? '.' : ' tetapi nonaktif. Aktifkan lagi dari daftar.'));
        }

        $option = MasterOption::create([
            'group' => $group,
            'value' => $value,
            'label' => $label,
            'parent' => $group === 'model' ? $parent : '',
            'unit' => $group === 'barang_perlengkapan' ? $data['unit'] : null,
            'account_code' => in_array($group, ['kategori_beban', 'jenis_pendapatan'], true)
                ? (($data['account_code'] ?? null) ?: ($group === 'kategori_beban' ? Account::BEBAN_OPERASIONAL : Account::PENDAPATAN_LAIN)) : null,
            'ml_known' => false,
            'is_active' => true,
            'sort_order' => (int) MasterOption::group($group)->max('sort_order') + 1,
        ]);

        return response()->json($option, 201);
    }

    /** Ubah label (grup berkode), akun, satuan, atau status aktif. */
    public function update(Request $request, MasterOption $masterOption): JsonResponse
    {
        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:100'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:20'],
            'account_code' => ['sometimes', 'nullable', 'string', 'max:10'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $group = $masterOption->group;
        if (isset($data['label']) && ! in_array($group, MasterOption::CODED, true) && $data['label'] !== $masterOption->label) {
            throw new BusinessRuleException('Nama '.strtolower(MasterOption::GROUPS[$group]).' tidak bisa diganti karena tersimpan di transaksi. Tambahkan pilihan baru lalu nonaktifkan yang lama.');
        }
        if (array_key_exists('account_code', $data)) {
            $this->checkAccount($group, $data['account_code']);
        }
        if (array_key_exists('unit', $data) && $group === 'barang_perlengkapan' && ! MasterOption::findActive('satuan', $data['unit'])) {
            throw new BusinessRuleException('Pilih satuan yang ada di daftar.');
        }
        $masterOption->update(array_intersect_key($data, array_flip(['label', 'unit', 'account_code', 'is_active'])));

        return response()->json($masterOption);
    }

    /** Hapus hanya pilihan yang belum pernah dipakai. */
    public function destroy(MasterOption $masterOption): JsonResponse
    {
        if ($this->isUsed($masterOption)) {
            throw new BusinessRuleException('Pilihan ini sudah dipakai di transaksi, jadi tidak bisa dihapus. Nonaktifkan saja supaya tidak muncul lagi di form.');
        }
        if ($masterOption->group === 'merek' && MasterOption::group('model')->where('parent', $masterOption->value)->exists()) {
            throw new BusinessRuleException('Merek ini masih punya model. Hapus atau nonaktifkan modelnya terlebih dahulu.');
        }
        $masterOption->delete();

        return response()->json(['message' => 'Pilihan dihapus.']);
    }

    private function isUsed(MasterOption $o): bool
    {
        foreach (self::USAGE[$o->group] ?? [] as $use) {
            [$table, $column] = $use;
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            $q = DB::table($table)->where($column, $o->value);
            if (isset($use[2])) {
                $q->where($use[2], $o->parent);
            }
            if ($q->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Kategori beban harus ke akun beban aktif; jenis pendapatan ke akun pendapatan aktif selain penjualan. */
    private function checkAccount(string $group, ?string $code): void
    {
        if (! $code || ! in_array($group, ['kategori_beban', 'jenis_pendapatan'], true)) {
            return;
        }
        $type = $group === 'kategori_beban' ? 'beban' : 'pendapatan';
        $ok = Account::where('account_code', $code)->where('account_type', $type)->where('is_active', true)
            ->where('account_code', '!=', Account::PENDAPATAN)->exists();
        if (! $ok) {
            throw new BusinessRuleException("Pilih akun {$type} yang aktif untuk kategori ini.");
        }
    }
}
