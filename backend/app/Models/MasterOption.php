<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Isi dropdown yang bisa ditambah pengguna lewat menu Pengaturan.
 * value = teks yang disimpan di transaksi, label = teks yang tampil.
 */
class MasterOption extends Model
{
    public const GROUPS = [
        'merek' => 'Merek motor',
        'model' => 'Model motor',
        'leasing' => 'Perusahaan leasing',
        'kategori_biaya' => 'Kategori biaya kendaraan',
        'kategori_beban' => 'Kategori beban operasional',
        'jenis_pendapatan' => 'Jenis pendapatan lain',
        'satuan' => 'Satuan perlengkapan',
        'barang_perlengkapan' => 'Barang perlengkapan',
    ];

    /** Grup yang nilainya kode (slug), sehingga label boleh diganti tanpa mengubah data lama. */
    public const CODED = ['kategori_biaya', 'kategori_beban', 'jenis_pendapatan', 'barang_perlengkapan'];

    protected $fillable = ['group', 'value', 'label', 'parent', 'unit', 'account_code', 'ml_known', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['ml_known' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function scopeGroup(Builder $q, string $group): Builder
    {
        return $q->where('group', $group);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /** Satu pilihan aktif berdasarkan grup dan nilainya. */
    public static function findActive(string $group, ?string $value, string $parent = ''): ?self
    {
        if ($value === null || $value === '') {
            return null;
        }

        return static::group($group)->active()->where('value', $value)
            ->when($parent !== '', fn ($q) => $q->where('parent', $parent))->first();
    }

    /** Kode akun untuk kategori beban atau jenis pendapatan, dengan akun cadangan bila belum diatur. */
    public static function accountFor(string $group, ?string $value, string $fallback): string
    {
        $code = static::group($group)->where('value', $value)->value('account_code');
        if ($code && Account::where('account_code', $code)->where('is_active', true)->exists()) {
            return $code;
        }

        return $fallback;
    }

    /** Aturan validasi: nilai harus ada di data master grup ini dan masih aktif. */
    public static function rule(string $group): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($group) {
            if ($value === null || $value === '') {
                return;
            }
            if (! static::group($group)->active()->where('value', $value)->exists()) {
                $fail((self::GROUPS[$group] ?? 'Pilihan')." \"{$value}\" belum ada di data master. Tambahkan dulu lewat tombol + Tambah atau menu Pengaturan.");
            }
        };
    }

    /** Label tampilan; bila tidak ada di data master, pakai nilainya. */
    public static function labelOf(string $group, ?string $value): string
    {
        return (string) (static::group($group)->where('value', $value)->value('label') ?? $value);
    }
}
