<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Domain\FinancialHealth;
use App\Domain\Recommendations;
use App\Domain\ScoringConfig;


final class FinancialHealthTest extends TestCase
{
    private function cfg(): array
    {
        return ScoringConfig::defaults();
    }

    private function canonicalInput(array $overrides = []): array
    {
        return array_replace([
            'books' => [
                ['saldo' => 3200000.0, 'sisa_limit' => 750000.0],
            ],
            'saldo_awal_bulan' => 4800000.0,
            'pengeluaran_30h'  => 2400000.0,
            'budgets' => [
                ['id' => 1, 'nama' => 'Makan', 'tingkat' => 'Primer', 'limit_efektif' => 1000000.0, 'terpakai' => 600000.0, 'bobot' => 3],
                ['id' => 2, 'nama' => 'Transport', 'tingkat' => 'Primer', 'limit_efektif' => 500000.0, 'terpakai' => 250000.0, 'bobot' => 3],
                ['id' => 3, 'nama' => 'Jajan', 'tingkat' => 'Sekunder', 'limit_efektif' => 400000.0, 'terpakai' => 300000.0, 'bobot' => 2],
                ['id' => 4, 'nama' => 'Hiburan', 'tingkat' => 'Tersier', 'limit_efektif' => 300000.0, 'terpakai' => 330000.0, 'bobot' => 1],
            ],
            'komposisi' => [
                ['tingkat' => 'Primer', 'spent' => 1200000.0, 'batas_porsi' => null],
                ['tingkat' => 'Sekunder', 'spent' => 600000.0, 'batas_porsi' => 30.0],
                ['tingkat' => 'Tersier', 'spent' => 600000.0, 'batas_porsi' => 20.0],
            ],
            'day'               => 15,
            'days_in_month'     => 30,
            'skor_bulan_lalu'   => null,
            'hari_tercatat_30h' => 18,
            'jumlah_trx_30h'    => 40,
        ], $overrides);
    }

    // --- KELOMPOK A: Nilai anggaran ---
    public function testScenarioA1ToA8BudgetScoreAndZeroLimit(): void
    {
        $cfg = $this->cfg();
        $this->assertEqualsWithDelta(1.0, FinancialHealth::budgetScore(0.0, 1000000.0, $cfg), 0.0001);
        $this->assertEqualsWithDelta(1.0, FinancialHealth::budgetScore(800000.0, 1000000.0, $cfg), 0.0001);
        $this->assertEqualsWithDelta(0.85, FinancialHealth::budgetScore(900000.0, 1000000.0, $cfg), 0.0001);
        $this->assertEqualsWithDelta(0.7, FinancialHealth::budgetScore(1000000.0, 1000000.0, $cfg), 0.0001);
        $this->assertEqualsWithDelta(0.35, FinancialHealth::budgetScore(1250000.0, 1000000.0, $cfg), 0.0001);
        $this->assertEqualsWithDelta(0.0, FinancialHealth::budgetScore(1500000.0, 1000000.0, $cfg), 0.0001);
        $this->assertEqualsWithDelta(0.0, FinancialHealth::budgetScore(2200000.0, 1000000.0, $cfg), 0.0001);

        $s2 = FinancialHealth::anggaranIndicator([
            ['limit_efektif' => 0.0, 'terpakai' => 500000.0, 'bobot' => 3],
            ['limit_efektif' => -100.0, 'terpakai' => 100000.0, 'bobot' => 2],
            ['limit_efektif' => 1000000.0, 'terpakai' => 300000.0, 'bobot' => 1],
        ], 15, 30, $cfg);
        $this->assertEqualsWithDelta(100.0, $s2['score'], 0.01);

        $onlyZero = FinancialHealth::anggaranIndicator([
            ['limit_efektif' => 0.0, 'terpakai' => 100000.0, 'bobot' => 3],
        ], 15, 30, $cfg);
        $this->assertNull($onlyZero['score']);
    }

    // --- KELOMPOK B: Laju ---
    public function testScenarioB1ToB5BudgetScorePace(): void
    {
        $cfg = $this->cfg();
        // B1: d < 5 => c = c_pakai, tanpa proyeksi
        $b1 = FinancialHealth::budgetScorePace(600000.0, 1000000.0, 4, 30, $cfg);
        $this->assertEqualsWithDelta(1.0, $b1['c'], 0.0001);
        $this->assertNull($b1['proyeksi']);
        $this->assertEqualsWithDelta(0.0, $b1['w_laju'], 0.0001);

        // B2 & B5: Makan pada contoh baku (d=15, D=30, u=0.60, w_laju=0.25 => c=0.855)
        $b2 = FinancialHealth::budgetScorePace(600000.0, 1000000.0, 15, 30, $cfg);
        $this->assertEqualsWithDelta(0.25, $b2['w_laju'], 0.0001);
        $this->assertEqualsWithDelta(0.855, $b2['c'], 0.0001);

        // B3: Hiburan pada contoh baku (u=1.10 => c_pakai=0.56, proy=2.20 => c_proy=0 => c=0.42)
        $b3 = FinancialHealth::budgetScorePace(330000.0, 300000.0, 15, 30, $cfg);
        $this->assertEqualsWithDelta(0.42, $b3['c'], 0.0001);

        // B4: Hari terakhir bulan (d=30, D=30) -> proyeksi == aktual -> c == c_pakai
        $b4 = FinancialHealth::budgetScorePace(900000.0, 1000000.0, 30, 30, $cfg);
        $this->assertEqualsWithDelta($b4['c_pakai'], $b4['c'], 0.0001);
        $this->assertEqualsWithDelta($b4['c_pakai'], $b4['c_proyeksi'], 0.0001);
    }

    // --- KELOMPOK C: Indikator saldo (R, Q, K) ---
    public function testScenarioC1ToC8SaldoIndicator(): void
    {
        $cfg = $this->cfg();

        // C1: Contoh baku v2 §4.9 (R=0.6667, Q=0.6667, K=1.0 -> S1=76.7)
        $c1 = FinancialHealth::saldoIndicator([['saldo' => 3200000.0, 'sisa_limit' => 750000.0]], 4800000.0, 2400000.0, $cfg);
        $this->assertEqualsWithDelta(0.6667, $c1['r'], 0.001);
        $this->assertEqualsWithDelta(0.6667, $c1['q'], 0.001);
        $this->assertEqualsWithDelta(1.0, $c1['k'], 0.001);
        $this->assertEqualsWithDelta(76.7, round($c1['score'], 1), 0.01);

        // C2: Runway > 60 hari => Q=1
        $c2 = FinancialHealth::saldoIndicator([['saldo' => 5000000.0, 'sisa_limit' => 0.0]], 5000000.0, 300000.0, $cfg);
        $this->assertEqualsWithDelta(1.0, $c2['q'], 0.0001);
        $this->assertEqualsWithDelta(100.0, $c2['score'], 0.01);

        // C3: Tanpa pengeluaran & saldo > 0 => Q=1 (K=null -> R,Q dinormalkan 50/50)
        $c3 = FinancialHealth::saldoIndicator([['saldo' => 1000000.0, 'sisa_limit' => 0.0]], 2000000.0, 0.0, $cfg);
        $this->assertEqualsWithDelta(1.0, $c3['q'], 0.0001);
        $this->assertEqualsWithDelta(75.0, $c3['score'], 0.01);

        // C4: Saldo 0 => R=0, Q=0
        $c4 = FinancialHealth::saldoIndicator([['saldo' => 0.0, 'sisa_limit' => 500000.0]], 5000000.0, 1500000.0, $cfg);
        $this->assertEqualsWithDelta(0.0, $c4['r'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $c4['q'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $c4['score'], 0.01);

        // C5: saldo_awal_bulan = 0 -> aman pembagian nol, R=0
        $c5 = FinancialHealth::saldoIndicator([['saldo' => 1000000.0, 'sisa_limit' => 0.0]], 0.0, 0.0, $cfg);
        $this->assertEqualsWithDelta(0.0, $c5['r'], 0.0001);
        $this->assertEqualsWithDelta(50.0, $c5['score'], 0.01);

        // C6: Tanpa buku => S1 tidak tersedia
        $c6 = FinancialHealth::saldoIndicator([], 0.0, 0.0, $cfg);
        $this->assertNull($c6['score']);

        // C7: Σ sisa_limit = 0 => K null, bobot R & Q dinormalkan (masing-masing 0.5)
        $c7 = FinancialHealth::saldoIndicator([['saldo' => 2500000.0, 'sisa_limit' => 0.0]], 5000000.0, 3000000.0, $cfg);
        $this->assertNull($c7['k']);
        $this->assertEqualsWithDelta(45.83, $c7['score'], 0.05);

        // C8: K dihitung per buku (kelebihan Buku A tidak menutup kekurangan Buku B)
        $c8 = FinancialHealth::saldoIndicator([
            ['saldo' => 2000000.0, 'sisa_limit' => 200000.0], // tertutup 200rb
            ['saldo' => 100000.0, 'sisa_limit' => 800000.0],  // tertutup 100rb (total tertutup 300rb / 1jt = 0.3)
        ], 3000000.0, 600000.0, $cfg);
        $this->assertEqualsWithDelta(0.3, $c8['k'], 0.0001);
    }

    // --- KELOMPOK D: Indikator anggaran ---
    public function testScenarioD1ToD5AnggaranIndicatorAndWeights(): void
    {
        $cfg = $this->cfg();
        $in = $this->canonicalInput();

        // D1: Contoh baku S2 = 80.7
        $d1 = FinancialHealth::anggaranIndicator($in['budgets'], 15, 30, $cfg);
        $this->assertEqualsWithDelta(80.7, round($d1['score'], 1), 0.01);

        // D2: Tanpa anggaran => null
        $d2 = FinancialHealth::anggaranIndicator([], 15, 30, $cfg);
        $this->assertNull($d2['score']);

        // D3: Tingkat kustom ke-4 bobot 4,3,2,1
        $weights = FinancialHealth::tierWeights([
            ['id' => 10, 'urutan' => 1],
            ['id' => 20, 'urutan' => 2],
            ['id' => 30, 'urutan' => 3],
            ['id' => 40, 'urutan' => 4],
        ]);
        $this->assertSame([10 => 4, 20 => 3, 30 => 2, 40 => 1], $weights);

        // D4: Ganti tingkat anggaran mengubah bobot dan skor S2
        $d4Low = FinancialHealth::anggaranIndicator([
            ['id' => 1, 'nama' => 'A', 'tingkat' => 'Primer', 'limit_efektif' => 1000000.0, 'terpakai' => 0.0, 'bobot' => 3],
            ['id' => 2, 'nama' => 'B', 'tingkat' => 'Tersier', 'limit_efektif' => 1000000.0, 'terpakai' => 1500000.0, 'bobot' => 1],
        ], 15, 30, $cfg);
        $d4High = FinancialHealth::anggaranIndicator([
            ['id' => 1, 'nama' => 'A', 'tingkat' => 'Tersier', 'limit_efektif' => 1000000.0, 'terpakai' => 0.0, 'bobot' => 1],
            ['id' => 2, 'nama' => 'B', 'tingkat' => 'Primer', 'limit_efektif' => 1000000.0, 'terpakai' => 1500000.0, 'bobot' => 3],
        ], 15, 30, $cfg);
        $this->assertGreaterThan($d4High['score'], $d4Low['score']);
    }

    // --- KELOMPOK E: Indikator komposisi ---
    public function testScenarioE1ToE6KomposisiIndicator(): void
    {
        $cfg = $this->cfg();

        // E1: Dalam batas => 100
        $e1 = FinancialHealth::komposisiIndicator([
            ['tingkat' => 'Primer', 'spent' => 600000.0, 'batas_porsi' => null],
            ['tingkat' => 'Sekunder', 'spent' => 250000.0, 'batas_porsi' => 30.0],
            ['tingkat' => 'Tersier', 'spent' => 150000.0, 'batas_porsi' => 20.0],
        ], $cfg);
        $this->assertEqualsWithDelta(100.0, $e1['score'], 0.001);

        // E2: Contoh baku => 90
        $e2 = FinancialHealth::komposisiIndicator($this->canonicalInput()['komposisi'], $cfg);
        $this->assertEqualsWithDelta(90.0, $e2['score'], 0.01);

        // E3: Semua di Tersier (batas 20% -> excess 80%) => S3 = 0
        $e3 = FinancialHealth::komposisiIndicator([
            ['tingkat' => 'Primer', 'spent' => 0.0, 'batas_porsi' => null],
            ['tingkat' => 'Sekunder', 'spent' => 0.0, 'batas_porsi' => 30.0],
            ['tingkat' => 'Tersier', 'spent' => 1000000.0, 'batas_porsi' => 20.0],
        ], $cfg);
        $this->assertEqualsWithDelta(0.0, $e3['score'], 0.001);

        // E4: Tanpa pengeluaran => null
        $e4 = FinancialHealth::komposisiIndicator([
            ['tingkat' => 'Primer', 'spent' => 0.0, 'batas_porsi' => null],
            ['tingkat' => 'Sekunder', 'spent' => 0.0, 'batas_porsi' => 30.0],
        ], $cfg);
        $this->assertNull($e4['score']);

        // E5 & E6 unit check: tambahan pengeluaran fallback ke Tersier menaikkan porsi Tersier (50% vs batas 20% => S3 = 40)
        $e5 = FinancialHealth::komposisiIndicator([
            ['tingkat' => 'Primer', 'spent' => 500000.0, 'batas_porsi' => null],
            ['tingkat' => 'Tersier', 'spent' => 500000.0, 'batas_porsi' => 20.0],
        ], $cfg);
        $this->assertEqualsWithDelta(40.0, $e5['score'], 0.01);
    }

    // --- KELOMPOK F: Penggabungan, pelicinan, guardrail, keyakinan ---
    public function testScenarioF1ToF11AggregationAndCanonical49(): void
    {
        $cfg = $this->cfg();

        // F1 & F11: Contoh baku 4.9 => skor 82 (Sehat), skor_dasar 81.6, kontribusi 26.8 + 32.3 + 22.5
        $res = FinancialHealth::calculate($this->canonicalInput(), $cfg);
        $this->assertSame(82, $res['score']);
        $this->assertSame('Sehat', $res['status']);
        $this->assertEqualsWithDelta(81.6, $res['skor_dasar'], 0.05);
        $this->assertFalse($res['dihaluskan']);
        $this->assertFalse($res['guardrail']);
        $this->assertSame('Tinggi', $res['keyakinan']);
        $sumKontrib = ($res['indicators']['saldo']['kontribusi'] ?? 0)
            + ($res['indicators']['anggaran']['kontribusi'] ?? 0)
            + ($res['indicators']['komposisi']['kontribusi'] ?? 0);
        $this->assertEqualsWithDelta($res['skor_dasar'], $sumKontrib, 0.1);

        // F2: Bobot dinormalkan saat satu indikator tidak tersedia
        $f2 = FinancialHealth::calculate([
            'books'             => [['saldo' => 2000000.0, 'sisa_limit' => 0.0]],
            'saldo_awal_bulan'  => 2000000.0,
            'pengeluaran_30h'   => 0.0,
            'budgets'           => [],
            'komposisi'         => [],
            'day'               => 15,
            'days_in_month'     => 30,
            'skor_bulan_lalu'   => null,
            'hari_tercatat_30h' => 0,
            'jumlah_trx_30h'    => 0,
        ], $cfg);
        $this->assertSame(100, $f2['score']);
        $this->assertFalse($f2['indicators']['anggaran']['available']);
        $this->assertFalse($f2['indicators']['komposisi']['available']);

        // F3: Semua indikator null => null / Belum ada data
        $f3 = FinancialHealth::calculate([
            'books'             => [],
            'saldo_awal_bulan'  => 0.0,
            'pengeluaran_30h'   => 0.0,
            'budgets'           => [],
            'komposisi'         => [],
            'day'               => 15,
            'days_in_month'     => 30,
            'skor_bulan_lalu'   => null,
            'hari_tercatat_30h' => 0,
            'jumlah_trx_30h'    => 0,
        ], $cfg);
        $this->assertNull($f3['score']);
        $this->assertSame('Belum ada data', $f3['status']);

        // F4 & F5: Clamp 0..100 & batas status 70, 69, 40, 39
        $this->assertSame('Sehat', FinancialHealth::status(70, $cfg));
        $this->assertSame('Waspada', FinancialHealth::status(69, $cfg));
        $this->assertSame('Waspada', FinancialHealth::status(40, $cfg));
        $this->assertSame('Kritis', FinancialHealth::status(39, $cfg));
        $this->assertSame('Belum ada data', FinancialHealth::status(null, $cfg));

        // F6: Pelicinan d=5, dasar=60 (kombinasi S1=100*0.35 + S3=100*0.25 => 60%?),
        // langsung uji via input menghasilkan skor_dasar 60, bulan lalu 80, d=5 => a=0.5 => skor=70
        // Contoh: 1 buku saldo 5jt/5jt exp30=3jt (R=1,Q=50/60=0.8333 -> wait pakai $cfg custom atau anggaran c=0.6:
        // Lebih mudah: has book saldo=5M, awal=5M, exp30=0 -> S1=100 (w=0.35->35), komposisi semua tersier -> S3=0 (w=0.25->0), anggaran limit 1M pakai 1.1M -> c=0.56 (S2=56)?
        // Pakai custom $cfg tanpa proyeksi agar skor_dasar tepat 60.0:
        $customCfg = array_merge($cfg, ['w_saldo' => 0.6, 'w_anggaran' => 0.0, 'w_komposisi' => 0.4, 'laju_bobot_maks' => 0.0]);
        $f6 = FinancialHealth::calculate([
            'books'             => [['saldo' => 5000000.0, 'sisa_limit' => 0.0]],
            'saldo_awal_bulan'  => 5000000.0, // S1=100 * 0.6 = 60
            'pengeluaran_30h'   => 1000000.0,
            'budgets'           => [],
            'komposisi'         => [['tingkat' => 'Tersier', 'spent' => 1000000.0, 'batas_porsi' => 20.0]], // S3=0 * 0.4 = 0 -> dasar=60
            'day'               => 5,
            'days_in_month'     => 30,
            'skor_bulan_lalu'   => 80,
            'hari_tercatat_30h' => 5,
            'jumlah_trx_30h'    => 10,
        ], $customCfg);
        $this->assertEqualsWithDelta(60.0, $f6['skor_dasar'], 0.01);
        $this->assertTrue($f6['dihaluskan']);
        $this->assertSame(70, $f6['score']);

        // F7: Tanpa pelicinan jika skor_bulan_lalu null
        $f7 = FinancialHealth::calculate([
            'books'             => [['saldo' => 5000000.0, 'sisa_limit' => 0.0]],
            'saldo_awal_bulan'  => 5000000.0,
            'pengeluaran_30h'   => 1000000.0,
            'budgets'           => [],
            'komposisi'         => [['tingkat' => 'Tersier', 'spent' => 1000000.0, 'batas_porsi' => 20.0]],
            'day'               => 5,
            'days_in_month'     => 30,
            'skor_bulan_lalu'   => null,
            'hari_tercatat_30h' => 5,
            'jumlah_trx_30h'    => 10,
        ], $customCfg);
        $this->assertFalse($f7['dihaluskan']);
        $this->assertSame(60, $f7['score']);

        // F8: Tanpa pelicinan jika d >= 10
        $f8 = FinancialHealth::calculate([
            'books'             => [['saldo' => 5000000.0, 'sisa_limit' => 0.0]],
            'saldo_awal_bulan'  => 5000000.0,
            'pengeluaran_30h'   => 1000000.0,
            'budgets'           => [],
            'komposisi'         => [['tingkat' => 'Tersier', 'spent' => 1000000.0, 'batas_porsi' => 20.0]],
            'day'               => 10,
            'days_in_month'     => 30,
            'skor_bulan_lalu'   => 80,
            'hari_tercatat_30h' => 5,
            'jumlah_trx_30h'    => 10,
        ], $customCfg);
        $this->assertFalse($f8['dihaluskan']);
        $this->assertSame(60, $f8['score']);

        // F9: Guardrail saldo <= 0 membatasi skor max 39 & guardrail = true
        $f9 = FinancialHealth::calculate([
            'books'             => [['saldo' => 0.0, 'sisa_limit' => 500000.0]],
            'saldo_awal_bulan'  => 5000000.0, // S1 = 0
            'pengeluaran_30h'   => 500000.0,
            'budgets'           => [['id' => 1, 'nama' => 'Makan', 'tingkat' => 'Primer', 'limit_efektif' => 1000000.0, 'terpakai' => 0.0, 'bobot' => 3]], // S2 = 100 -> 40
            'komposisi'         => [['tingkat' => 'Primer', 'spent' => 500000.0, 'batas_porsi' => null]], // S3 = 100 -> 25 => dasar = 65 > 39!
            'day'               => 15,
            'days_in_month'     => 30,
            'skor_bulan_lalu'   => null,
            'hari_tercatat_30h' => 10,
            'jumlah_trx_30h'    => 20,
        ], $cfg);
        $this->assertTrue($f9['guardrail']);
        $this->assertSame(39, $f9['score']);
        $this->assertSame('Kritis', $f9['status']);

        // F10: Keyakinan Rendah / Sedang / Tinggi pada nilai batas
        $this->assertSame('Rendah', FinancialHealth::confidence(2, 20, $cfg));
        $this->assertSame('Rendah', FinancialHealth::confidence(10, 4, $cfg));
        $this->assertSame('Sedang', FinancialHealth::confidence(3, 5, $cfg));
        $this->assertSame('Sedang', FinancialHealth::confidence(9, 25, $cfg));
        $this->assertSame('Sedang', FinancialHealth::confidence(12, 19, $cfg));
        $this->assertSame('Tinggi', FinancialHealth::confidence(10, 20, $cfg));
    }

    // --- KELOMPOK G: Penjelasan skor & rekomendasi ---
    public function testScenarioG1ToG5PenaltiesAndRecommendations(): void
    {
        $cfg = $this->cfg();
        $res = FinancialHealth::calculate($this->canonicalInput(), $cfg);

        // G1: Penyebab penurunan contoh baku teratas: Saldo 8.2, Hiburan 2.6, Tersier 2.5
        $p = $res['penyebab_turun'];
        $this->assertGreaterThanOrEqual(3, count($p));
        $this->assertSame('Ketahanan saldo', $p[0]['sumber']);
        $this->assertEqualsWithDelta(8.2, $p[0]['poin_hilang'], 0.1);
        $this->assertSame('Q', $p[0]['petunjuk']);
        $this->assertSame('Hiburan', $p[1]['sumber']);
        $this->assertEqualsWithDelta(2.6, $p[1]['poin_hilang'], 0.1);
        $this->assertSame('Tersier', $p[2]['sumber']);
        $this->assertEqualsWithDelta(2.5, $p[2]['poin_hilang'], 0.1);

        // G2: Total poin hilang == 100 - skor_dasar (toleransi 0.2)
        $sumLoss = array_sum(array_column($p, 'poin_hilang'));
        $this->assertEqualsWithDelta(100.0 - $res['skor_dasar'], $sumLoss, 0.2);

        // G3: Rekomendasi maksimal 3 dengan templat yang benar
        $recs = Recommendations::build([
            'penyebab_turun'  => $res['penyebab_turun'],
            'guardrail'       => $res['guardrail'],
            'detail'          => $res['detail'],
            'saldo_total'     => 3200000.0,
            'pengeluaran_30h' => 2400000.0,
        ]);
        $this->assertCount(3, $recs);
        $this->assertSame('Saldo diperkirakan bertahan sekitar 40 hari dengan laju pengeluaran saat ini.', $recs[0]);
        $this->assertSame('Anggaran Hiburan sudah melewati limit bulan ini.', $recs[1]);
        $this->assertSame('Pengeluaran Tersier sudah 25% dari total 30 hari, melebihi batas 20%.', $recs[2]);

        // G4: Semua poin hilang < 1 -> kalimat terkendali
        $okRecs = Recommendations::build([
            'penyebab_turun' => [['sumber' => 'Makan', 'jenis' => 'anggaran', 'poin_hilang' => 0.4]],
            'guardrail'      => false,
            'detail'         => ['saldo' => ['r' => 1, 'q' => 1, 'k' => 1], 'anggaran' => [], 'komposisi' => []],
        ]);
        $this->assertSame(['Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini.'], $okRecs);

        // G5: Petunjuk saldo prioritas K -> Q -> R (bila K terendah => K, bila K==Q => K)
        $kLowest = FinancialHealth::calculate($this->canonicalInput([
            'books'            => [['saldo' => 3200000.0, 'sisa_limit' => 10000000.0]], // K=0.32 < Q=0.667
            'saldo_awal_bulan' => 4800000.0,
        ]), $cfg);
        $this->assertSame('K', $kLowest['penyebab_turun'][0]['petunjuk']);
    }

    // --- KELOMPOK H: Sensitivitas ---
    public function testScenarioH1AndH2ParameterSensitivity(): void
    {
        $baseCfg = $this->cfg();
        $in = $this->canonicalInput();
        $baseScore = FinancialHealth::calculate($in, $baseCfg)['score'];

        // H1: Mengubah parameter bobot/ambang +-10% tetap Sehat dan selisih skor <= 5 poin
        $keysToPerturb = ['w_saldo', 'w_anggaran', 'w_komposisi', 'runway_penuh_hari', 'toleransi_komposisi', 'laju_bobot_maks'];
        foreach ($keysToPerturb as $k) {
            foreach ([0.9, 1.1] as $factor) {
                $cfgPerturbed = $baseCfg;
                $cfgPerturbed[$k] = $baseCfg[$k] * $factor;
                $res = FinancialHealth::calculate($in, $cfgPerturbed);
                $this->assertSame('Sehat', $res['status'], "Status berubah saat {$k} * {$factor}");
                $this->assertLessThanOrEqual(5, abs($res['score'] - $baseScore), "Selisih > 5 saat {$k} * {$factor}");
            }
        }

        // H2: Bobot indikator tidak berjumlah 1 tetap valid (dinormalkan otomatis)
        $doubleWeightsCfg = array_merge($baseCfg, ['w_saldo' => 0.70, 'w_anggaran' => 0.80, 'w_komposisi' => 0.50]);
        $resNorm = FinancialHealth::calculate($in, $doubleWeightsCfg);
        $this->assertSame($baseScore, $resNorm['score']);
    }
}
