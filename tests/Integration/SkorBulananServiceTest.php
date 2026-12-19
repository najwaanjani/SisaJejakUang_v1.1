<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Services\BudgetPeriodService;
use App\Services\FinancialHealthService;
use App\Services\SkorBulananService;
use App\Services\TingkatService;


final class SkorBulananServiceTest extends TestCase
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

    private function createUser(string $email, string $createdAt = '2026-11-01 08:00:00'): int
    {
        $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role, created_at) VALUES ('Snapshot User', ?, 'hash', 'user', ?)")
            ->execute([$email, $createdAt]);
        $uid = (int) $this->pdo->lastInsertId();
        TingkatService::seedDefaults($this->pdo, $uid);
        return $uid;
    }

    public function testScenarioJ1AndJ2AndJ6SnapshotsCreatedFromFeatureStartForMissedMonths(): void
    {
        // User punya buku sejak Nov 2026; FITUR_SKOR_BULANAN_MULAI = '2026-12'.
        // Saat login di Feb 2027, snapshot dibuat untuk 2026-12 dan 2027-01, namun TIDAK untuk 2026-11 (J6).
        $uid = $this->createUser('j126@example.com', '2026-11-01 08:00:00');
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 5000000, 5000000, '2026-11-01 08:00:00')")
            ->execute([$uid]);

        BudgetPeriodService::ensureForUser($this->pdo, $uid, new DateTimeImmutable('2027-02-10'));

        $this->assertNull(SkorBulananService::get($this->pdo, $uid, '2026-11'));
        $this->assertNotNull(SkorBulananService::get($this->pdo, $uid, '2026-12'));
        $this->assertNotNull(SkorBulananService::get($this->pdo, $uid, '2027-01'));
        $this->assertNull(SkorBulananService::get($this->pdo, $uid, '2027-02'));
    }

    public function testScenarioJ3AndJ4AndJ8RevisingLastMonthDoesNotChangeSnapshotOrCurrentPeriod(): void
    {
        $uid = $this->createUser('j348@example.com', '2026-12-01 08:00:00');
        $tiers = TingkatService::list($this->pdo, $uid);
        $primerId = $tiers[0]['id'];

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 4000000, 3200000, '2026-12-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Makanan', 'kustom')")->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, 'Makan', 1000000, ?, '2026-12-01 08:00:00')")
            ->execute([$bukuId, $primerId]);
        $anggaranId = (int) $this->pdo->lastInsertId();
        BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $anggaranId, 1000000.0, new DateTimeImmutable('2026-12-01'));

        $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, ?, '2026-12-20', 'Makan Des', 800000)")
            ->execute([$uid, $bukuId, $anggaranId, $katId]);

        // Masuk Januari 2027 -> snapshot 2026-12 dan periode 2027-01 terbuat
        BudgetPeriodService::ensureForUser($this->pdo, $uid, new DateTimeImmutable('2027-01-05'));

        $snapBefore = SkorBulananService::get($this->pdo, $uid, '2026-12');
        $this->assertNotNull($snapBefore);
        $this->assertNotNull($snapBefore['score']);

        $periodBefore = $this->pdo->prepare("SELECT bawa_sisa, limit_efektif FROM tb_periode_anggaran WHERE anggaran_id = ? AND periode = '2027-01'");
        $periodBefore->execute([$anggaranId]);
        $pBefore = $periodBefore->fetch();

        // Revisi data Desember (tambah transaksi 700rb di Desember) lalu panggil ensureForUser lagi
        $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, ?, '2026-12-28', 'Revisi Des', 700000)")
            ->execute([$uid, $bukuId, $anggaranId, $katId]);
        BudgetPeriodService::ensureForUser($this->pdo, $uid, new DateTimeImmutable('2027-01-12'));

        $snapAfter = SkorBulananService::get($this->pdo, $uid, '2026-12');
        $this->assertSame($snapBefore['score'], $snapAfter['score']);
        $this->assertSame($snapBefore['status'], $snapAfter['status']);

        $periodBefore->execute([$anggaranId]);
        $pAfter = $periodBefore->fetch();
        $this->assertSame($pBefore['bawa_sisa'], $pAfter['bawa_sisa']);
        $this->assertSame($pBefore['limit_efektif'], $pAfter['limit_efektif']);
    }

    public function testScenarioJ5AndJ7EmptyMonthSavesNullAndInsertIgnoreDoesNotOverwrite(): void
    {
        // User tanpa buku pada 2026-12 -> snapshot 2026-12 tersimpan skor NULL, status 'Belum ada data'
        $uid = $this->createUser('j57@example.com', '2026-12-01 08:00:00');
        SkorBulananService::ensureSnapshots($this->pdo, $uid, new DateTimeImmutable('2027-01-05'));

        $snap = SkorBulananService::get($this->pdo, $uid, '2026-12');
        $this->assertNotNull($snap);
        $this->assertNull($snap['score']);
        $this->assertSame('Belum ada data', $snap['status']);

        // Tambah buku seolah-olah dibuat di Desember dan panggil ensureSnapshots lagi -> nilai lama tidak tertimpa
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Baru', 3000000, 3000000, '2026-12-10 08:00:00')")
            ->execute([$uid]);
        SkorBulananService::ensureSnapshots($this->pdo, $uid, new DateTimeImmutable('2027-01-10'));

        $snap2 = SkorBulananService::get($this->pdo, $uid, '2026-12');
        $this->assertNull($snap2['score']);
        $this->assertSame('Belum ada data', $snap2['status']);
    }

    public function testScenarioD5AndE6NullTierBudgetUsesFallbackTersier(): void
    {
        $uid = $this->createUser('d5e6@example.com', '2026-12-01 08:00:00');
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 2000000, 1000000, '2026-12-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Kat', 'kustom')")->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        // Anggaran dengan tingkat_id = NULL => dibaca sebagai Tersier di bobot S2 dan komposisi S3
        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES (?, 'Tanpa Tingkat', 1000000, NULL, '2026-12-01 08:00:00')")
            ->execute([$bukuId]);
        $aid = (int) $this->pdo->lastInsertId();
        BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $aid, 1000000.0, new DateTimeImmutable('2026-12-01'));

        $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, ?, '2026-12-10', 'Belanja', 1000000)")
            ->execute([$uid, $bukuId, $aid, $katId]);

        $health = FinancialHealthService::forUser($this->pdo, $uid, new DateTimeImmutable('2026-12-15'));
        $this->assertSame('Tersier', $health['anggaran_detail'][0]['tingkat']);
        $this->assertSame(1, $health['anggaran_detail'][0]['bobot']);
        // 100% komposisi di Tersier (batas 20%) => S3 = 0
        $this->assertEqualsWithDelta(0.0, $health['indicators']['komposisi']['score'], 0.01);
    }
}
