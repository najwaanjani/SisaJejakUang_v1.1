<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class FinancialHealthTest extends TestCase
{
    public function testScenario01BudgetScoreZero(): void
    {
        $this->assertEqualsWithDelta(1.0, FinancialHealth::budgetScore(0.0, 1000000.0), 0.0001);
    }

    public function testScenario02BudgetScoreAt08(): void
    {
        $this->assertEqualsWithDelta(1.0, FinancialHealth::budgetScore(800000.0, 1000000.0), 0.0001);
    }

    public function testScenario03BudgetScoreAt09(): void
    {
        $this->assertEqualsWithDelta(0.85, FinancialHealth::budgetScore(900000.0, 1000000.0), 0.0001);
    }

    public function testScenario04BudgetScoreAt10(): void
    {
        $this->assertEqualsWithDelta(0.7, FinancialHealth::budgetScore(1000000.0, 1000000.0), 0.0001);
    }

    public function testScenario05BudgetScoreAt125(): void
    {
        $this->assertEqualsWithDelta(0.35, FinancialHealth::budgetScore(1250000.0, 1000000.0), 0.0001);
    }

    public function testScenario06BudgetScoreAt15(): void
    {
        $this->assertEqualsWithDelta(0.0, FinancialHealth::budgetScore(1500000.0, 1000000.0), 0.0001);
    }

    public function testScenario07BudgetScoreAbove15(): void
    {
        $this->assertEqualsWithDelta(0.0, FinancialHealth::budgetScore(2200000.0, 1000000.0), 0.0001);
    }

    public function testScenario08ZeroOrNegativeLimitIgnoredInS2(): void
    {
        $s2 = FinancialHealth::anggaranIndicator([
            ['limit_efektif' => 0.0, 'terpakai' => 500000.0, 'bobot' => 3],
            ['limit_efektif' => -100.0, 'terpakai' => 100000.0, 'bobot' => 2],
            ['limit_efektif' => 1000000.0, 'terpakai' => 500000.0, 'bobot' => 1],
        ]);
        $this->assertEqualsWithDelta(100.0, $s2, 0.01);

        $onlyZero = FinancialHealth::anggaranIndicator([
            ['limit_efektif' => 0.0, 'terpakai' => 100000.0, 'bobot' => 3],
        ]);
        $this->assertNull($onlyZero);
    }

    public function testScenario09SaldoIndicatorNormalCase(): void
    {
        // R = 2.5M / 5M = 0.5; harian = 3M / 30 = 100k; runway = 2.5M / 100k = 25 -> Q = 25/60 = 0.41667
        // S1 = 100 * (0.5*0.5 + 0.5*(25/60)) = 45.8333...
        $s1 = FinancialHealth::saldoIndicator(true, 2500000.0, 5000000.0, 3000000.0);
        $this->assertEqualsWithDelta(45.8333, $s1, 0.01);
    }

    public function testScenario10RunwayExceeds60DaysClampedToOne(): void
    {
        // saldo_awal = 5M, saldo = 5M (R=1), pengeluaran_30h = 300k (harian 10k, runway 500 hari -> Q=1)
        $s1 = FinancialHealth::saldoIndicator(true, 5000000.0, 5000000.0, 300000.0);
        $this->assertEqualsWithDelta(100.0, $s1, 0.001);
    }

    public function testScenario11NoExpenseAndPositiveBalanceGivesQOne(): void
    {
        // R = 1M / 2M = 0.5, pengeluaran 0, saldo > 0 -> Q = 1.0 => S1 = 75
        $s1 = FinancialHealth::saldoIndicator(true, 1000000.0, 2000000.0, 0.0);
        $this->assertEqualsWithDelta(75.0, $s1, 0.001);
    }

    public function testScenario12ZeroBalanceGivesZero(): void
    {
        $s1 = FinancialHealth::saldoIndicator(true, 0.0, 5000000.0, 1500000.0);
        $this->assertEqualsWithDelta(0.0, $s1, 0.001);
    }

    public function testScenario13ZeroInitialMonthBalanceAvoidsDivisionByZero(): void
    {
        // saldo_awal_bulan = 0 -> R = 0, saldo = 1M, pengeluaran = 0 -> Q = 1 => S1 = 50
        $s1 = FinancialHealth::saldoIndicator(true, 1000000.0, 0.0, 0.0);
        $this->assertEqualsWithDelta(50.0, $s1, 0.001);
    }

    public function testScenario14NoBooksMakesS1Unavailable(): void
    {
        $this->assertNull(FinancialHealth::saldoIndicator(false, 0.0, 0.0, 0.0));
    }

    public function testScenario15S2WeightedByTierExample46(): void
    {
        $s2 = FinancialHealth::anggaranIndicator([
            ['limit_efektif' => 1000000.0, 'terpakai' => 900000.0, 'bobot' => 3],  // c=0.85
            ['limit_efektif' => 1000000.0, 'terpakai' => 750000.0, 'bobot' => 3],  // c=1.0
            ['limit_efektif' => 1000000.0, 'terpakai' => 950000.0, 'bobot' => 2],  // c=0.775
            ['limit_efektif' => 1000000.0, 'terpakai' => 1500000.0, 'bobot' => 1], // c=0.0
        ]);
        $this->assertEqualsWithDelta(78.9, round($s2, 1), 0.01);
    }

    public function testScenario16NoBudgetsMakesS2Unavailable(): void
    {
        $this->assertNull(FinancialHealth::anggaranIndicator([]));
    }

    public function testScenario17CustomFourthTierWeights(): void
    {
        $weights = FinancialHealth::tierWeights([
            ['id' => 10, 'urutan' => 1],
            ['id' => 20, 'urutan' => 2],
            ['id' => 30, 'urutan' => 3],
            ['id' => 40, 'urutan' => 4],
        ]);
        $this->assertSame([10 => 4, 20 => 3, 30 => 2, 40 => 1], $weights);
    }

    public function testScenario18S3WithinLimitsGives100(): void
    {
        $s3 = FinancialHealth::komposisiIndicator([
            ['spent' => 600000.0, 'batas_porsi' => null],
            ['spent' => 250000.0, 'batas_porsi' => 30.0],
            ['spent' => 150000.0, 'batas_porsi' => 20.0],
        ]);
        $this->assertEqualsWithDelta(100.0, $s3, 0.001);
    }

    public function testScenario19S3TersierExceedsExample46(): void
    {
        $s3 = FinancialHealth::komposisiIndicator([
            ['spent' => 800000.0, 'batas_porsi' => null],
            ['spent' => 250000.0, 'batas_porsi' => 30.0],
            ['spent' => 450000.0, 'batas_porsi' => 20.0],
        ]);
        $this->assertEqualsWithDelta(80.0, $s3, 0.01);
    }

    public function testScenario20S3AllSpentInTersierLowScore(): void
    {
        // 100% di tersier (batas 20%) -> excess = 0.80 -> min(1, 0.8/0.5) = 1 -> S3 = 0
        $s3 = FinancialHealth::komposisiIndicator([
            ['spent' => 0.0, 'batas_porsi' => null],
            ['spent' => 0.0, 'batas_porsi' => 30.0],
            ['spent' => 1000000.0, 'batas_porsi' => 20.0],
        ]);
        $this->assertEqualsWithDelta(0.0, $s3, 0.001);
    }

    public function testScenario21S3NoExpensesUnavailable(): void
    {
        $s3 = FinancialHealth::komposisiIndicator([
            ['spent' => 0.0, 'batas_porsi' => null],
            ['spent' => 0.0, 'batas_porsi' => 30.0],
        ]);
        $this->assertNull($s3);
    }

    public function testScenario22FreeTransactionsCountedAsLowestTier(): void
    {
        // Jika pengeluaran "Bebas" ditambahkan ke tingkat urutan terbesar (Tersier, batas 20%),
        // porsi tersier menjadi 50% -> excess 0.30 -> S3 = 100*(1 - 0.3/0.5) = 40.
        $s3 = FinancialHealth::komposisiIndicator([
            ['spent' => 500000.0, 'batas_porsi' => null],
            ['spent' => 500000.0, 'batas_porsi' => 20.0],
        ]);
        $this->assertEqualsWithDelta(40.0, $s3, 0.01);
    }

    public function testScenario23WeightsRedistributedWhenIndicatorUnavailable(): void
    {
        // Hanya S1 tersedia (has_books=true, saldo=saldoAwal, pengeluaran=0 => S1=100), S2 & S3 null
        $res = FinancialHealth::calculate([
            'has_books'        => true,
            'saldo_sekarang'   => 2000000.0,
            'saldo_awal_bulan' => 2000000.0,
            'pengeluaran_30h'  => 0.0,
            'budgets'          => [],
            'komposisi'        => [],
        ]);
        $this->assertSame(100, $res['score']);
        $this->assertSame('Sehat', $res['status']);
        $this->assertTrue($res['indicators']['saldo']['available']);
        $this->assertFalse($res['indicators']['anggaran']['available']);
        $this->assertFalse($res['indicators']['komposisi']['available']);
    }

    public function testScenario24AllIndicatorsUnavailableGivesNullAndBelumAdaData(): void
    {
        $res = FinancialHealth::calculate([
            'has_books'        => false,
            'saldo_sekarang'   => 0.0,
            'saldo_awal_bulan' => 0.0,
            'pengeluaran_30h'  => 0.0,
            'budgets'          => [],
            'komposisi'        => [],
        ]);
        $this->assertNull($res['score']);
        $this->assertSame('Belum ada data', $res['status']);
    }

    public function testScenario25ResultClampedBetween0And100(): void
    {
        $resHigh = FinancialHealth::calculate([
            'has_books'        => true,
            'saldo_sekarang'   => 10000000.0,
            'saldo_awal_bulan' => 5000000.0,
            'pengeluaran_30h'  => 100000.0,
            'budgets'          => [['limit_efektif' => 1000000.0, 'terpakai' => 0.0, 'bobot' => 3]],
            'komposisi'        => [['spent' => 100000.0, 'batas_porsi' => null]],
        ]);
        $this->assertGreaterThanOrEqual(0, $resHigh['score']);
        $this->assertLessThanOrEqual(100, $resHigh['score']);

        $resLow = FinancialHealth::calculate([
            'has_books'        => true,
            'saldo_sekarang'   => 0.0,
            'saldo_awal_bulan' => 5000000.0,
            'pengeluaran_30h'  => 5000000.0,
            'budgets'          => [['limit_efektif' => 1000000.0, 'terpakai' => 5000000.0, 'bobot' => 3]],
            'komposisi'        => [['spent' => 5000000.0, 'batas_porsi' => 10.0]],
        ]);
        $this->assertSame(0, $resLow['score']);
        $this->assertSame('Kritis', $resLow['status']);
    }

    public function testScenario26StatusBoundaries(): void
    {
        $this->assertSame('Sehat', FinancialHealth::status(70));
        $this->assertSame('Waspada', FinancialHealth::status(69));
        $this->assertSame('Waspada', FinancialHealth::status(40));
        $this->assertSame('Kritis', FinancialHealth::status(39));
        $this->assertSame('Belum ada data', FinancialHealth::status(null));
    }

    public function testScenario27CanonicalExample46Produces80Sehat(): void
    {
        $res = FinancialHealth::calculate([
            'has_books'        => true,
            'saldo_sekarang'   => 3200000.0,
            'saldo_awal_bulan' => 5000000.0,
            'pengeluaran_30h'  => 1500000.0,
            'budgets'          => [
                ['limit_efektif' => 1000000.0, 'terpakai' => 900000.0, 'bobot' => 3],
                ['limit_efektif' => 1000000.0, 'terpakai' => 750000.0, 'bobot' => 3],
                ['limit_efektif' => 1000000.0, 'terpakai' => 950000.0, 'bobot' => 2],
                ['limit_efektif' => 1000000.0, 'terpakai' => 1500000.0, 'bobot' => 1],
            ],
            'komposisi'        => [
                ['spent' => 800000.0, 'batas_porsi' => null],
                ['spent' => 250000.0, 'batas_porsi' => 30.0],
                ['spent' => 450000.0, 'batas_porsi' => 20.0],
            ],
        ]);

        $this->assertEqualsWithDelta(82.0, $res['indicators']['saldo']['score'], 0.01);
        $this->assertEqualsWithDelta(78.9, $res['indicators']['anggaran']['score'], 0.01);
        $this->assertEqualsWithDelta(80.0, $res['indicators']['komposisi']['score'], 0.01);
        $this->assertSame(80, $res['score']);
        $this->assertSame('Sehat', $res['status']);
    }

    public function testRecommendationsPrioritizesSeverityAndCapsAtThree(): void
    {
        $recs = Recommendations::build([
            'budgets' => [
                ['nama' => 'Hiburan', 'status_laju' => 'Terlampaui'],
                ['nama' => 'Kopi', 'status_laju' => 'Kritis'],
            ],
            'komposisi' => [
                ['nama' => 'Tersier', 'porsi' => 30.0, 'batas_porsi' => 20.0],
            ],
            'has_books' => true,
            'saldo_sekarang' => 200000.0,
            'pengeluaran_30h' => 1500000.0,
        ]);

        $this->assertCount(3, $recs);
        $this->assertStringContainsString('Hiburan', $recs[0]);
        $this->assertStringContainsString('Tersier', $recs[1]);
        $this->assertStringContainsString('Kopi', $recs[2]);

        $okRecs = Recommendations::build([
            'budgets' => [],
            'komposisi' => [],
            'has_books' => true,
            'saldo_sekarang' => 5000000.0,
            'pengeluaran_30h' => 1000000.0,
        ]);
        $this->assertSame(['Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini.'], $okRecs);
    }
}
