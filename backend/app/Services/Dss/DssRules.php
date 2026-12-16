<?php

namespace App\Services\Dss;

use App\Services\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Aturan keputusan Tabel 3.10 dalam bentuk fungsi murni (tanpa database),
 * sehingga mudah diuji dan dijelaskan di Bab 4.
 */
final class DssRules
{
    public const LAYAK = 'Layak dibeli';
    public const MARGIN_TIPIS = 'Margin tipis';
    public const TIDAK_DISARANKAN = 'Tidak disarankan';
    public const BERISIKO_RUGI = 'Berisiko rugi';
    public const DI_BAWAH_PASAR = 'Di bawah pasar';
    public const SESUAI_PASAR = 'Sesuai pasar';
    public const DI_ATAS_PASAR = 'Di atas pasar';
    public const PERLU_CEK_MANUAL = 'Perlu cek manual';
    public const ACUAN_BELI = 'Acuan harga beli';

    /** Prediksi di atas Rp50 juta kurang andal (hasil uji data baru Bab 4), jadi perlu cek manual. */
    public const MANUAL_CHECK_ABOVE = '50000000';

    /**
     * DSS pembelian, sesuai cara showroom membeli (hasil wawancara pemilik).
     *
     * Biaya servis/pajak hanya bisa diperkirakan saat menawar, jadi dipisahkan dari potongan:
     *   - estimasi biaya (B)  : perkiraan servis/pajak yang nanti dibayar showroom
     *   - potongan (D)        : bagian harga kesepakatan yang dipotong dari uang penjual (boleh 0)
     *
     *   Dibayar ke penjual    = kesepakatan - D
     *   Modal perkiraan (HPP) = dibayar ke penjual + B
     *   Dibayar maksimal      = L / (1 + PL) - B        (laba PL tercapai walau laku di L)
     *   Kesepakatan maksimal  = dibayar maksimal + D
     *
     *  - dibayar <= dibayar maksimal      -> Layak dibeli
     *  - dibayar <= L - B (tidak rugi)    -> Margin tipis (tawar turun ke kesepakatan maksimal)
     *  - lainnya                          -> Tidak disarankan
     * Bila D = B, modal = harga kesepakatan; bila D = 0, modal = kesepakatan + B.
     * Harga penawaran boleh kosong: hasilnya status "Acuan harga beli" dengan batas harga beli saja.
     * expected_margin = laba / modal (persen untung dari modal, sama seperti PL).
     */
    public static function purchase(string $lower, string $markup, string $serviceCost, ?string $offer = null, string $deduction = '0'): array
    {
        $L = Money::of($lower);
        $pl = BigDecimal::one()->plus(BigDecimal::of($markup));
        $b = Money::of($serviceCost);
        $d = Money::of($deduction);
        $targetModal = $L->dividedBy($pl, 2, RoundingMode::DOWN);   // modal maksimal agar laba PL
        $maxPaid = $targetModal->minus($b);
        $maxAgreed = $maxPaid->plus($d);
        $lossPaid = $L->minus($b);                                  // di atas ini rugi bila laku di L

        // Tanpa harga penawaran: cukup tampilkan batas harga beli (acuan saat menawar)
        if ($offer === null || $offer === '') {
            return [
                'max_purchase_price' => Money::str($maxAgreed),
                'max_paid_to_seller' => Money::str($maxPaid),
                'loss_limit' => Money::str($lossPaid->plus($d)),
                'decision_status' => $maxPaid->isPositive() ? self::ACUAN_BELI : self::TIDAK_DISARANKAN,
                'recommended_price' => null,
                'paid_to_seller' => null,
                'service_cap_target' => null,
                'service_cap_breakeven' => null,
                'expected_profit' => null,
                'expected_margin' => null,
            ];
        }

        $agreed = Money::of($offer);
        $paid = $agreed->minus($d);

        if (! $maxPaid->isPositive()) {
            [$status, $recommended] = [self::TIDAK_DISARANKAN, null];
        } elseif ($paid->isLessThanOrEqualTo($maxPaid)) {
            [$status, $recommended] = [self::LAYAK, $agreed];
        } elseif ($paid->isLessThanOrEqualTo($lossPaid)) {
            [$status, $recommended] = [self::MARGIN_TIPIS, $maxAgreed];
        } else {
            [$status, $recommended] = [self::TIDAK_DISARANKAN, null];
        }

        $recPaid = $recommended?->minus($d);
        $modal = $recPaid?->plus($b);
        $profit = $modal ? $L->minus($modal) : null;

        return [
            'max_purchase_price' => Money::str($maxAgreed),
            'max_paid_to_seller' => Money::str($maxPaid),
            'loss_limit' => Money::str($lossPaid->plus($d)),
            'decision_status' => $status,
            'recommended_price' => $recommended ? Money::str($recommended) : null,
            'paid_to_seller' => $recPaid ? Money::str($recPaid) : null,
            // Ketidakpastian servis: batas biaya servis untuk harga yang dibayar ke penjual
            'service_cap_target' => Money::str($targetModal->minus($paid)),
            'service_cap_breakeven' => Money::str($L->minus($paid)),
            'expected_profit' => $profit ? Money::str($profit) : null,
            'expected_margin' => $profit ? (string) $profit->dividedBy($modal, 4, RoundingMode::HALF_UP) : null,
        ];
    }

    /**
     * DSS penjualan. HT = HPP x (1 + PL), urutan cek:
     *  1. U < HPP      -> Berisiko rugi (tanpa rekomendasi otomatis)
     *  2. HT < L       -> Di bawah pasar, rekomendasi L
     *  3. L <= HT <= U -> Sesuai pasar, rekomendasi HT
     *  4. HT > U       -> Di atas pasar, rekomendasi U
     * expected_margin = laba / HPP (persen untung dari modal, sama seperti PL dan DSS pembelian).
     */
    public static function sale(string $lower, string $upper, string $hpp, string $markup): array
    {
        $L = Money::of($lower);
        $U = Money::of($upper);
        $H = Money::of($hpp);
        $ht = $H->multipliedBy(BigDecimal::one()->plus(BigDecimal::of($markup)))->toScale(2, RoundingMode::HALF_UP);

        if ($U->isLessThan($H)) {
            [$status, $rec] = [self::BERISIKO_RUGI, null];
        } elseif ($ht->isLessThan($L)) {
            [$status, $rec] = [self::DI_BAWAH_PASAR, $L];
        } elseif ($ht->isLessThanOrEqualTo($U)) {
            [$status, $rec] = [self::SESUAI_PASAR, $ht];
        } else {
            [$status, $rec] = [self::DI_ATAS_PASAR, $U];
        }

        $profit = $rec ? $rec->minus($H) : null;

        return [
            'target_price' => Money::str($ht),
            'decision_status' => $status,
            'recommended_price' => $rec ? Money::str($rec) : null,
            'expected_profit' => $profit ? Money::str($profit) : null,
            'expected_margin' => $profit ? (string) $profit->dividedBy($H, 4, RoundingMode::HALF_UP) : null,
        ];
    }

    /**
     * Prediksi dianggap kurang andal bila ada merek/model/kota yang tidak ada di data latih,
     * atau harga prediksi di atas batas (Rp50 juta, hasil uji Bab 4). Tanpa harga prediksi,
     * yang dipakai peringatan segmen_harga_tinggi dari ml-service.
     */
    public static function needsManualCheck(?array $warnings, ?string $predicted = null, ?string $limit = null): bool
    {
        foreach ($warnings ?? [] as $w) {
            if (str_starts_with((string) ($w['kode'] ?? ''), 'kategori_baru')) {
                return true;
            }
        }
        if ($predicted !== null && $limit !== null) {
            return self::aboveLimit($predicted, $limit);
        }

        return collect($warnings ?? [])->contains(fn ($w) => ($w['kode'] ?? '') === 'segmen_harga_tinggi');
    }

    /** Harga prediksi melebihi batas cek manual (batas 0 = tidak dipakai). */
    public static function aboveLimit(string $predicted, string $limit): bool
    {
        $L = Money::of($limit);

        return $L->isPositive() && Money::of($predicted)->isGreaterThan($L);
    }

    /**
     * Ganti keputusan otomatis menjadi "Perlu cek manual". Hasil hitungan aturan tetap disimpan
     * (automatic_status, automatic_recommended_price) sebagai acuan bagi pemilik.
     */
    public static function manualCheck(array $r): array
    {
        return [
            'decision_status' => self::PERLU_CEK_MANUAL,
            'recommended_price' => null,
            'paid_to_seller' => null,
            'expected_profit' => null,
            'expected_margin' => null,
            'automatic_status' => $r['decision_status'],
            'automatic_recommended_price' => $r['recommended_price'],
        ] + $r;
    }
}
