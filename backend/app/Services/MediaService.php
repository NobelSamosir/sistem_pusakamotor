<?php

namespace App\Services;

use App\Models\Motorcycle;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Penyimpanan gambar: logo showroom dan foto motor.
 * File disimpan di storage/app/private/media dan ditampilkan lewat /api/media/...
 * Nama file foto motor mengikuti kode motor, misalnya media/motor/PM-2026-0001-1765900000.jpg.
 */
class MediaService
{
    public const IMAGE_RULE = ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    public function saveMotorPhoto(Motorcycle $motorcycle, UploadedFile $file): Motorcycle
    {
        $old = $motorcycle->photo_path;
        $name = $motorcycle->vehicle_code.'-'.time().'.'.strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $path = $file->storeAs('media/motor', $name, 'local');
        $motorcycle->forceFill(['photo_path' => $path])->save();
        $this->remove($old);

        return $motorcycle;
    }

    public function deleteMotorPhoto(Motorcycle $motorcycle): Motorcycle
    {
        $this->remove($motorcycle->photo_path);
        $motorcycle->forceFill(['photo_path' => null])->save();

        return $motorcycle;
    }

    public function saveLogo(UploadedFile $file): void
    {
        $old = Setting::get('logo_path');
        $path = $file->storeAs('media', 'logo-'.time().'.'.strtolower($file->getClientOriginalExtension() ?: $file->extension()), 'local');
        Setting::put('logo_path', $path);
        $this->remove($old);
    }

    public function deleteLogo(): void
    {
        $this->remove(Setting::get('logo_path'));
        Setting::put('logo_path', null);
    }

    public function absolutePath(?string $path): ?string
    {
        return $path && Storage::disk('local')->exists($path) ? Storage::disk('local')->path($path) : null;
    }

    public function remove(?string $path): void
    {
        if ($path && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }
}
