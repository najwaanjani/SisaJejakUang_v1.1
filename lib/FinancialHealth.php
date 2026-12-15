<?php
declare(strict_types=1);

/**
 * Perhitungan skor kesehatan finansial. Kelas ini murni: tanpa DB, session, atau waktu sistem.
 */
final class FinancialHealth
{
    public const W_SALDO = 0.35;
    public const W_ANGGARAN = 0.40;
    public const W_KOMPOSISI = 0.25;
    public const RUNWAY_PENUH_HARI = 60;
    public const TOLERANSI_KOMPOSISI = 0.5;
    public const BATAS_SEHAT = 70;
    public const BATAS_WASPADA = 40;

    /**
     * Nilai kepatuhan satu anggaran (0..1) dari pemakaian terhadap limit efektif.
     *
     * @param float $used  Total pemakaian bulan berjalan
     * @param float $limit Limit efektif anggaran
     * @return float Nilai kepatuhan antara 0.0 dan 1.0
     */
    public static function budgetScore(float $used, float $limit): float
    {
        if ($limit <= 0) {
            return 0.0;
        }
        $u = max(0.0, $used) / $limit;
        if ($u <= 0.8) {
            return 1.0;
        }
        if ($u <= 1.0) {
            return 1.0 - (($u - 0.8) / 0.2) * 0.3;
        }
        if ($u <= 1.5) {
            return 0.7 - (($u - 1.0) / 0.5) * 0.7;
        }
        return 0.0;
    }

    /**
     * Bobot tingkat: urut (urutan, id); n tingkat maka bobot n..1.
     *
     * @param array<int,array{id:int,urutan:int}> $tiers Daftar tingkat milik user
     * @return array<int,int> Peta tier_id => bobot
     */
    public static function tierWeights(array $tiers): array
    {
        usort($tiers, static fn($a, $b) => [$a['urutan'], $a['id']] <=> [$b['urutan'], $b['id']]);
        $n = count($tiers);
        $w = [];
        foreach ($tiers as $i => $t) {
            $w[(int) $t['id']] = $n - $i;
        }
        return $w;
    }

    /**
     * Indikator 1: Ketahanan Saldo (0..100). Null jika user belum punya buku tabungan.
     *
     * @param bool  $hasBooks       Apakah user memiliki minimal 1 buku tabungan
     * @param float $saldoSekarang  Total saldo saat ini semua buku
     * @param float $saldoAwalBulan Total saldo awal bulan semua buku
     * @param float $pengeluaran30h Total pengeluaran 30 hari terakhir
     * @return float|null Skor indikator 1 atau null jika tidak tersedia
     */
    public static function saldoIndicator(
        bool $hasBooks,
        float $saldoSekarang,
        float $saldoAwalBulan,
        float $pengeluaran30h
    ): ?float {
        if (!$hasBooks) {
            return null;
        }
        $r = $saldoAwalBulan > 0 ? min(1.0, max(0.0, $saldoSekarang / $saldoAwalBulan)) : 0.0;
        $harian = max(0.0, $pengeluaran30h) / 30;
        $q = $harian > 0
            ? min(1.0, max(0.0, ($saldoSekarang / $harian) / self::RUNWAY_PENUH_HARI))
            : ($saldoSekarang > 0 ? 1.0 : 0.0);
        return 100.0 * (0.5 * $r + 0.5 * $q);
    }

    /**
     * Indikator 2: Kepatuhan Anggaran berbobot tingkat (0..100). Null jika tanpa anggaran valid.
     *
     * @param array<int,array{limit_efektif:float,terpakai:float,bobot:int}> $budgets Daftar anggaran bulan berjalan
     * @return float|null Skor indikator 2 atau null jika tidak tersedia
     */
    public static function anggaranIndicator(array $budgets): ?float
    {
        $sumW = 0;
        $sum = 0.0;
        foreach ($budgets as $b) {
            if ((float) $b['limit_efektif'] <= 0) {
                continue;
            }
            $bobot = (int) $b['bobot'];
            $sumW += $bobot;
            $sum  += $bobot * self::budgetScore((float) $b['terpakai'], (float) $b['limit_efektif']);
        }
        return $sumW > 0 ? 100.0 * $sum / $sumW : null;
    }

    /**
     * Indikator 3: Komposisi Pengeluaran 30 hari (0..100). Null jika belum ada pengeluaran 30 hari.
     *
     * @param array<int,array{spent:float,batas_porsi:?float}> $tiers Pengeluaran per tingkat selama 30 hari
     * @return float|null Skor indikator 3 atau null jika tidak tersedia
     */
    public static function komposisiIndicator(array $tiers): ?float
    {
        $total = 0.0;
        foreach ($tiers as $t) {
            $total += max(0.0, (float) $t['spent']);
        }
        if ($total <= 0) {
            return null;
        }
        $excess = 0.0;
        foreach ($tiers as $t) {
            if ($t['batas_porsi'] === null) {
                continue;
            }
            $excess += max(0.0, (max(0.0, (float) $t['spent']) / $total) - ((float) $t['batas_porsi'] / 100.0));
        }
        return 100.0 * (1.0 - min(1.0, $excess / self::TOLERANSI_KOMPOSISI));
    }

    /**
     * Menentukan status teks berdasarkan skor akhir.
     *
     * @param int|null $score Skor kesehatan finansial (0..100) atau null
     * @return string Status ('Sehat', 'Waspada', 'Kritis', atau 'Belum ada data')
     */
    public static function status(?int $score): string
    {
        if ($score === null) {
            return 'Belum ada data';
        }
        if ($score >= self::BATAS_SEHAT) {
            return 'Sehat';
        }
        if ($score >= self::BATAS_WASPADA) {
            return 'Waspada';
        }
        return 'Kritis';
    }

    /**
     * Menghitung skor akhir kesehatan finansial beserta rincian ketiga indikator.
     * Indikator yang tidak tersedia dikeluarkan dan bobot dibagi ulang secara proporsional.
     *
     * @param array{
     *   has_books:bool,
     *   saldo_sekarang:float,
     *   saldo_awal_bulan:float,
     *   pengeluaran_30h:float,
     *   budgets:array<int,array{limit_efektif:float,terpakai:float,bobot:int}>,
     *   komposisi:array<int,array{spent:float,batas_porsi:?float}>
     * } $in Data input keuangan user
     * @return array{score:?int,status:string,indicators:array<string,array{score:?float,weight:float,available:bool}>}
     */
    public static function calculate(array $in): array
    {
        $s1 = self::saldoIndicator(
            (bool) $in['has_books'],
            (float) $in['saldo_sekarang'],
            (float) $in['saldo_awal_bulan'],
            (float) $in['pengeluaran_30h']
        );
        $s2 = self::anggaranIndicator($in['budgets']);
        $s3 = self::komposisiIndicator($in['komposisi']);

        $parts = [
            'saldo'     => [$s1, self::W_SALDO],
            'anggaran'  => [$s2, self::W_ANGGARAN],
            'komposisi' => [$s3, self::W_KOMPOSISI],
        ];

        $sumW = 0.0;
        $sum = 0.0;
        $ind = [];
        foreach ($parts as $k => [$s, $w]) {
            $ind[$k] = [
                'score'     => $s === null ? null : round($s, 1),
                'weight'    => $w,
                'available' => $s !== null,
            ];
            if ($s !== null) {
                $sumW += $w;
                $sum  += $w * $s;
            }
        }

        $score = $sumW > 0 ? (int) max(0, min(100, (int) round($sum / $sumW))) : null;

        return [
            'score'      => $score,
            'status'     => self::status($score),
            'indicators' => $ind,
        ];
    }
}
