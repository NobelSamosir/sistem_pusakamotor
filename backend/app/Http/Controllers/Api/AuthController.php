<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Login, OTP lewat email, lupa kata sandi, dan pengaturan akun sendiri.
 * Alur login: email + kata sandi -> (bila OTP aktif) kode 6 angka dari email -> token berlaku 12 jam.
 */
class AuthController extends Controller
{
    public const TOKEN_HOURS = 12;

    public function login(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::whereRaw('lower(email) = ?', [strtolower($data['email'])])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            if ($user) {
                ActivityLog::record('Gagal masuk', 'Akun', null, 'Kata sandi salah', $user->id);
            }
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'Akun tidak aktif.']);
        }

        if ($user->login_otp && $user->otp_email_verified_at) {
            $challenge = $otp->send($user, OtpService::LOGIN, $user->email, false);

            return response()->json($this->otpStep($challenge, $user->email));
        }

        return $this->issueToken($user);
    }

    /** Langkah kedua login: kode OTP dari email. */
    public function verifyLoginOtp(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'string'],
            'code' => ['required', 'digits:6'],
        ], ['code.digits' => 'Kode terdiri dari 6 angka.']);
        $row = $otp->byChallenge($data['challenge'], OtpService::LOGIN);
        if (! $row) {
            throw ValidationException::withMessages(['code' => 'Sesi verifikasi tidak ditemukan. Silakan masuk ulang.']);
        }
        $otp->verify($row, $data['code']);
        if (! $row->user->is_active) {
            throw ValidationException::withMessages(['code' => 'Akun tidak aktif.']);
        }

        return $this->issueToken($row->user);
    }

    public function resendLoginOtp(Request $request, OtpService $otp): JsonResponse
    {
        $row = $otp->byChallenge($request->input('challenge'), OtpService::LOGIN);
        if (! $row || $row->used_at && $row->expires_at->lt(now()->subMinutes(15))) {
            throw ValidationException::withMessages(['code' => 'Sesi verifikasi tidak ditemukan. Silakan masuk ulang.']);
        }
        $challenge = $otp->send($row->user, OtpService::LOGIN, $row->user->email);

        return response()->json($this->otpStep($challenge, $row->user->email));
    }

    /** Lupa kata sandi langkah 1: kirim kode ke email akun. Jawaban selalu sama supaya email tidak bisa ditebak. */
    public function forgotPassword(Request $request, OtpService $otp): JsonResponse
    {
        $email = $request->validate(['email' => ['required', 'email']])['email'];
        $user = User::whereRaw('lower(email) = ?', [strtolower($email)])->where('is_active', true)->first();
        if ($user) {
            try {
                $otp->send($user, OtpService::RESET, $user->email);
            } catch (BusinessRuleException $e) {
                // Kode baru diminta terlalu cepat: kode sebelumnya masih bisa dipakai
                if (! str_starts_with($e->getMessage(), 'Tunggu')) {
                    throw $e;
                }
            }
        }

        return response()->json([
            'message' => 'Bila email terdaftar, kode untuk mengatur ulang kata sandi sudah dikirim. Kode berlaku '.OtpService::MINUTES[OtpService::RESET].' menit.',
            'via_log' => OtpService::viaLog(),
        ]);
    }

    /** Lupa kata sandi langkah 2: kode dari email + kata sandi baru. Semua sesi login lama ikut keluar. */
    public function resetPassword(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'code.digits' => 'Kode terdiri dari 6 angka.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Ulangi kata sandi baru tidak sama.',
        ]);
        $user = User::whereRaw('lower(email) = ?', [strtolower($data['email'])])->first();
        $row = $user ? $otp->latest($user, OtpService::RESET) : null;
        if (! $row) {
            throw ValidationException::withMessages(['code' => 'Kode salah atau tidak berlaku lagi. Minta kode baru.']);
        }
        $otp->verify($row, $data['code']);
        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        $user->tokens()->delete();

        return response()->json(['message' => 'Kata sandi baru sudah disimpan. Silakan masuk dengan kata sandi baru.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->userData($request->user()));
    }

    /** Ubah nama akun yang sedang login. Email diubah lewat verifikasi kode. */
    public function updateMe(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validate(['name' => ['required', 'string', 'max:100']]));

        return response()->json($this->userData($user->fresh()));
    }

    /** Daftarkan email untuk OTP langkah 1: kirim kode ke email itu (perlu kata sandi). */
    public function requestEmailCode(Request $request, OtpService $otp): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150', 'unique:users,email,'.$user->id],
            'current_password' => ['required', 'string'],
        ], ['email.unique' => 'Email ini sudah dipakai akun lain.']);
        $this->checkPassword($user, $data['current_password']);
        $otp->send($user, OtpService::EMAIL, $data['email']);

        return response()->json([
            'message' => 'Kode verifikasi dikirim ke '.$data['email'].'.',
            'resend_in' => OtpService::RESEND_SECONDS,
            'via_log' => OtpService::viaLog(),
        ]);
    }

    /** Daftarkan email untuk OTP langkah 2: kode benar -> email dipakai untuk login dan OTP aktif. */
    public function verifyEmail(Request $request, OtpService $otp): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150', 'unique:users,email,'.$user->id],
            'code' => ['required', 'digits:6'],
        ], ['code.digits' => 'Kode terdiri dari 6 angka.', 'email.unique' => 'Email ini sudah dipakai akun lain.']);
        $otp->verify($otp->latest($user, OtpService::EMAIL, $data['email']), $data['code']);
        $user->forceFill(['email' => $data['email'], 'otp_email_verified_at' => now(), 'login_otp' => true])->save();

        return response()->json($this->userData($user->fresh()));
    }

    /** Nyalakan atau matikan OTP saat login (perlu kata sandi). */
    public function toggleOtp(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'current_password' => ['required', 'string']]);
        $this->checkPassword($user, $data['current_password']);
        if ($data['enabled'] && ! $user->otp_email_verified_at) {
            throw new BusinessRuleException('Verifikasi email dulu supaya kode OTP bisa diterima.');
        }
        $user->forceFill(['login_otp' => $data['enabled']])->save();

        return response()->json($this->userData($user->fresh()));
    }

    /** Ganti kata sandi. Sesi di perangkat lain ikut keluar, sesi yang sekarang tetap. */
    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Ulangi kata sandi baru tidak sama.',
            'password.different' => 'Kata sandi baru harus berbeda dari yang lama.',
        ]);
        $this->checkPassword($user, $data['current_password']);
        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        $current = $user->currentAccessToken();
        $user->tokens()->when($current?->id, fn ($q, $id) => $q->where('id', '!=', $id))->delete();

        return response()->json(['message' => 'Kata sandi sudah diganti.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil keluar.']);
    }

    private function checkPassword(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Kata sandi salah.']);
        }
    }

    private function issueToken(User $user): JsonResponse
    {
        ActivityLog::record('Masuk', 'Akun', null, null, $user->id);
        $token = $user->createToken('pusaka-motor-web', ['*'], now()->addHours(self::TOKEN_HOURS))->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->userData($user)]);
    }

    private function otpStep(string $challenge, string $email): array
    {
        return [
            'otp_required' => true,
            'challenge' => $challenge,
            'email' => OtpService::mask($email),
            'minutes' => OtpService::MINUTES[OtpService::LOGIN],
            'resend_in' => OtpService::RESEND_SECONDS,
            'via_log' => OtpService::viaLog(),
        ];
    }

    private function userData(User $user): array
    {
        return $user->load('role')->toArray();
    }
}
