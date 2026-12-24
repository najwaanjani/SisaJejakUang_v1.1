<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class FinancialHealthTest extends TestCase
{
    private function cfg(): array
    {
        return ScoringConfig::defaults();
    }

    // --- KELOMPOK A: Modal, Jatah Harian, Pembulatan ke Atas, & Hari Pinjam/Restore ---
    public function testPosUsageDailyAllowanceCeilAndRestore(): void
    {
        // Tanpa pengeluaran => 0 hari terpakai, 0 hari pinjam
        $u0 = FinancialHealth::posUsage(300000.0, 0.0, 5, 30);
        $this->assertEqualsWithDelta(10000.0, $u0['jatah_harian'], 0.01);
        $this->assertSame(0, $u0['hari_terpakai']);
        $this->assertSame(0, $u0['hari_pinjam']);

        // Kelipatan pas Rp 50.000 / 10.000 = 5 hari (tidak melompat ke 6 karena presisi float)
        $uExact = FinancialHealth::posUsage(300000.0, 50000.0, 5, 30);
        $this->assertSame(5, $uExact['hari_terpakai']);
        $this->assertSame(0, $uExact['hari_pinjam']);

        // Pembulatan ke atas: Rp 35.000 / Rp 10.000 = 3.5 -> 4 hari
        $uCeil = FinancialHealth::posUsage(300000.0, 35000.0, 2, 30);
        $this->assertSame(4, $uCeil['hari_terpakai']);
        $this->assertSame(2, $uCeil['hari_pinjam']);

        // Restore otomatis saat tanggal bertambah tanpa pengeluaran tambahan
        $uRestore = FinancialHealth::posUsage(300000.0, 35000.0, 4, 30);
        $this->assertSame(4, $uRestore['hari_terpakai']);
        $this->assertSame(0, $uRestore['hari_pinjam']);

        // Melebihi jatah ketika modal pos = 0 (jatahHarian <= 0) => jumlahHariSebulan + ceil(nominal)
        $uZeroLimit = FinancialHealth::posUsage(0.0, 15000.0, 10, 30);
        $this->assertSame(30 + 15000, $uZeroLimit['hari_terpakai']);
        $this->assertSame(30 + 15000 - 10, $uZeroLimit['hari_pinjam']);

        // Batas akhir bulan tidak bisa di-restore bila terpakai > jumlahHariSebulan
        $uMonthEnd = FinancialHealth::posUsage(300000.0, 320000.0, 30, 30);
        $this->assertSame(32, $uMonthEnd['hari_terpakai']);
        $this->assertSame(2, $uMonthEnd['hari_pinjam']);
    }

    // --- KELOMPOK B: Simulasi Resmi Seksi 5 (Default -1, -3, -5 & Restore) ---
    public function testSection5SimulationAndRestoreSequence(): void
    {
        $cfg = $this->cfg();
        $base = [
            'books'               => [['saldo' => 1000000.0]],
            'saldo_awal_bulan'    => 1000000.0,
            'pemasukan_bulan_ini' => 0.0,
            'pengeluaran_bebas_bulan_ini' => 0.0,
            'penalti_tersier'     => 5.0,
            'days_in_month'       => 30,
            'hari_tercatat_30h'   => 10,
            'jumlah_trx_30h'      => 20,
        ];

        $budgetsForSpend = static fn(float $mainSpent) => [
            ['id' => 1, 'nama' => 'Main', 'tingkat' => 'Tersier', 'nominal_anggaran' => 300000.0, 'terpakai' => $mainSpent, 'penalti_harian' => 5.0],
            ['id' => 2, 'nama' => 'Bensin', 'tingkat' => 'Primer', 'nominal_anggaran' => 150000.0, 'terpakai' => 0.0, 'penalti_harian' => 1.0],
        ];

        // Tgl 5: 50.000 di Main -> 5 hari terpakai -> 0 hari pinjam -> Skor 100
        $tgl5 = FinancialHealth::calculate(array_merge($base, ['day' => 5, 'budgets' => $budgetsForSpend(50000.0)]), $cfg);
        $this->assertSame(100, $tgl5['score']);
        $this->assertEqualsWithDelta(550000.0, $tgl5['detail']['saldo']['nominal_anggaran_bebas'], 0.01);

        // Tgl 6: +50.000 (total 100.000) -> 10 hari terpakai -> pinjam 4 hari -> S1=100, S2=80, S3=80 -> Skor 87
        $tgl6 = FinancialHealth::calculate(array_merge($base, ['day' => 6, 'budgets' => $budgetsForSpend(100000.0)]), $cfg);
        $this->assertEqualsWithDelta(100.0, $tgl6['indicators']['saldo']['score'], 0.01);
        $this->assertEqualsWithDelta(80.0, $tgl6['indicators']['anggaran']['score'], 0.01);
        $this->assertEqualsWithDelta(80.0, $tgl6['indicators']['komposisi']['score'], 0.01);
        $this->assertSame(87, $tgl6['score']);

        // Tgl 7: Tidak belanja (Restore +1 hari -> pinjam 3 hari) -> S1=100, S2=85, S3=85 -> Skor 90
        $tgl7 = FinancialHealth::calculate(array_merge($base, ['day' => 7, 'budgets' => $budgetsForSpend(100000.0)]), $cfg);
        $this->assertEqualsWithDelta(85.0, $tgl7['indicators']['anggaran']['score'], 0.01);
        $this->assertEqualsWithDelta(85.0, $tgl7['indicators']['komposisi']['score'], 0.01);
        $this->assertSame(90, $tgl7['score']);

        // Tgl 8: +20.000 (total 120.000) -> 12 hari terpakai -> pinjam 4 hari -> Skor 87
        $tgl8 = FinancialHealth::calculate(array_merge($base, ['day' => 8, 'budgets' => $budgetsForSpend(120000.0)]), $cfg);
        $this->assertSame(87, $tgl8['score']);

        // Tgl 12: Tidak belanja s.d. tgl 12 (Restore penuh -> 0 hari pinjam) -> Skor 100
        $tgl12 = FinancialHealth::calculate(array_merge($base, ['day' => 12, 'budgets' => $budgetsForSpend(120000.0)]), $cfg);
        $this->assertSame(100, $tgl12['score']);

        // Contoh kustom penalti: Tersier diubah dari -5 menjadi -8 pada Tgl 6
        $customBudgets = [
            ['id' => 1, 'nama' => 'Main', 'tingkat' => 'Tersier', 'nominal_anggaran' => 300000.0, 'terpakai' => 100000.0, 'penalti_harian' => 8.0],
            ['id' => 2, 'nama' => 'Bensin', 'tingkat' => 'Primer', 'nominal_anggaran' => 150000.0, 'terpakai' => 0.0, 'penalti_harian' => 1.0],
        ];
        $tgl6Custom = FinancialHealth::calculate(array_merge($base, [
            'day'             => 6,
            'penalti_tersier' => 8.0,
            'budgets'         => $customBudgets,
        ]), $cfg);
        $this->assertEqualsWithDelta(100.0, $tgl6Custom['indicators']['saldo']['score'], 0.01);
        $this->assertEqualsWithDelta(80.0, $tgl6Custom['indicators']['anggaran']['score'], 0.01);
        $this->assertEqualsWithDelta(68.0, $tgl6Custom['indicators']['komposisi']['score'], 0.01);
        $this->assertSame(84, $tgl6Custom['score']);
    }

    // --- KELOMPOK C: Pemasukan, Dana Sisa/Bebas, & Normalisasi Tanpa Anggaran ---
    public function testIncomeIncreasesFreeAllowanceAndNullBudgetNormalizesWeights(): void
    {
        $cfg = $this->cfg();

        // Awal bulan 1.000.000 + pemasukan 500.000 - anggaran 600.000 = modal bebas 900.000 (30.000/hari)
        // Pengeluaran bebas 150.000 pada tgl 5 -> ceil(150.000 / 30.000) = 5 hari -> 0 hari pinjam -> S1 = 100
        $res = FinancialHealth::calculate([
            'books'                       => [['saldo' => 1350000.0]],
            'saldo_awal_bulan'            => 1000000.0,
            'pemasukan_bulan_ini'         => 500000.0,
            'pengeluaran_bebas_bulan_ini' => 150000.0,
            'penalti_tersier'             => 5.0,
            'budgets'                     => [
                ['id' => 1, 'nama' => 'Makan', 'tingkat' => 'Primer', 'nominal_anggaran' => 600000.0, 'terpakai' => 0.0, 'penalti_harian' => 1.0],
            ],
            'day'                         => 5,
            'days_in_month'               => 30,
        ], $cfg);
        $this->assertEqualsWithDelta(900000.0, $res['detail']['saldo']['nominal_anggaran_bebas'], 0.01);
        $this->assertSame(100, $res['score']);

        // Tanpa anggaran => S2 = null, S1 (bobot normal 0.35/0.60) & S3 (bobot normal 0.25/0.60)
        // Modal bebas 300.000 (10.000/hari), tgl 5 belanja bebas 70.000 (7 hari -> pinjam 2 hari @ -5 = -10 => S1=90, S3=90)
        $noBudget = FinancialHealth::calculate([
            'books'                       => [['saldo' => 230000.0]],
            'saldo_awal_bulan'            => 300000.0,
            'pemasukan_bulan_ini'         => 0.0,
            'pengeluaran_bebas_bulan_ini' => 70000.0,
            'penalti_tersier'             => 5.0,
            'budgets'                     => [],
            'day'                         => 5,
            'days_in_month'               => 30,
        ], $cfg);
        $this->assertFalse($noBudget['indicators']['anggaran']['available']);
        $this->assertNull($noBudget['indicators']['anggaran']['score']);
        $this->assertEqualsWithDelta(0.5833, $noBudget['indicators']['saldo']['weight_norm'], 0.001);
        $this->assertEqualsWithDelta(0.4167, $noBudget['indicators']['komposisi']['weight_norm'], 0.001);
        $this->assertSame(90, $noBudget['score']);
    }

    // --- KELOMPOK D: Reset Awal Bulan (Tanpa Pelicinan), Guardrail, Status, & Keyakinan ---
    public function testNoSmoothingGuardrailEmptyDataStatusAndConfidence(): void
    {
        $cfg = $this->cfg();

        // Tanggal 1 sebelum transaksi => selalu 100 dan dihaluskan === false (meski skor_bulan_lalu diberikan)
        $day1 = FinancialHealth::calculate([
            'books'             => [['saldo' => 1000000.0]],
            'saldo_awal_bulan'  => 1000000.0,
            'budgets'           => [['id' => 1, 'nama' => 'Makan', 'tingkat' => 'Primer', 'nominal_anggaran' => 300000.0, 'terpakai' => 0.0, 'penalti_harian' => 1.0]],
            'day'               => 1,
            'days_in_month'     => 30,
            'skor_bulan_lalu'   => 30,
        ], $cfg);
        $this->assertFalse($day1['dihaluskan']);
        $this->assertSame(100, $day1['score']);

        // Guardrail: saldoTotal <= 0 memaksa S1 = 0 dan membatasi skor akhir maksimal 39 (Kritis)
        $zeroSaldo = FinancialHealth::calculate([
            'books'             => [['saldo' => 0.0]],
            'saldo_awal_bulan'  => 1000000.0,
            'budgets'           => [['id' => 1, 'nama' => 'Makan', 'tingkat' => 'Primer', 'nominal_anggaran' => 300000.0, 'terpakai' => 0.0, 'penalti_harian' => 1.0]],
            'day'               => 15,
            'days_in_month'     => 30,
        ], $cfg);
        $this->assertEqualsWithDelta(0.0, $zeroSaldo['indicators']['saldo']['score'], 0.01);
        $this->assertTrue($zeroSaldo['guardrail']);
        $this->assertSame(39, $zeroSaldo['score']);
        $this->assertSame('Kritis', $zeroSaldo['status']);

        // Tanpa buku tabungan => null / Belum ada data
        $empty = FinancialHealth::calculate([
            'books'            => [],
            'saldo_awal_bulan' => 0.0,
            'budgets'          => [],
            'day'              => 15,
            'days_in_month'    => 30,
        ], $cfg);
        $this->assertNull($empty['score']);
        $this->assertSame('Belum ada data', $empty['status']);

        // Batas status & keyakinan
        $this->assertSame('Sehat', FinancialHealth::status(70, $cfg));
        $this->assertSame('Waspada', FinancialHealth::status(69, $cfg));
        $this->assertSame('Waspada', FinancialHealth::status(40, $cfg));
        $this->assertSame('Kritis', FinancialHealth::status(39, $cfg));
        $this->assertSame('Belum ada data', FinancialHealth::status(null, $cfg));

        $this->assertSame('Rendah', FinancialHealth::confidence(2, 20, $cfg));
        $this->assertSame('Rendah', FinancialHealth::confidence(10, 4, $cfg));
        $this->assertSame('Sedang', FinancialHealth::confidence(3, 5, $cfg));
        $this->assertSame('Tinggi', FinancialHealth::confidence(10, 20, $cfg));
    }

    // --- KELOMPOK E: Penyebab Penurunan & Rekomendasi ---
    public function testPenaltiesSumAndRecommendations(): void
    {
        $cfg = $this->cfg();
        $res = FinancialHealth::calculate([
            'books'                       => [['saldo' => 400000.0]],
            'saldo_awal_bulan'            => 1000000.0,
            'pemasukan_bulan_ini'         => 0.0,
            'pengeluaran_bebas_bulan_ini' => 200000.0, // modal bebas = 1jt - 300k = 700k -> 23.33k/hr -> ceil(8.57)=9 hr -> pinjam 4 hr (S1=80)
            'penalti_tersier'             => 5.0,
            'budgets'                     => [
                ['id' => 1, 'nama' => 'Main', 'tingkat' => 'Tersier', 'nominal_anggaran' => 300000.0, 'terpakai' => 100000.0, 'penalti_harian' => 5.0], // 10 hr -> pinjam 5 hr (S2=75)
            ],
            'day'                         => 5,
            'days_in_month'               => 30,
        ], $cfg);

        // S3 = 100 - (5*5 + 4*5) = 55; skor_dasar = 0.35*80 + 0.40*75 + 0.25*55 = 28 + 30 + 13.75 = 71.75
        $this->assertEqualsWithDelta(71.8, $res['skor_dasar'], 0.1);
        $sumLoss = array_sum(array_column($res['penyebab_turun'], 'poin_hilang'));
        $this->assertEqualsWithDelta(100.0 - $res['skor_dasar'], $sumLoss, 0.2);

        $recs = Recommendations::build([
            'penyebab_turun' => $res['penyebab_turun'],
            'guardrail'      => $res['guardrail'],
            'detail'         => $res['detail'],
            'saldo_total'    => 400000.0,
        ]);
        $this->assertCount(2, $recs);
        $this->assertStringContainsString('Main', $recs[0]);
        $this->assertStringContainsString('Sisa', $recs[1]);

        $okRecs = Recommendations::build([
            'penyebab_turun' => [],
            'guardrail'      => false,
            'detail'         => ['saldo' => [], 'anggaran' => [], 'komposisi' => []],
        ]);
        $this->assertSame(['Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini.'], $okRecs);
    }
}
