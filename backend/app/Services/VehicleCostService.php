<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Motorcycle;
use App\Models\VehicleCost;
use App\Models\VehicleCostBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Biaya per unit motor, dibayar dari Kas.
 *
 * Satu kali input boleh berisi beberapa item (satu kelompok BK-tahun-nomor) dan dicatat
 * dalam SATU jurnal majemuk:
 *   Dr Persediaan Kendaraan   item yang masuk HPP
 *   Dr Beban Operasional      item yang tidak masuk HPP
 *      Cr Kas                 total semua item
 * Setiap item tetap bisa diubah atau dihapus sendiri; jurnal kelompoknya dibuat ulang otomatis.
 * Biaya lama (sebelum revisi, batch_id kosong) tetap memakai jurnal per item.
 * Bahan dari stok perlengkapan tidak lagi dicatat di sini (lihat SupplyService, metode fisik).
 */
class VehicleCostService
{
    private const LABEL = [
        'servis' => 'Servis', 'sparepart' => 'Sparepart', 'cat_body' => 'Cat dan body',
        'administrasi' => 'Administrasi/pajak', 'lainnya' => 'Lainnya',
    ];

    public function __construct(private JournalService $journal) {}

    /** Satu item saja: dicatat sebagai kelompok berisi satu item. */
    public function create(array $data, ?int $userId = null): VehicleCost
    {
        $batch = $this->createBatch([
            'motorcycle_id' => $data['motorcycle_id'],
            'cost_date' => $data['cost_date'],
            'items' => [array_intersect_key($data, array_flip(['cost_category', 'description', 'amount', 'hpp_included']))],
        ], $userId);

        return $batch->items->first();
    }

    /**
     * @param array $data motorcycle_id, cost_date, items: [[cost_category, description?, amount, hpp_included], ...]
     */
    public function createBatch(array $data, ?int $userId = null): VehicleCostBatch
    {
        $motorcycle = Motorcycle::findOrFail($data['motorcycle_id']);
        $this->ensureInShowroom($motorcycle);

        $items = array_values($data['items'] ?? []);
        if ($items === []) {
            throw new BusinessRuleException('Isi minimal satu item biaya.');
        }
        foreach ($items as $i => $item) {
            $no = $i + 1;
            if (empty($item['cost_category'])) {
                throw new BusinessRuleException("Kategori item ke-{$no} belum dipilih.");
            }
            if (! Money::of($item['amount'] ?? 0)->isPositive()) {
                throw new BusinessRuleException("Nominal item ke-{$no} harus lebih dari 0.");
            }
        }

        return DB::transaction(function () use ($data, $items, $motorcycle, $userId) {
            $batch = VehicleCostBatch::create([
                'batch_number' => DocumentNumber::next(VehicleCostBatch::class, 'batch_number', 'BK', $data['cost_date']),
                'motorcycle_id' => $motorcycle->id,
                'user_id' => $userId,
                'cost_date' => $data['cost_date'],
                'cash_account' => Account::cash($data['cash_account'] ?? null),
            ]);
            foreach ($items as $item) {
                VehicleCost::create([
                    'batch_id' => $batch->id,
                    'motorcycle_id' => $motorcycle->id,
                    'user_id' => $userId,
                    'cost_date' => $data['cost_date'],
                    'cost_category' => $item['cost_category'],
                    'description' => $item['description'] ?? null,
                    'amount' => Money::str(Money::of($item['amount'])),
                    'hpp_included' => (bool) ($item['hpp_included'] ?? true),
                    'source' => 'kas',
                ]);
            }
            $this->postBatchJournal($batch, $userId);

            return $batch->load('items');
        });
    }

    /** Ubah satu item. Tanggal berlaku untuk seluruh item dalam kelompok yang sama. */
    public function update(VehicleCost $cost, array $data, ?int $userId = null): VehicleCost
    {
        if ($cost->source === 'perlengkapan') {
            throw new BusinessRuleException('Biaya ini dulu diambil dari stok perlengkapan (cara lama), jadi tidak bisa diubah. Hapus lalu catat ulang bila perlu.');
        }
        if (! $cost->batch_id) {
            // Biaya lama (jurnal per item): hapus lalu catat ulang sebagai kelompok baru
            return DB::transaction(function () use ($cost, $data, $userId) {
                $motorcycleId = $cost->motorcycle_id;
                $this->delete($cost);

                return $this->create($data + ['motorcycle_id' => $motorcycleId], $userId);
            });
        }

        $this->ensureInShowroom($cost->motorcycle, 'diubah');
        if (! Money::of($data['amount'] ?? 0)->isPositive()) {
            throw new BusinessRuleException('Nominal biaya harus lebih dari 0.');
        }

        return DB::transaction(function () use ($cost, $data, $userId) {
            $batch = $cost->batch;
            if (! empty($data['cost_date']) && $data['cost_date'] !== $batch->cost_date->toDateString()) {
                $batch->update(['cost_date' => $data['cost_date']]);
                VehicleCost::where('batch_id', $batch->id)->update(['cost_date' => $data['cost_date']]);
            }
            if (! empty($data['cash_account'])) {
                $batch->update(['cash_account' => Account::cash($data['cash_account'])]);
            }
            $cost->update([
                'cost_category' => $data['cost_category'] ?? $cost->cost_category,
                'description' => $data['description'] ?? null,
                'amount' => Money::str(Money::of($data['amount'])),
                'hpp_included' => (bool) ($data['hpp_included'] ?? $cost->hpp_included),
            ]);
            $this->postBatchJournal($batch->fresh(), $userId);

            return $cost->fresh();
        });
    }

    /** Hapus satu item. Bila kelompoknya kosong, kelompok dan jurnalnya ikut terhapus. */
    public function delete(VehicleCost $cost): void
    {
        if ($cost->motorcycle) {
            $this->ensureInShowroom($cost->motorcycle, 'diubah atau dihapus');
        }

        DB::transaction(function () use ($cost) {
            if (! $cost->batch_id) {
                $this->journal->deleteForReference(JournalEntry::REF_VEHICLE_COST, $cost->id);
                $cost->delete();

                return;
            }
            $batch = $cost->batch;
            $cost->delete();
            if ($batch->items()->exists()) {
                $this->postBatchJournal($batch, $batch->user_id);
            } else {
                $this->journal->deleteForReference(JournalEntry::REF_VEHICLE_COST_BATCH, $batch->id);
                $batch->delete();
            }
        });
    }

    public static function label(string $category): string
    {
        return self::LABEL[$category] ?? Str::headline($category);
    }

    /** Jurnal majemuk satu kelompok: dibuat ulang setiap kali isi kelompok berubah. */
    private function postBatchJournal(VehicleCostBatch $batch, ?int $userId): void
    {
        $this->journal->deleteForReference(JournalEntry::REF_VEHICLE_COST_BATCH, $batch->id);
        $items = $batch->items()->orderBy('id')->get();
        if ($items->isEmpty()) {
            return;
        }

        $total = Money::of(0);
        $lines = [];
        foreach ($items as $c) {
            $lines[] = [
                'account' => $c->hpp_included ? Account::PERSEDIAAN : Account::BEBAN_OPERASIONAL,
                'debit' => $c->amount,
                'memo' => Str::limit(self::label($c->cost_category).($c->description ? ": {$c->description}" : ''), 250),
            ];
            $total = $total->plus(Money::of($c->amount));
        }
        $lines[] = ['account' => $batch->cash_account ?: Account::KAS, 'credit' => Money::str($total)];

        $m = $batch->motorcycle;
        $this->journal->post(
            $batch->cost_date->toDateString(),
            "Biaya kendaraan {$batch->batch_number} {$m->brand} {$m->model} ({$m->frame_number})",
            JournalEntry::REF_VEHICLE_COST_BATCH,
            $batch->id,
            $lines,
            $userId,
        );
    }

    private function ensureInShowroom(Motorcycle $motorcycle, string $aksi = 'dicatat'): void
    {
        if ($motorcycle->isInShowroom()) {
            return;
        }
        throw new BusinessRuleException($aksi === 'dicatat'
            ? "Biaya tidak bisa dicatat untuk motor berstatus {$motorcycle->status}."
            : 'Biaya motor yang sudah terjual tidak bisa '.$aksi.' karena sudah masuk HPP penjualan. Hapus penjualannya terlebih dahulu bila memang salah.');
    }
}
