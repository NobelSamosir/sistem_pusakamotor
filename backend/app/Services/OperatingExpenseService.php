<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\MasterOption;
use App\Models\OperatingExpense;
use Illuminate\Support\Facades\DB;

/**
 * Beban operasional umum: Dr akun beban kategori / Cr Kas.
 * Pemakaian perlengkapan tidak lagi dicatat di sini (metode fisik, lihat SupplyService).
 * Data lama bersumber perlengkapan tetap tersimpan apa adanya.
 */
class OperatingExpenseService
{
    public function __construct(private JournalService $journal) {}

    /** @param array $data expense_date, category, description?, amount */
    public function create(array $data, ?int $userId = null): OperatingExpense
    {
        if (! Money::of($data['amount'] ?? 0)->isPositive()) {
            throw new BusinessRuleException('Nominal beban harus lebih dari 0.');
        }
        $amount = Money::str(Money::of($data['amount']));

        return DB::transaction(function () use ($data, $userId, $amount) {
            $expense = OperatingExpense::create([
                'user_id' => $userId,
                'expense_date' => $data['expense_date'],
                'category' => $data['category'],
                'description' => $data['description'] ?? null,
                'amount' => $amount,
                'source' => 'kas',
                'cash_account' => Account::cash($data['cash_account'] ?? null),
            ]);

            $this->journal->post(
                $data['expense_date'],
                'Beban '.MasterOption::labelOf('kategori_beban', $expense->category).($expense->description ? ': '.$expense->description : ''),
                JournalEntry::REF_OPERATING_EXPENSE,
                $expense->id,
                [
                    // Akun beban mengikuti pengaturan kategori (menu Pengaturan), cadangan Beban Operasional
                    ['account' => MasterOption::accountFor('kategori_beban', $expense->category, Account::BEBAN_OPERASIONAL), 'debit' => $amount],
                    ['account' => $expense->cash_account, 'credit' => $amount],
                ],
                $userId,
            );

            return $expense;
        });
    }

    /** Ubah beban: jurnal lama dihapus, data dan jurnal dibuat ulang dengan isian baru. */
    public function update(OperatingExpense $expense, array $data, ?int $userId = null): OperatingExpense
    {
        if ($expense->source === 'perlengkapan') {
            throw new BusinessRuleException('Beban ini dulu diambil dari stok perlengkapan (cara lama), jadi tidak bisa diubah. Hapus lalu catat ulang bila perlu.');
        }
        return DB::transaction(function () use ($expense, $data, $userId) {
            $this->delete($expense);

            return $this->create($data + ['cash_account' => $expense->cash_account], $userId);
        });
    }

    /** Hapus beban beserta jurnalnya. */
    public function delete(OperatingExpense $expense): void
    {
        DB::transaction(function () use ($expense) {
            $this->journal->deleteForReference(JournalEntry::REF_OPERATING_EXPENSE, $expense->id);
            $expense->delete();
        });
    }
}
