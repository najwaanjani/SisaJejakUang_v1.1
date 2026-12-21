<?php
declare(strict_types=1);

namespace App\Services;

use App\Domain\BudgetPeriod;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/**
 * Service agregasi data dashboard user, dashboard global admin, serta audit pengguna admin.
 * Seluruh perhitungan skor kesehatan finansial terpusat lewat FinancialHealthService.
 */
final class DashboardService
{
    /**
     * Menghasilkan ringkasan statistik global untuk Dashboard Admin.
     *
     * @param PDO                    $pdo   Koneksi PDO
     * @param DateTimeImmutable|null $today Tanggal acuan
     * @return array<string,mixed> Statistik global ekosistem
     */
    public static function adminOverview(PDO $pdo, ?DateTimeImmutable $today = null): array
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $todayStr = $today->format('Y-m-d');
        $tomorrowStr = $today->modify('+1 day')->format('Y-m-d');
        $periode = BudgetPeriod::periodKey($today);
        $monthStart = $today->format('Y-m-01');
        $nextMonthStart = (new DateTimeImmutable($monthStart, $tz))->modify('+1 month')->format('Y-m-d');

        // 1. Total transaksi hari ini
        $stmtToday = $pdo->prepare("SELECT COUNT(id) FROM tb_transaksi WHERE tanggal_transaksi >= ? AND tanggal_transaksi < ?");
        $stmtToday->execute([$todayStr, $tomorrowStr]);
        $todayTrxCount = (int) $stmtToday->fetchColumn();

        // 2. Jumlah user biasa
        $stmtUsers = $pdo->query("SELECT id FROM tb_user WHERE role = 'user'");
        $userIds = array_map('intval', $stmtUsers->fetchAll(PDO::FETCH_COLUMN));
        $totalUsers = count($userIds);

        // 3. Total saldo ekosistem
        $totalEcoBalance = (float) $pdo->query("SELECT COALESCE(SUM(saldo_saat_ini), 0) FROM tb_buku_tabungan")->fetchColumn();

        // 4. Rerata kesehatan finansial (hanya dari user dengan skor tidak null)
        $scores = [];
        foreach ($userIds as $uid) {
            $fh = FinancialHealthService::forUser($pdo, $uid, $today, null, false);
            if ($fh['score'] !== null) {
                $scores[] = (int) $fh['score'];
            }
        }
        $averageHealthScore = $scores !== [] ? (int) round(array_sum($scores) / count($scores)) : null;

        // 5. Kepatuhan anggaran periode berjalan (terpakai <= limit_efektif)
        $stmtBudgets = $pdo->prepare("
            SELECT a.id, a.batas_limit, p.limit_efektif,
                   COALESCE((
                       SELECT SUM(t.nominal)
                       FROM tb_transaksi t
                       WHERE t.anggaran_id = a.id
                         AND t.tanggal_transaksi >= ?
                         AND t.tanggal_transaksi < ?
                   ), 0) AS terpakai
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            JOIN tb_user u ON b.user_id = u.id
            LEFT JOIN tb_periode_anggaran p ON p.anggaran_id = a.id AND p.periode = ?
            WHERE u.role = 'user'
        ");
        $stmtBudgets->execute([$monthStart, $nextMonthStart, $periode]);
        $budgets = $stmtBudgets->fetchAll();
        $compliantCount = 0;
        foreach ($budgets as $b) {
            $lim = $b['limit_efektif'] !== null ? (float) $b['limit_efektif'] : (float) $b['batas_limit'];
            if ((float) $b['terpakai'] <= $lim) {
                $compliantCount++;
            }
        }
        $complianceRate = count($budgets) > 0 ? (int) round(($compliantCount / count($budgets)) * 100) : 100;

        // 6. Total transaksi ekosistem & komparasi Kebutuhan vs Keinginan
        $totalTrx = (int) $pdo->query("SELECT COUNT(id) FROM tb_transaksi")->fetchColumn();
        $importanceComparison = ['Needs' => 0.0, 'Wants' => 0.0];
        $stmtImp = $pdo->query("SELECT prioritas, COALESCE(SUM(nominal), 0) AS total FROM tb_transaksi GROUP BY prioritas");
        foreach ($stmtImp->fetchAll() as $row) {
            if ($row['prioritas'] === 'Kebutuhan') {
                $importanceComparison['Needs'] = (float) $row['total'];
            } elseif ($row['prioritas'] === 'Keinginan') {
                $importanceComparison['Wants'] = (float) $row['total'];
            }
        }

        // 7. Tren pengeluaran 7 hari terakhir
        $trendData = [];
        for ($i = 6; $i >= 0; $i--) {
            $dKey = $today->modify("-{$i} days")->format('Y-m-d');
            $trendData[$dKey] = 0.0;
        }
        $start7d = $today->modify('-6 days')->format('Y-m-d');
        $stmtTrend = $pdo->prepare("
            SELECT tanggal_transaksi AS tgl, COALESCE(SUM(nominal), 0) AS total
            FROM tb_transaksi
            WHERE tanggal_transaksi >= ? AND tanggal_transaksi < ?
            GROUP BY tanggal_transaksi
        ");
        $stmtTrend->execute([$start7d, $tomorrowStr]);
        foreach ($stmtTrend->fetchAll() as $row) {
            if (isset($trendData[$row['tgl']])) {
                $trendData[$row['tgl']] = (float) $row['total'];
            }
        }

        return [
            'today_trx_count'       => $todayTrxCount,
            'total_users'           => $totalUsers,
            'total_eco_balance'     => $totalEcoBalance,
            'average_health_score'  => $averageHealthScore,
            'compliance_rate'       => $complianceRate,
            'total_trx'             => $totalTrx,
            'importance_comparison' => $importanceComparison,
            'weekly_trend'          => $trendData,
        ];
    }

    /**
     * Menghasilkan data dashboard pengguna pribadi memakai FinancialHealthService.
     *
     * @param PDO                    $pdo    Koneksi PDO
     * @param int                    $userId ID pengguna
     * @param DateTimeImmutable|null $today  Tanggal acuan
     * @return array<string,mixed> Statistik dashboard user
     */
    public static function userOverview(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): array
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $periode = BudgetPeriod::periodKey($today);
        $monthStart = $today->format('Y-m-01');
        $nextMonthStart = (new DateTimeImmutable($monthStart, $tz))->modify('+1 month')->format('Y-m-d');

        $health = FinancialHealthService::forUser($pdo, $userId, $today, null, true);

        $bookCond = BookAccessService::accessSqlCondition('b');
        $stmtBal = $pdo->prepare("SELECT COALESCE(SUM(b.saldo_saat_ini), 0), COALESCE(SUM(b.saldo_awal), 0) FROM tb_buku_tabungan b WHERE {$bookCond}");
        $stmtBal->execute([$userId, $userId]);
        $balRow = $stmtBal->fetch(PDO::FETCH_NUM);
        $totalBalance = (float) ($balRow[0] ?? 0);
        $initialBalance = (float) ($balRow[1] ?? 0);

        $stmtMonthExp = $pdo->prepare("
            SELECT COALESCE(SUM(t.nominal), 0)
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE ({$bookCond})
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
        ");
        $stmtMonthExp->execute([$userId, $userId, $monthStart, $nextMonthStart]);
        $monthlyExpense = (float) $stmtMonthExp->fetchColumn();

        $stmtLimit = $pdo->prepare("
            SELECT COALESCE(SUM(COALESCE(p.limit_efektif, a.batas_limit)), 0)
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            LEFT JOIN tb_periode_anggaran p ON p.anggaran_id = a.id AND p.periode = ?
            WHERE {$bookCond}
        ");
        $stmtLimit->execute([$periode, $userId, $userId]);
        $totalBudgetLimits = (float) $stmtLimit->fetchColumn();

        $stmtPrio = $pdo->prepare("
            SELECT t.prioritas, COALESCE(SUM(t.nominal), 0) AS total
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE {$bookCond}
            GROUP BY t.prioritas
        ");
        $stmtPrio->execute([$userId, $userId]);
        $needs = 0.0;
        $wants = 0.0;
        foreach ($stmtPrio->fetchAll() as $row) {
            if ($row['prioritas'] === 'Kebutuhan') {
                $needs = (float) $row['total'];
            } elseif ($row['prioritas'] === 'Keinginan') {
                $wants = (float) $row['total'];
            }
        }

        $stmtRecent = $pdo->prepare("
            SELECT t.*, b.nama_buku, k.nama_kategori, u.name AS creator_name
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            JOIN tb_kategori k ON t.kategori_id = k.id
            LEFT JOIN tb_user u ON t.user_id = u.id
            WHERE {$bookCond}
            ORDER BY t.tanggal_transaksi DESC, t.id DESC
            LIMIT 10
        ");
        $stmtRecent->execute([$userId, $userId]);
        $recentTransactions = $stmtRecent->fetchAll();

        $daysInMonth = (int) $today->format('t');
        $dailyAmounts = array_fill(1, $daysInMonth, 0.0);
        $stmtDaily = $pdo->prepare("
            SELECT DAY(t.tanggal_transaksi) AS hari, COALESCE(SUM(t.nominal), 0) AS total
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE ({$bookCond})
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
            GROUP BY DAY(t.tanggal_transaksi)
        ");
        $stmtDaily->execute([$userId, $userId, $monthStart, $nextMonthStart]);
        foreach ($stmtDaily->fetchAll() as $dr) {
            $dNum = (int) $dr['hari'];
            if (isset($dailyAmounts[$dNum])) {
                $dailyAmounts[$dNum] = (float) $dr['total'];
            }
        }
        $monthlyDailyTrend = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $monthlyDailyTrend[] = [
                'day'    => $d,
                'date'   => $today->format('Y-m-') . str_pad((string) $d, 2, '0', STR_PAD_LEFT),
                'amount' => $dailyAmounts[$d],
            ];
        }

        return [
            'total_balance'       => $totalBalance,
            'monthly_expense'     => $monthlyExpense,
            'total_budget_limits' => $totalBudgetLimits,
            'initial_balance'     => $initialBalance,
            'health_score'        => $health['score'],
            'health_status'       => $health['status'],
            'health_data'         => $health,
            'needs'               => $needs,
            'wants'               => $wants,
            'recent_transactions' => $recentTransactions,
            'monthly_daily_trend' => [
                'periode'       => $periode,
                'days_in_month' => $daysInMonth,
                'today_day'     => (int) $today->format('j'),
                'items'         => $monthlyDailyTrend,
            ],
        ];
    }

    /**
     * Mengambil daftar pengguna (role 'user') beserta saldo dan skor kesehatan dari FinancialHealthService.
     *
     * @param PDO                    $pdo   Koneksi PDO
     * @param DateTimeImmutable|null $today Tanggal acuan
     * @return array<int,array<string,mixed>> Daftar pengguna audit
     */
    public static function adminUsers(PDO $pdo, ?DateTimeImmutable $today = null): array
    {
        $stmt = $pdo->query("
            SELECT u.id, u.name, u.email, u.role, u.is_super_admin,
                   COALESCE(SUM(b.saldo_saat_ini), 0) AS balance
            FROM tb_user u
            LEFT JOIN tb_buku_tabungan b ON u.id = b.user_id
            GROUP BY u.id
            ORDER BY u.name ASC
        ");
        $users = $stmt->fetchAll();
        $result = [];

        foreach ($users as $u) {
            $uid = (int) $u['id'];
            $fh = FinancialHealthService::forUser($pdo, $uid, $today, null, false);
            $result[] = [
                'id'             => $uid,
                'name'           => (string) $u['name'],
                'email'          => (string) $u['email'],
                'role'           => (string) $u['role'],
                'is_super_admin' => (int) ($u['is_super_admin'] ?? 0),
                'balance'        => (float) $u['balance'],
                'health_score'   => $fh['score'],
                'health_status'  => $fh['status'],
            ];
        }

        return $result;
    }

    /**
     * Mengambil ringkasan agregat finansial satu user untuk modal Audit Admin.
     *
     * @param PDO                    $pdo      Koneksi PDO
     * @param int                    $targetId ID user yang diaudit
     * @param DateTimeImmutable|null $today    Tanggal acuan
     * @return array<string,mixed> Ringkasan agregat user
     */
    public static function adminUserSummary(PDO $pdo, int $targetId, ?DateTimeImmutable $today = null): array
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $periode = BudgetPeriod::periodKey($today);
        $monthStart = $today->format('Y-m-01');
        $nextMonthStart = (new DateTimeImmutable($monthStart, $tz))->modify('+1 month')->format('Y-m-d');

        $stmtUser = $pdo->prepare("SELECT id, name, email FROM tb_user WHERE id = ? AND role = 'user'");
        $stmtUser->execute([$targetId]);
        $targetUser = $stmtUser->fetch();
        if (!$targetUser) {
            throw new RuntimeException('User tidak ditemukan.');
        }

        $fh = FinancialHealthService::forUser($pdo, $targetId, $today, null, false);

        $stmtMonth = $pdo->prepare("
            SELECT COALESCE(SUM(t.nominal), 0)
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE b.user_id = ?
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
        ");
        $stmtMonth->execute([$targetId, $monthStart, $nextMonthStart]);
        $totalBulanIni = (float) $stmtMonth->fetchColumn();

        $stmtPrio = $pdo->prepare("
            SELECT t.prioritas, COALESCE(SUM(t.nominal), 0) AS total
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE b.user_id = ?
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
            GROUP BY t.prioritas
        ");
        $stmtPrio->execute([$targetId, $monthStart, $nextMonthStart]);
        $needs = 0.0;
        $wants = 0.0;
        foreach ($stmtPrio->fetchAll() as $p) {
            if ($p['prioritas'] === 'Kebutuhan') {
                $needs = (float) $p['total'];
            } elseif ($p['prioritas'] === 'Keinginan') {
                $wants = (float) $p['total'];
            }
        }

        $stmtTopCat = $pdo->prepare("
            SELECT k.nama_kategori, SUM(t.nominal) AS total
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            JOIN tb_kategori k ON t.kategori_id = k.id
            WHERE b.user_id = ?
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
            GROUP BY k.id
            ORDER BY total DESC
            LIMIT 1
        ");
        $stmtTopCat->execute([$targetId, $monthStart, $nextMonthStart]);
        $topCat = $stmtTopCat->fetch();

        $stmtBudgets = $pdo->prepare("
            SELECT a.id, a.batas_limit, p.limit_efektif,
                   COALESCE((
                       SELECT SUM(t.nominal)
                       FROM tb_transaksi t
                       WHERE t.anggaran_id = a.id
                         AND t.tanggal_transaksi >= ?
                         AND t.tanggal_transaksi < ?
                   ), 0) AS terpakai
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            LEFT JOIN tb_periode_anggaran p ON p.anggaran_id = a.id AND p.periode = ?
            WHERE b.user_id = ?
        ");
        $stmtBudgets->execute([$monthStart, $nextMonthStart, $periode, $targetId]);
        $budgetRows = $stmtBudgets->fetchAll();
        $totalBudgets = count($budgetRows);
        $compliantBudgets = 0;
        foreach ($budgetRows as $b) {
            $lim = $b['limit_efektif'] !== null ? (float) $b['limit_efektif'] : (float) $b['batas_limit'];
            if ((float) $b['terpakai'] <= $lim) {
                $compliantBudgets++;
            }
        }
        $complianceRate = $totalBudgets > 0 ? (int) round(($compliantBudgets / $totalBudgets) * 100) : 100;

        return [
            'name'                    => (string) $targetUser['name'],
            'email'                   => (string) $targetUser['email'],
            'total_bulan_ini'         => $totalBulanIni,
            'needs_total'             => $needs,
            'wants_total'             => $wants,
            'kategori_terbesar'       => $topCat ? (string) $topCat['nama_kategori'] : null,
            'kategori_terbesar_total' => $topCat ? (float) $topCat['total'] : 0.0,
            'health_score'            => $fh['score'],
            'health_status'           => $fh['status'],
            'compliance_rate'         => $complianceRate,
            'total_budgets'           => $totalBudgets,
            'compliant_budgets'       => $compliantBudgets,
        ];
    }
}
