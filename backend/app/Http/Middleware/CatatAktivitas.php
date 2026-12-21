<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Jejak audit: setiap simpan, ubah, dan hapus yang berhasil dicatat ke activity_logs.
 * Isi permintaan (termasuk kata sandi) tidak pernah disimpan, hanya nomor dokumen dan nominalnya.
 */
class CatatAktivitas
{
    /** pola URI => [menu, aksi khusus atau null] */
    private const MAP = [
        'me/password' => ['Akun', 'Ganti kata sandi'],
        'me/email/code' => null,
        'me/email' => ['Akun', 'Verifikasi email'],
        'me/otp' => ['Akun', 'Ubah OTP'],
        'me' => ['Akun', 'Ubah profil'],
        'logout' => ['Akun', 'Keluar'],
        'suppliers' => ['Penjual', null],
        'customers' => ['Pembeli', null],
        'accounts' => ['Kode rekening', null],
        'master-options' => ['Data master', null],
        'settings/profile' => ['Profil showroom', null],
        'settings/logo' => ['Logo showroom', null],
        'motorcycles/*/photo' => ['Foto motor', null],
        'motorcycles' => ['Data motor', null],
        'purchases' => ['Pembelian', null],
        'vehicle-costs' => ['Biaya kendaraan', null],
        'sales' => ['Penjualan', null],
        'operating-expenses' => ['Beban operasional', null],
        'leasing/*/disburse' => ['Pembayaran piutang', 'Pencairan'],
        'leasing/*/commission' => ['Pembayaran piutang', 'Komisi'],
        'deposits/*/refund' => ['Uang muka', 'Dikembalikan'],
        'deposits/*/forfeit' => ['Uang muka', 'Hangus'],
        'deposits' => ['Uang muka', null],
        'document-services' => ['Pendapatan lain', null],
        'supplies/usages' => ['Pemakaian perlengkapan', null],
        'supplies/counts' => ['Hitung fisik', null],
        'supplies' => ['Pembelian perlengkapan', null],
        'journals/capital' => ['Setoran modal', null],
        'journals/withdrawal' => ['Prive', null],
        'journals/general' => ['Jurnal umum', null],
        'journals/transfer' => ['Pindah dana', null],
        'journals' => ['Jurnal', null],
        'opening-balance' => ['Saldo awal', null],
        'period-lock' => ['Tutup buku', null],
        'predictions' => ['Prediksi harga', 'Hitung'],
        'dss/purchase' => ['DSS beli', 'Hitung'],
        'dss/sale' => ['DSS jual', 'Hitung'],
    ];

    private const NOMOR = [
        'purchase_number', 'sale_number', 'batch_number', 'deposit_number', 'journal_number', 'count_number',
        'service_number', 'vehicle_code', 'account_code', 'supplier_name', 'customer_name', 'label',
    ];

    private const NOMINAL = ['purchase_price', 'sale_price', 'amount', 'expense_amount', 'predicted_price', 'recommended_price'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') || $response->getStatusCode() >= 300 || ! $request->user()) {
            return $response;
        }
        $path = preg_replace('#^api/#', '', $request->path());
        $hit = $this->match($path);
        if (! $hit) {
            return $response;
        }
        [$module, $action] = $hit;
        $action ??= match ($request->method()) {
            'POST' => 'Tambah',
            'PUT', 'PATCH' => 'Ubah',
            'DELETE' => 'Hapus',
            default => $request->method(),
        };

        $data = $response instanceof JsonResponse ? $response->getData(true) : [];
        $model = collect($request->route()?->parameters() ?? [])->first(fn ($p) => $p instanceof Model);
        $source = is_array($data) && $this->pick($data, self::NOMOR) ? $data : ($model ? $model->getAttributes() : (is_array($data) ? $data : []));

        $reference = $this->pick($source, self::NOMOR) ?? $this->pick($data['motorcycle'] ?? [], ['vehicle_code']);
        $nominal = $this->pick($source, self::NOMINAL);
        $description = $nominal !== null && is_numeric($nominal) && (float) $nominal > 0
            ? 'Rp'.number_format((float) $nominal, 0, ',', '.')
            : null;
        if ($module === 'Tutup buku') {
            $action = $action === 'Hapus' ? 'Buka kembali' : 'Tutup buku';
            $until = $data['locked_until'] ?? null;
            $description = $until ? 'Terkunci sampai '.date('d/m/Y', strtotime($until)) : 'Tidak ada periode terkunci';
        }

        ActivityLog::record($action, $module, $reference, $description, $request->user()->id);

        return $response;
    }

    private function match(string $path): ?array
    {
        foreach (self::MAP as $pattern => $hit) {
            $regex = '#^'.str_replace('\*', '[^/]+', preg_quote($pattern, '#')).'(/[^/]+)?$#';
            if (preg_match($regex, $path)) {
                return $hit;
            }
        }

        return null;
    }

    private function pick(mixed $source, array $keys): ?string
    {
        if (! is_array($source)) {
            return null;
        }
        foreach ($keys as $key) {
            if (isset($source[$key]) && $source[$key] !== '' && ! is_array($source[$key])) {
                return (string) $source[$key];
            }
        }

        return null;
    }
}
