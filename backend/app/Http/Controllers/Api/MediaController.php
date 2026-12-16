<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Motorcycle;
use App\Models\Setting;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;

/** Gambar dan profil singkat yang boleh dibuka tanpa login (halaman login, tag <img>). */
class MediaController extends Controller
{
    /** Nama dan logo showroom untuk halaman login dan sidebar. */
    public function showroom(): JsonResponse
    {
        $p = Setting::profile();

        return response()->json(['name' => $p['showroom_name'], 'logo_url' => $p['logo_url']]);
    }

    public function logo(MediaService $media)
    {
        $path = $media->absolutePath(Setting::get('logo_path'));
        abort_unless($path, 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=604800']);
    }

    public function motor(Motorcycle $motorcycle, MediaService $media)
    {
        $path = $media->absolutePath($motorcycle->photo_path);
        abort_unless($path, 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=604800']);
    }
}
