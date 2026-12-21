<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\MasterOption;
use App\Models\Motorcycle;
use App\Models\SupplyCount;
use App\Models\SupplyPurchase;
use App\Models\SupplyUsage;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Perlengkapan = bahan habis pakai (cat, dempul, amplas, oli, kain poles), metode fisik.
 *  - dibeli:   barang, jumlah, satuan, harga. Dr Perlengkapan / Cr Kas
 *  - dipakai:  hanya dicatat jumlah dan satuannya. Tanpa jurnal dan tidak masuk HPP motor
 *  - akhir bulan: hitung fisik sisa barang. Nilai yang terpakai = saldo buku - nilai sisa fisik,
 *               dijurnal Dr Beban Perlengkapan / Cr Perlengkapan
 * Bulan yang sudah dihitung fisik dikunci untuk pembelian supaya saldonya tidak berubah lagi.
 */
class SupplyService
{
    public function __construct(private JournalService $journal) {}

    /* ---------------------------------------------------------------- */
    /* Pembelian                                                         */
    /* ---------------------------------------------------------------- */

    /** @param array $data purchase_date, item, quantity, amount, vendor?, description? */
    public function purchase(array $data, ?int $userId = null): SupplyPurchase
    {
        if (! Money::of($data['amount'] ?? 0)->isPositive()) {
            throw new BusinessRuleException('Nominal pembelian perlengkapan harus lebih dari 0.');
        }
        if (! Money::of($data['quantity'] ?? 0)->isPositive()) {
            throw new BusinessRuleException('Jumlah barang yang dibeli harus lebih dari 0.');
        }
        $item = $this->item($data['item'] ?? null);
        $this->ensureOpen($data['purchase_date']);

        return DB::transaction(function () use ($data, $userId, $item) {
            $p = SupplyPurchase::create([
                'user_id' => $userId,
                'purchase_date' => $data['purchase_date'],
                'item' => $item->value,
                'quantity' => Money::str(Money::of($data['quantity'])),
                'unit' => $item->unit,
                'description' => $data['description'] ?? null,
                'vendor' => $data['vendor'] ?? null,
                'amount' => Money::str(Money::of($data['amount'])),
                'cash_account' => Account::cash($data['cash_account'] ?? null),
            ]);

            $qty = $this->qty($p->quantity);
            $this->journal->post($data['purchase_date'], "Pembelian perlengkapan: {$item->label} {$qty} {$item->unit}",
                JournalEntry::REF_SUPPLY_PURCHASE, $p->id, [
                    ['account' => Account::PERLENGKAPAN, 'debit' => $p->amount],
                    ['account' => $p->cash_account, 'credit' => $p->amount],
                ], $userId);

            return $p;
        });
    }

    /** Ubah pembelian perlengkapan. */
    public function update(SupplyPurchase $purchase, array $data, ?int $userId = null): SupplyPurchase
    {
        return DB::transaction(function () use ($purchase, $data, $userId) {
            $this->delete($purchase, Money::of($data['amount'] ?? 0));

            return $this->purchase($data + ['cash_account' => $purchase->cash_account], $userId);
        });
    }

    /** Hapus pembelian perlengkapan, asal bulannya belum dihitung fisik dan saldo tidak minus. */
    public function delete(SupplyPurchase $purchase, ?BigDecimal $replacement = null): void
    {
        $this->ensureOpen($purchase->purchase_date->toDateString());
        $after = $this->balance()->minus(Money::of($purchase->amount))->plus($replacement ?? Money::of(0));
        if ($after->isNegative()) {
            throw new BusinessRuleException('Saldo perlengkapan akan menjadi minus bila pembelian ini dihapus.');
        }
        DB::transaction(function () use ($purchase) {
            $this->journal->deleteForReference(JournalEntry::REF_SUPPLY_PURCHASE, $purchase->id);
            $purchase->delete();
        });
    }

    /* ---------------------------------------------------------------- */
    /* Pemakaian (tanpa jurnal)                                           */
    /* ---------------------------------------------------------------- */

    /** @param array $data usage_date, item, quantity, motorcycle_id?, notes? */
    public function recordUsage(array $data, ?int $userId = null, ?SupplyUsage $usage = null): SupplyUsage
    {
        if (! Money::of($data['quantity'] ?? 0)->isPositive()) {
            throw new BusinessRuleException('Jumlah yang dipakai harus lebih dari 0.');
        }
        $item = $this->item($data['item'] ?? null, (bool) $usage);
        if (! empty($data['motorcycle_id']) && ! Motorcycle::whereKey($data['motorcycle_id'])->exists()) {
            throw new BusinessRuleException('Motor yang dipilih tidak ditemukan.');
        }
        $values = [
            'usage_date' => $data['usage_date'],
            'item' => $item->value,
            'quantity' => Money::str(Money::of($data['quantity'])),
            'unit' => $item->unit,
            'motorcycle_id' => $data['motorcycle_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
        if ($usage) {
            $usage->update($values);

            return $usage;
        }

        return SupplyUsage::create($values + ['user_id' => $userId]);
    }

    public function deleteUsage(SupplyUsage $usage): void
    {
        $usage->delete();
    }

    /* ---------------------------------------------------------------- */
    /* Hitung fisik akhir bulan                                           */
    /* ---------------------------------------------------------------- */

    /**
     * Perkiraan sisa setiap barang pada tanggal tertentu menurut catatan:
     * sisa hitung fisik terakhir + pembelian - pemakaian sesudahnya.
     */
    public function estimates(string $date): array
    {
        $last = SupplyCount::with('items')->where('count_date', '<=', $date)->orderByDesc('count_date')->first();
        $from = $last?->count_date->toDateString();
        $base = $last ? $last->items->keyBy('item') : collect();

        $bought = SupplyPurchase::whereNotNull('item')->where('purchase_date', '<=', $date)
            ->when($from, fn ($q) => $q->where('purchase_date', '>', $from))
            ->groupBy('item')->selectRaw('item, SUM(quantity) as qty')->pluck('qty', 'item');
        $used = SupplyUsage::where('usage_date', '<=', $date)
            ->when($from, fn ($q) => $q->where('usage_date', '>', $from))
            ->groupBy('item')->selectRaw('item, SUM(quantity) as qty')->pluck('qty', 'item');

        $items = MasterOption::group('barang_perlengkapan')->orderBy('sort_order')->orderBy('label')->get()
            ->filter(fn ($o) => $o->is_active || $base->has($o->value) || $bought->has($o->value) || $used->has($o->value));

        return $items->map(function ($o) use ($base, $bought, $used, $date) {
            $awal = Money::of($base[$o->value]->quantity ?? 0);
            $beli = Money::of($bought[$o->value] ?? 0);
            $pakai = Money::of($used[$o->value] ?? 0);
            $qty = $awal->plus($beli)->minus($pakai);
            $price = $this->lastUnitPrice($o->value, $date);

            return [
                'item' => $o->value,
                'label' => $o->label,
                'unit' => $o->unit,
                'opening_quantity' => Money::str($awal),   // sisa hitung fisik terakhir
                'purchased_quantity' => Money::str($beli), // dibeli sesudahnya
                'used_quantity' => Money::str($pakai),     // dipakai sesudahnya
                'estimated_quantity' => Money::str($qty),
                'unit_price' => Money::str($price),
                'estimated_value' => Money::str($qty->isNegative() ? Money::of(0) : $qty->multipliedBy($price)->toScale(2, RoundingMode::HALF_UP)),
            ];
        })->values()->all();
    }

    /** @param array $data count_date, notes?, items: [{item, quantity, value?}] */
    public function count(array $data, ?int $userId = null): SupplyCount
    {
        $date = $data['count_date'];
        $period = substr($date, 0, 7);
        if (SupplyCount::where('period', $period)->exists()) {
            throw new BusinessRuleException('Hitung fisik perlengkapan untuk bulan ini sudah dicatat. Hapus dulu bila ingin menghitung ulang.');
        }
        PeriodLock::ensureOpen($date);
        if ($later = SupplyCount::where('count_date', '>=', $date)->orderByDesc('count_date')->first()) {
            throw new BusinessRuleException('Tanggal hitung fisik harus setelah hitung fisik terakhir ('.$later->count_date->format('d/m/Y').').');
        }
        $rows = $data['items'] ?? [];
        if (count($rows) === 0) {
            throw new BusinessRuleException('Isi sisa fisik minimal satu barang.');
        }

        $estimates = collect($this->estimates($date))->keyBy('item');
        $lines = [];
        $counted = Money::of(0);
        foreach ($rows as $row) {
            $item = MasterOption::group('barang_perlengkapan')->where('value', $row['item'] ?? '')->first();
            if (! $item) {
                throw new BusinessRuleException('Barang perlengkapan tidak ditemukan di data master.');
            }
            if (isset($lines[$item->value])) {
                throw new BusinessRuleException("Barang {$item->label} tertulis dua kali.");
            }
            $qty = Money::of($row['quantity'] ?? -1);
            if ($qty->isNegative()) {
                throw new BusinessRuleException("Sisa fisik {$item->label} tidak boleh kosong atau minus.");
            }
            $price = Money::of($estimates[$item->value]['unit_price'] ?? $this->lastUnitPrice($item->value, $date));
            $value = isset($row['value']) && $row['value'] !== '' && $row['value'] !== null
                ? Money::of($row['value'])
                : $qty->multipliedBy($price)->toScale(2, RoundingMode::HALF_UP);
            if ($value->isNegative()) {
                throw new BusinessRuleException("Nilai sisa {$item->label} tidak boleh minus.");
            }
            $counted = $counted->plus($value);
            $lines[$item->value] = [
                'item' => $item->value,
                'estimated_quantity' => $estimates[$item->value]['estimated_quantity'] ?? null,
                'quantity' => Money::str($qty),
                'unit' => (string) $item->unit,
                'unit_price' => Money::str($price),
                'value' => Money::str($value),
            ];
        }

        $book = $this->balance($date);
        if ($counted->isGreaterThan($book)) {
            throw new BusinessRuleException('Nilai sisa fisik (Rp'.$this->rp($counted).') lebih besar dari saldo perlengkapan di buku (Rp'
                .$this->rp($book).'). Periksa jumlah atau nilainya, atau catat dulu pembelian yang belum masuk.');
        }
        $expense = $book->minus($counted);

        return DB::transaction(function () use ($data, $userId, $date, $period, $book, $counted, $expense, $lines) {
            $c = SupplyCount::create([
                'count_number' => DocumentNumber::next(SupplyCount::class, 'count_number', 'HF', $date),
                'user_id' => $userId,
                'count_date' => $date,
                'period' => $period,
                'book_value' => Money::str($book),
                'counted_value' => Money::str($counted),
                'expense_amount' => Money::str($expense),
                'notes' => $data['notes'] ?? null,
            ]);
            $c->items()->createMany(array_values($lines));

            if ($expense->isPositive()) {
                $this->journal->post($date, "Penyesuaian perlengkapan {$c->count_number}: terpakai menurut hitung fisik",
                    JournalEntry::REF_SUPPLY_COUNT, $c->id, [
                        ['account' => Account::BEBAN_PERLENGKAPAN, 'debit' => Money::str($expense)],
                        ['account' => Account::PERLENGKAPAN, 'credit' => Money::str($expense)],
                    ], $userId);
            }

            return $c->load('items');
        });
    }

    /** Hanya hitung fisik terakhir yang boleh dihapus (supaya urutan saldo tetap benar). */
    public function deleteCount(SupplyCount $count): void
    {
        PeriodLock::ensureOpen($count->count_date->toDateString());
        if (SupplyCount::where('count_date', '>', $count->count_date)->exists()) {
            throw new BusinessRuleException('Hanya hitung fisik paling akhir yang bisa dihapus.');
        }
        DB::transaction(function () use ($count) {
            $this->journal->deleteForReference(JournalEntry::REF_SUPPLY_COUNT, $count->id);
            $count->delete();
        });
    }

    /* ---------------------------------------------------------------- */
    /* Bantuan                                                            */
    /* ---------------------------------------------------------------- */

    /** Saldo akun Perlengkapan (nilai rupiah bahan yang belum dibebankan), sampai tanggal tertentu. */
    public function balance(?string $date = null): BigDecimal
    {
        $row = DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('a.account_code', Account::PERLENGKAPAN)
            ->when($date, fn ($q) => $q->where('e.entry_date', '<=', $date))
            ->selectRaw('COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) as saldo')->first();

        return Money::of($row->saldo ?? 0);
    }

    /** Tanggal hitung fisik terakhir, atau null. */
    public function lastCountDate(): ?string
    {
        return SupplyCount::max('count_date');
    }

    /** Harga satuan dari pembelian terakhir barang ini sampai tanggal tertentu. */
    public function lastUnitPrice(string $item, string $date): BigDecimal
    {
        $p = SupplyPurchase::where('item', $item)->where('purchase_date', '<=', $date)->where('quantity', '>', 0)
            ->orderByDesc('purchase_date')->orderByDesc('id')->first();

        return $p ? Money::of($p->amount)->dividedBy(Money::of($p->quantity), 2, RoundingMode::HALF_UP) : Money::of(0);
    }

    /** Pembelian pada bulan yang sudah dihitung fisik tidak boleh ditambah, diubah, atau dihapus. */
    private function ensureOpen(string $date): void
    {
        $last = $this->lastCountDate();
        if ($last && substr($date, 0, 10) <= substr($last, 0, 10)) {
            throw new BusinessRuleException('Perlengkapan sudah dihitung fisik sampai '.date('d/m/Y', strtotime($last))
                .', jadi pembelian pada tanggal itu atau sebelumnya tidak bisa ditambah, diubah, atau dihapus. Hapus dulu hitung fisik terakhir bila perlu.');
        }
    }

    private function item(?string $value, bool $allowInactive = false): MasterOption
    {
        $q = MasterOption::group('barang_perlengkapan')->where('value', (string) $value);
        $item = $allowInactive ? $q->first() : $q->active()->first();
        if (! $item) {
            throw new BusinessRuleException('Barang perlengkapan belum ada di data master. Tambahkan dulu lewat tombol + Tambah atau menu Pengaturan.');
        }

        return $item;
    }

    private function qty(string $q): string
    {
        return rtrim(rtrim(number_format((float) $q, 2, ',', '.'), '0'), ',');
    }

    private function rp(BigDecimal $v): string
    {
        return number_format((float) (string) $v, 0, ',', '.');
    }
}
