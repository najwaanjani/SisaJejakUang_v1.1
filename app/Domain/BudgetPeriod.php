<?php
declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Perhitungan rollover periode bulanan dan status laju pemakaian anggaran.
 * Kelas murni: tanpa DB atau session; seluruh parameter diambil dari ScoringConfig / $cfg.
 */
final class BudgetPeriod
{
    /**
     * Menghitung sisa yang dibawa dan limit efektif untuk bulan berikutnya.
     *
     * @param float      $limitDasar       Limit dasar anggaran pada bulan baru
     * @param float      $limitEfektifLalu Limit efektif pada bulan sebelumnya
     * @param float      $terpakaiLalu     Total pemakaian pada bulan sebelumnya
     * @param float|null $cap              Rasio batas maksimum bawa sisa (default dari ScoringConfig)
     * @return array{bawa_sisa:float,limit_efektif:float}
     */
    public static function next(
        float $limitDasar,
        float $limitEfektifLalu,
        float $terpakaiLalu,
        ?float $cap = null
    ): array {
        $capVal = $cap ?? (float) ScoringConfig::defaults()['cap_rollover'];
        $dasar = max(0.0, $limitDasar);
        $sisaLalu = max(0.0, $limitEfektifLalu - max(0.0, $terpakaiLalu));
        $bawa = min($sisaLalu, $capVal * $dasar);
        $efektif = $dasar + $bawa;

        return [
            'bawa_sisa'     => round($bawa, 2),
            'limit_efektif' => round($efektif, 2),
        ];
    }

    /**
     * Mengembalikan kunci periode berformat 'YYYY-MM' dari objek tanggal.
     *
     * @param DateTimeInterface $d Tanggal acuan
     * @return string Kunci periode 'Y-m'
     */
    public static function periodKey(DateTimeInterface $d): string
    {
        return $d->format('Y-m');
    }

    /**
     * Menghasilkan daftar kunci periode berurutan inklusif dari $fromKey hingga $toKey.
     *
     * @param string $fromKey Periode awal ('YYYY-MM')
     * @param string $toKey   Periode akhir ('YYYY-MM')
     * @return string[] Daftar kunci periode berurutan
     */
    public static function monthsBetween(string $fromKey, string $toKey): array
    {
        $from = DateTimeImmutable::createFromFormat('!Y-m', $fromKey);
        $to   = DateTimeImmutable::createFromFormat('!Y-m', $toKey);
        if (!$from || !$to || $from > $to) {
            return [];
        }

        $result = [];
        $cur = $from;
        while ($cur <= $to) {
            $result[] = $cur->format('Y-m');
            $cur = $cur->modify('+1 month');
        }
        return $result;
    }

    /**
     * Menghitung proyeksi pengeluaran hingga akhir bulan berdasarkan laju harian berjalan.
     *
     * @param float $used        Pemakaian bulan berjalan hingga hari ke-$day
     * @param int   $day         Hari berjalan dalam bulan (1..31)
     * @param int   $daysInMonth Total hari dalam bulan kalender (28..31)
     * @return float Proyeksi pengeluaran akhir bulan
     */
    public static function projectedSpend(float $used, int $day, int $daysInMonth): float
    {
        if ($day <= 0 || $daysInMonth <= 0) {
            return 0.0;
        }
        return (max(0.0, $used) / $day) * $daysInMonth;
    }

    /**
     * Menentukan status laju anggaran ('Normal', 'Waspada', 'Kritis', atau 'Terlampaui').
     *
     * @param float                  $used        Pemakaian bulan berjalan
     * @param float                  $limit       Limit efektif bulan berjalan
     * @param int                    $day         Hari berjalan dalam bulan
     * @param int                    $daysInMonth Jumlah hari dalam bulan berjalan
     * @param array<string,mixed>|null $cfg       Konfigurasi parameter rumus (opsional)
     * @return string 'Normal'|'Waspada'|'Kritis'|'Terlampaui'
     */
    public static function paceStatus(
        float $used,
        float $limit,
        int $day,
        int $daysInMonth,
        ?array $cfg = null
    ): string {
        $cfg = $cfg ?? ScoringConfig::defaults();
        if ($limit <= 0) {
            return $used > 0 ? 'Terlampaui' : 'Normal';
        }
        if ($used >= $limit) {
            return 'Terlampaui';
        }
        if ($day < (int) $cfg['hari_min_proyeksi'] || $daysInMonth <= 0) {
            return 'Normal';
        }

        $proyeksi = self::projectedSpend($used, $day, $daysInMonth);
        if ($proyeksi >= (float) $cfg['batas_kritis_laju'] * $limit) {
            return 'Kritis';
        }
        if ($proyeksi >= $limit) {
            return 'Waspada';
        }
        return 'Normal';
    }
}
