<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Account;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kode rekening (menu Pengaturan). Pengguna boleh menambah akun dan mengganti nama akun.
 * Akun inti terkunci; akun yang tidak dipakai lagi cukup dinonaktifkan, tidak dihapus,
 * supaya jurnal lama tetap utuh.
 */
class AccountController extends Controller
{
    public function index(): JsonResponse
    {
        $used = DB::table('journal_lines')->distinct()->pluck('account_id')->flip();

        return response()->json(Account::orderBy('account_code')->get()->map(fn ($a) => $a->toArray() + [
            'is_core' => in_array($a->account_code, Account::CORE, true),
            'is_used' => isset($used[$a->id]),
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'account_type' => ['required', Rule::in(array_keys(Account::TYPES))],
            'account_code' => ['required', 'digits:4', 'unique:accounts,account_code'],
            'account_name' => ['required', 'string', 'max:100'],
            'is_bank' => ['nullable', 'boolean'],
        ], [
            'account_code.unique' => 'Kode akun ini sudah dipakai.',
            'account_code.digits' => 'Kode akun harus 4 angka.',
        ]);
        [$digit, $normal] = Account::TYPES[$data['account_type']];
        if (! str_starts_with($data['account_code'], $digit)) {
            throw new BusinessRuleException("Akun {$data['account_type']} harus berkode awal {$digit}, misalnya {$digit}105.");
        }

        $data['is_bank'] = $data['account_type'] === 'aset' && ! empty($data['is_bank']);
        $account = Account::create($data + ['normal_balance' => $normal, 'is_active' => true]);

        return response()->json($account, 201);
    }

    /** Ganti nama, atau aktifkan/nonaktifkan akun yang bukan akun inti. */
    public function update(Request $request, Account $account): JsonResponse
    {
        $data = $request->validate([
            'account_name' => ['sometimes', 'required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('is_active', $data) && ! $data['is_active'] && in_array($account->account_code, Account::CORE, true)) {
            throw new BusinessRuleException("Akun {$account->account_code} adalah akun inti yang dipakai jurnal otomatis, jadi tidak bisa dinonaktifkan.");
        }
        $account->update($data);

        return response()->json($account);
    }
}
