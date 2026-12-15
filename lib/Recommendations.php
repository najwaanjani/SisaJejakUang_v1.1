<?php
declare(strict_types=1);

/**
 * Pembangun rekomendasi finansial berbasis aturan (maksimal 3 kalimat bahasa Indonesia).
 * Kelas murni: tanpa DB atau session.
 */
final class Recommendations
{
    private const MAX_ITEMS = 3;

    /**
     * Memformat angka persentase ringkas tanpa .0 berlebih.
     *
     * @param float $val Nilai persentase
     * @return string Representasi string angka
     */
    private static function fmtPct(float $val): string
    {
        $rounded = round($val, 1);
        if (abs($rounded - round($rounded)) < 0.001) {
            return (string) (int) round($rounded);
        }
        return (string) $rounded;
    }

    /**
     * Membangun daftar rekomendasi maksimal 3 item diurutkan berdasarkan keparahan.
     *
     * @param array{
     *   budgets?: array<int,array{nama:string,status_laju:string}>,
     *   komposisi?: array<int,array{nama:string,porsi:float,batas_porsi:?float}>,
     *   has_books?: bool,
     *   saldo_sekarang?: float,
     *   pengeluaran_30h?: float
     * } $ctx Konteks hasil perhitungan kesehatan finansial
     * @return string[] Daftar rekomendasi (1..3 kalimat)
     */
    public static function build(array $ctx): array
    {
        $items = [];
        $budgets = $ctx['budgets'] ?? [];
        $komposisi = $ctx['komposisi'] ?? [];

        // 1. Anggaran Terlampaui
        foreach ($budgets as $b) {
            if (($b['status_laju'] ?? '') === 'Terlampaui') {
                $items[] = 'Anggaran ' . $b['nama'] . ' sudah melewati limit bulan ini.';
                if (count($items) >= self::MAX_ITEMS) {
                    return $items;
                }
            }
        }

        // 2. Tingkat melebihi batas porsi
        foreach ($komposisi as $t) {
            $batas = $t['batas_porsi'] ?? null;
            $porsi = (float) ($t['porsi'] ?? 0);
            if ($batas !== null && $porsi > (float) $batas) {
                $items[] = 'Pengeluaran ' . $t['nama'] . ' sudah ' . self::fmtPct($porsi)
                    . '% dari total, melebihi batas ' . self::fmtPct((float) $batas) . '%.';
                if (count($items) >= self::MAX_ITEMS) {
                    return $items;
                }
            }
        }

        // 3. Anggaran dengan laju Waspada / Kritis
        foreach ($budgets as $b) {
            $st = $b['status_laju'] ?? '';
            if ($st === 'Kritis' || $st === 'Waspada') {
                $items[] = 'Pengeluaran anggaran ' . $b['nama'] . ' diperkirakan melewati limit sebelum akhir bulan.';
                if (count($items) >= self::MAX_ITEMS) {
                    return $items;
                }
            }
        }

        // 4. Runway saldo < 30 hari
        $hasBooks = (bool) ($ctx['has_books'] ?? false);
        $saldo = (float) ($ctx['saldo_sekarang'] ?? 0);
        $peng30 = (float) ($ctx['pengeluaran_30h'] ?? 0);
        if ($hasBooks && $peng30 > 0) {
            $harian = $peng30 / 30.0;
            $runway = $saldo / $harian;
            if ($runway < 30.0) {
                $hari = max(0, (int) floor($runway));
                $items[] = 'Saldo diperkirakan bertahan sekitar ' . $hari . ' hari dengan laju pengeluaran saat ini.';
            }
        }

        if ($items === []) {
            $items[] = 'Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini.';
        }

        return array_slice($items, 0, self::MAX_ITEMS);
    }
}
