<?php
declare(strict_types=1);

/**
 * Perhitungan skor kesehatan finansial (jatah harian, pembulatan ke atas, peminjaman hari masa depan,
 * dan penalti kustom 3 tingkat tetap tanpa pelicinan awal bulan).
 * Kelas ini murni: tanpa DB, session, atau waktu sistem; seluruh parameter diambil dari ScoringConfig.
 */
final class FinancialHealth
{
    /**
     * Menghitung jatah harian, hari terpakai (pembulatan ke atas), dan hari pinjam masa depan untuk satu pos.
     *
     * @param float $modalPos          Nominal modal pos (nominalAnggaran_a atau nominalAnggaranBebas)
     * @param float $terpakai          Total pengeluaran tercatat pada pos bulan berjalan
     * @param int   $hariKe            Tanggal berjalan dalam bulan (1..jumlahHariSebulan)
     * @param int   $jumlahHariSebulan Total hari dalam bulan berjalan
     * @return array{modal:float,jatah_harian:float,terpakai:float,hari_terpakai:int,hari_pinjam:int}
     */
    public static function posUsage(
        float $modalPos,
        float $terpakai,
        int $hariKe,
        int $jumlahHariSebulan
    ): array {
        $jumlahHariSebulan = max(1, $jumlahHariSebulan);
        $hariKe = max(1, min($hariKe, $jumlahHariSebulan));
        $modalPos = max(0.0, $modalPos);
        $terpakai = max(0.0, $terpakai);

        $jatahHarian = $modalPos / $jumlahHariSebulan;

        if ($terpakai <= 0.0) {
            $hariTerpakai = 0;
        } elseif ($jatahHarian > 0.0) {
            $rasio = $terpakai / $jatahHarian;
            // Toleransi 1e-9 menghindari lonjakan +1 hari akibat presisi biner float saat pembagian persis bulat
            $hariTerpakai = (int) ceil($rasio - 1e-9);
        } else {
            $hariTerpakai = $jumlahHariSebulan + (int) ceil($terpakai - 1e-9);
        }

        $hariPinjam = max(0, $hariTerpakai - $hariKe);

        return [
            'modal'         => $modalPos,
            'jatah_harian'  => $jatahHarian,
            'terpakai'      => $terpakai,
            'hari_terpakai' => $hariTerpakai,
            'hari_pinjam'   => $hariPinjam,
        ];
    }

    /**
     * Indikator 1 (S1 — 35%): Ketahanan Saldo & Dana Sisa/Bebas (Pilihan 1).
     * Mengevaluasi pemakaian jatah harian pos Sisa (otomatis tingkat Tersier).
     *
     * @param array<int,array{saldo:float}>         $books              Daftar buku tabungan user
     * @param float                                 $saldoAwalBulan     Modal saldo awal bulan di tanggal 1
     * @param float                                 $pemasukanBulanIni  Total pemasukan bulan berjalan
     * @param array<int,array<string,mixed>>        $budgets            Daftar anggaran bulan berjalan
     * @param float                                 $pengeluaranBebas   Pengeluaran bulan berjalan di luar anggaran
     * @param float                                 $penaltiTersier     Besaran penalti harian tingkat Tersier (default 5)
     * @param int                                   $hariKe             Tanggal berjalan
     * @param int                                   $jumlahHariSebulan  Jumlah hari bulan berjalan
     * @return array<string,mixed>
     */
    public static function saldoIndicator(
        array $books,
        float $saldoAwalBulan,
        float $pemasukanBulanIni,
        array $budgets,
        float $pengeluaranBebas,
        float $penaltiTersier,
        int $hariKe,
        int $jumlahHariSebulan
    ): array {
        $besaranPenalti = abs($penaltiTersier);
        if ($books === []) {
            return [
                'score'                  => null,
                'nominal_anggaran_bebas' => 0.0,
                'jatah_harian'           => 0.0,
                'terpakai'               => 0.0,
                'hari_terpakai'          => 0,
                'hari_pinjam'            => 0,
                'penalti_harian'         => $besaranPenalti,
                'saldo_total'            => 0.0,
            ];
        }

        $saldoTotal = 0.0;
        foreach ($books as $b) {
            $saldoTotal += (float) ($b['saldo'] ?? 0.0);
        }

        $totalNominalAnggaran = 0.0;
        foreach ($budgets as $b) {
            $nom = (float) ($b['nominal_anggaran'] ?? $b['limit_efektif'] ?? 0.0);
            if ($nom > 0.0) {
                $totalNominalAnggaran += $nom;
            }
        }

        $nominalAnggaranBebas = max(0.0, $saldoAwalBulan + $pemasukanBulanIni - $totalNominalAnggaran);
        $pos = self::posUsage($nominalAnggaranBebas, $pengeluaranBebas, $hariKe, $jumlahHariSebulan);

        if ($saldoTotal <= 0.0) {
            $score = 0.0;
        } else {
            $score = max(0.0, 100.0 - ($pos['hari_pinjam'] * $besaranPenalti));
        }

        return [
            'score'                  => $score,
            'nominal_anggaran_bebas' => round($nominalAnggaranBebas, 2),
            'jatah_harian'           => round($pos['jatah_harian'], 2),
            'terpakai'               => round($pos['terpakai'], 2),
            'hari_terpakai'          => $pos['hari_terpakai'],
            'hari_pinjam'            => $pos['hari_pinjam'],
            'penalti_harian'         => $besaranPenalti,
            'saldo_total'            => round($saldoTotal, 2),
        ];
    }

    /**
     * Indikator 2 (S2 — 40%): Kepatuhan Jatah Harian Anggaran (penalti seragam 5 poin/hari pinjam).
     *
     * @param array<int,array<string,mixed>> $budgets            Daftar anggaran user
     * @param int                            $hariKe             Tanggal berjalan
     * @param int                            $jumlahHariSebulan  Jumlah hari bulan berjalan
     * @param array<string,mixed>|null       $cfg                Konfigurasi parameter rumus
     * @return array{score:?float,detail:array<int,array<string,mixed>>}
     */
    public static function anggaranIndicator(
        array $budgets,
        int $hariKe,
        int $jumlahHariSebulan,
        ?array $cfg = null
    ): array {
        $cfg = $cfg ?? ScoringConfig::defaults();
        $penaltiKepatuhan = abs((float) ($cfg['penalti_kepatuhan_harian'] ?? 5.0));

        $activeCount = 0;
        $totalHariPinjam = 0;
        $detail = [];

        foreach ($budgets as $b) {
            $nominalAnggaran = (float) ($b['nominal_anggaran'] ?? $b['limit_efektif'] ?? 0.0);
            $terpakai = max(0.0, (float) ($b['terpakai'] ?? 0.0));
            if ($nominalAnggaran <= 0.0 && $terpakai <= 0.0) {
                continue;
            }

            $pos = self::posUsage($nominalAnggaran, $terpakai, $hariKe, $jumlahHariSebulan);
            $penaltiPrioritas = abs((float) ($b['penalti_harian'] ?? $cfg['penalti_default_tersier'] ?? 5.0));

            if ($nominalAnggaran > 0.0) {
                $activeCount++;
                $totalHariPinjam += $pos['hari_pinjam'];
            }

            $detail[] = [
                'id'               => (int) ($b['id'] ?? 0),
                'nama'             => (string) ($b['nama'] ?? ''),
                'tingkat'          => (string) ($b['tingkat'] ?? $cfg['tingkat_fallback']),
                'nominal_anggaran' => round($nominalAnggaran, 2),
                'limit_efektif'    => round($nominalAnggaran, 2),
                'terpakai'         => round($terpakai, 2),
                'jatah_harian'     => round($pos['jatah_harian'], 2),
                'hari_terpakai'    => $pos['hari_terpakai'],
                'hari_pinjam'      => $pos['hari_pinjam'],
                'penalti_harian'   => $penaltiPrioritas,
                'penalti_s2'       => round(($nominalAnggaran > 0.0 ? $pos['hari_pinjam'] : 0) * $penaltiKepatuhan, 2),
                'penalti_s3'       => round($pos['hari_pinjam'] * $penaltiPrioritas, 2),
            ];
        }

        return [
            'score'  => $activeCount > 0 ? max(0.0, 100.0 - ($totalHariPinjam * $penaltiKepatuhan)) : null,
            'detail' => $detail,
        ];
    }

    /**
     * Indikator 3 (S3 — 25%): Komposisi Prioritas Pengeluaran berdasarkan penalti kustom 3 tingkat.
     *
     * @param array<int,array<string,mixed>> $budgetDetail Detail pos anggaran terhitung
     * @param array<string,mixed>            $s1Detail     Detail pos Sisa terhitung
     * @param bool                           $hasData      Apakah user memiliki buku tabungan/data
     * @return array{score:?float,detail:array<int,array<string,mixed>>}
     */
    public static function komposisiIndicator(
        array $budgetDetail,
        array $s1Detail,
        bool $hasData = true
    ): array {
        if (!$hasData) {
            return ['score' => null, 'detail' => []];
        }

        $totalPenalti = 0.0;
        $detail = [];

        foreach ($budgetDetail as $b) {
            $hp = max(0, (int) ($b['hari_pinjam'] ?? 0));
            $pen = abs((float) ($b['penalti_harian'] ?? 5.0));
            $poin = $hp * $pen;
            $totalPenalti += $poin;
            $detail[] = [
                'nama'           => (string) ($b['nama'] ?? ''),
                'tingkat'        => (string) ($b['tingkat'] ?? 'Tersier'),
                'hari_pinjam'    => $hp,
                'penalti_harian' => $pen,
                'penalti_poin'   => round($poin, 2),
            ];
        }

        $sisaHp = max(0, (int) ($s1Detail['hari_pinjam'] ?? 0));
        $sisaPen = abs((float) ($s1Detail['penalti_harian'] ?? 5.0));
        $sisaPoin = $sisaHp * $sisaPen;
        $totalPenalti += $sisaPoin;
        $detail[] = [
            'nama'           => 'Sisa / Bebas',
            'tingkat'        => 'Tersier',
            'hari_pinjam'    => $sisaHp,
            'penalti_harian' => $sisaPen,
            'penalti_poin'   => round($sisaPoin, 2),
        ];

        $score = max(0.0, 100.0 - $totalPenalti);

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
     * Menghitung daftar penyebab penurunan (poin hilang berbobot) tiap sumber, diurutkan dari terbesar.
     * Total poin hilang = 100 - skor_dasar.
     *
     * @param array<string,array<string,mixed>> $ind          Indikator terhitung
     * @param array<string,mixed>               $s1           Detail S1
     * @param array<int,array<string,mixed>>    $budgetDetail Detail anggaran S2
     * @param array<int,array<string,mixed>>    $kompDetail   Detail komposisi S3
     * @return array<int,array<string,mixed>>
     */
    public static function penalties(
        array $ind,
        array $s1,
        array $budgetDetail,
        array $kompDetail
    ): array {
        $losses = [];

        $addLoss = static function (string $key, string $sumber, string $jenis, float $amount, array $extra = []) use (&$losses): void {
            if ($amount <= 0.0001) {
                return;
            }
            if (!isset($losses[$key])) {
                $losses[$key] = array_merge([
                    'sumber'    => $sumber,
                    'jenis'     => $jenis,
                    '_raw_loss' => 0.0,
                ], $extra);
            }
            $losses[$key]['_raw_loss'] += $amount;
        };

        // 1. Poin hilang S1 (Saldo habis atau Sisa meminjam masa depan)
        if (!empty($ind['saldo']['available']) && $ind['saldo']['score'] !== null) {
            $lossS1 = (float) $ind['saldo']['weight_norm'] * (100.0 - (float) $s1['score']);
            if ($lossS1 > 0.0001) {
                if ((float) ($s1['saldo_total'] ?? 0.0) <= 0.0) {
                    $addLoss('saldo_habis', 'Ketahanan saldo', 'saldo', $lossS1, ['petunjuk' => 'SALDO_HABIS']);
                } else {
                    $addLoss('sisa_bebas', 'Dana Sisa / Bebas', 'sisa', $lossS1, [
                        'hari_pinjam' => (int) ($s1['hari_pinjam'] ?? 0),
                    ]);
                }
            }
        }

        // 2. Poin hilang S2 (Anggaran meminjam masa depan)
        if (!empty($ind['anggaran']['available']) && $budgetDetail !== []) {
            $sumPenS2 = 0.0;
            foreach ($budgetDetail as $b) {
                $sumPenS2 += (float) ($b['penalti_s2'] ?? 0.0);
            }
            if ($sumPenS2 > 0.0) {
                $s2LossTotal = (float) $ind['anggaran']['weight_norm'] * (100.0 - (float) $ind['anggaran']['score']);
                foreach ($budgetDetail as $b) {
                    $pS2 = (float) ($b['penalti_s2'] ?? 0.0);
                    if ($pS2 > 0.0) {
                        $share = $s2LossTotal * ($pS2 / $sumPenS2);
                        $key = 'budget_' . (int) $b['id'] . '_' . (string) $b['nama'];
                        $addLoss($key, (string) $b['nama'], 'anggaran', $share, [
                            'hari_pinjam' => (int) $b['hari_pinjam'],
                            'tingkat'     => (string) $b['tingkat'],
                        ]);
                    }
                }
            }
        }

        // 3. Poin hilang S3 (Komposisi prioritas penalti kustom)
        if (!empty($ind['komposisi']['available']) && $kompDetail !== []) {
            $sumPenS3 = 0.0;
            foreach ($kompDetail as $k) {
                $sumPenS3 += (float) ($k['penalti_poin'] ?? 0.0);
            }
            if ($sumPenS3 > 0.0) {
                $s3LossTotal = (float) $ind['komposisi']['weight_norm'] * (100.0 - (float) $ind['komposisi']['score']);
                // Cocokkan penalti S3 ke masing-masing pos (anggaran atau Sisa)
                foreach ($budgetDetail as $b) {
                    $pS3 = (float) ($b['penalti_s3'] ?? 0.0);
                    if ($pS3 > 0.0) {
                        $share = $s3LossTotal * ($pS3 / $sumPenS3);
                        $key = 'budget_' . (int) $b['id'] . '_' . (string) $b['nama'];
                        $addLoss($key, (string) $b['nama'], 'anggaran', $share, [
                            'hari_pinjam' => (int) $b['hari_pinjam'],
                            'tingkat'     => (string) $b['tingkat'],
                        ]);
                    }
                }
                $sisaPoin = (float) ($kompDetail[count($kompDetail) - 1]['penalti_poin'] ?? 0.0);
                if ($sisaPoin > 0.0) {
                    $shareSisa = $s3LossTotal * ($sisaPoin / $sumPenS3);
                    $addLoss('sisa_bebas', 'Dana Sisa / Bebas', 'sisa', $shareSisa, [
                        'hari_pinjam' => (int) ($s1['hari_pinjam'] ?? 0),
                    ]);
                }
            }
        }

        $list = array_values($losses);
        usort($list, static fn($a, $b) => $b['_raw_loss'] <=> $a['_raw_loss']);
        foreach ($list as &$item) {
            $item['poin_hilang'] = round($item['_raw_loss'], 1);
            unset($item['_raw_loss']);
        }
        unset($item);

        return $list;
    }

    /**
     * Menghitung skor akhir kesehatan finansial tanpa pelicinan awal bulan,
     * memakai 3 indikator berbobot dan guardrail saldo habis (<= 39).
     *
     * @param array{
     *   books:array<int,array{saldo:float}>,
     *   saldo_awal_bulan:float,
     *   pemasukan_bulan_ini?:float,
     *   pengeluaran_bebas_bulan_ini?:float,
     *   penalti_tersier?:float,
     *   budgets:array<int,array<string,mixed>>,
     *   day:int,
     *   days_in_month:int,
     *   hari_tercatat_30h?:int,
     *   jumlah_trx_30h?:int
     * } $in Data input keuangan user
     * @param array<string,mixed>|null $cfg Konfigurasi parameter rumus
     * @return array<string,mixed>
     */
    public static function calculate(array $in, ?array $cfg = null): array
    {
        $cfg = $cfg ?? ScoringConfig::defaults();
        $books = $in['books'] ?? [];
        $hasData = count($books) > 0;
        $hariKe = (int) ($in['day'] ?? 15);
        $jumlahHariSebulan = (int) ($in['days_in_month'] ?? 30);
        $budgets = $in['budgets'] ?? [];

        $saldoAwalBulan = (float) ($in['saldo_awal_bulan'] ?? 0.0);
        $pemasukanBulanIni = (float) ($in['pemasukan_bulan_ini'] ?? 0.0);
        $pengeluaranBebas = (float) ($in['pengeluaran_bebas_bulan_ini'] ?? 0.0);
        $penaltiTersier = (float) ($in['penalti_tersier'] ?? $cfg['penalti_default_tersier'] ?? 5.0);

        $s1 = self::saldoIndicator(
            $books,
            $saldoAwalBulan,
            $pemasukanBulanIni,
            $budgets,
            $pengeluaranBebas,
            $penaltiTersier,
            $hariKe,
            $jumlahHariSebulan
        );
        $s2 = self::anggaranIndicator($budgets, $hariKe, $jumlahHariSebulan, $cfg);
        $s3 = self::komposisiIndicator($s2['detail'], $s1, $hasData);

        $parts = [
            'saldo'     => [$s1['score'], (float) $cfg['w_saldo']],
            'anggaran'  => [$s2['score'], (float) $cfg['w_anggaran']],
            'komposisi' => [$s3['score'], (float) $cfg['w_komposisi']],
        ];

        $totalBobot = 0.0;
        foreach ($parts as [$s, $w]) {
            if ($s !== null) {
                $totalBobot += $w;
            }
        }

        $ind = [];
        $skorDasar = null;
        foreach ($parts as $k => [$s, $w]) {
            $wn = ($s !== null && $totalBobot > 0.0) ? ($w / $totalBobot) : 0.0;
            $ind[$k] = [
                'score'       => $s === null ? null : round((float) $s, 1),
                'weight'      => $w,
                'weight_norm' => round($wn, 4),
                'kontribusi'  => $s === null ? null : round($wn * (float) $s, 1),
                'available'   => $s !== null,
            ];
            if ($s !== null) {
                $skorDasar = ($skorDasar ?? 0.0) + ($wn * (float) $s);
            }
        }

        $skorKerja = $skorDasar;
        $guardrail = false;
        $saldoTotal = (float) ($s1['saldo_total'] ?? 0.0);
        $maksSaldoHabis = (int) ($cfg['skor_maks_saldo_habis'] ?? 39);

        if ($skorKerja !== null && $hasData && $saldoTotal <= 0.0 && $skorKerja > $maksSaldoHabis) {
            $skorKerja = (float) $maksSaldoHabis;
            $guardrail = true;
        }

        $final = $skorKerja === null ? null : (int) max(0, min(100, (int) round($skorKerja)));

        return [
            'score'          => $final,
            'status'         => self::status($final, $cfg),
            'skor_dasar'     => $skorDasar === null ? null : round($skorDasar, 1),
            'dihaluskan'     => false,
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
            'penyebab_turun' => self::penalties($ind, $s1, $s2['detail'], $s3['detail']),
        ];
    }
}
