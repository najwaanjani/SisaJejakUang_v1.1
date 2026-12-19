<?php
declare(strict_types=1);

namespace App\Domain;

/**
 * Pembangun rekomendasi finansial berbasis sumber poin hilang terbesar (maksimal 3 kalimat).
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
     * Membangun daftar rekomendasi dari penyebab penurunan (>= 1 poin hilang) dan kondisi guardrail.
     *
     * @param array{
     *   penyebab_turun?: array<int,array<string,mixed>>,
     *   guardrail?: bool,
     *   detail?: array{
     *     saldo?: array{score:?float,r:?float,q:?float,k:?float},
     *     anggaran?: array<int,array<string,mixed>>,
     *     komposisi?: array<int,array<string,mixed>>
     *   },
     *   saldo_total?: float,
     *   pengeluaran_30h?: float
     * } $ctx Konteks hasil perhitungan FinancialHealth::calculate()
     * @return string[] Daftar rekomendasi (1..3 kalimat)
     */
    public static function build(array $ctx): array
    {
        $items = [];
        $guardrail = (bool) ($ctx['guardrail'] ?? false);
        if ($guardrail) {
            $items[] = 'Saldo Anda sudah habis.';
        }

        $penalties = $ctx['penyebab_turun'] ?? [];
        $detail = $ctx['detail'] ?? [];
        $budgetByName = [];
        foreach ($detail['anggaran'] ?? [] as $b) {
            $budgetByName[(string) ($b['nama'] ?? '')] = $b;
        }
        $kompByTier = [];
        foreach ($detail['komposisi'] ?? [] as $t) {
            $kompByTier[(string) ($t['tingkat'] ?? '')] = $t;
        }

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
                $u = (float) ($row['u'] ?? 0.0);
                if ($u >= 1.0) {
                    $items[] = "Anggaran {$sumber} sudah melewati limit bulan ini.";
                } else {
                    $uPct = self::fmtPct($u * 100.0);
                    $limitEfektif = (float) ($row['limit_efektif'] ?? 0.0);
                    $proy = $row['proyeksi'] ?? null;
                    $proyPct = ($proy !== null && $limitEfektif > 0.0)
                        ? self::fmtPct(((float) $proy / $limitEfektif) * 100.0)
                        : $uPct;
                    $tingkat = (string) ($row['tingkat'] ?? 'Tersier');
                    $items[] = "Anggaran {$sumber} ({$tingkat}) terpakai {$uPct}%, perkiraan akhir bulan {$proyPct}% dari limit.";
                }
            } elseif ($jenis === 'komposisi') {
                $row = $kompByTier[$sumber] ?? null;
                if (!$row || ($row['batas_porsi'] ?? null) === null) {
                    continue;
                }
                $pPct = self::fmtPct((float) ($row['porsi'] ?? 0.0) * 100.0);
                $bPct = self::fmtPct((float) $row['batas_porsi']);
                $items[] = "Pengeluaran {$sumber} sudah {$pPct}% dari total 30 hari, melebihi batas {$bPct}%.";
            } elseif ($jenis === 'saldo') {
                $petunjuk = (string) ($p['petunjuk'] ?? 'Q');
                if ($petunjuk === 'K') {
                    $kPct = self::fmtPct((float) ($detail['saldo']['k'] ?? 0.0) * 100.0);
                    $items[] = "Saldo baru menutup {$kPct}% dari sisa anggaran bulan ini.";
                } elseif ($petunjuk === 'R') {
                    $rPct = self::fmtPct((float) ($detail['saldo']['r'] ?? 0.0) * 100.0);
                    $items[] = "Saldo tinggal {$rPct}% dari saldo awal bulan.";
                } else {
                    $saldo = max(0.0, (float) ($ctx['saldo_total'] ?? 0.0));
                    $peng30 = max(0.0, (float) ($ctx['pengeluaran_30h'] ?? 0.0));
                    $harian = $peng30 / 30.0;
                    $hari = $harian > 0.0 ? max(0, (int) round($saldo / $harian)) : 0;
                    $items[] = "Saldo diperkirakan bertahan sekitar {$hari} hari dengan laju pengeluaran saat ini.";
                }
            }
        }

        if ($items === []) {
            $items[] = 'Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini.';
        }

        return array_slice($items, 0, self::MAX_ITEMS);
    }
}
