<?php
declare(strict_types=1);

/**
 * Service terpusat untuk membaca basis data dan membangun skor kesehatan finansial
 * menggunakan jatah harian, pembulatan ke atas, hari pinjam masa depan, penalti kustom 3 tingkat tetap,
 * ketahanan dana Sisa, guardrail saldo habis, rekomendasi, dan snapshot bulan lalu.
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
     * @return array<string,mixed> Payload kesehatan finansial terstruktur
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
        $jumlahHariSebulan = (int) $asOf->format('t');
        $start30d = $asOf->modify('-29 days')->format('Y-m-d');

        $isHistorical = $asOfDate < $todayReal->format('Y-m-d');

        TingkatService::ensureDefaults($pdo, $userId);
        if ($ensureCurrent && !$isHistorical) {
            BudgetPeriodService::ensureForUser($pdo, $userId, $asOf, $cfg);
        }

        // 1. Ambil buku tabungan user, saldo awal bulan, dan pemasukan bulan berjalan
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
        $pemasukanBulanIni = 0.0;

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

            $stmtMonthBookIncome->execute([$bookId, $monthStart, $monthUpperBound]);
            $incomeMonth = (float) $stmtMonthBookIncome->fetchColumn();
            $pemasukanBulanIni += $incomeMonth;

            if ($createdTs < $monthStart . ' 00:00:00') {
                $stmtMonthBookSpent->execute([$bookId, $monthStart, $monthUpperBound]);
                $spentMonth = (float) $stmtMonthBookSpent->fetchColumn();
                $saldoAwalBulan += ($balAtAsOf + $spentMonth - $incomeMonth);
            } else {
                $saldoAwalBulan += (float) $book['saldo_awal'];
            }

            $booksMap[$bookId] = ['saldo' => $balAtAsOf];
        }

        // 2. Pengeluaran 30 hari terakhir untuk label keyakinan data
        $stmt30h = $pdo->prepare("
            SELECT COALESCE(SUM(t.nominal), 0) AS total_30h,
                   COUNT(DISTINCT t.tanggal_transaksi) AS hari_30h,
                   COUNT(t.id) AS trx_30h
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE b.user_id = ?
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
        ");
        $stmt30h->execute([$userId, $start30d, $dayAfterAsOf]);
        $stats30h = $stmt30h->fetch() ?: [];
        $pengeluaran30h = (float) ($stats30h['total_30h'] ?? 0.0);
        $hariTercatat30h = (int) ($stats30h['hari_30h'] ?? 0);
        $jumlahTrx30h = (int) ($stats30h['trx_30h'] ?? 0);

        // 3. 3 tingkat anggaran tetap beserta skor penalti kustom user & fallback Tersier
        $tiers = TingkatService::list($pdo, $userId);
        $tierMap = [];
        $penaltiTersier = (float) ($cfg['penalti_default_tersier'] ?? 5.0);
        foreach ($tiers as $t) {
            $tid = (int) $t['id'];
            $tierMap[$tid] = $t;
            if (strcasecmp((string) $t['nama_tingkat'], (string) ($cfg['tingkat_fallback'] ?? 'Tersier')) === 0) {
                $penaltiTersier = (float) $t['skor_penalti'];
            }
        }
        $fallbackTierId = TingkatService::fallbackTierId($pdo, $userId, $cfg);

        // 4. Anggaran + periode bulan acuan + terpakai bulan berjalan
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
            WHERE b.user_id = ?
              AND (? = 0 OR a.created_at <= ? OR p.id IS NOT NULL)
        ");
        $historicalFlag = ($ensureCurrent === false || $isHistorical) ? 1 : 0;
        $stmtBudgets->execute([
            $monthStart,
            $monthUpperBound,
            $periode,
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
            $nominalAnggaran = $br['limit_efektif'] !== null
                ? (float) $br['limit_efektif']
                : (float) $br['batas_limit'];
            $terpakai = (float) $br['terpakai'];
            $tid = $br['tingkat_id'] !== null ? (int) $br['tingkat_id'] : $fallbackTierId;
            $tierRow = $tierMap[$tid] ?? ($tierMap[$fallbackTierId] ?? null);
            $tingkatName = $tierRow ? (string) $tierRow['nama_tingkat'] : (string) $cfg['tingkat_fallback'];
            $penaltiHarian = $tierRow ? (float) $tierRow['skor_penalti'] : $penaltiTersier;

            $budgetsInput[] = [
                'id'               => (int) $br['id'],
                'nama'             => (string) $br['nama_anggaran'],
                'tingkat'          => $tingkatName,
                'nominal_anggaran' => $nominalAnggaran,
                'terpakai'         => $terpakai,
                'penalti_harian'   => $penaltiHarian,
            ];
        }

        // 5. Pengeluaran di luar anggaran (Sisa / Bebas) bulan berjalan
        $stmtBebas = $pdo->prepare("
            SELECT COALESCE(SUM(t.nominal), 0)
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE b.user_id = ?
              AND t.anggaran_id IS NULL
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
        ");
        $stmtBebas->execute([$userId, $monthStart, $monthUpperBound]);
        $pengeluaranBebasBulanIni = (float) $stmtBebas->fetchColumn();

        // 6. Ringkasan pengeluaran 30 hari per tingkat (untuk kartu komposisi UI)
        $spentByTier = [];
        foreach ($tiers as $t) {
            $spentByTier[(int) $t['id']] = 0.0;
        }
        $stmtKomp = $pdo->prepare("
            SELECT a.tingkat_id AS raw_tid, COALESCE(SUM(t.nominal), 0) AS total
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
            $tid = $kr['raw_tid'] !== null ? (int) $kr['raw_tid'] : $fallbackTierId;
            if (!isset($spentByTier[$tid])) {
                $tid = $fallbackTierId;
            }
            if (isset($spentByTier[$tid])) {
                $spentByTier[$tid] += (float) $kr['total'];
            }
        }

        $totalKomp = array_sum($spentByTier);
        $komposisiTingkat = [];
        foreach ($tiers as $t) {
            $tid = (int) $t['id'];
            $spent = round($spentByTier[$tid] ?? 0.0, 2);
            $porsi = $totalKomp > 0 ? round(($spent / $totalKomp) * 100.0, 1) : 0.0;
            $namaTingkat = (string) $t['nama_tingkat'];

            $komposisiTingkat[] = [
                'tingkat_id'   => $tid,
                'tingkat'      => $namaTingkat,
                'nama'         => $namaTingkat,
                'spent'        => $spent,
                'porsi'        => $porsi,
                'skor_penalti' => (float) $t['skor_penalti'],
            ];
        }

        // 7. Snapshot skor bulan lalu (untuk tampilan perbandingan; tidak dipakai untuk pelicinan)
        $skorBulanLalu = null;
        if ($includeLastMonth) {
            $prevPeriode = (new DateTimeImmutable($monthStart, $tz))->modify('-1 month')->format('Y-m');
            $snap = SkorBulananService::get($pdo, $userId, $prevPeriode);
            if ($snap !== null && $snap['score'] !== null) {
                $skorBulanLalu = [
                    'periode' => $snap['periode'],
                    'score'   => $snap['score'],
                    'status'  => $snap['status'],
                ];
            }
        }

        // 8. Hitung skor terpusat
        $calc = FinancialHealth::calculate([
            'books'                       => array_values($booksMap),
            'saldo_awal_bulan'            => $saldoAwalBulan,
            'pemasukan_bulan_ini'         => $pemasukanBulanIni,
            'pengeluaran_bebas_bulan_ini' => $pengeluaranBebasBulanIni,
            'penalti_tersier'             => $penaltiTersier,
            'budgets'                     => $budgetsInput,
            'day'                         => $hariKe,
            'days_in_month'               => $jumlahHariSebulan,
            'hari_tercatat_30h'           => $hariTercatat30h,
            'jumlah_trx_30h'              => $jumlahTrx30h,
        ], $cfg);

        $rekomendasi = Recommendations::build([
            'penyebab_turun' => $calc['penyebab_turun'],
            'guardrail'      => $calc['guardrail'],
            'detail'         => $calc['detail'],
            'saldo_total'    => $saldoSekarang,
        ]);

        // 9. Rincian harian 7 hari terakhir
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
            WHERE b.user_id = ?
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
            GROUP BY t.tanggal_transaksi
        ");
        $stmt7d->execute([$userId, $start7d, $dayAfterAsOf]);
        foreach ($stmt7d->fetchAll() as $dr) {
            if (isset($daily7d[$dr['tgl']])) {
                $daily7d[$dr['tgl']] = (float) $dr['total'];
            }
        }

        return [
            'periode'           => $periode,
            'hari_ke'           => $hariKe,
            'hari_total'        => $jumlahHariSebulan,
            'score'             => $calc['score'],
            'status'            => $calc['status'],
            'skor_dasar'        => $calc['skor_dasar'],
            'dihaluskan'        => false,
            'guardrail'         => $calc['guardrail'],
            'keyakinan'         => $calc['keyakinan'],
            'indicators'        => $calc['indicators'],
            'saldo_sisa_detail' => $calc['detail']['saldo'],
            'anggaran_detail'   => $calc['detail']['anggaran'],
            'komposisi_detail'  => $calc['detail']['komposisi'],
            'komposisi_tingkat' => $komposisiTingkat,
            'penyebab_turun'    => $calc['penyebab_turun'],
            'rekomendasi'       => $rekomendasi,
            'skor_bulan_lalu'   => $skorBulanLalu,
            'daily_7d'          => $daily7d,
        ];
    }
}
