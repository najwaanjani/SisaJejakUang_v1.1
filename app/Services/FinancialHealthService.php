<?php
declare(strict_types=1);

namespace App\Services;

use App\Domain\BudgetPeriod;
use App\Domain\FinancialHealth;
use App\Domain\Recommendations;
use App\Domain\ScoringConfig;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Service terpusat untuk membaca basis data dan membangun skor kesehatan finansial (v2)
 * beserta kontribusi indikator, kecukupan dana, komposisi 30 hari, keyakinan data,
 * penyebab penurunan, rekomendasi, dan snapshot bulan lalu.
 */
final class FinancialHealthService
{
    /**
     * Menghitung dan mengembalikan payload lengkap kesehatan finansial untuk satu pengguna.
     *
     * @param PDO                      $pdo              Koneksi PDO
     * @param int                      $userId           ID pengguna
     * @param DateTimeImmutable|null   $asOf             Tanggal acuan (default hari ini Asia/Jakarta)
     * @param array<string,mixed>|null $cfg              Konfigurasi parameter rumus
     * @param bool                     $includeLastMonth Sertakan snapshot bulan lalu
     * @param bool                     $ensureCurrent    Pastikan periode & snapshot tersinkron
     * @return array<string,mixed> Payload kesehatan finansial terstruktur (v2 §7.5)
     */
    public static function forUser(
        PDO $pdo,
        int $userId,
        ?DateTimeImmutable $asOf = null,
        ?array $cfg = null,
        bool $includeLastMonth = true,
        bool $ensureCurrent = true
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $asOf = $asOf ?? new DateTimeImmutable('today', $tz);
        $todayReal = new DateTimeImmutable('today', $tz);
        $cfg = $cfg ?? ScoringConfig::defaults();

        $asOfDate = $asOf->format('Y-m-d');
        $dayAfterAsOf = $asOf->modify('+1 day')->format('Y-m-d');
        $asOfEndTs = $asOfDate . ' 23:59:59';

        $periode = BudgetPeriod::periodKey($asOf);
        $monthStart = $asOf->format('Y-m-01');
        $nextMonthStart = (new DateTimeImmutable($monthStart, $tz))->modify('+1 month')->format('Y-m-d');
        $monthUpperBound = $dayAfterAsOf < $nextMonthStart ? $dayAfterAsOf : $nextMonthStart;

        $hariKe = (int) $asOf->format('j');
        $hariTotal = (int) $asOf->format('t');
        $start30d = $asOf->modify('-29 days')->format('Y-m-d');

        $isHistorical = $asOfDate < $todayReal->format('Y-m-d');

        TingkatService::ensureDefaults($pdo, $userId);
        if ($ensureCurrent && !$isHistorical) {
            BudgetPeriodService::ensureForUser($pdo, $userId, $asOf, $cfg);
        }

        // 1. Ambil buku tabungan yang dapat diakses user dan rekonstruksi saldo pada tanggal asOf
        $bookCond = BookAccessService::accessSqlCondition('b');
        $stmtBooks = $pdo->prepare("
            SELECT b.id, b.saldo_awal, b.saldo_saat_ini, b.created_at
            FROM tb_buku_tabungan b
            WHERE {$bookCond}
        ");
        $stmtBooks->execute([$userId, $userId]);
        $books = $stmtBooks->fetchAll();

        $stmtAfterAsOf = $pdo->prepare("
            SELECT COALESCE(SUM(nominal), 0)
            FROM tb_transaksi
            WHERE buku_tabungan_id = ? AND tanggal_transaksi >= ?
        ");
        $stmtIncomeAfterAsOf = $pdo->prepare("
            SELECT COALESCE(SUM(nominal), 0)
            FROM tb_pemasukan
            WHERE buku_tabungan_id = ? AND tanggal_pemasukan >= ?
        ");
        $stmtMonthBookSpent = $pdo->prepare("
            SELECT COALESCE(SUM(nominal), 0)
            FROM tb_transaksi
            WHERE buku_tabungan_id = ?
              AND tanggal_transaksi >= ?
              AND tanggal_transaksi < ?
        ");
        $stmtMonthBookIncome = $pdo->prepare("
            SELECT COALESCE(SUM(nominal), 0)
            FROM tb_pemasukan
            WHERE buku_tabungan_id = ?
              AND tanggal_pemasukan >= ?
              AND tanggal_pemasukan < ?
        ");
        $stmtHasTrxUntil = $pdo->prepare("
            SELECT 1 FROM tb_transaksi
            WHERE buku_tabungan_id = ? AND tanggal_transaksi < ?
            LIMIT 1
        ");
        $stmtHasIncomeUntil = $pdo->prepare("
            SELECT 1 FROM tb_pemasukan
            WHERE buku_tabungan_id = ? AND tanggal_pemasukan < ?
            LIMIT 1
        ");

        $booksMap = [];
        $saldoSekarang = 0.0;
        $saldoAwalBulan = 0.0;

        foreach ($books as $book) {
            $bookId = (int) $book['id'];
            $createdTs = (string) $book['created_at'];

            if ($ensureCurrent === false || $isHistorical) {
                if ($createdTs > $asOfEndTs) {
                    $stmtHasTrxUntil->execute([$bookId, $dayAfterAsOf]);
                    $hasTrx = $stmtHasTrxUntil->fetchColumn() !== false;
                    $hasInc = false;
                    if (!$hasTrx) {
                        $stmtHasIncomeUntil->execute([$bookId, $dayAfterAsOf]);
                        $hasInc = $stmtHasIncomeUntil->fetchColumn() !== false;
                    }
                    if (!$hasTrx && !$hasInc) {
                        continue;
                    }
                }
            }

            $stmtAfterAsOf->execute([$bookId, $dayAfterAsOf]);
            $trxAfter = (float) $stmtAfterAsOf->fetchColumn();
            $stmtIncomeAfterAsOf->execute([$bookId, $dayAfterAsOf]);
            $incomeAfter = (float) $stmtIncomeAfterAsOf->fetchColumn();
            $balAtAsOf = (float) $book['saldo_saat_ini'] + $trxAfter - $incomeAfter;
            $saldoSekarang += $balAtAsOf;

            if ($createdTs < $monthStart . ' 00:00:00') {
                $stmtMonthBookSpent->execute([$bookId, $monthStart, $monthUpperBound]);
                $spentMonth = (float) $stmtMonthBookSpent->fetchColumn();
                $stmtMonthBookIncome->execute([$bookId, $monthStart, $monthUpperBound]);
                $incomeMonth = (float) $stmtMonthBookIncome->fetchColumn();
                $saldoAwalBulan += ($balAtAsOf + $spentMonth - $incomeMonth);
            } else {
                $saldoAwalBulan += (float) $book['saldo_awal'];
            }

            $booksMap[$bookId] = ['saldo' => $balAtAsOf, 'sisa_limit' => 0.0];
        }

        // 2. Pengeluaran 30 hari terakhir + jumlah hari & transaksi untuk keyakinan data
        $stmt30h = $pdo->prepare("
            SELECT COALESCE(SUM(t.nominal), 0) AS total_30h,
                   COUNT(DISTINCT t.tanggal_transaksi) AS hari_30h,
                   COUNT(t.id) AS trx_30h
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE ({$bookCond})
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
        ");
        $stmt30h->execute([$userId, $userId, $start30d, $dayAfterAsOf]);
        $stats30h = $stmt30h->fetch() ?: [];
        $pengeluaran30h = (float) ($stats30h['total_30h'] ?? 0.0);
        $hariTercatat30h = (int) ($stats30h['hari_30h'] ?? 0);
        $jumlahTrx30h = (int) ($stats30h['trx_30h'] ?? 0);

        // 3. Tingkat anggaran, bobot, dan fallback tier (Tersier)
        $tiers = TingkatService::list($pdo, $userId);
        $tierMap = [];
        $tierOrderInput = [];
        foreach ($tiers as $t) {
            $tid = (int) $t['id'];
            $tierMap[$tid] = $t;
            $tierOrderInput[] = ['id' => $tid, 'urutan' => (int) $t['urutan']];
        }
        $weights = FinancialHealth::tierWeights($tierOrderInput);
        $fallbackTierId = TingkatService::fallbackTierId($pdo, $userId, $cfg);

        // 4. Anggaran + periode bulan acuan + terpakai (termasuk perhitungan sisa_limit per buku)
        $stmtBudgets = $pdo->prepare("
            SELECT a.id, a.buku_tabungan_id, a.nama_anggaran, a.batas_limit, a.tingkat_id,
                   p.limit_dasar, p.bawa_sisa, p.limit_efektif,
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
            WHERE ({$bookCond})
              AND (? = 0 OR a.created_at <= ? OR p.id IS NOT NULL)
        ");
        $historicalFlag = ($ensureCurrent === false || $isHistorical) ? 1 : 0;
        $stmtBudgets->execute([
            $monthStart,
            $monthUpperBound,
            $periode,
            $userId,
            $userId,
            $historicalFlag,
            $asOfEndTs,
        ]);
        $budgetRows = $stmtBudgets->fetchAll();

        $budgetsInput = [];
        foreach ($budgetRows as $br) {
            if ($historicalFlag === 1 && $br['limit_efektif'] === null && (float) $br['batas_limit'] <= 0) {
                continue;
            }
            $limitEfektif = $br['limit_efektif'] !== null
                ? (float) $br['limit_efektif']
                : (float) $br['batas_limit'];
            $terpakai = (float) $br['terpakai'];
            $tid = $br['tingkat_id'] !== null ? (int) $br['tingkat_id'] : $fallbackTierId;
            $bobot = $weights[$tid] ?? 1;
            $tingkatName = isset($tierMap[$tid])
                ? (string) $tierMap[$tid]['nama_tingkat']
                : (string) $cfg['tingkat_fallback'];

            $bookId = (int) $br['buku_tabungan_id'];
            if (isset($booksMap[$bookId]) && $limitEfektif > 0.0) {
                $booksMap[$bookId]['sisa_limit'] += max(0.0, $limitEfektif - $terpakai);
            }

            $budgetsInput[] = [
                'id'            => (int) $br['id'],
                'nama'          => (string) $br['nama_anggaran'],
                'tingkat'       => $tingkatName,
                'limit_efektif' => $limitEfektif,
                'terpakai'      => $terpakai,
                'bobot'         => $bobot,
            ];
        }

        // 5. Komposisi pengeluaran 30 hari per tingkat (Bebas & tingkat_id NULL masuk fallback Tersier)
        $spentByTier = [];
        foreach ($tiers as $t) {
            $spentByTier[(int) $t['id']] = 0.0;
        }

        $stmtKomp = $pdo->prepare("
            SELECT a.tingkat_id AS raw_tid, COALESCE(SUM(t.nominal), 0) AS total
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            LEFT JOIN tb_anggaran a ON t.anggaran_id = a.id
            WHERE ({$bookCond})
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
            GROUP BY a.tingkat_id
        ");
        $stmtKomp->execute([$userId, $userId, $start30d, $dayAfterAsOf]);
        foreach ($stmtKomp->fetchAll() as $kr) {
            $tid = $kr['raw_tid'] !== null ? (int) $kr['raw_tid'] : $fallbackTierId;
            if (!isset($spentByTier[$tid])) {
                $tid = $fallbackTierId;
            }
            if (isset($spentByTier[$tid])) {
                $spentByTier[$tid] += (float) $kr['total'];
            }
        }

        $totalKomp = array_sum($spentByTier);
        $komposisiInput = [];
        $komposisiTingkat = [];
        foreach ($tiers as $t) {
            $tid = (int) $t['id'];
            $spent = round($spentByTier[$tid] ?? 0.0, 2);
            $batas = $t['batas_porsi'] !== null ? (float) $t['batas_porsi'] : null;
            $porsi = $totalKomp > 0 ? round(($spent / $totalKomp) * 100.0, 1) : 0.0;
            $namaTingkat = (string) $t['nama_tingkat'];

            $komposisiInput[] = [
                'tingkat'     => $namaTingkat,
                'spent'       => $spent,
                'batas_porsi' => $batas,
            ];
            $komposisiTingkat[] = [
                'tingkat_id'  => $tid,
                'tingkat'     => $namaTingkat,
                'nama'        => $namaTingkat,
                'spent'       => $spent,
                'porsi'       => $porsi,
                'batas_porsi' => $batas,
            ];
        }

        // 6. Snapshot skor bulan lalu (tidak dihitung ulang)
        $skorBulanLaluInt = null;
        $skorBulanLalu = null;
        if ($includeLastMonth) {
            $prevPeriode = (new DateTimeImmutable($monthStart, $tz))->modify('-1 month')->format('Y-m');
            $snap = SkorBulananService::get($pdo, $userId, $prevPeriode);
            if ($snap !== null && $snap['score'] !== null) {
                $skorBulanLaluInt = (int) $snap['score'];
                $skorBulanLalu = [
                    'periode' => $snap['periode'],
                    'score'   => $snap['score'],
                    'status'  => $snap['status'],
                ];
            }
        }

        // 7. Hitung skor terpusat
        $calc = FinancialHealth::calculate([
            'books'             => array_values($booksMap),
            'saldo_awal_bulan'  => $saldoAwalBulan,
            'pengeluaran_30h'   => $pengeluaran30h,
            'budgets'           => $budgetsInput,
            'komposisi'         => $komposisiInput,
            'day'               => $hariKe,
            'days_in_month'     => $hariTotal,
            'skor_bulan_lalu'   => $skorBulanLaluInt,
            'hari_tercatat_30h' => $hariTercatat30h,
            'jumlah_trx_30h'    => $jumlahTrx30h,
        ], $cfg);

        $rekomendasi = Recommendations::build([
            'penyebab_turun'  => $calc['penyebab_turun'],
            'guardrail'       => $calc['guardrail'],
            'detail'          => $calc['detail'],
            'saldo_total'     => $saldoSekarang,
            'pengeluaran_30h' => $pengeluaran30h,
        ]);

        // 8. Rincian harian 7 hari terakhir (masih dipertahankan sampai K4 P4)
        $daily7d = [];
        for ($i = 6; $i >= 0; $i--) {
            $dKey = $asOf->modify("-{$i} days")->format('Y-m-d');
            $daily7d[$dKey] = 0.0;
        }
        $start7d = $asOf->modify('-6 days')->format('Y-m-d');
        $stmt7d = $pdo->prepare("
            SELECT t.tanggal_transaksi AS tgl, COALESCE(SUM(t.nominal), 0) AS total
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE ({$bookCond})
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
            GROUP BY t.tanggal_transaksi
        ");
        $stmt7d->execute([$userId, $userId, $start7d, $dayAfterAsOf]);
        foreach ($stmt7d->fetchAll() as $dr) {
            if (isset($daily7d[$dr['tgl']])) {
                $daily7d[$dr['tgl']] = (float) $dr['total'];
            }
        }

        return [
            'periode'           => $periode,
            'hari_ke'           => $hariKe,
            'hari_total'        => $hariTotal,
            'score'             => $calc['score'],
            'status'            => $calc['status'],
            'skor_dasar'        => $calc['skor_dasar'],
            'dihaluskan'        => $calc['dihaluskan'],
            'guardrail'         => $calc['guardrail'],
            'keyakinan'         => $calc['keyakinan'],
            'indicators'        => $calc['indicators'],
            'anggaran_detail'   => $calc['detail']['anggaran'],
            'komposisi_tingkat' => $komposisiTingkat,
            'penyebab_turun'    => $calc['penyebab_turun'],
            'rekomendasi'       => $rekomendasi,
            'skor_bulan_lalu'   => $skorBulanLalu,
            'daily_7d'          => $daily7d,
        ];
    }
}
