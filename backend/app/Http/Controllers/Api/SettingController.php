<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Menu Pengaturan: profil showroom (dengan logo). */
class SettingController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Setting::profile());
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'showroom_name' => ['required', 'string', 'max:100'],
            'owner_name' => ['nullable', 'string', 'max:100'],
            'showroom_address' => ['nullable', 'string', 'max:255'],
            // Kota dan provinsi juga dipakai sebagai fitur lokasi model ML, jadi dipilih dari daftar kota data latih
            'showroom_city' => ['required', 'string', 'max:60'],
            'showroom_province' => ['required', 'string', 'max:60'],
            'showroom_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]*$/'],
            'showroom_email' => ['nullable', 'email', 'max:100'],
        ], ['showroom_phone.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung.']);
        foreach (Setting::PROFILE_KEYS as $key) {
            Setting::put($key, isset($data[$key]) ? trim((string) $data[$key]) : null);
        }

        return $this->index();
    }

    public function uploadLogo(Request $request, MediaService $media): JsonResponse
    {
        $request->validate(['logo' => MediaService::IMAGE_RULE], ['logo.mimes' => 'Logo harus berupa gambar JPG, PNG, atau WEBP.', 'logo.max' => 'Ukuran logo paling besar 5 MB.']);
        $media->saveLogo($request->file('logo'));

        return $this->index();
    }

    public function deleteLogo(MediaService $media): JsonResponse
    {
        $media->deleteLogo();

        return $this->index();
    }
}
