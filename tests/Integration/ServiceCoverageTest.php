<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Domain\Recommendations;
use App\Services\AnggaranService;
use App\Services\AuthService;
use App\Services\DashboardService;
use App\Services\TingkatService;
use App\Services\TransaksiService;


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

    public function testTingkatUpdateDefaultAndCustomDelete(): void
    {
        $u = $this->createTestUser('cov_tingkat@example.com');
        $tiers = TingkatService::list($this->pdo, $u['user_id']);
        $this->assertCount(3, $tiers);

        // Update default tier only changes batas_porsi
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $u['user_id']);
        $updDef = TingkatService::update($this->pdo, $u['user_id'], $sekunderId, 'RenameIgnored', 9, 35.0);
        $this->assertSame('Sekunder', $updDef['nama_tingkat']);
        $this->assertEqualsWithDelta(35.0, $updDef['batas_porsi'], 0.01);

        // Create, rename, then delete custom tier
        $custom = TingkatService::create($this->pdo, $u['user_id'], 'Hobi', 4, 15.0);
        $updCustom = TingkatService::update($this->pdo, $u['user_id'], $custom['id'], 'Hiburan', 5, 12.5);
        $this->assertSame('Hiburan', $updCustom['nama_tingkat']);
        $this->assertSame(5, $updCustom['urutan']);

        $deletedName = TingkatService::delete($this->pdo, $u['user_id'], $custom['id']);
        $this->assertSame('Hiburan', $deletedName);
    }

    public function testTransaksiCreateListDeleteAndReceiptStorage(): void
    {
        $u = $this->createTestUser('cov_trx@example.com');
        $today = new DateTimeImmutable('2026-12-15');
        $anggaran = AnggaranService::create($this->pdo, $u['user_id'], $u['book_id'], 'Belanja', 500000.0, null, null, $today);

        $tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sju_receipt_test_' . uniqid();
        $tinyPng = 'data:image/png;base64,' . base64_encode('fake-png-content');
        $path = TransaksiService::saveReceipt($tinyPng, $tmpRoot);
        $this->assertNotNull($path);
        $this->assertStringStartsWith('uploads/receipts/', $path);
        $fullPath = $tmpRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $this->assertFileExists($fullPath);
        @unlink($fullPath);
        @rmdir($tmpRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'receipts');
        @rmdir($tmpRoot . DIRECTORY_SEPARATOR . 'uploads');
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
                ['sumber' => 'Makan', 'jenis' => 'anggaran', 'poin_hilang' => 5.0],
                ['sumber' => 'Main', 'jenis' => 'anggaran', 'poin_hilang' => 3.0],
                ['sumber' => 'Tersier', 'jenis' => 'komposisi', 'poin_hilang' => 2.5],
            ],
            'guardrail' => false,
            'detail'    => [
                'saldo'     => ['score' => 100.0, 'r' => 1.0, 'q' => 1.0, 'k' => 1.0],
                'anggaran'  => [
                    ['nama' => 'Makan', 'tingkat' => 'Primer', 'u' => 1.2, 'limit_efektif' => 500000.0, 'proyeksi' => 900000.0],
                    ['nama' => 'Main', 'tingkat' => 'Sekunder', 'u' => 0.7, 'limit_efektif' => 500000.0, 'proyeksi' => 700000.0],
                ],
                'komposisi' => [
                    ['tingkat' => 'Tersier', 'porsi' => 0.45, 'batas_porsi' => 20.0],
                ],
            ],
            'saldo_total'     => 100000.0,
            'pengeluaran_30h' => 300000.0,
        ]);
        $this->assertCount(3, $recs);
        $this->assertStringContainsString('Makan', $recs[0]);

        $healthyRecs = Recommendations::build([
            'penyebab_turun' => [],
            'guardrail'      => false,
            'detail'         => ['saldo' => ['r' => 1.0, 'q' => 1.0, 'k' => 1.0], 'anggaran' => [], 'komposisi' => []],
        ]);
        $this->assertSame(['Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini.'], $healthyRecs);
    }
}
