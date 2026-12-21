<?php

namespace App\Models;

use App\Services\PeriodLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    // Nilai reference_type
    public const REF_PURCHASE = 'purchase';
    public const REF_VEHICLE_COST = 'vehicle_cost';            // biaya lama, satu jurnal per item
    public const REF_VEHICLE_COST_BATCH = 'vehicle_cost_batch'; // biaya banyak item, satu jurnal per kelompok
    public const REF_SALE = 'sale';
    public const REF_OPERATING_EXPENSE = 'operating_expense';
    public const REF_MANUAL = 'manual';
    public const REF_PRIVE = 'prive';
    public const REF_LEASING_DISBURSEMENT = 'leasing_disbursement';
    public const REF_LEASING_COMMISSION = 'leasing_commission';
    public const REF_DEPOSIT = 'deposit';
    public const REF_SUPPLY_PURCHASE = 'supply_purchase';
    public const REF_SUPPLY_COUNT = 'supply_count';
    public const REF_DOCUMENT_SERVICE = 'document_service';
    public const REF_GENERAL = 'general';   // jurnal umum manual (koreksi atau penyesuaian)
    public const REF_OPENING = 'opening';   // saldo awal kas dan perlengkapan
    public const REF_TRANSFER = 'transfer'; // pindah dana antara kas dan bank

    /** Jurnal yang dibuat langsung di menu Jurnal Umum (bukan otomatis dari transaksi). */
    public const MANUAL_TYPES = [self::REF_MANUAL, self::REF_PRIVE, self::REF_GENERAL, self::REF_TRANSFER];

    protected $fillable = ['journal_number', 'entry_date', 'description', 'reference_type', 'reference_id', 'user_id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    /** Tutup buku: jurnal di bulan yang sudah ditutup tidak bisa ditambah, diubah, atau dihapus. */
    protected static function booted(): void
    {
        static::creating(fn (self $e) => PeriodLock::ensureOpen(self::dateOf($e->entry_date)));
        static::updating(function (self $e) {
            PeriodLock::ensureOpen(self::dateOf($e->getOriginal('entry_date')));
            PeriodLock::ensureOpen(self::dateOf($e->entry_date));
        });
        static::deleting(fn (self $e) => PeriodLock::ensureOpen(self::dateOf($e->getOriginal('entry_date'))));
    }

    private static function dateOf(mixed $v): ?string
    {
        return $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : ($v ? substr((string) $v, 0, 10) : null);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }
}
