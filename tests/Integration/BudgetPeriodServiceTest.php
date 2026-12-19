<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Services\BudgetPeriodService;
use App\Services\FinancialHealthService;
use App\Services\TingkatService;


final class BudgetPeriodServiceTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = test_pdo();
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private function createTestUser(string $email = 'periodtest@example.com'): int
    {
        $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role) VALUES ('Period User', ?, 'hash', 'user')")
            ->execute([$email]);
        $uid = (int) $this->pdo->lastInsertId();
        TingkatService::seedDefaults($this->pdo, $uid);
        return $uid;
    }

    public function testScenario32EnsureForUserCreatesThreeRowsAfterTwoInactiveMonths(): void
    {
        $uid = $this->createTestUser('s32@example.com');
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $uid);

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 5000000, 5000000, '2026-10-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, 'Makan', 1000000, ?, '2026-10-01 08:00:00')")
            ->execute([$bukuId, $sekunderId]);
        $anggaranId = (int) $this->pdo->lastInsertId();

        // User hanya membuat periode awal pada 2026-10, lalu tidak login di Nov & Des
        BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $anggaranId, 1000000.0, new DateTimeImmutable('2026-10-01'));

        // Pemakaian Okt = 800.000 -> sisa 200.000 dibawa ke Nov (efektif Nov = 1.200.000)
        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Makanan', 'kustom')")->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, ?, '2026-10-15', 'Makan Okt', 800000)")
            ->execute([$uid, $bukuId, $anggaranId, $katId]);

        // Login pada 2026-12-15 -> ensureForUser membuat baris Nov & Des (total 3 baris: Okt, Nov, Des)
        BudgetPeriodService::ensureForUser($this->pdo, $uid, new DateTimeImmutable('2026-12-15'));

        $stmt = $this->pdo->prepare("SELECT periode, limit_dasar, bawa_sisa, limit_efektif FROM tb_periode_anggaran WHERE anggaran_id = ? ORDER BY periode ASC");
        $stmt->execute([$anggaranId]);
        $rows = $stmt->fetchAll();

        $this->assertCount(3, $rows);
        $this->assertSame('2026-10', $rows[0]['periode']);
        $this->assertEqualsWithDelta(0.0, (float) $rows[0]['bawa_sisa'], 0.01);

        $this->assertSame('2026-11', $rows[1]['periode']);
        $this->assertEqualsWithDelta(200000.0, (float) $rows[1]['bawa_sisa'], 0.01);
        $this->assertEqualsWithDelta(1200000.0, (float) $rows[1]['limit_efektif'], 0.01);

        // Nov spent = 0 -> sisa = 1.200.000, cap = 50% * 1.000.000 = 500.000 -> Des efektif = 1.500.000
        $this->assertSame('2026-12', $rows[2]['periode']);
        $this->assertEqualsWithDelta(500000.0, (float) $rows[2]['bawa_sisa'], 0.01);
        $this->assertEqualsWithDelta(1500000.0, (float) $rows[2]['limit_efektif'], 0.01);
    }

    public function testScenario33EnsureForUserCalledTwiceCreatesNoDuplicates(): void
    {
        $uid = $this->createTestUser('s33@example.com');
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $uid);

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 3000000, 3000000, '2026-11-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, 'Transport', 500000, ?, '2026-11-01 08:00:00')")
            ->execute([$bukuId, $sekunderId]);
        $anggaranId = (int) $this->pdo->lastInsertId();

        $today = new DateTimeImmutable('2026-12-15');
        BudgetPeriodService::ensureForUser($this->pdo, $uid, $today);
        BudgetPeriodService::ensureForUser($this->pdo, $uid, $today);

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM tb_periode_anggaran WHERE anggaran_id = ?");
        $stmt->execute([$anggaranId]);
        $this->assertSame(2, (int) $stmt->fetchColumn());
    }

    public function testScenario34EditLimitMidMonthOnlyModifiesCurrentPeriod(): void
    {
        $uid = $this->createTestUser('s34@example.com');
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $uid);

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 5000000, 5000000, '2026-11-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, 'Jajan', 1000000, ?, '2026-11-01 08:00:00')")
            ->execute([$bukuId, $sekunderId]);
        $anggaranId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_periode_anggaran (anggaran_id, periode, limit_dasar, bawa_sisa, limit_efektif) VALUES (?, '2026-11', 1000000, 0, 1000000), (?, '2026-12', 1000000, 200000, 1200000)")
            ->execute([$anggaranId, $anggaranId]);

        BudgetPeriodService::updateLimitDasar($this->pdo, $anggaranId, 1500000.0, new DateTimeImmutable('2026-12-15'));

        $stmt = $this->pdo->prepare("SELECT periode, limit_dasar, bawa_sisa, limit_efektif FROM tb_periode_anggaran WHERE anggaran_id = ? ORDER BY periode ASC");
        $stmt->execute([$anggaranId]);
        $rows = $stmt->fetchAll();

        // Bulan lalu (2026-11) tetap tidak berubah
        $this->assertEqualsWithDelta(1000000.0, (float) $rows[0]['limit_dasar'], 0.01);
        $this->assertEqualsWithDelta(1000000.0, (float) $rows[0]['limit_efektif'], 0.01);

        // Bulan berjalan (2026-12) berubah limit_dasar=1.500.000, limit_efektif=1.500.000 + 200.000 = 1.700.000
        $this->assertEqualsWithDelta(1500000.0, (float) $rows[1]['limit_dasar'], 0.01);
        $this->assertEqualsWithDelta(200000.0, (float) $rows[1]['bawa_sisa'], 0.01);
        $this->assertEqualsWithDelta(1700000.0, (float) $rows[1]['limit_efektif'], 0.01);
    }

    public function testScenario35MidMonthCreatedBudgetHasZeroRollover(): void
    {
        $uid = $this->createTestUser('s35@example.com');
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $uid);

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 2000000, 2000000, '2026-12-15 09:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, 'Belanja', 800000, ?, '2026-12-15 09:00:00')")
            ->execute([$bukuId, $sekunderId]);
        $anggaranId = (int) $this->pdo->lastInsertId();

        BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $anggaranId, 800000.0, new DateTimeImmutable('2026-12-15'));

        $stmt = $this->pdo->prepare("SELECT bawa_sisa, limit_efektif FROM tb_periode_anggaran WHERE anggaran_id = ? AND periode = '2026-12'");
        $stmt->execute([$anggaranId]);
        $row = $stmt->fetch();

        $this->assertEqualsWithDelta(0.0, (float) $row['bawa_sisa'], 0.01);
        $this->assertEqualsWithDelta(800000.0, (float) $row['limit_efektif'], 0.01);
    }

    public function testFinancialHealthServiceMatchesCanonicalExample49FromDatabase(): void
    {
        $uid = $this->createTestUser('fh49@example.com');
        $tiers = TingkatService::list($this->pdo, $uid);
        $tierByName = [];
        foreach ($tiers as $t) {
            $tierByName[$t['nama_tingkat']] = $t['id'];
        }

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 5600000, 3200000, '2026-08-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Umum', 'kustom')")
            ->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        $budgets = [
            'Makan'     => [1000000.0, $tierByName['Primer']],
            'Transport' => [500000.0,  $tierByName['Primer']],
            'Jajan'     => [400000.0,  $tierByName['Sekunder']],
            'Hiburan'   => [300000.0,  $tierByName['Tersier']],
        ];
        $budgetIds = [];
        foreach ($budgets as $nama => [$limit, $tid]) {
            $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, ?, ?, ?, '2026-08-01 08:00:00')")
                ->execute([$bukuId, $nama, $limit, $tid]);
            $aid = (int) $this->pdo->lastInsertId();
            BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $aid, $limit, new DateTimeImmutable('2026-09-01'));
            $budgetIds[$nama] = $aid;
        }

        // 1..15 Sep 2026: total 1.600.000 (1.480.000 anggaran + 120.000 Bebas => saldo_awal_bulan = 4.800.000)
        // Pecah ke >= 18 hari & >= 40 transaksi agar keyakinan = 'Tinggi'
        $stmtTrx = $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, ?, ?, ?, ?)");
        // Makan: 10 transaksi x 60.000 pada tgl 01..10 Sep = 600.000
        for ($d = 1; $d <= 10; $d++) {
            $tgl = sprintf('2026-09-%02d', $d);
            $stmtTrx->execute([$uid, $bukuId, $budgetIds['Makan'], $katId, $tgl, 'Makan', 60000.0]);
        }
        // Transport: 5 transaksi x 50.000 pada tgl 11..15 Sep = 250.000
        for ($d = 11; $d <= 15; $d++) {
            $tgl = sprintf('2026-09-%02d', $d);
            $stmtTrx->execute([$uid, $bukuId, $budgetIds['Transport'], $katId, $tgl, 'Trans', 50000.0]);
        }
        // Jajan: 10 transaksi x 30.000 pada tgl 01..10 Sep = 300.000
        for ($d = 1; $d <= 10; $d++) {
            $tgl = sprintf('2026-09-%02d', $d);
            $stmtTrx->execute([$uid, $bukuId, $budgetIds['Jajan'], $katId, $tgl, 'Jajan', 30000.0]);
        }
        // Hiburan: 6 transaksi x 55.000 = 330.000
        for ($d = 1; $d <= 6; $d++) {
            $tgl = sprintf('2026-09-%02d', $d);
            $stmtTrx->execute([$uid, $bukuId, $budgetIds['Hiburan'], $katId, $tgl, 'Hiburan', 55000.0]);
        }
        // Bebas (anggaran_id NULL => Tersier): 4 transaksi x 30.000 = 120.000
        for ($d = 1; $d <= 4; $d++) {
            $tgl = sprintf('2026-09-%02d', $d);
            $stmtTrx->execute([$uid, $bukuId, null, $katId, $tgl, 'Bebas', 30000.0]);
        }
        // Akhir Agu (20..29 Agu, 10 hari berbeda, 10 trx): total 800.000 => 30h total = 2.400.000 (Primer 50%, Sekunder 25%, Tersier 25%)
        $stmtTrx->execute([$uid, $bukuId, $budgetIds['Makan'],   $katId, '2026-08-20', 'Makan Agu 1', 175000.0]);
        $stmtTrx->execute([$uid, $bukuId, $budgetIds['Makan'],   $katId, '2026-08-21', 'Makan Agu 2', 175000.0]);
        $stmtTrx->execute([$uid, $bukuId, $budgetIds['Jajan'],   $katId, '2026-08-22', 'Jajan Agu 1', 150000.0]);
        $stmtTrx->execute([$uid, $bukuId, $budgetIds['Jajan'],   $katId, '2026-08-23', 'Jajan Agu 2', 150000.0]);
        $stmtTrx->execute([$uid, $bukuId, $budgetIds['Hiburan'], $katId, '2026-08-24', 'Hib Agu 1',    75000.0]);
        $stmtTrx->execute([$uid, $bukuId, $budgetIds['Hiburan'], $katId, '2026-08-25', 'Hib Agu 2',    75000.0]);

        $res = FinancialHealthService::forUser($this->pdo, $uid, new DateTimeImmutable('2026-09-15'));

        $this->assertEqualsWithDelta(76.7, $res['indicators']['saldo']['score'], 0.1);
        $this->assertEqualsWithDelta(80.7, $res['indicators']['anggaran']['score'], 0.1);
        $this->assertEqualsWithDelta(90.0, $res['indicators']['komposisi']['score'], 0.1);
        $this->assertEqualsWithDelta(81.6, $res['skor_dasar'], 0.1);
        $this->assertSame(82, $res['score']);
        $this->assertSame('Sehat', $res['status']);
        $this->assertSame('Tinggi', $res['keyakinan']);
        $this->assertSame('Ketahanan saldo', $res['penyebab_turun'][0]['sumber']);
        $this->assertSame('Hiburan', $res['penyebab_turun'][1]['sumber']);
        $this->assertSame('Tersier', $res['penyebab_turun'][2]['sumber']);
    }
}
