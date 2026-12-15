<?php
declare(strict_types=1);

/**
 * Service terpusat untuk membaca basis data dan membangun skor kesehatan finansial
 * beserta rincian indikator, komposisi pengeluaran 30 hari, rekomendasi, dan perbandingan bulan lalu.
 */
final class FinancialHealthService
{
    /**
     * Menghitung dan mengembalikan payload lengkap kesehatan finansial untuk satu pengguna.
     *
     * @param PDO                    $pdo              Koneksi PDO
     * @param int                    $userId           ID pengguna
     * @param DateTimeImmutable|null $asOf             Tanggal acuan (default hari ini Asia/Jakarta)
     * @param bool                   $includeLastMonth Sertakan perbandingan skor akhir bulan lalu
     * @return array<string,mixed> Payload kesehatan finansial terstruktur
     */
    public static function forUser(
        PDO $pdo,
        int $userId,
        ?DateTimeImmutable $asOf = null,
        bool $includeLastMonth = true
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $asOf = $asOf ?? new DateTimeImmutable('today', $tz);
        $todayReal = new DateTimeImmutable('today', $tz);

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

        // Pastikan tingkat bawaan dan periode (untuk bulan acuan saat ini) tersedia
        TingkatService::ensureDefaults($pdo, $userId);
        if (!$isHistorical) {
            BudgetPeriodService::ensureForUser($pdo, $userId, $asOf);
        }

        // 1. Ambil buku tabungan user
        $stmtBooks = $pdo->prepare("
            SELECT id, saldo_awal, saldo_saat_ini, created_at
            FROM tb_buku_tabungan
            WHERE user_id = ?
        ");
        $stmtBooks->execute([$userId]);
        $books = $stmtBooks->fetchAll();

        $stmtAfterAsOf = $pdo->prepare("
            SELECT COALESCE(SUM(nominal), 0)
            FROM tb_transaksi
            WHERE buku_tabungan_id = ? AND tanggal_transaksi >= ?
        ");
        $stmtMonthBookSpent = $pdo->prepare("
            SELECT COALESCE(SUM(nominal), 0)
            FROM tb_transaksi
            WHERE buku_tabungan_id = ?
              AND tanggal_transaksi >= ?
              AND tanggal_transaksi < ?
        ");
        $stmtHasTrxUntil = $pdo->prepare("
            SELECT 1 FROM tb_transaksi
            WHERE buku_tabungan_id = ? AND tanggal_transaksi < ?
            LIMIT 1
        ");

        $activeBooksCount = 0;
        $saldoSekarang = 0.0;
        $saldoAwalBulan = 0.0;

        foreach ($books as $book) {
            $bookId = (int) $book['id'];
            $createdTs = (string) $book['created_at'];

            if ($isHistorical && $createdTs > $asOfEndTs) {
                $stmtHasTrxUntil->execute([$bookId, $dayAfterAsOf]);
                if ($stmtHasTrxUntil->fetchColumn() === false) {
                    continue;
                }
            }

            $activeBooksCount++;
            $stmtAfterAsOf->execute([$bookId, $dayAfterAsOf]);
            $trxAfter = (float) $stmtAfterAsOf->fetchColumn();
            $balAtAsOf = (float) $book['saldo_saat_ini'] + $trxAfter;
            $saldoSekarang += $balAtAsOf;

            if ($createdTs < $monthStart . ' 00:00:00') {
                $stmtMonthBookSpent->execute([$bookId, $monthStart, $monthUpperBound]);
                $spentMonth = (float) $stmtMonthBookSpent->fetchColumn();
                $saldoAwalBulan += ($balAtAsOf + $spentMonth);
            } else {
                $saldoAwalBulan += (float) $book['saldo_awal'];
            }
        }
        $hasBooks = $activeBooksCount > 0;

        // 2. Total pengeluaran 30 hari terakhir (termasuk asOf)
        $stmt30h = $pdo->prepare("
            SELECT COALESCE(SUM(t.nominal), 0)
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE b.user_id = ?
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
        ");
        $stmt30h->execute([$userId, $start30d, $dayAfterAsOf]);
        $pengeluaran30h = (float) $stmt30h->fetchColumn();

        // 3. Tingkat anggaran & bobotnya
        $tiers = TingkatService::list($pdo, $userId);
        $tierMap = [];
        $tierOrderInput = [];
        foreach ($tiers as $t) {
            $tid = (int) $t['id'];
            $tierMap[$tid] = $t;
            $tierOrderInput[] = ['id' => $tid, 'urutan' => (int) $t['urutan']];
        }
        $weights = FinancialHealth::tierWeights($tierOrderInput);
        // Tingkat dengan urutan terbesar (elemen terakhir) dipakai untuk transaksi "Bebas"
        $lowestTierId = $tiers !== [] ? (int) $tiers[count($tiers) - 1]['id'] : 0;

        // 4. Anggaran + periode bulan acuan + terpakai
        $stmtBudgets = $pdo->prepare("
            SELECT a.id, a.nama_anggaran, a.batas_limit, a.tingkat_id,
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
            WHERE b.user_id = ?
              AND (? = 0 OR a.created_at <= ? OR p.id IS NOT NULL)
        ");
        $stmtBudgets->execute([
            $monthStart,
            $monthUpperBound,
            $periode,
            $userId,
            $isHistorical ? 1 : 0,
            $asOfEndTs,
        ]);
        $budgetRows = $stmtBudgets->fetchAll();

        $budgetsInput = [];
        $budgetCtx = [];
        foreach ($budgetRows as $br) {
            if ($isHistorical && $br['limit_efektif'] === null) {
                // Anggaran belum memiliki periode di bulan historis tersebut
                if ((string) ($br['limit_dasar'] ?? '') === '' && $br['batas_limit'] <= 0) {
                    continue;
                }
            }
            $limitEfektif = $br['limit_efektif'] !== null
                ? (float) $br['limit_efektif']
                : (float) $br['batas_limit'];
            $terpakai = (float) $br['terpakai'];
            $tid = (int) $br['tingkat_id'];
            $bobot = $weights[$tid] ?? 1;

            $budgetsInput[] = [
                'limit_efektif' => $limitEfektif,
                'terpakai'      => $terpakai,
                'bobot'         => $bobot,
            ];
            $budgetCtx[] = [
                'nama'        => (string) $br['nama_anggaran'],
                'status_laju' => BudgetPeriod::paceStatus($terpakai, $limitEfektif, $hariKe, $hariTotal),
            ];
        }

        // 5. Komposisi pengeluaran 30 hari per tingkat
        $spentByTier = [];
        foreach ($tiers as $t) {
            $spentByTier[(int) $t['id']] = 0.0;
        }

        $stmtKomp = $pdo->prepare("
            SELECT a.tingkat_id, COALESCE(SUM(t.nominal), 0) AS total
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            LEFT JOIN tb_anggaran a ON t.anggaran_id = a.id
            WHERE b.user_id = ?
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
            GROUP BY a.tingkat_id
        ");
        $stmtKomp->execute([$userId, $start30d, $dayAfterAsOf]);
        foreach ($stmtKomp->fetchAll() as $kr) {
            $tid = $kr['tingkat_id'] !== null ? (int) $kr['tingkat_id'] : $lowestTierId;
            if (!isset($spentByTier[$tid])) {
                $tid = $lowestTierId;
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

            $komposisiInput[] = [
                'spent'       => $spent,
                'batas_porsi' => $batas,
            ];
            $komposisiTingkat[] = [
                'tingkat_id'  => $tid,
                'nama'        => (string) $t['nama_tingkat'],
                'spent'       => $spent,
                'porsi'       => $porsi,
                'batas_porsi' => $batas,
            ];
        }

        // 6. Hitung skor terpusat
        $calc = FinancialHealth::calculate([
            'has_books'        => $hasBooks,
            'saldo_sekarang'   => $saldoSekarang,
            'saldo_awal_bulan' => $saldoAwalBulan,
            'pengeluaran_30h'  => $pengeluaran30h,
            'budgets'          => $budgetsInput,
            'komposisi'        => $komposisiInput,
        ]);

        $rekomendasi = Recommendations::build([
            'budgets'         => $budgetCtx,
            'komposisi'       => $komposisiTingkat,
            'has_books'       => $hasBooks,
            'saldo_sekarang'  => $saldoSekarang,
            'pengeluaran_30h' => $pengeluaran30h,
        ]);

        $skorBulanLalu = null;
        if ($includeLastMonth) {
            $prevAsOf = (new DateTimeImmutable($monthStart, $tz))->modify('-1 day');
            $prevRes = self::forUser($pdo, $userId, $prevAsOf, false);
            if ($prevRes['score'] !== null) {
                $skorBulanLalu = [
                    'periode' => $prevRes['periode'],
                    'score'   => $prevRes['score'],
                    'status'  => $prevRes['status'],
                ];
            }
        }

        return [
            'periode'           => $periode,
            'hari_ke'           => $hariKe,
            'hari_total'        => $hariTotal,
            'score'             => $calc['score'],
            'status'            => $calc['status'],
            'indicators'        => $calc['indicators'],
            'komposisi_tingkat' => $komposisiTingkat,
            'rekomendasi'       => $rekomendasi,
            'skor_bulan_lalu'   => $skorBulanLalu,
        ];
    }
}
