<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'module', 'reference', 'description', 'ip_address'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Catat satu aktivitas. Kegagalan mencatat tidak boleh menggagalkan transaksi. */
    public static function record(string $action, string $module, ?string $reference = null, ?string $description = null, ?int $userId = null): void
    {
        try {
            static::create([
                'user_id' => $userId ?? auth()->id(),
                'action' => $action,
                'module' => mb_substr($module, 0, 60),
                'reference' => $reference ? mb_substr($reference, 0, 120) : null,
                'description' => $description ? mb_substr($description, 0, 255) : null,
                'ip_address' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
