<?php
declare(strict_types=1);

namespace App\Services;

use App\Domain\BudgetPeriod;
use App\Domain\ScoringConfig;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Pengelolaan snapshot skor bulanan beku (tb_skor_bulanan).
 * Baris yang sudah tersimpan tidak pernah di-UPDATE (hanya INSERT IGNORE).
 */
final class SkorBulananService
{
    /**
     * Memastikan seluruh snapshot bulan-bulan yang sudah berakhir hingga sebelum bulan $today tersimpan.
     *
     * @param PDO                      $pdo    Koneksi PDO
     * @param int                      $userId ID pengguna
     * @param DateTimeImmutable        $today  Tanggal acuan
     * @param array<string,mixed>|null $cfg    Konfigurasi parameter rumus
     * @return void
     */
    public static function ensureSnapshots(
        PDO $pdo,
        int $userId,
        DateTimeImmutable $today,
        ?array $cfg = null
    ): void {
        $cfg = $cfg ?? ScoringConfig::defaults();
        $tz = new DateTimeZone('Asia/Jakarta');

        $currentMonthStart = new DateTimeImmutable($today->format('Y-m-01'), $tz);
        $currentMonthStartStr = $currentMonthStart->format('Y-m-d');
        $prevMonthEnd = $currentMonthStart->modify('-1 day');
        $endKey = BudgetPeriod::periodKey($prevMonthEnd);

        $bookCond = BookAccessService::accessSqlCondition('b');
        $stmtMinTrx = $pdo->prepare("
            SELECT MIN(DATE_FORMAT(t.tanggal_transaksi, '%Y-%m'))
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE ({$bookCond})
              AND t.tanggal_transaksi < ?
        ");
        $stmtMinTrx->execute([$userId, $userId, $currentMonthStartStr]);
        $startKey = $stmtMinTrx->fetchColumn();

        if ($startKey === false || $startKey === null || (string) $startKey > $endKey) {
            return;
        }

        $months = BudgetPeriod::monthsBetween((string) $startKey, $endKey);
        if ($months === []) {
            return;
        }

        $stmtCheck = $pdo->prepare("SELECT 1 FROM tb_skor_bulanan WHERE user_id = ? AND periode = ? LIMIT 1");
        $stmtHasMonthTrx = $pdo->prepare("
            SELECT 1
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE ({$bookCond})
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
            LIMIT 1
        ");
        $stmtInsert = $pdo->prepare("
            INSERT IGNORE INTO tb_skor_bulanan (user_id, periode, skor, status, keyakinan, rincian)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        foreach ($months as $periode) {
            $stmtCheck->execute([$userId, $periode]);
            if ($stmtCheck->fetchColumn() !== false) {
                continue;
            }

            $monthStartDt = new DateTimeImmutable($periode . '-01', $tz);
            $monthStartStr = $monthStartDt->format('Y-m-d');
            $nextMonthStartStr = $monthStartDt->modify('+1 month')->format('Y-m-d');
            $stmtHasMonthTrx->execute([$userId, $userId, $monthStartStr, $nextMonthStartStr]);
            if ($stmtHasMonthTrx->fetchColumn() === false) {
                continue;
            }

            $asOf = (new DateTimeImmutable($periode . '-01', $tz))->modify('last day of this month');
            $health = FinancialHealthService::forUser($pdo, $userId, $asOf, $cfg, true, false);

            $rincian = json_encode([
                'indicators'     => $health['indicators'],
                'penyebab_turun' => $health['penyebab_turun'],
                'skor_dasar'     => $health['skor_dasar'],
                'dihaluskan'     => $health['dihaluskan'],
                'guardrail'      => $health['guardrail'],
            ], JSON_UNESCAPED_UNICODE);

            $stmtInsert->execute([
                $userId,
                $periode,
                $health['score'],
                $health['status'],
                $health['keyakinan'],
                $rincian,
            ]);
        }
    }

    /**
     * Mengambil snapshot skor bulanan milik user untuk satu periode ('YYYY-MM').
     *
     * @param PDO    $pdo     Koneksi PDO
     * @param int    $userId  ID pengguna
     * @param string $periode Periode ('YYYY-MM')
     * @return array<string,mixed>|null Data snapshot atau null jika belum tersedia
     */
    public static function get(PDO $pdo, int $userId, string $periode): ?array
    {
        $stmt = $pdo->prepare("
            SELECT periode, skor, status, keyakinan, rincian
            FROM tb_skor_bulanan
            WHERE user_id = ? AND periode = ?
            LIMIT 1
        ");
        $stmt->execute([$userId, $periode]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $rincian = null;
        if ($row['rincian'] !== null && $row['rincian'] !== '') {
            $decoded = json_decode((string) $row['rincian'], true);
            $rincian = is_array($decoded) ? $decoded : null;
        }

        return [
            'periode'   => (string) $row['periode'],
            'score'     => $row['skor'] !== null ? (int) $row['skor'] : null,
            'status'    => (string) $row['status'],
            'keyakinan' => $row['keyakinan'] !== null ? (string) $row['keyakinan'] : null,
            'rincian'   => $rincian,
        ];
    }

    /**
     * Mengembalikan periode YYYY-MM awal berlakunya fitur snapshot skor bulanan.
     *
     * @param string $fallbackMonth Periode cadangan jika konfigurasi belum ditetapkan
     * @return string Periode YYYY-MM
     */
    public static function fiturMulai(string $fallbackMonth): string
    {
        if (function_exists('app') && app()->bound('config')) {
            $configured = config('sisajejakuang.fitur_skor_bulanan_mulai');
            if ($configured) {
                return (string) $configured;
            }
        }
        if (defined('FITUR_SKOR_BULANAN_MULAI')) {
            return (string) FITUR_SKOR_BULANAN_MULAI;
        }
        return $fallbackMonth;
    }

    /**
     * Mengembalikan rekapan skor bulanan selama 1 tahun (Januari - Desember) untuk kartu Your Money Trail.
     *
     * @return array<string,mixed>
     */
    public static function yearlyRecap(PDO $pdo, int $userId, int $year): array
    {
        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $stmtYears = $pdo->prepare("
            SELECT DISTINCT CAST(SUBSTRING(periode, 1, 4) AS UNSIGNED) AS yr
            FROM tb_skor_bulanan
            WHERE user_id = ?
            ORDER BY yr DESC
        ");
        $stmtYears->execute([$userId]);
        $years = array_map('intval', $stmtYears->fetchAll(PDO::FETCH_COLUMN));
        $currentYear = (int) date('Y');
        if (!in_array($currentYear, $years, true)) {
            $years[] = $currentYear;
            rsort($years);
        }
        if (!in_array($year, $years, true)) {
            $years[] = $year;
            rsort($years);
        }

        $prefix = sprintf('%04d-', $year);
        $stmt = $pdo->prepare("
            SELECT periode, skor, status, keyakinan
            FROM tb_skor_bulanan
            WHERE user_id = ? AND periode LIKE ?
            ORDER BY periode ASC
        ");
        $stmt->execute([$userId, $prefix . '%']);
        $byPeriod = [];
        foreach ($stmt->fetchAll() as $r) {
            $byPeriod[(string) $r['periode']] = $r;
        }

        $months = [];
        $validScores = [];
        foreach ($monthNames as $m => $name) {
            $key = sprintf('%04d-%02d', $year, $m);
            $row = $byPeriod[$key] ?? null;
            $score = ($row && $row['skor'] !== null) ? (int) $row['skor'] : null;
            if ($score !== null) {
                $validScores[] = $score;
            }
            $months[] = [
                'month' => $m,
                'periode' => $key,
                'name' => $name,
                'score' => $score,
                'status' => $score !== null ? (string) $row['status'] : null,
                'keyakinan' => ($row && $row['keyakinan'] !== null) ? (string) $row['keyakinan'] : null,
                'label' => $score !== null ? (string) $score : 'Belum ada nilai',
            ];
        }

        return [
            'year' => $year,
            'available_years' => array_values(array_unique($years)),
            'recorded_count' => count($validScores),
            'average_score' => count($validScores) > 0 ? (int) round(array_sum($validScores) / count($validScores)) : null,
            'months' => $months,
        ];
    }
}
