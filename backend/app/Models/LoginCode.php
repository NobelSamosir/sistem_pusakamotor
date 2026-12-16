<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kode OTP sekali pakai (login, lupa kata sandi, verifikasi email). */
class LoginCode extends Model
{
    protected $fillable = ['user_id', 'purpose', 'email', 'code_hash', 'challenge_hash', 'attempts', 'expires_at', 'used_at'];

    protected $hidden = ['code_hash', 'challenge_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
