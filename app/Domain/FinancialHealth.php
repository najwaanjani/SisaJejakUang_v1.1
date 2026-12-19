<?php
declare(strict_types=1);

namespace App\Domain;

/**
 * Perhitungan skor kesehatan finansial (v2).
 * Kelas ini murni: tanpa DB, session, atau waktu sistem; seluruh parameter diambil dari ScoringConfig.
 */
final class FinancialHealth
{
    /**
     * Nilai kepatuhan satu anggaran (0..1) dari pemakaian terhadap limit efektif.
     *
     * @param float                    $used  Total pemakaian atau proyeksi
     * @param float                    $limit Limit efektif anggaran
     * @param array<string,mixed>|null $cfg   Konfigurasi parameter rumus
     * @return float Nilai kepatuhan antara 0.0 dan 1.0
     */
    public static function budgetScore(float $used, float $limit, ?array $cfg = null): float
    {
        if ($limit <= 0) {
            return 0.0;
        }
        $cfg = $cfg ?? ScoringConfig::defaults();
        $u = max(0.0, $used) / $limit;
        $a = (float) $cfg['aman_hingga'];
        $v = (float) $cfg['nilai_di_limit'];
        $z = (float) $cfg['nol_di'];

        if ($u <= $a) {
            return 1.0;
        }
        if ($u <= 1.0) {
            return 1.0 - (($u - $a) / (1.0 - $a)) * (1.0 - $v);
        }
        if ($u <= $z) {
            return $v - (($u - 1.0) / ($z - 1.0)) * $v;
        }
        return 0.0;
    }

    /**
     * Menghitung nilai kepatuhan satu anggaran dengan komponen laju (pemakaian + proyeksi akhir bulan).
     *
     * @param float                    $used        Pemakaian bulan berjalan
     * @param float                    $limit       Limit efektif bulan berjalan
     * @param int                      $day         Hari berjalan dalam bulan (1..daysInMonth)
     * @param int                      $daysInMonth Jumlah hari dalam bulan
     * @param array<string,mixed>|null $cfg         Konfigurasi parameter rumus
     * @return array{c:float,c_pakai:float,c_proyeksi:?float,w_laju:float,proyeksi:?float}
     */
    public static function budgetScorePace(
        float $used,
        float $limit,
        int $day,
        int $daysInMonth,
        ?array $cfg = null
    ): array {
        $cfg = $cfg ?? ScoringConfig::defaults();
        $cPakai = self::budgetScore($used, $limit, $cfg);
        $daysInMonth = max(1, $daysInMonth);
        $day = max(1, min($day, $daysInMonth));

        if ($day < (int) $cfg['hari_min_proyeksi'] || $limit <= 0) {
            return [
                'c'          => $cPakai,
                'c_pakai'    => $cPakai,
                'c_proyeksi' => null,
                'w_laju'     => 0.0,
                'proyeksi'   => null,
            ];
        }

        $proyeksi = (max(0.0, $used) / $day) * $daysInMonth;
        $cProy = self::budgetScore($proyeksi, $limit, $cfg);
        $w = (float) $cfg['laju_bobot_maks'] * ($day / $daysInMonth);

        return [
            'c'          => (1.0 - $w) * $cPakai + $w * $cProy,
            'c_pakai'    => $cPakai,
            'c_proyeksi' => $cProy,
            'w_laju'     => $w,
            'proyeksi'   => $proyeksi,
        ];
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
     * Indikator 1: Ketahanan dan Kecukupan Saldo (R, Q, K).
     *
     * @param array<int,array{saldo:float,sisa_limit:float}> $books          Daftar buku tabungan
     * @param float                                          $saldoAwalBulan Total saldo awal bulan
     * @param float                                          $pengeluaran30h Pengeluaran 30 hari terakhir
     * @param array<string,mixed>|null                       $cfg            Konfigurasi parameter rumus
     * @return array{score:?float,r:?float,q:?float,k:?float}
     */
    public static function saldoIndicator(
        array $books,
        float $saldoAwalBulan,
        float $pengeluaran30h,
        ?array $cfg = null
    ): array {
        if ($books === []) {
            return ['score' => null, 'r' => null, 'q' => null, 'k' => null];
        }
        $cfg = $cfg ?? ScoringConfig::defaults();

        $saldo = 0.0;
        $sisa = 0.0;
        $tertutup = 0.0;
        foreach ($books as $b) {
            $sb = (float) $b['saldo'];
            $sl = max(0.0, (float) ($b['sisa_limit'] ?? 0.0));
            $saldo += $sb;
            $sisa += $sl;
            $tertutup += min(max(0.0, $sb), $sl);
        }

        $r = $saldoAwalBulan > 0 ? min(1.0, max(0.0, $saldo / $saldoAwalBulan)) : 0.0;
        $harian = max(0.0, $pengeluaran30h) / 30.0;
        $q = $harian > 0
            ? min(1.0, max(0.0, ($saldo / $harian) / (float) $cfg['runway_penuh_hari']))
            : ($saldo > 0 ? 1.0 : 0.0);
        $k = $sisa > 0 ? ($tertutup / $sisa) : null;

        if ($k === null) {
            $sumRQ = (float) $cfg['s1_w_r'] + (float) $cfg['s1_w_q'];
            $wr = $sumRQ > 0 ? (float) $cfg['s1_w_r'] / $sumRQ : 0.5;
            $score = 100.0 * ($wr * $r + (1.0 - $wr) * $q);
        } else {
            $sumRQK = (float) $cfg['s1_w_r'] + (float) $cfg['s1_w_q'] + (float) $cfg['s1_w_k'];
            $wr = $sumRQK > 0 ? (float) $cfg['s1_w_r'] / $sumRQK : 0.35;
            $wq = $sumRQK > 0 ? (float) $cfg['s1_w_q'] / $sumRQK : 0.35;
            $wk = $sumRQK > 0 ? (float) $cfg['s1_w_k'] / $sumRQK : 0.30;
            $score = 100.0 * ($wr * $r + $wq * $q + $wk * $k);
        }

        return ['score' => $score, 'r' => $r, 'q' => $q, 'k' => $k];
    }

    /**
     * Indikator 2: Kepatuhan Anggaran berbasis laju dan bobot tingkat.
     *
     * @param array<int,array{id?:int,nama?:string,tingkat?:string,limit_efektif:float,terpakai:float,bobot:int}> $budgets
     * @param int                                                                                                    $day
     * @param int                                                                                                    $daysInMonth
     * @param array<string,mixed>|null                                                                               $cfg
     * @return array{score:?float,detail:array<int,array<string,mixed>>}
     */
    public static function anggaranIndicator(
        array $budgets,
        int $day,
        int $daysInMonth,
        ?array $cfg = null
    ): array {
        $cfg = $cfg ?? ScoringConfig::defaults();
        $sumW = 0;
        $sum = 0.0;
        $detail = [];

        foreach ($budgets as $b) {
            $limitEfektif = (float) $b['limit_efektif'];
            if ($limitEfektif <= 0) {
                continue;
            }
            $terpakai = max(0.0, (float) $b['terpakai']);
            $bobot = (int) $b['bobot'];
            $p = self::budgetScorePace($terpakai, $limitEfektif, $day, $daysInMonth, $cfg);

            $sumW += $bobot;
            $sum += $bobot * $p['c'];
            $detail[] = [
                'id'            => (int) ($b['id'] ?? 0),
                'nama'          => (string) ($b['nama'] ?? ''),
                'tingkat'       => (string) ($b['tingkat'] ?? $cfg['tingkat_fallback']),
                'bobot'         => $bobot,
                'limit_efektif' => $limitEfektif,
                'terpakai'      => $terpakai,
                'u'             => $terpakai / $limitEfektif,
                'proyeksi'      => $p['proyeksi'],
                'c'             => $p['c'],
                'c_pakai'       => $p['c_pakai'],
                'c_proyeksi'    => $p['c_proyeksi'],
                'w_laju'        => $p['w_laju'],
            ];
        }

        return [
            'score'  => $sumW > 0 ? (100.0 * $sum / $sumW) : null,
            'detail' => $detail,
        ];
    }

    /**
     * Indikator 3: Komposisi Pengeluaran 30 hari terhadap batas porsi tiap tingkat.
     *
     * @param array<int,array{tingkat?:string,nama?:string,spent:float,batas_porsi:?float}> $tiers
     * @param array<string,mixed>|null                                                      $cfg
     * @return array{score:?float,detail:array<int,array<string,mixed>>}
     */
    public static function komposisiIndicator(array $tiers, ?array $cfg = null): array
    {
        $cfg = $cfg ?? ScoringConfig::defaults();
        $total = 0.0;
        foreach ($tiers as $t) {
            $total += max(0.0, (float) $t['spent']);
        }
        if ($total <= 0) {
            return ['score' => null, 'detail' => []];
        }

        $excess = 0.0;
        $detail = [];
        foreach ($tiers as $t) {
            $spent = max(0.0, (float) $t['spent']);
            $p = $spent / $total;
            $batas = $t['batas_porsi'] === null ? null : (float) $t['batas_porsi'];
            $k = $batas === null ? 0.0 : max(0.0, $p - ($batas / 100.0));
            $excess += $k;
            $detail[] = [
                'tingkat'     => (string) ($t['tingkat'] ?? $t['nama'] ?? ''),
                'spent'       => $spent,
                'batas_porsi' => $batas,
                'porsi'       => $p,
                'kelebihan'   => $k,
            ];
        }

        $score = 100.0 * (1.0 - min(1.0, $excess / (float) $cfg['toleransi_komposisi']));
        return ['score' => $score, 'detail' => $detail];
    }

    /**
     * Menentukan status teks berdasarkan skor akhir.
     *
     * @param int|null                 $score Skor kesehatan finansial (0..100) atau null
     * @param array<string,mixed>|null $cfg   Konfigurasi parameter rumus
     * @return string 'Sehat'|'Waspada'|'Kritis'|'Belum ada data'
     */
    public static function status(?int $score, ?array $cfg = null): string
    {
        if ($score === null) {
            return 'Belum ada data';
        }
        $cfg = $cfg ?? ScoringConfig::defaults();
        if ($score >= (int) $cfg['batas_sehat']) {
            return 'Sehat';
        }
        if ($score >= (int) $cfg['batas_waspada']) {
            return 'Waspada';
        }
        return 'Kritis';
    }

    /**
     * Menentukan label tingkat keyakinan data selama 30 hari terakhir.
     *
     * @param int                      $hariTercatat Jumlah hari berbeda yang memiliki transaksi
     * @param int                      $jumlahTrx    Jumlah transaksi dalam 30 hari
     * @param array<string,mixed>|null $cfg          Konfigurasi parameter rumus
     * @return string 'Rendah'|'Sedang'|'Tinggi'
     */
    public static function confidence(int $hariTercatat, int $jumlahTrx, ?array $cfg = null): string
    {
        $cfg = $cfg ?? ScoringConfig::defaults();
        if ($hariTercatat < (int) $cfg['yakin_rendah_hari'] || $jumlahTrx < (int) $cfg['yakin_rendah_trx']) {
            return 'Rendah';
        }
        if ($hariTercatat >= (int) $cfg['yakin_tinggi_hari'] && $jumlahTrx >= (int) $cfg['yakin_tinggi_trx']) {
            return 'Tinggi';
        }
        return 'Sedang';
    }

    /**
     * Menghitung daftar penyebab penurunan (poin hilang) tiap sumber, diurutkan dari terbesar.
     *
     * @param array<string,array<string,mixed>> $ind             Indikator terhitung (weight_norm, available)
     * @param array<string,mixed>               $s1              Detail indikator saldo
     * @param array<int,array<string,mixed>>    $budgetDetail    Detail indikator anggaran
     * @param array<int,array<string,mixed>>    $komposisiDetail Detail indikator komposisi
     * @param array<string,mixed>|null          $cfg             Konfigurasi parameter rumus
     * @return array<int,array<string,mixed>> Daftar penyebab penurunan terurut menurun
     */
    public static function penalties(
        array $ind,
        array $s1,
        array $budgetDetail,
        array $komposisiDetail,
        ?array $cfg = null
    ): array {
        $cfg = $cfg ?? ScoringConfig::defaults();
        $list = [];

        // 1. Poin hilang Ketahanan & Kecukupan Saldo
        if (!empty($ind['saldo']['available']) && $s1['score'] !== null) {
            $loss = (float) $ind['saldo']['weight_norm'] * (100.0 - (float) $s1['score']);
            if ($loss > 0.0001) {
                $bestKey = 'Q';
                $bestVal = INF;
                foreach (['K' => $s1['k'] ?? null, 'Q' => $s1['q'] ?? null, 'R' => $s1['r'] ?? null] as $k => $v) {
                    if ($v !== null && (float) $v < $bestVal - 1e-9) {
                        $bestVal = (float) $v;
                        $bestKey = $k;
                    }
                }
                $list[] = [
                    'sumber'      => 'Ketahanan saldo',
                    'jenis'       => 'saldo',
                    'poin_hilang' => round($loss, 1),
                    '_raw_loss'   => $loss,
                    'petunjuk'    => $bestKey,
                ];
            }
        }

        // 2. Poin hilang per anggaran
        if (!empty($ind['anggaran']['available']) && $budgetDetail !== []) {
            $sumW = 0.0;
            foreach ($budgetDetail as $b) {
                $sumW += (float) $b['bobot'];
            }
            if ($sumW > 0.0) {
                $wnAng = (float) $ind['anggaran']['weight_norm'];
                foreach ($budgetDetail as $b) {
                    $loss = $wnAng * ((float) $b['bobot'] / $sumW) * (1.0 - (float) $b['c']) * 100.0;
                    if ($loss > 0.0001) {
                        $list[] = [
                            'sumber'      => (string) $b['nama'],
                            'jenis'       => 'anggaran',
                            'poin_hilang' => round($loss, 1),
                            '_raw_loss'   => $loss,
                        ];
                    }
                }
            }
        }

        // 3. Poin hilang per tingkat komposisi
        if (!empty($ind['komposisi']['available']) && $komposisiDetail !== []) {
            $sumEx = 0.0;
            foreach ($komposisiDetail as $t) {
                $sumEx += (float) $t['kelebihan'];
            }
            if ($sumEx > 0.0) {
                $wnKomp = (float) $ind['komposisi']['weight_norm'];
                $factor = min(1.0, $sumEx / (float) $cfg['toleransi_komposisi']);
                foreach ($komposisiDetail as $t) {
                    $ex = (float) $t['kelebihan'];
                    if ($ex > 0.0001) {
                        $loss = $wnKomp * 100.0 * ($ex / $sumEx) * $factor;
                        $list[] = [
                            'sumber'      => (string) $t['tingkat'],
                            'jenis'       => 'komposisi',
                            'poin_hilang' => round($loss, 1),
                            '_raw_loss'   => $loss,
                        ];
                    }
                }
            }
        }

        usort($list, static fn($a, $b) => $b['_raw_loss'] <=> $a['_raw_loss']);
        foreach ($list as &$item) {
            unset($item['_raw_loss']);
        }
        unset($item);

        return $list;
    }

    /**
     * Menghitung skor akhir kesehatan finansial beserta rincian, pelicinan, guardrail, keyakinan, dan penyebab penurunan.
     *
     * @param array{
     *   books:array<int,array{saldo:float,sisa_limit:float}>,
     *   saldo_awal_bulan:float,
     *   pengeluaran_30h:float,
     *   budgets:array<int,array<string,mixed>>,
     *   komposisi:array<int,array<string,mixed>>,
     *   day:int,
     *   days_in_month:int,
     *   skor_bulan_lalu:?int,
     *   hari_tercatat_30h:int,
     *   jumlah_trx_30h:int
     * } $in Data input keuangan user
     * @param array<string,mixed>|null $cfg Konfigurasi parameter rumus
     * @return array<string,mixed>
     */
    public static function calculate(array $in, ?array $cfg = null): array
    {
        $cfg = $cfg ?? ScoringConfig::defaults();
        $books = $in['books'] ?? [];
        $day = (int) ($in['day'] ?? 15);
        $daysInMonth = (int) ($in['days_in_month'] ?? 30);

        $s1 = self::saldoIndicator(
            $books,
            (float) ($in['saldo_awal_bulan'] ?? 0.0),
            (float) ($in['pengeluaran_30h'] ?? 0.0),
            $cfg
        );
        $s2 = self::anggaranIndicator($in['budgets'] ?? [], $day, $daysInMonth, $cfg);
        $s3 = self::komposisiIndicator($in['komposisi'] ?? [], $cfg);

        $parts = [
            'saldo'     => [$s1['score'], (float) $cfg['w_saldo']],
            'anggaran'  => [$s2['score'], (float) $cfg['w_anggaran']],
            'komposisi' => [$s3['score'], (float) $cfg['w_komposisi']],
        ];

        $sumW = 0.0;
        foreach ($parts as [$s, $w]) {
            if ($s !== null) {
                $sumW += $w;
            }
        }

        $ind = [];
        $dasar = null;
        foreach ($parts as $k => [$s, $w]) {
            $wn = ($s !== null && $sumW > 0.0) ? ($w / $sumW) : 0.0;
            $ind[$k] = [
                'score'       => $s === null ? null : round((float) $s, 1),
                'weight'      => $w,
                'weight_norm' => round($wn, 4),
                'kontribusi'  => $s === null ? null : round($wn * (float) $s, 1),
                'available'   => $s !== null,
            ];
            if ($s !== null) {
                $dasar = ($dasar ?? 0.0) + ($wn * (float) $s);
            }
        }

        $skor = $dasar;
        $dihaluskan = false;
        $guardrail = false;
        $skorBulanLalu = $in['skor_bulan_lalu'] ?? null;
        $hariPelicinan = (int) $cfg['hari_pelicinan'];

        if ($skor !== null && $skorBulanLalu !== null && $hariPelicinan > 0) {
            $a = min(1.0, $day / $hariPelicinan);
            if ($a < 1.0) {
                $skor = ($a * $skor) + ((1.0 - $a) * (float) $skorBulanLalu);
                $dihaluskan = true;
            }
        }

        $saldoTotal = 0.0;
        foreach ($books as $b) {
            $saldoTotal += (float) $b['saldo'];
        }
        $maksSaldoHabis = (int) $cfg['skor_maks_saldo_habis'];
        if ($skor !== null && count($books) > 0 && $saldoTotal <= 0.0 && $skor > $maksSaldoHabis) {
            $skor = (float) $maksSaldoHabis;
            $guardrail = true;
        }

        $final = $skor === null ? null : (int) max(0, min(100, (int) round($skor)));

        return [
            'score'          => $final,
            'status'         => self::status($final, $cfg),
            'skor_dasar'     => $dasar === null ? null : round($dasar, 1),
            'dihaluskan'     => $dihaluskan,
            'guardrail'      => $guardrail,
            'keyakinan'      => self::confidence(
                (int) ($in['hari_tercatat_30h'] ?? 0),
                (int) ($in['jumlah_trx_30h'] ?? 0),
                $cfg
            ),
            'indicators'     => $ind,
            'detail'         => [
                'saldo'     => $s1,
                'anggaran'  => $s2['detail'],
                'komposisi' => $s3['detail'],
            ],
            'penyebab_turun' => self::penalties($ind, $s1, $s2['detail'], $s3['detail'], $cfg),
        ];
    }
}
