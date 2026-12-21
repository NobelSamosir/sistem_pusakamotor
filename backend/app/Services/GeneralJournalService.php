<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Purchase;
use Illuminate\Support\Facades\DB;

/**
 * Jurnal umum manual (koreksi dan penyesuaian) serta saldo awal.
 * Akun yang dirinci per unit atau per transaksi (persediaan, piutang leasing, uang muka)
 * tidak boleh dijurnal manual supaya rinciannya tetap sama dengan saldo akunnya.
 */
class GeneralJournalService
{
    public const LOCKED_ACCOUNTS = [Account::PERSEDIAAN, Account::PIUTANG_LEASING, Account::UANG_MUKA];

    public function __construct(private JournalService $journal) {}

    /** @param array<int, array{account_code: string, debit?: mixed, credit?: mixed}> $lines */
    public function create(string $date, string $description, array $lines, ?int $userId = null): JournalEntry
    {
        return $this->journal->post($date, $description, JournalEntry::REF_GENERAL, null, $this->prepare($lines), $userId);
    }

    public function update(JournalEntry $entry, string $date, string $description, array $lines, ?int $userId = null): JournalEntry
    {
        if ($entry->reference_type !== JournalEntry::REF_GENERAL) {
            throw new BusinessRuleException('Jurnal ini bukan jurnal umum manual.');
        }
        $prepared = $this->prepare($lines);

        return DB::transaction(function () use ($entry, $date, $description, $prepared, $userId) {
            $entry->delete();

            return $this->journal->post($date, $description, JournalEntry::REF_GENERAL, null, $prepared, $userId);
        });
    }

    private function prepare(array $lines): array
    {
        $lines = array_values(array_filter($lines, fn ($l) => ! empty($l['account_code']) || (float) ($l['debit'] ?? 0) > 0 || (float) ($l['credit'] ?? 0) > 0));
        if (count($lines) < 2) {
            throw new BusinessRuleException('Jurnal umum minimal dua baris akun.');
        }
        $accounts = Account::whereIn('account_code', array_column($lines, 'account_code'))->get()->keyBy('account_code');
        $out = [];
        foreach ($lines as $i => $l) {
            $code = (string) ($l['account_code'] ?? '');
            $acc = $accounts[$code] ?? null;
            if (! $acc) {
                throw new BusinessRuleException('Baris '.($i + 1).': pilih akunnya.');
            }
            if (! $acc->is_active) {
                throw new BusinessRuleException("Akun {$code} {$acc->account_name} sudah tidak aktif.");
            }
            if (in_array($code, self::LOCKED_ACCOUNTS, true)) {
                throw new BusinessRuleException("Akun {$code} {$acc->account_name} dicatat per unit atau per transaksi. Koreksi lewat menu transaksinya.");
            }
            $debit = Money::of($l['debit'] ?? 0);
            $credit = Money::of($l['credit'] ?? 0);
            if ($debit->isPositive() === $credit->isPositive()) {
                throw new BusinessRuleException('Baris '.($i + 1).': isi debit atau kredit saja.');
            }
            $out[] = ['account' => $code, 'debit' => Money::str($debit), 'credit' => Money::str($credit)];
        }

        return $out;
    }

    /* ---------------------------------------------------------------- */
    /* Saldo awal                                                        */
    /* ---------------------------------------------------------------- */

    public function opening(): array
    {
        $entry = JournalEntry::with('lines.account')->where('reference_type', JournalEntry::REF_OPENING)->first();
        $line = fn ($code) => $entry?->lines->first(fn ($l) => $l->account->account_code === $code)?->debit ?? '0.00';
        $motors = Purchase::where('payment_method', 'saldo_awal');

        return [
            'id' => $entry?->id,
            'journal_number' => $entry?->journal_number,
            'entry_date' => $entry?->entry_date?->toDateString(),
            'cash' => Money::str(Money::of($line(Account::KAS))),
            'supplies' => Money::str(Money::of($line(Account::PERLENGKAPAN))),
            'banks' => Account::where('is_bank', true)->orderBy('account_code')->get()
                ->map(fn ($b) => ['code' => $b->account_code, 'name' => $b->account_name, 'active' => $b->is_active, 'amount' => Money::str(Money::of($line($b->account_code)))])
                ->filter(fn ($b) => $b['active'] || (float) $b['amount'] > 0)->values(),
            'motor_units' => (clone $motors)->count(),
            'motor_amount' => Money::str(Money::of((clone $motors)->sum('purchase_price'))),
            'locked' => $entry ? PeriodLock::isLocked($entry->entry_date->toDateString()) : false,
        ];
    }

    /**
     * Simpan saldo awal kas, bank, dan perlengkapan: Dr Kas, Dr Bank, Dr Perlengkapan / Cr Modal.
     * $banks berisi [kode akun bank => saldo].
     */
    public function saveOpening(string $date, mixed $cash, mixed $supplies, ?int $userId = null, array $banks = []): array
    {
        $cash = Money::of($cash ?: 0);
        $supplies = Money::of($supplies ?: 0);
        $bankCodes = Account::where('is_bank', true)->pluck('account_code')->all();
        $bankValues = [];
        foreach ($banks as $code => $amount) {
            if (! in_array((string) $code, $bankCodes, true)) {
                throw new BusinessRuleException("Akun {$code} bukan akun bank.");
            }
            $bankValues[(string) $code] = Money::of($amount ?: 0);
        }
        if ($cash->isNegative() || $supplies->isNegative() || collect($bankValues)->contains(fn ($v) => $v->isNegative())) {
            throw new BusinessRuleException('Saldo awal tidak boleh minus.');
        }

        DB::transaction(function () use ($date, $cash, $supplies, $bankValues, $userId) {
            JournalEntry::where('reference_type', JournalEntry::REF_OPENING)->get()->each->delete();
            $total = array_reduce($bankValues, fn ($t, $v) => $t->plus($v), $cash->plus($supplies));
            if ($total->isZero()) {
                return;
            }
            $lines = [];
            if ($cash->isPositive()) {
                $lines[] = ['account' => Account::KAS, 'debit' => Money::str($cash)];
            }
            foreach ($bankValues as $code => $v) {
                if ($v->isPositive()) {
                    $lines[] = ['account' => $code, 'debit' => Money::str($v)];
                }
            }
            if ($supplies->isPositive()) {
                $lines[] = ['account' => Account::PERLENGKAPAN, 'debit' => Money::str($supplies)];
            }
            $lines[] = ['account' => Account::MODAL, 'credit' => Money::str($total)];
            $this->journal->post($date, 'Saldo awal kas, bank, dan perlengkapan', JournalEntry::REF_OPENING, null, $lines, $userId);
        });

        return $this->opening();
    }
}
