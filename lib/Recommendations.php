<?php
declare(strict_types=1);

/**
 * Pembangun rekomendasi finansial berbasis sumber poin hilang terbesar (maksimal 3 kalimat).
 * Kelas murni: tanpa DB atau session.
 */
final class Recommendations
{
    private const MAX_ITEMS = 3;

    /**
     * Memformat nominal Rupiah ringkas tanpa desimal.
     *
     * @param float $val Nilai Rupiah
     * @return string Representasi 'Rp ...'
     */
    private static function fmtIdr(float $val): string
    {
        return 'Rp ' . number_format(max(0, (int) round($val)), 0, ',', '.');
    }

    /**
     * Membangun daftar rekomendasi dari penyebab penurunan (>= 1 poin hilang) dan kondisi guardrail.
     *
     * @param array{
     *   penyebab_turun?: array<int,array<string,mixed>>,
     *   guardrail?: bool,
     *   detail?: array{
     *     saldo?: array<string,mixed>,
     *     anggaran?: array<int,array<string,mixed>>,
     *     komposisi?: array<int,array<string,mixed>>
     *   },
     *   saldo_total?: float
     * } $ctx Konteks hasil perhitungan FinancialHealth::calculate()
     * @return string[] Daftar rekomendasi (1..3 kalimat)
     */
    public static function build(array $ctx): array
    {
        $items = [];
        $guardrail = (bool) ($ctx['guardrail'] ?? false);
        $saldoHabisAdded = false;
        if ($guardrail) {
            $items[] = 'Saldo Anda sudah habis.';
            $saldoHabisAdded = true;
        }

        $penalties = $ctx['penyebab_turun'] ?? [];
        $detail = $ctx['detail'] ?? [];
        $budgetByName = [];
        foreach ($detail['anggaran'] ?? [] as $b) {
            $budgetByName[(string) ($b['nama'] ?? '')] = $b;
        }
        $saldoDetail = $detail['saldo'] ?? [];

        foreach ($penalties as $p) {
            if (count($items) >= self::MAX_ITEMS) {
                break;
            }
            if ((float) ($p['poin_hilang'] ?? 0.0) < 1.0) {
                break;
            }

            $jenis = (string) ($p['jenis'] ?? '');
            $sumber = (string) ($p['sumber'] ?? '');

            if ($jenis === 'anggaran') {
                $row = $budgetByName[$sumber] ?? null;
                if (!$row) {
                    continue;
                }
                $hariPinjam = (int) ($row['hari_pinjam'] ?? $p['hari_pinjam'] ?? 0);
                $tingkat = (string) ($row['tingkat'] ?? $p['tingkat'] ?? 'Tersier');
                $jatah = (float) ($row['jatah_harian'] ?? 0.0);
                if ($jatah <= 0.0) {
                    $items[] = "Anggaran {$sumber} ({$tingkat}) tidak memiliki jatah harian aktif bulan ini.";
                } elseif ($hariPinjam > 0) {
                    $jatahStr = self::fmtIdr($jatah);
                    $items[] = "Anggaran {$sumber} ({$tingkat}) meminjam {$hariPinjam} hari ke depan (jatah {$jatahStr}/hari). Tahan belanja agar skor pulih.";
                }
            } elseif ($jenis === 'sisa') {
                $hariPinjam = (int) ($saldoDetail['hari_pinjam'] ?? $p['hari_pinjam'] ?? 0);
                $jatah = (float) ($saldoDetail['jatah_harian'] ?? 0.0);
                if ($hariPinjam > 0) {
                    $jatahStr = self::fmtIdr($jatah);
                    $items[] = "Pengeluaran bebas (Sisa) meminjam {$hariPinjam} hari ke depan (jatah {$jatahStr}/hari). Tahan pengeluaran bebas agar skor pulih.";
                }
            } elseif ($jenis === 'saldo') {
                if (!$saldoHabisAdded) {
                    $items[] = 'Saldo Anda sudah habis.';
                    $saldoHabisAdded = true;
                }
            }
        }

        if ($items === []) {
            $items[] = 'Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini.';
        }

        return array_slice($items, 0, self::MAX_ITEMS);
    }
}
