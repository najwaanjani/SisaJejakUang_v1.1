<?php
declare(strict_types=1);

namespace App\Domain;

/**
 * Pemformatan sel kalender pengeluaran (format k dan level warna intensitas).
 * Kelas murni: tanpa DB atau session.
 */
final class KalenderFormat
{
    /**
     * Memformat nominal ke bentuk ringkas ribuan ('k').
     * 0 => '', 1..999 => '<1k', >= 1000 => pembulatan ribuan + pemisah titik + 'k'.
     *
     * @param float $nominal Nilai nominal pengeluaran
     * @return string String berformat k (mis. '<1k', '1k', '2k', '32k', '1.200k')
     */
    public static function labelK(float $nominal): string
    {
        if ($nominal <= 0.0) {
            return '';
        }
        if ($nominal < 1000.0) {
            return '<1k';
        }
        $thousands = (int) round($nominal / 1000.0, 0, PHP_ROUND_HALF_UP);
        return number_format($thousands, 0, ',', '.') . 'k';
    }

    /**
     * Menghitung level warna sel kalender (0..4) relatif terhadap pengeluaran harian terbesar bulan tersebut.
     *
     * @param float $total     Total pengeluaran pada hari tertentu
     * @param float $maxHarian Total pengeluaran harian terbesar dalam bulan tersebut
     * @return int Level intensitas 0..4
     */
    public static function level(float $total, float $maxHarian): int
    {
        if ($total <= 0.0 || $maxHarian <= 0.0) {
            return 0;
        }
        $raw = (int) ceil(($total / $maxHarian) * 4.0);
        return max(1, min(4, $raw));
    }
}
