<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    // Kode akun Tabel 3.8
    public const KAS = '1101';
    public const PERSEDIAAN = '1201';
    public const MODAL = '3101';
    public const PENDAPATAN = '4101';
    public const HPP = '5101';
    public const BEBAN_OPERASIONAL = '6101';
    public const BEBAN_PERLENGKAPAN = '6102';
    public const PIUTANG_LEASING = '1102';
    public const PERLENGKAPAN = '1301';
    public const UANG_MUKA = '2101';
    public const PRIVE = '3102';
    public const KOMISI_LEASING = '4201';
    public const PENDAPATAN_LAIN = '4203';

    /** Akun inti yang dipakai jurnal otomatis: tidak bisa dinonaktifkan, hanya bisa diganti namanya. */
    public const CORE = [
        self::KAS, self::PIUTANG_LEASING, self::PERSEDIAAN, self::PERLENGKAPAN, self::UANG_MUKA,
        self::MODAL, self::PRIVE, self::PENDAPATAN, self::KOMISI_LEASING, self::PENDAPATAN_LAIN,
        self::HPP, self::BEBAN_OPERASIONAL, self::BEBAN_PERLENGKAPAN,
    ];

    /** Golongan akun yang bisa ditambah pengguna, beserta digit awal kode dan saldo normalnya. */
    public const TYPES = [
        'aset' => ['1', 'debit'],
        'kewajiban' => ['2', 'kredit'],
        'ekuitas' => ['3', 'kredit'],
        'pendapatan' => ['4', 'kredit'],
        'beban' => ['6', 'debit'],
    ];

    protected $fillable = ['account_code', 'account_name', 'account_type', 'normal_balance', 'parent_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }
}
