<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\JournalEntry;
use Illuminate\Support\Facades\DB;

/**
 * Transaksi pemilik:
 *  - setoran modal: Dr Kas / Cr Modal Pemilik
 *  - prive (pengambilan pribadi): Dr Prive Pemilik / Cr Kas
 */
class CapitalService
{
    public function __construct(private JournalService $journal) {}

    public function deposit(string $date, string|int|float $amount, string $description = 'Setoran modal pemilik', ?int $userId = null, ?string $cash = null): JournalEntry
    {
        $value = Money::of($amount);
        if (! $value->isPositive()) {
            throw new BusinessRuleException('Setoran modal harus lebih dari 0.');
        }

        return $this->journal->post($date, $description, JournalEntry::REF_MANUAL, null, [
            ['account' => Account::cash($cash), 'debit' => Money::str($value)],
            ['account' => Account::MODAL, 'credit' => Money::str($value)],
        ], $userId);
    }

    public function withdraw(string $date, string|int|float $amount, string $description = 'Pengambilan pribadi pemilik (prive)', ?int $userId = null, ?string $cash = null): JournalEntry
    {
        $value = Money::of($amount);
        if (! $value->isPositive()) {
            throw new BusinessRuleException('Nominal prive harus lebih dari 0.');
        }
        $cash = Account::cash($cash);
        $this->ensureBalance($cash, $date, $value, 'prive');

        return $this->journal->post($date, $description, JournalEntry::REF_PRIVE, null, [
            ['account' => Account::PRIVE, 'debit' => Money::str($value)],
            ['account' => $cash, 'credit' => Money::str($value)],
        ], $userId);
    }

    /** Pindah dana antara kas dan bank, misalnya setor tunai ke bank atau tarik tunai dari bank. */
    public function transfer(string $date, ?string $from, ?string $to, string|int|float $amount, ?string $description = null, ?int $userId = null): JournalEntry
    {
        $value = Money::of($amount);
        if (! $value->isPositive()) {
            throw new BusinessRuleException('Nominal pindah dana harus lebih dari 0.');
        }
        $from = Account::cash($from);
        $to = Account::cash($to);
        if ($from === $to) {
            throw new BusinessRuleException('Akun asal dan akun tujuan tidak boleh sama.');
        }
        $this->ensureBalance($from, $date, $value, 'dipindahkan');
        $names = Account::whereIn('account_code', [$from, $to])->pluck('account_name', 'account_code');

        return $this->journal->post($date, $description ?: "Pindah dana dari {$names[$from]} ke {$names[$to]}", JournalEntry::REF_TRANSFER, null, [
            ['account' => $to, 'debit' => Money::str($value)],
            ['account' => $from, 'credit' => Money::str($value)],
        ], $userId);
    }

    /** Ubah setoran modal, prive, atau pindah dana. Akun kas/bank lama dipakai bila tidak diganti. */
    public function updateEntry(JournalEntry $entry, string $date, string|int|float $amount, ?string $description, ?int $userId = null, ?string $cash = null, ?string $to = null): JournalEntry
    {
        $this->ensureManual($entry, [JournalEntry::REF_MANUAL, JournalEntry::REF_PRIVE, JournalEntry::REF_TRANSFER]);
        $lines = $entry->lines()->with('account')->get();
        $debit = $lines->first(fn ($l) => Money::of($l->debit)->isPositive())?->account->account_code;
        $credit = $lines->first(fn ($l) => Money::of($l->credit)->isPositive())?->account->account_code;

        return DB::transaction(function () use ($entry, $date, $amount, $description, $userId, $cash, $to, $debit, $credit) {
            $type = $entry->reference_type;
            $entry->delete();

            return match ($type) {
                JournalEntry::REF_PRIVE => $this->withdraw($date, $amount, $description ?: 'Pengambilan pribadi pemilik (prive)', $userId, $cash ?: $credit),
                JournalEntry::REF_TRANSFER => $this->transfer($date, $cash ?: $credit, $to ?: $debit, $amount, $description, $userId),
                default => $this->deposit($date, $amount, $description ?: 'Setoran modal pemilik', $userId, $cash ?: $debit),
            };
        });
    }

    /** Saldo akun kas/bank sampai $date harus cukup. */
    private function ensureBalance(string $cash, string $date, $value, string $what): void
    {
        $saldo = DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('a.account_code', $cash)->where('e.entry_date', '<=', $date)
            ->selectRaw('COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) as saldo')->value('saldo');
        if ($value->isGreaterThan(Money::of($saldo ?? 0))) {
            $name = Account::where('account_code', $cash)->value('account_name');
            throw new BusinessRuleException("Saldo {$name} tidak cukup untuk {$what} sebesar itu.");
        }
    }

    public function deleteEntry(JournalEntry $entry): void
    {
        $this->ensureManual($entry, JournalEntry::MANUAL_TYPES);
        $entry->delete();
    }

    private function ensureManual(JournalEntry $entry, array $types = [JournalEntry::REF_MANUAL, JournalEntry::REF_PRIVE]): void
    {
        if (! in_array($entry->reference_type, $types, true)) {
            throw new BusinessRuleException('Jurnal ini dibuat otomatis oleh transaksi. Ubah atau hapus dari menu transaksinya.');
        }
    }
}
