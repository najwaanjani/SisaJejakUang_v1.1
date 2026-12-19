<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Domain\BudgetPeriod;


final class BudgetPeriodTest extends TestCase
{
    public function testScenario28NextRolloverWhenRemainingBelowCap(): void
    {
        // limit_dasar 1.000.000, cap = 500.000; sisa bulan lalu 200.000 (< cap)
        $next = BudgetPeriod::next(1000000.0, 1000000.0, 800000.0);
        $this->assertEqualsWithDelta(200000.0, $next['bawa_sisa'], 0.01);
        $this->assertEqualsWithDelta(1200000.0, $next['limit_efektif'], 0.01);
    }

    public function testScenario29NextRolloverWhenRemainingAboveCap(): void
    {
        // limit_dasar 1.000.000, cap = 500.000; sisa bulan lalu 900.000 (> cap) -> bawa = 500.000
        $next = BudgetPeriod::next(1000000.0, 1300000.0, 400000.0);
        $this->assertEqualsWithDelta(500000.0, $next['bawa_sisa'], 0.01);
        $this->assertEqualsWithDelta(1500000.0, $next['limit_efektif'], 0.01);
    }

    public function testScenario30NextRolloverWhenLastMonthOverspent(): void
    {
        // Bulan lalu jebol: terpakai 1.400.000 > limit_efektif 1.000.000 -> bawa = 0
        $next = BudgetPeriod::next(1000000.0, 1000000.0, 1400000.0);
        $this->assertEqualsWithDelta(0.0, $next['bawa_sisa'], 0.01);
        $this->assertEqualsWithDelta(1000000.0, $next['limit_efektif'], 0.01);
    }

    public function testScenario31MonthsBetweenCrossesYearBoundary(): void
    {
        $months = BudgetPeriod::monthsBetween('2026-11', '2027-02');
        $this->assertSame(['2026-11', '2026-12', '2027-01', '2027-02'], $months);
        $this->assertSame('2026-12', BudgetPeriod::periodKey(new DateTimeImmutable('2026-12-15')));
    }

    public function testScenario36PaceStatusNormalBeforeDayFive(): void
    {
        // Hari ke-4 sudah pakai 70% limit (proyeksi > 1.2*limit), tetapi hari < 5 -> Normal
        $status = BudgetPeriod::paceStatus(700000.0, 1000000.0, 4, 30);
        $this->assertSame('Normal', $status);
    }

    public function testScenario37PaceStatusWaspadaKritisAndTerlampaui(): void
    {
        // Hari 10 dari 30, limit 1.000.000:
        // pakai 350.000 -> proyeksi 1.050.000 (>= limit, < 1.2M) => Waspada
        $this->assertSame('Waspada', BudgetPeriod::paceStatus(350000.0, 1000000.0, 10, 30));

        // pakai 450.000 -> proyeksi 1.350.000 (>= 1.2M) => Kritis
        $this->assertSame('Kritis', BudgetPeriod::paceStatus(450000.0, 1000000.0, 10, 30));

        // pakai 1.000.000 (>= limit) => Terlampaui (bahkan sebelum hari ke-5)
        $this->assertSame('Terlampaui', BudgetPeriod::paceStatus(1000000.0, 1000000.0, 3, 30));
    }
}
