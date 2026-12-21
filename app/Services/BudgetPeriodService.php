<?php
declare(strict_types=1);

namespace App\Services;

use App\Domain\BudgetPeriod;
use App\Domain\ScoringConfig;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Pengelolaan periode bulanan, rollover limit anggaran, dan snapshot skor bulanan di database.
 */
final class BudgetPeriodService
{
    /**
     * Memastikan seluruh anggaran milik user memiliki baris periode sampai bulan acuan,
     * termasuk backfill bulan yang terlewat menggunakan rollover berantai, lalu memastikan
     * snapshot skor bulanan hingga bulan sebelum $today tersimpan.
     *
     * @param PDO                      $pdo    Koneksi PDO
     * @param int                      $userId ID pengguna
     * @param DateTimeImmutable|null   $today  Tanggal acuan (default hari ini Asia/Jakarta)
     * @param array<string,mixed>|null $cfg    Konfigurasi parameter rumus
     * @return void
     */
    public static function ensureForUser(
        PDO $pdo,
        int $userId,
        ?DateTimeImmutable $today = null,
        ?array $cfg = null
    ): void {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $cfg = $cfg ?? ScoringConfig::defaults();
        $targetKey = BudgetPeriod::periodKey($today);
        $cap = (float) $cfg['cap_rollover'];

        $stmtBudgets = $pdo->prepare("
            SELECT a.id, a.batas_limit, a.created_at
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            WHERE (b.user_id = ? OR EXISTS (SELECT 1 FROM tb_buku_tabungan_members btm WHERE btm.buku_tabungan_id = b.id AND btm.user_id = ?))
        ");
        $stmtBudgets->execute([$userId, $userId]);
        $budgets = $stmtBudgets->fetchAll();

        if ($budgets !== []) {
            $stmtPeriods = $pdo->prepare("
                SELECT periode, limit_dasar, bawa_sisa, limit_efektif
                FROM tb_periode_anggaran
                WHERE anggaran_id = ?
                ORDER BY periode ASC
            ");
            $stmtInsert = $pdo->prepare("
                INSERT IGNORE INTO tb_periode_anggaran (anggaran_id, periode, limit_dasar, bawa_sisa, limit_efektif)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmtSpent = $pdo->prepare("
                SELECT COALESCE(SUM(nominal), 0) AS total
                FROM tb_transaksi
                WHERE anggaran_id = ?
                  AND tanggal_transaksi >= ?
                  AND tanggal_transaksi < ?
            ");

            foreach ($budgets as $budget) {
                $anggaranId = (int) $budget['id'];
                $limitDasar = (float) $budget['batas_limit'];

                $stmtPeriods->execute([$anggaranId]);
                $periods = $stmtPeriods->fetchAll();

                if ($periods === []) {
                    $createdAt = new DateTimeImmutable((string) $budget['created_at'], $tz);
                    $createdKey = BudgetPeriod::periodKey($createdAt);
                    $firstKey = $createdKey <= $targetKey ? $createdKey : $targetKey;

                    $stmtInsert->execute([$anggaranId, $firstKey, $limitDasar, 0.0, $limitDasar]);
                    $lastKey = $firstKey;
                    $lastEffective = $limitDasar;
                } else {
                    $last = null;
                    foreach ($periods as $p) {
                        if ($p['periode'] <= $targetKey) {
                            $last = $p;
                        }
                    }
                    if ($last === null) {
                        $stmtInsert->execute([$anggaranId, $targetKey, $limitDasar, 0.0, $limitDasar]);
                        continue;
                    }
                    $lastKey = (string) $last['periode'];
                    $lastEffective = (float) $last['limit_efektif'];
                }

                if ($lastKey < $targetKey) {
                    $months = BudgetPeriod::monthsBetween($lastKey, $targetKey);
                    $count = count($months);
                    for ($i = 1; $i < $count; $i++) {
                        $prevKey = $months[$i - 1];
                        $currKey = $months[$i];

                        $prevStart = $prevKey . '-01';
                        $prevNext = (new DateTimeImmutable($prevStart, $tz))->modify('+1 month')->format('Y-m-d');
                        $stmtSpent->execute([$anggaranId, $prevStart, $prevNext]);
                        $prevSpent = (float) $stmtSpent->fetchColumn();

                        $calc = BudgetPeriod::next($limitDasar, $lastEffective, $prevSpent, $cap);
                        $stmtInsert->execute([
                            $anggaranId,
                            $currKey,
                            $limitDasar,
                            $calc['bawa_sisa'],
                            $calc['limit_efektif'],
                        ]);
                        $lastEffective = $calc['limit_efektif'];
                    }
                }
            }
        }

        SkorBulananService::ensureSnapshots($pdo, $userId, $today, $cfg);
    }

    /**
     * Membuat baris periode awal saat anggaran baru dibuat (bawa_sisa = 0).
     *
     * @param PDO                    $pdo        Koneksi PDO
     * @param int                    $anggaranId ID anggaran baru
     * @param float                  $batasLimit Limit dasar anggaran
     * @param DateTimeImmutable|null $today      Tanggal acuan
     * @return void
     */
    public static function ensurePeriodOnCreate(
        PDO $pdo,
        int $anggaranId,
        float $batasLimit,
        ?DateTimeImmutable $today = null
    ): void {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $periode = BudgetPeriod::periodKey($today);

        $stmt = $pdo->prepare("
            INSERT IGNORE INTO tb_periode_anggaran (anggaran_id, periode, limit_dasar, bawa_sisa, limit_efektif)
            VALUES (?, ?, ?, 0.00, ?)
        ");
        $stmt->execute([$anggaranId, $periode, $batasLimit, $batasLimit]);
    }

    /**
     * Memperbarui limit dasar dan limit efektif pada periode bulan berjalan saja
     * (tidak mengubah baris periode bulan-bulan sebelumnya).
     *
     * @param PDO                    $pdo           Koneksi PDO
     * @param int                    $anggaranId    ID anggaran
     * @param float                  $newLimitDasar Limit dasar baru
     * @param DateTimeImmutable|null $today         Tanggal acuan
     * @return void
     */
    public static function updateLimitDasar(
        PDO $pdo,
        int $anggaranId,
        float $newLimitDasar,
        ?DateTimeImmutable $today = null
    ): void {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $periode = BudgetPeriod::periodKey($today);

        $stmtSel = $pdo->prepare("
            SELECT id, bawa_sisa
            FROM tb_periode_anggaran
            WHERE anggaran_id = ? AND periode = ?
        ");
        $stmtSel->execute([$anggaranId, $periode]);
        $row = $stmtSel->fetch();

        if (!$row) {
            $stmtIns = $pdo->prepare("
                INSERT INTO tb_periode_anggaran (anggaran_id, periode, limit_dasar, bawa_sisa, limit_efektif)
                VALUES (?, ?, ?, 0.00, ?)
            ");
            $stmtIns->execute([$anggaranId, $periode, $newLimitDasar, $newLimitDasar]);
            return;
        }

        $bawaSisa = (float) $row['bawa_sisa'];
        $newEfektif = round($newLimitDasar + $bawaSisa, 2);

        $stmtUpd = $pdo->prepare("
            UPDATE tb_periode_anggaran
            SET limit_dasar = ?, limit_efektif = ?
            WHERE id = ?
        ");
        $stmtUpd->execute([$newLimitDasar, $newEfektif, (int) $row['id']]);
    }
}
