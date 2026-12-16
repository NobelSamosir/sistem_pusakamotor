<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplyCountItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['supply_count_id', 'item', 'estimated_quantity', 'quantity', 'unit', 'unit_price', 'value'];

    protected function casts(): array
    {
        return ['estimated_quantity' => 'decimal:2', 'quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'value' => 'decimal:2'];
    }
}
