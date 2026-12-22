<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Services\AnggaranService;
use App\Services\BudgetPeriodService;
use App\Services\TingkatService;
use App\Services\TransaksiService;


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

    public function testScenarioL7ToL12DateValidationsAndPastMonthCrud(): void
    {
        $uid = $this->createUserWithBookCreatedAt('tl712@example.com', '2026-10-01 08:00:00', 2000000.0);
        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Umum', 'kustom')")->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        // Buku A dari Okt, anggaran Makan baru dibuat Des 2026 (periode_pertama = '2026-12')
        $bukuA = (int) $this->pdo->query("SELECT id FROM tb_buku_tabungan WHERE user_id = {$uid} LIMIT 1")->fetchColumn();
        $ang = AnggaranService::create($this->pdo, $uid, $bukuA, 'Makan', 500000.0, null, null, new DateTimeImmutable('2026-12-01'));
        $today = new DateTimeImmutable('2026-12-15');

        // L7: Tanggal masa depan ditolak
        $futureRejected = false;
        try {
            TransaksiService::create($this->pdo, $uid, [
                'buku_tabungan_id'  => $bukuA,
                'kategori_id'       => $katId,
                'tanggal_transaksi' => '2026-12-16',
                'keterangan'        => 'Besok',
                'nominal'           => 50000,
            ], null, $today);
        } catch (InvalidArgumentException $e) {
            $futureRejected = true;
        }
        $this->assertTrue($futureRejected);

        // L8a: Pengeluaran sebelum bulan pembuatan buku (Sep < Okt) DIIZINKAN untuk pencatatan data lampau,
        // sedangkan Pemasukan sebelum bulan pembuatan buku tetap DITOLAK.
        $beforeBookExp = TransaksiService::create($this->pdo, $uid, [
            'buku_tabungan_id'  => $bukuA,
            'kategori_id'       => $katId,
            'tanggal_transaksi' => '2026-09-30',
            'keterangan'        => 'Pengeluaran Lampau Sebelum Buku',
            'nominal'           => 50000,
        ], null, $today);
        $this->assertEqualsWithDelta(1950000.0, $this->getBookBalance($bukuA), 0.01);
        TransaksiService::delete($this->pdo, $uid, (int) $beforeBookExp['id'], null, $today);
        $this->assertEqualsWithDelta(2000000.0, $this->getBookBalance($bukuA), 0.01);

        $incomeBeforeBookRejected = false;
        try {
            \App\Services\PemasukanService::batchAdd(
                $this->pdo,
                $uid,
                [['buku_tabungan_id' => $bukuA, 'nominal' => 50000]],
                '2026-09-30',
                'manual',
                'sekali',
                'Pemasukan Sebelum Buku',
                null,
                $today
            );
        } catch (InvalidArgumentException $e) {
            $incomeBeforeBookRejected = true;
        }
        $this->assertTrue($incomeBeforeBookRejected);

        // L8b: Anggaran dibuat di Desember -> transaksi pada tanggal lebih awal di bulan/tahun yang SAMA (2026-12-01) DIIZINKAN
        $angMid = AnggaranService::create($this->pdo, $uid, $bukuA, 'Anggaran Pertengahan Des', 200000.0, null, null, new DateTimeImmutable('2026-12-10'));
        $sameMonthEarlyTrx = TransaksiService::create($this->pdo, $uid, [
            'buku_tabungan_id'  => $bukuA,
            'anggaran_id'       => $angMid['id'],
            'kategori_id'       => $katId,
            'tanggal_transaksi' => '2026-12-01',
            'keterangan'        => 'Awal Bulan Sama',
            'nominal'           => 25000,
        ], null, $today);
        $this->assertGreaterThan(0, (int) $sameMonthEarlyTrx['id']);
        TransaksiService::delete($this->pdo, $uid, (int) $sameMonthEarlyTrx['id'], null, $today);

        // L9: Anggaran tanpa periode pada bulan transaksi (Nov < Des) ditolak
        $noPeriodRejected = false;
        try {
            TransaksiService::create($this->pdo, $uid, [
                'buku_tabungan_id'  => $bukuA,
                'anggaran_id'       => $ang['id'],
                'kategori_id'       => $katId,
                'tanggal_transaksi' => '2026-11-15',
                'keterangan'        => 'Nov Pakai Anggaran Des',
                'nominal'           => 50000,
            ], null, $today);
        } catch (InvalidArgumentException $e) {
            $noPeriodRejected = str_contains($e->getMessage(), "Pilih 'Bebas'");
        }
        $this->assertTrue($noPeriodRejected);

        // L10: Tambah & ubah transaksi di bulan lampau (Nov) diterima sebagai Bebas, saldo benar
        $pastTrx = TransaksiService::create($this->pdo, $uid, [
            'buku_tabungan_id'  => $bukuA,
            'kategori_id'       => $katId,
            'tanggal_transaksi' => '2026-11-20',
            'keterangan'        => 'Makan Nov',
            'nominal'           => 100000,
        ], null, $today);
        $this->assertEqualsWithDelta(1900000.0, $this->getBookBalance($bukuA), 0.01);

        TransaksiService::update($this->pdo, $uid, $pastTrx['id'], [
            'buku_tabungan_id'  => $bukuA,
            'kategori_id'       => $katId,
            'tanggal_transaksi' => '2026-11-21',
            'keterangan'        => 'Makan Nov Revisi',
            'nominal'           => 150000,
        ], null, $today);
        $this->assertEqualsWithDelta(1850000.0, $this->getBookBalance($bukuA), 0.01);

        // L11: Pindah tanggal transaksi dari Nov ke Des (kini boleh memakai anggaran Des)
        TransaksiService::update($this->pdo, $uid, $pastTrx['id'], [
            'buku_tabungan_id'  => $bukuA,
            'anggaran_id'       => $ang['id'],
            'kategori_id'       => $katId,
            'tanggal_transaksi' => '2026-12-05',
            'keterangan'        => 'Pindah ke Des',
            'nominal'           => 150000,
        ], null, $today);
        $stmtTgl = $this->pdo->prepare("SELECT tanggal_transaksi, anggaran_id FROM tb_transaksi WHERE id = ?");
        $stmtTgl->execute([$pastTrx['id']]);
        $moved = $stmtTgl->fetch();
        $this->assertSame('2026-12-05', $moved['tanggal_transaksi']);
        $this->assertSame((string) $ang['id'], (string) $moved['anggaran_id']);

        // Pindah kembali ke Nov (Bebas) lalu L12: hapus transaksi bulan lampau mengembalikan saldo
        TransaksiService::update($this->pdo, $uid, $pastTrx['id'], [
            'buku_tabungan_id'  => $bukuA,
            'kategori_id'       => $katId,
            'tanggal_transaksi' => '2026-11-22',
            'keterangan'        => 'Balik Nov',
            'nominal'           => 150000,
        ], null, $today);
        TransaksiService::delete($this->pdo, $uid, $pastTrx['id'], null, $today);
        $this->assertEqualsWithDelta(2000000.0, $this->getBookBalance($bukuA), 0.01);
    }

    private function createUserWithBookCreatedAt(string $email, string $createdAt, float $saldo): int
    {
        $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role, created_at) VALUES ('Trx L', ?, 'hash', 'user', ?)")
            ->execute([$email, $createdAt]);
        $uid = (int) $this->pdo->lastInsertId();
        TingkatService::seedDefaults($this->pdo, $uid);
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', ?, ?, ?)")
            ->execute([$uid, $saldo, $saldo, $createdAt]);
        return $uid;
    }
}
