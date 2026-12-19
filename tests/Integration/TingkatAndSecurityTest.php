<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Services\AnggaranService;
use App\Services\AuthService;
use App\Services\DashboardService;
use App\Services\FinancialHealthService;
use App\Services\TingkatService;
use App\Services\TransaksiService;


final class TingkatAndSecurityTest extends TestCase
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

    private function createUser(string $email): int
    {
        $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role) VALUES ('Sec User', ?, 'hash', 'user')")
            ->execute([$email]);
        $uid = (int) $this->pdo->lastInsertId();
        TingkatService::seedDefaults($this->pdo, $uid);
        return $uid;
    }

    public function testScenario54TierNameUniquePerUser(): void
    {
        $u1 = $this->createUser('s54a@example.com');
        $u2 = $this->createUser('s54b@example.com');

        // User 2 boleh memakai nama 'Darurat' meski User 1 sudah memakainya
        TingkatService::create($this->pdo, $u1, 'Darurat', 4, 15.0);
        $createdU2 = TingkatService::create($this->pdo, $u2, 'Darurat', 4, 15.0);
        $this->assertSame('Darurat', $createdU2['nama_tingkat']);

        // User 1 tidak boleh membuat nama duplikat (termasuk nama bawaan 'Primer')
        $this->expectException(InvalidArgumentException::class);
        TingkatService::create($this->pdo, $u1, 'darurat', 5, 10.0);
    }

    public function testScenario55DefaultTierCannotBeDeleted(): void
    {
        $uid = $this->createUser('s55@example.com');
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $uid);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bawaan');
        TingkatService::delete($this->pdo, $uid, $sekunderId);
    }

    public function testScenario56TierInUseCannotBeDeleted(): void
    {
        $uid = $this->createUser('s56@example.com');
        $custom = TingkatService::create($this->pdo, $uid, 'Investasi', 4, 25.0);

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini) VALUES (?, 'Utama', 2000000, 2000000)")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        AnggaranService::create($this->pdo, $uid, $bukuId, 'Reksadana', 500000.0, $custom['id']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('masih dipakai oleh 1 anggaran');
        TingkatService::delete($this->pdo, $uid, $custom['id']);
    }

    public function testScenario57UserCannotModifyOtherUsersTier(): void
    {
        $u1 = $this->createUser('s57a@example.com');
        $u2 = $this->createUser('s57b@example.com');
        $custom1 = TingkatService::create($this->pdo, $u1, 'Tabungan Anak', 4, 10.0);

        $this->expectException(RuntimeException::class);
        TingkatService::update($this->pdo, $u2, $custom1['id'], 'Dibajak', 4, 20.0);
    }

    public function testScenario58PublicRegistrationWithAdminRoleRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AuthService::register($this->pdo, [
            'name'     => 'Fake Admin',
            'email'    => 'fakeadmin@example.com',
            'password' => 'rahasia123',
            'role'     => 'admin',
        ]);
    }

    public function testScenario59IdenticalScoreAcrossAllUserAndAdminViews(): void
    {
        $uid = $this->createUser('s59@example.com');
        $tiers = TingkatService::list($this->pdo, $uid);
        $tierByName = [];
        foreach ($tiers as $t) {
            $tierByName[$t['nama_tingkat']] = $t['id'];
        }

        $today = new DateTimeImmutable('2026-12-15');
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 5000000, 3200000, '2026-12-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Umum', 'kustom')")
            ->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        $anggaran = AnggaranService::create($this->pdo, $uid, $bukuId, 'Makan', 1000000.0, $tierByName['Primer'], null, $today);
        $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, ?, '2026-12-10', 'Makan', 900000)")
            ->execute([$uid, $bukuId, $anggaran['id'], $katId]);

        $directScore = FinancialHealthService::forUser($this->pdo, $uid, $today)['score'];
        $userDashScore = DashboardService::userOverview($this->pdo, $uid, $today)['health_score'];
        $summaryScore = DashboardService::adminUserSummary($this->pdo, $uid, $today)['health_score'];

        $adminUsers = DashboardService::adminUsers($this->pdo, $today);
        $auditUserScore = null;
        foreach ($adminUsers as $au) {
            if ($au['id'] === $uid) {
                $auditUserScore = $au['health_score'];
                break;
            }
        }

        $this->assertNotNull($directScore);
        $this->assertSame($directScore, $userDashScore);
        $this->assertSame($directScore, $auditUserScore);
        $this->assertSame($directScore, $summaryScore);
    }

    public function testDeleteAccountRemovesAllRelatedDataSafely(): void
    {
        $uid = AuthService::register($this->pdo, [
            'name'     => 'Delete Me',
            'email'    => 'deleteme59@example.com',
            'password' => 'pass1234',
        ]);

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini) VALUES (?, 'Utama', 2000000, 2000000)")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();
        $anggaran = AnggaranService::create($this->pdo, $uid, $bukuId, 'Belanja', 500000.0);

        $katId = (int) $this->pdo->query("SELECT id FROM tb_kategori WHERE user_id = {$uid} LIMIT 1")->fetchColumn();
        TransaksiService::create($this->pdo, $uid, [
            'buku_tabungan_id'  => $bukuId,
            'anggaran_id'       => $anggaran['id'],
            'kategori_id'       => $katId,
            'tanggal_transaksi' => date('Y-m-d'),
            'keterangan'        => 'Tes Hapus',
            'nominal'           => 450000,
        ]);

        AuthService::deleteAccount($this->pdo, $uid, 'deleteme59@example.com');

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM tb_user WHERE id = ?");
        $stmt->execute([$uid]);
        $this->assertSame(0, (int) $stmt->fetchColumn());
    }
}
