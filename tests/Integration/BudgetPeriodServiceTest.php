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

    public function testFinancialHealthServiceMatchesCanonicalExample46FromDatabase(): void
    {
        $uid = $this->createTestUser('fh46@example.com');
        $tiers = TingkatService::list($this->pdo, $uid);
        $tierByName = [];
        foreach ($tiers as $t) {
            $tierByName[$t['nama_tingkat']] = $t['id'];
        }

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 5000000, 3200000, '2026-12-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Umum', 'kustom')")
            ->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        // 4 anggaran sesuai contoh 4.6, diset ke bulan 2026-12 dengan spending khusus:
        // Primer: Makan (limit 1M, pakai 500k -> wait: agar komposisi Primer = 800k, Makan 500k + Transport 300k?
        // Wait: contoh 4.6 punya Makan u=0.90 (limit 500k, pakai 450k), Transport u=0.75 (limit 466.667k? Atau
        // paling pas: Makan limit 500k pakai 450k (u=0.9), Transport limit 466.666,67 pakai 350k -> total Primer = 800k!
        // Sekunder: Jajan limit 263157.89 pakai 250k? Atau Jajan u=0.95 -> pakai 250k/limit=0.95 => limit=263157.89
        // Tersier: Hiburan u=1.50 -> pakai 450k => limit=300k!
        $budgets = [
            ['Makan', 500000.0, $tierByName['Primer'], 450000.0],
            ['Transport', 466666.67, $tierByName['Primer'], 350000.0],
            ['Jajan', 263157.89, $tierByName['Sekunder'], 250000.0],
            ['Hiburan', 300000.0, $tierByName['Tersier'], 450000.0],
        ];
        foreach ($budgets as [$nama, $limit, $tid, $spent]) {
            $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, ?, ?, ?, '2026-12-01 08:00:00')")
                ->execute([$bukuId, $nama, $limit, $tid]);
            $aid = (int) $this->pdo->lastInsertId();
            BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $aid, $limit, new DateTimeImmutable('2026-12-01'));
            $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, ?, '2026-12-10', ?, ?)")
                ->execute([$uid, $bukuId, $aid, $katId, $nama, $spent]);
        }

        $res = FinancialHealthService::forUser($this->pdo, $uid, new DateTimeImmutable('2026-12-15'));

        $this->assertEqualsWithDelta(82.0, $res['indicators']['saldo']['score'], 0.1);
        $this->assertEqualsWithDelta(78.9, $res['indicators']['anggaran']['score'], 0.1);
        $this->assertEqualsWithDelta(80.0, $res['indicators']['komposisi']['score'], 0.1);
        $this->assertSame(80, $res['score']);
        $this->assertSame('Sehat', $res['status']);
    }
}
