<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hitung fisik perlengkapan akhir bulan beserta jurnal penyesuaiannya. */
class SupplyCount extends Model
{
    protected $fillable = ['count_number', 'user_id', 'count_date', 'period', 'book_value', 'counted_value', 'expense_amount', 'notes'];

    protected function casts(): array
    {
        return ['count_date' => 'date', 'book_value' => 'decimal:2', 'counted_value' => 'decimal:2', 'expense_amount' => 'decimal:2'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplyCountItem::class);
    }
}
