<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu kali input biaya kendaraan yang berisi beberapa item (satu jurnal majemuk). */
class VehicleCostBatch extends Model
{
    protected $fillable = ['batch_number', 'motorcycle_id', 'user_id', 'cost_date', 'cash_account'];

    protected function casts(): array
    {
        return ['cost_date' => 'date'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(VehicleCost::class, 'batch_id');
    }

    public function motorcycle(): BelongsTo
    {
        return $this->belongsTo(Motorcycle::class);
    }
}
