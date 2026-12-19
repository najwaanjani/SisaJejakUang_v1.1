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
        $prevMonthEnd = $currentMonthStart->modify('-1 day');
        $endKey = BudgetPeriod::periodKey($prevMonthEnd);

        $fiturMulai = self::fiturMulai($today->format('Y-m'));

        $stmtMinBook = $pdo->prepare("
            SELECT MIN(DATE_FORMAT(created_at, '%Y-%m'))
            FROM tb_buku_tabungan
            WHERE user_id = ?
        ");
        $stmtMinBook->execute([$userId]);
        $minBookPeriode = $stmtMinBook->fetchColumn();

        if ($minBookPeriode === false || $minBookPeriode === null) {
            $stmtUser = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') FROM tb_user WHERE id = ?");
            $stmtUser->execute([$userId]);
            $minBookPeriode = $stmtUser->fetchColumn();
        }

        if ($minBookPeriode === false || $minBookPeriode === null) {
            return;
        }

        $startKey = max($fiturMulai, (string) $minBookPeriode);
        if ($startKey > $endKey) {
            return;
        }

        $months = BudgetPeriod::monthsBetween($startKey, $endKey);
        if ($months === []) {
            return;
        }

        $stmtCheck = $pdo->prepare("SELECT 1 FROM tb_skor_bulanan WHERE user_id = ? AND periode = ? LIMIT 1");
        $stmtInsert = $pdo->prepare("
            INSERT IGNORE INTO tb_skor_bulanan (user_id, periode, skor, status, keyakinan, rincian)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        foreach ($months as $periode) {
            $stmtCheck->execute([$userId, $periode]);
            if ($stmtCheck->fetchColumn() !== false) {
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
}
