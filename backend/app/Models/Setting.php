<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Pengaturan yang diatur pemilik di menu Pengaturan: profil showroom (dengan logo). */
class Setting extends Model
{
    public const PROFILE_KEYS = ['showroom_name', 'owner_name', 'showroom_address', 'showroom_city', 'showroom_province', 'showroom_phone', 'showroom_email'];

    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];

    private static ?array $cache = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        if (self::$cache === null) {
            self::$cache = Schema::hasTable('settings') ? static::query()->pluck('value', 'key')->all() : [];
        }
        $value = self::$cache[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        self::$cache = null;
    }

    /** Nilai yang dipakai sistem (pengaturan bila ada, selain itu dari .env). */
    public static function showroom(): array
    {
        return [
            'name' => (string) static::get('showroom_name', 'Pusaka Motor'),
            'kota' => (string) static::get('showroom_city', config('pusaka.kota')),
            'provinsi' => (string) static::get('showroom_province', config('pusaka.provinsi')),
            'seller_type' => (string) config('pusaka.seller_type'),
        ];
    }

    /** Profil lengkap showroom untuk menu Pengaturan, kop laporan, sidebar, dan halaman login. */
    public static function profile(): array
    {
        $s = static::showroom();

        return [
            'showroom_name' => $s['name'],
            'owner_name' => (string) static::get('owner_name', ''),
            'showroom_address' => (string) static::get('showroom_address', ''),
            'showroom_city' => $s['kota'],
            'showroom_province' => $s['provinsi'],
            'showroom_phone' => (string) static::get('showroom_phone', ''),
            'showroom_email' => (string) static::get('showroom_email', ''),
            'logo_url' => static::logoUrl(),
        ];
    }

    public static function logoUrl(): ?string
    {
        $path = static::get('logo_path');

        return $path ? '/api/media/logo?v='.substr(md5($path), 0, 8) : null;
    }

    /** PL awal di form DSS (dari .env / config), tetap bisa diganti setiap kali menghitung. */
    public static function defaultMarkup(): float
    {
        return (float) config('pusaka.default_markup');
    }
}
