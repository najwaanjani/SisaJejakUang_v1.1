<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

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

    public function testScenario54OnlyThreeFixedTiersAndCustomCreationRejected(): void
    {
        $u1 = $this->createUser('s54a@example.com');
        $tiers = TingkatService::list($this->pdo, $u1);
        $this->assertCount(3, $tiers);
        $this->assertSame('Primer', $tiers[0]['nama_tingkat']);
        $this->assertEqualsWithDelta(1.0, $tiers[0]['skor_penalti'], 0.01);
        $this->assertSame('Sekunder', $tiers[1]['nama_tingkat']);
        $this->assertEqualsWithDelta(3.0, $tiers[1]['skor_penalti'], 0.01);
        $this->assertSame('Tersier', $tiers[2]['nama_tingkat']);
        $this->assertEqualsWithDelta(5.0, $tiers[2]['skor_penalti'], 0.01);

        $this->expectException(InvalidArgumentException::class);
        TingkatService::create($this->pdo, $u1, 'Darurat', 4, 2.0);
    }

    public function testScenario55DefaultTierCannotBeDeleted(): void
    {
        $uid = $this->createUser('s55@example.com');
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $uid);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tidak dapat dihapus');
        TingkatService::delete($this->pdo, $uid, $sekunderId);
    }

    public function testScenario56TierPenaltyCanBeCustomizedAndValidated(): void
    {
        $uid = $this->createUser('s56@example.com');
        $tiers = TingkatService::list($this->pdo, $uid);
        $tersierId = $tiers[2]['id'];

        $updated = TingkatService::update($this->pdo, $uid, $tersierId, -8.0);
        $this->assertSame('Tersier', $updated['nama_tingkat']);
        $this->assertEqualsWithDelta(8.0, $updated['skor_penalti'], 0.01);

        $this->expectException(InvalidArgumentException::class);
        TingkatService::update($this->pdo, $uid, $tersierId, 150.0);
    }

    public function testScenario57UserCannotModifyOtherUsersTier(): void
    {
        $u1 = $this->createUser('s57a@example.com');
        $u2 = $this->createUser('s57b@example.com');
        $tiers1 = TingkatService::list($this->pdo, $u1);

        $this->expectException(RuntimeException::class);
        TingkatService::update($this->pdo, $u2, $tiers1[0]['id'], 9.0);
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
