<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ServiceCoverageTest extends TestCase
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

    private function createTestUser(string $email): array
    {
        $uid = AuthService::register($this->pdo, [
            'name'     => 'Tester Coverage',
            'email'    => $email,
            'password' => 'Passw0rd!',
        ]);
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 4000000, 4000000, '2026-12-01 08:00:00')")
            ->execute([$uid]);
        $bookId = (int) $this->pdo->lastInsertId();
        $katId = (int) $this->pdo->query("SELECT id FROM tb_kategori WHERE user_id = {$uid} LIMIT 1")->fetchColumn();
        return ['user_id' => $uid, 'book_id' => $bookId, 'kat_id' => $katId];
    }

    public function testAnggaranCrudAndLimitGuard(): void
    {
        $u = $this->createTestUser('cov_anggaran@example.com');
        $today = new DateTimeImmutable('2026-12-15');
        $tierId = TingkatService::getDefaultSekunderId($this->pdo, $u['user_id']);

        // Create
        $created = AnggaranService::create(
            $this->pdo,
            $u['user_id'],
            $u['book_id'],
            'Konsumsi Harian',
            1000000.0,
            $tierId,
            'cov_anggaran@example.com',
            $today
        );
        $this->assertSame('Konsumsi Harian', $created['nama_anggaran']);
        $this->assertEqualsWithDelta(1000000.0, $created['limit_efektif'], 0.01);

        // Exceeds book balance on create
        $caught = false;
        try {
            AnggaranService::create($this->pdo, $u['user_id'], $u['book_id'], 'Berlebih', 9000000.0, $tierId, null, $today);
        } catch (InvalidArgumentException $e) {
            $caught = true;
        }
        $this->assertTrue($caught);

        // Update
        $updated = AnggaranService::update(
            $this->pdo,
            $u['user_id'],
            $created['id'],
            'Konsumsi Bulanan',
            1500000.0,
            $tierId,
            'cov_anggaran@example.com',
            $today
        );
        $this->assertSame('Konsumsi Bulanan', $updated['nama_anggaran']);
        $this->assertEqualsWithDelta(1500000.0, $updated['limit_efektif'], 0.01);

        // List by book
        $list = AnggaranService::listByBook($this->pdo, $u['user_id'], $u['book_id'], $today);
        $this->assertCount(1, $list);

        // Delete
        AnggaranService::delete($this->pdo, $u['user_id'], $created['id'], 'cov_anggaran@example.com');
        $after = AnggaranService::listByBook($this->pdo, $u['user_id'], $u['book_id'], $today);
        $this->assertCount(0, $after);
    }

    public function testTingkatFixedTiersAndCustomPenaltyUpdate(): void
    {
        $u = $this->createTestUser('cov_tingkat@example.com');
        $tiers = TingkatService::list($this->pdo, $u['user_id']);
        $this->assertCount(3, $tiers);

        // Update default tier customizes skor_penalti while keeping nama_tingkat & urutan locked
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $u['user_id']);
        $updDef = TingkatService::update($this->pdo, $u['user_id'], $sekunderId, 4.5);
        $this->assertSame('Sekunder', $updDef['nama_tingkat']);
        $this->assertSame(2, $updDef['urutan']);
        $this->assertEqualsWithDelta(4.5, $updDef['skor_penalti'], 0.01);

        // Create and delete are blocked
        $createBlocked = false;
        try {
            TingkatService::create($this->pdo, $u['user_id'], 'Hobi', 4, 2.0);
        } catch (InvalidArgumentException $e) {
            $createBlocked = true;
        }
        $this->assertTrue($createBlocked);

        $deleteBlocked = false;
        try {
            TingkatService::delete($this->pdo, $u['user_id'], $sekunderId);
        } catch (InvalidArgumentException $e) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked);
    }

    public function testTransaksiCreateListDeleteAndReceiptStorage(): void
    {
        $u = $this->createTestUser('cov_trx@example.com');
        $today = new DateTimeImmutable('2026-12-15');
        $anggaran = AnggaranService::create($this->pdo, $u['user_id'], $u['book_id'], 'Belanja', 500000.0, null, null, $today);

        $tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sju_receipt_test_' . uniqid();
        $tinyPng = 'data:image/png;base64,' . base64_encode('fake-png-content');
        $path = TransaksiService::saveReceipt($tinyPng, $tmpRoot, $u['user_id'], '2026-12-15');
        $this->assertNotNull($path);
        $this->assertStringStartsWith('storage/receipts/' . $u['user_id'] . '/2026-12/', $path);
        $fullPath = $tmpRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $this->assertFileExists($fullPath);
        @unlink($fullPath);
        @rmdir($tmpRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'receipts' . DIRECTORY_SEPARATOR . $u['user_id'] . DIRECTORY_SEPARATOR . '2026-12');
        @rmdir($tmpRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'receipts' . DIRECTORY_SEPARATOR . $u['user_id']);
        @rmdir($tmpRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'receipts');
        @rmdir($tmpRoot . DIRECTORY_SEPARATOR . 'storage');
        @rmdir($tmpRoot);

        // Create transaction with plain relative path
        $created = TransaksiService::create($this->pdo, $u['user_id'], [
            'buku_tabungan_id'  => $u['book_id'],
            'anggaran_id'       => $anggaran['id'],
            'kategori_id'       => $u['kat_id'],
            'tanggal_transaksi' => '2026-12-12',
            'keterangan'        => 'Belanja Mingguan',
            'nominal'           => 250000,
            'prioritas'         => 'Kebutuhan',
            'bukti_pengeluaran' => 'uploads/receipts/sample.png',
        ], 'cov_trx@example.com', $today);

        $list = TransaksiService::list($this->pdo, $u['user_id'], '2026-12-01', '2026-12-31', $u['book_id']);
        $this->assertCount(1, $list);
        $this->assertSame('Belanja Mingguan', $list[0]['keterangan']);

        // Insufficient balance throws on create
        $over = false;
        try {
            TransaksiService::create($this->pdo, $u['user_id'], [
                'buku_tabungan_id'  => $u['book_id'],
                'kategori_id'       => $u['kat_id'],
                'tanggal_transaksi' => '2026-12-13',
                'keterangan'        => 'Kebablasan',
                'nominal'           => 99999999,
            ], 'cov_trx@example.com', $today);
        } catch (InvalidArgumentException $e) {
            $over = true;
        }
        $this->assertTrue($over);

        // Delete restores book balance
        TransaksiService::delete($this->pdo, $u['user_id'], $created['id'], 'cov_trx@example.com', $today);
        $saldoNow = (float) $this->pdo->query("SELECT saldo_saat_ini FROM tb_buku_tabungan WHERE id = {$u['book_id']}")->fetchColumn();
        $this->assertEqualsWithDelta(4000000.0, $saldoNow, 0.01);
    }

    public function testDashboardAdminOverviewAndRecommendationsBranches(): void
    {
        $u = $this->createTestUser('cov_dash@example.com');
        $today = new DateTimeImmutable('2026-12-15');
        $tiers = TingkatService::list($this->pdo, $u['user_id']);
        $tersierId = $tiers[2]['id'];
        $anggaran = AnggaranService::create($this->pdo, $u['user_id'], $u['book_id'], 'Jajan', 500000.0, $tersierId, null, $today);

        TransaksiService::create($this->pdo, $u['user_id'], [
            'buku_tabungan_id'  => $u['book_id'],
            'anggaran_id'       => $anggaran['id'],
            'kategori_id'       => $u['kat_id'],
            'tanggal_transaksi' => '2026-12-15',
            'keterangan'        => 'Jajan Hari Ini',
            'nominal'           => 600000,
            'prioritas'         => 'Keinginan',
        ], 'cov_dash@example.com', $today);

        $overview = DashboardService::adminOverview($this->pdo, $today);
        $this->assertGreaterThanOrEqual(1, $overview['today_trx_count']);
        $this->assertGreaterThanOrEqual(1, $overview['total_users']);
        $this->assertArrayHasKey('weekly_trend', $overview);
        $this->assertCount(7, $overview['weekly_trend']);

        // Direct unit check of Recommendations priority and fallback branches
        $recs = Recommendations::build([
            'penyebab_turun' => [
                ['sumber' => 'Makan', 'jenis' => 'anggaran', 'poin_hilang' => 10.0, 'hari_pinjam' => 3, 'tingkat' => 'Primer'],
                ['sumber' => 'Main', 'jenis' => 'anggaran', 'poin_hilang' => 6.0, 'hari_pinjam' => 2, 'tingkat' => 'Sekunder'],
                ['sumber' => 'Dana Sisa / Bebas', 'jenis' => 'sisa', 'poin_hilang' => 4.0, 'hari_pinjam' => 2],
            ],
            'guardrail' => false,
            'detail'    => [
                'saldo'     => ['score' => 90.0, 'jatah_harian' => 10000.0, 'hari_pinjam' => 2],
                'anggaran'  => [
                    ['nama' => 'Makan', 'tingkat' => 'Primer', 'hari_pinjam' => 3, 'jatah_harian' => 20000.0],
                    ['nama' => 'Main', 'tingkat' => 'Sekunder', 'hari_pinjam' => 2, 'jatah_harian' => 15000.0],
                ],
                'komposisi' => [],
            ],
            'saldo_total' => 100000.0,
        ]);
        $this->assertCount(3, $recs);
        $this->assertStringContainsString('Makan', $recs[0]);

        $healthyRecs = Recommendations::build([
            'penyebab_turun' => [],
            'guardrail'      => false,
            'detail'         => ['saldo' => [], 'anggaran' => [], 'komposisi' => []],
        ]);
        $this->assertSame(['Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini.'], $healthyRecs);
    }
}
