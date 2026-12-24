<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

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

    public function testFinancialHealthServiceMatchesSimulationAndCustomPenaltyFromDatabase(): void
    {
        $uid = $this->createTestUser('fh49@example.com');
        $tiers = TingkatService::list($this->pdo, $uid);
        $tierByName = [];
        foreach ($tiers as $t) {
            $tierByName[$t['nama_tingkat']] = $t['id'];
        }

        // Buku 1jt dibuat awal bulan September (30 hari)
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 1000000, 900000, '2026-09-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Umum', 'kustom')")
            ->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, 'Main', 300000, ?, '2026-09-01 08:00:00')")
            ->execute([$bukuId, $tierByName['Tersier']]);
        $mainId = (int) $this->pdo->lastInsertId();
        BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $mainId, 300000.0, new DateTimeImmutable('2026-09-01'));

        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, 'Bensin', 150000, ?, '2026-09-01 08:00:00')")
            ->execute([$bukuId, $tierByName['Primer']]);
        $bensinId = (int) $this->pdo->lastInsertId();
        BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $bensinId, 150000.0, new DateTimeImmutable('2026-09-01'));

        $stmtTrx = $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmtTrx->execute([$uid, $bukuId, $mainId, $katId, '2026-09-05', 'Main 1', 50000.0]);
        $stmtTrx->execute([$uid, $bukuId, $mainId, $katId, '2026-09-06', 'Main 2', 50000.0]);

        // Tgl 6 Sep: Main terpakai 100rb (10 hari -> pinjam 4 hari) => S1=100, S2=80, S3=80, skor=87
        $tgl6 = FinancialHealthService::forUser($this->pdo, $uid, new DateTimeImmutable('2026-09-06'));
        $this->assertEqualsWithDelta(100.0, $tgl6['indicators']['saldo']['score'], 0.1);
        $this->assertEqualsWithDelta(80.0, $tgl6['indicators']['anggaran']['score'], 0.1);
        $this->assertEqualsWithDelta(80.0, $tgl6['indicators']['komposisi']['score'], 0.1);
        $this->assertSame(87, $tgl6['score']);

        // Tgl 7 Sep tanpa belanja tambahan: Restore +1 hari => pinjam 3 hari => S1=100, S2=85, S3=85, skor=90
        $tgl7 = FinancialHealthService::forUser($this->pdo, $uid, new DateTimeImmutable('2026-09-07'));
        $this->assertSame(90, $tgl7['score']);

        // Kustom penalti Tersier -5 -> -8 pada Tgl 6 => S3 = 68, skor = 84
        TingkatService::update($this->pdo, $uid, $tierByName['Tersier'], 8.0);
        $tgl6Custom = FinancialHealthService::forUser($this->pdo, $uid, new DateTimeImmutable('2026-09-06'));
        $this->assertEqualsWithDelta(68.0, $tgl6Custom['indicators']['komposisi']['score'], 0.1);
        $this->assertSame(84, $tgl6Custom['score']);
    }
}
