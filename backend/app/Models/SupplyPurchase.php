<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pembelian perlengkapan (bahan habis pakai) seperti cat, dempul, amplas, oli. */
class SupplyPurchase extends Model
{
    protected $fillable = ['cash_account', 'user_id', 'purchase_date', 'item', 'quantity', 'unit', 'description', 'vendor', 'amount'];

    protected function casts(): array
    {
        return ['purchase_date' => 'date', 'quantity' => 'decimal:2', 'amount' => 'decimal:2'];
    }
}
