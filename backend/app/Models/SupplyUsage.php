<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan pemakaian perlengkapan (jumlah dan satuan saja, tanpa jurnal). */
class SupplyUsage extends Model
{
    protected $fillable = ['user_id', 'usage_date', 'item', 'quantity', 'unit', 'motorcycle_id', 'notes'];

    protected function casts(): array
    {
        return ['usage_date' => 'date', 'quantity' => 'decimal:2'];
    }

    public function motorcycle(): BelongsTo
    {
        return $this->belongsTo(Motorcycle::class);
    }
}
