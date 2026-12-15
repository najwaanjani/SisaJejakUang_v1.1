<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TransaksiServiceTest extends TestCase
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

    /** @return array{uid:int,buku1:int,buku2:int,anggaranId:int,katId:int} */
    private function seedData(string $email): array
    {
        $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role) VALUES ('Trx User', ?, 'hash', 'user')")
            ->execute([$email]);
        $uid = (int) $this->pdo->lastInsertId();
        TingkatService::seedDefaults($this->pdo, $uid);
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $uid);

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini) VALUES (?, 'Buku A', 1000000, 1000000)")
            ->execute([$uid]);
        $buku1 = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini) VALUES (?, 'Buku B', 500000, 500000)")
            ->execute([$uid]);
        $buku2 = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id) VALUES (?, 'Makan', 800000, ?)")
            ->execute([$buku1, $sekunderId]);
        $anggaranId = (int) $this->pdo->lastInsertId();
        BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $anggaranId, 800000.0, new DateTimeImmutable('2026-12-01'));

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Makanan', 'kustom')")
            ->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        return compact('uid', 'buku1', 'buku2', 'anggaranId', 'katId');
    }

    private function getBookBalance(int $bukuId): float
    {
        $stmt = $this->pdo->prepare("SELECT saldo_saat_ini FROM tb_buku_tabungan WHERE id = ?");
        $stmt->execute([$bukuId]);
        return (float) $stmt->fetchColumn();
    }

    public function testScenario47UpdateKeepsSameTransactionId(): void
    {
        $s = $this->seedData('t47@example.com');
        $today = new DateTimeImmutable('2026-12-15');

        $created = TransaksiService::create($this->pdo, $s['uid'], [
            'buku_tabungan_id'  => $s['buku1'],
            'anggaran_id'       => $s['anggaranId'],
            'kategori_id'       => $s['katId'],
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Bakso',
            'nominal'           => 50000,
        ], 't47@example.com', $today);

        $updated = TransaksiService::update($this->pdo, $s['uid'], $created['id'], [
            'buku_tabungan_id'  => $s['buku1'],
            'anggaran_id'       => $s['anggaranId'],
            'kategori_id'       => $s['katId'],
            'tanggal_transaksi' => '2026-12-11',
            'keterangan'        => 'Bakso Spesial',
            'nominal'           => 75000,
        ], 't47@example.com', $today);

        $this->assertSame($created['id'], $updated['id']);
        $stmt = $this->pdo->prepare("SELECT keterangan, nominal FROM tb_transaksi WHERE id = ?");
        $stmt->execute([$created['id']]);
        $row = $stmt->fetch();
        $this->assertSame('Bakso Spesial', $row['keterangan']);
        $this->assertEqualsWithDelta(75000.0, (float) $row['nominal'], 0.01);
    }

    public function testScenario48UpdateAdjustsBalanceOnSameBook(): void
    {
        $s = $this->seedData('t48@example.com');
        $today = new DateTimeImmutable('2026-12-15');

        $created = TransaksiService::create($this->pdo, $s['uid'], [
            'buku_tabungan_id'  => $s['buku1'],
            'kategori_id'       => $s['katId'],
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Belanja',
            'nominal'           => 200000,
        ], null, $today);
        $this->assertEqualsWithDelta(800000.0, $this->getBookBalance($s['buku1']), 0.01);

        TransaksiService::update($this->pdo, $s['uid'], $created['id'], [
            'buku_tabungan_id'  => $s['buku1'],
            'kategori_id'       => $s['katId'],
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Belanja Revisi',
            'nominal'           => 350000,
        ], null, $today);
        $this->assertEqualsWithDelta(650000.0, $this->getBookBalance($s['buku1']), 0.01);
    }

    public function testScenario49UpdateMovesBetweenBooksCorrectly(): void
    {
        $s = $this->seedData('t49@example.com');
        $today = new DateTimeImmutable('2026-12-15');

        $created = TransaksiService::create($this->pdo, $s['uid'], [
            'buku_tabungan_id'  => $s['buku1'],
            'kategori_id'       => $s['katId'],
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Kopi',
            'nominal'           => 100000,
        ], null, $today);
        $this->assertEqualsWithDelta(900000.0, $this->getBookBalance($s['buku1']), 0.01);
        $this->assertEqualsWithDelta(500000.0, $this->getBookBalance($s['buku2']), 0.01);

        TransaksiService::update($this->pdo, $s['uid'], $created['id'], [
            'buku_tabungan_id'  => $s['buku2'],
            'kategori_id'       => $s['katId'],
            'tanggal_transaksi' => '2026-12-12',
            'keterangan'        => 'Kopi Pindah Buku',
            'nominal'           => 120000,
        ], null, $today);

        $this->assertEqualsWithDelta(1000000.0, $this->getBookBalance($s['buku1']), 0.01);
        $this->assertEqualsWithDelta(380000.0, $this->getBookBalance($s['buku2']), 0.01);
    }

    public function testScenario50UpdateWithInsufficientBalanceRollsBackCompletely(): void
    {
        $s = $this->seedData('t50@example.com');
        $today = new DateTimeImmutable('2026-12-15');

        $created = TransaksiService::create($this->pdo, $s['uid'], [
            'buku_tabungan_id'  => $s['buku1'],
            'kategori_id'       => $s['katId'],
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Awal',
            'nominal'           => 100000,
        ], null, $today);

        try {
            TransaksiService::update($this->pdo, $s['uid'], $created['id'], [
                'buku_tabungan_id'  => $s['buku2'],
                'kategori_id'       => $s['katId'],
                'tanggal_transaksi' => '2026-12-10',
                'keterangan'        => 'Melebihi Saldo B',
                'nominal'           => 600000, // Buku B hanya punya 500.000
            ], null, $today);
            $this->fail('Seharusnya gagal karena saldo tidak mencukupi.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Saldo', $e->getMessage());
        }

        $this->assertEqualsWithDelta(900000.0, $this->getBookBalance($s['buku1']), 0.01);
        $this->assertEqualsWithDelta(500000.0, $this->getBookBalance($s['buku2']), 0.01);
        $stmt = $this->pdo->prepare("SELECT keterangan, nominal, buku_tabungan_id FROM tb_transaksi WHERE id = ?");
        $stmt->execute([$created['id']]);
        $row = $stmt->fetch();
        $this->assertSame('Awal', $row['keterangan']);
        $this->assertEqualsWithDelta(100000.0, (float) $row['nominal'], 0.01);
        $this->assertSame($s['buku1'], (int) $row['buku_tabungan_id']);
    }

    public function testScenario51UpdateWithMidProcessFailureRollsBack(): void
    {
        $s = $this->seedData('t51@example.com');
        $today = new DateTimeImmutable('2026-12-15');

        $created = TransaksiService::create($this->pdo, $s['uid'], [
            'buku_tabungan_id'  => $s['buku1'],
            'kategori_id'       => $s['katId'],
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Asli',
            'nominal'           => 100000,
        ], null, $today);

        try {
            TransaksiService::update($this->pdo, $s['uid'], $created['id'], [
                'buku_tabungan_id'  => $s['buku1'],
                'kategori_id'       => $s['katId'],
                'tanggal_transaksi' => '2026-12-12',
                'keterangan'        => 'Gagal Tengah Jalan',
                'nominal'           => 300000,
            ], null, $today, static function (): void {
                throw new RuntimeException('Simulasi kegagalan di tengah transaksi');
            });
            $this->fail('Seharusnya melempar RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulasi kegagalan di tengah transaksi', $e->getMessage());
        }

        // Keterangan, nominal, dan saldo tetap seperti semula sebelum update gagal
        $this->assertEqualsWithDelta(900000.0, $this->getBookBalance($s['buku1']), 0.01);
        $stmt = $this->pdo->prepare("SELECT keterangan, nominal FROM tb_transaksi WHERE id = ?");
        $stmt->execute([$created['id']]);
        $row = $stmt->fetch();
        $this->assertSame('Asli', $row['keterangan']);
        $this->assertEqualsWithDelta(100000.0, (float) $row['nominal'], 0.01);
    }

    public function testScenario52UpdateOtherUsersTransactionRejected(): void
    {
        $s1 = $this->seedData('t52a@example.com');
        $s2 = $this->seedData('t52b@example.com');
        $today = new DateTimeImmutable('2026-12-15');

        $created = TransaksiService::create($this->pdo, $s1['uid'], [
            'buku_tabungan_id'  => $s1['buku1'],
            'kategori_id'       => $s1['katId'],
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Milik A',
            'nominal'           => 50000,
        ], null, $today);

        $this->expectException(RuntimeException::class);
        TransaksiService::update($this->pdo, $s2['uid'], $created['id'], [
            'buku_tabungan_id'  => $s2['buku1'],
            'kategori_id'       => $s2['katId'],
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Dibajak B',
            'nominal'           => 50000,
        ], null, $today);
    }

    public function testScenario53DateOutsideCurrentMonthRejected(): void
    {
        $s = $this->seedData('t53@example.com');
        $today = new DateTimeImmutable('2026-12-15');

        $this->expectException(InvalidArgumentException::class);
        TransaksiService::create($this->pdo, $s['uid'], [
            'buku_tabungan_id'  => $s['buku1'],
            'kategori_id'       => $s['katId'],
            'tanggal_transaksi' => '2026-11-30',
            'keterangan'        => 'Bulan Tutup',
            'nominal'           => 50000,
        ], null, $today);
    }
}
