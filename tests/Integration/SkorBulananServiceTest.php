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

    public function testScenarioJ1AndJ2AndJ6SnapshotsCreatedFromFirstTransactionForMissedMonths(): void
    {
        // User punya buku sejak Okt 2026 dan transaksi tercatat pada Nov 2026 & Jan 2027 (Okt & Des kosong).
        // Saat login di Feb 2027, snapshot otomatis dibuat untuk 2026-11 & 2027-01 (tanpa batas 2026-12),
        // sedangkan bulan tanpa transaksi (2026-10, 2026-12) dan bulan berjalan (2027-02) tidak dibuat.
        $uid = $this->createUser('j126@example.com', '2026-10-01 08:00:00');
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 5000000, 4800000, '2026-10-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Makanan', 'kustom')")->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, '2026-11-12', 'Belanja Nov', 100000), (?, ?, ?, '2027-01-15', 'Belanja Jan', 100000)")
            ->execute([$uid, $bukuId, $katId, $uid, $bukuId, $katId]);

        BudgetPeriodService::ensureForUser($this->pdo, $uid, new DateTimeImmutable('2027-02-10'));

        $this->assertNull(SkorBulananService::get($this->pdo, $uid, '2026-10'));
        $snapNov = SkorBulananService::get($this->pdo, $uid, '2026-11');
        $this->assertNotNull($snapNov);
        $this->assertNotNull($snapNov['score']);
        $this->assertNull(SkorBulananService::get($this->pdo, $uid, '2026-12'));
        $snapJan = SkorBulananService::get($this->pdo, $uid, '2027-01');
        $this->assertNotNull($snapJan);
        $this->assertNotNull($snapJan['score']);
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

    public function testScenarioJ5AndJ7NoTransactionsSkipsAndInsertIgnoreDoesNotOverwrite(): void
    {
        // User tanpa transaksi pada 2026-12 -> tidak membuat baris snapshot otomatis
        $uid = $this->createUser('j57@example.com', '2026-12-01 08:00:00');
        SkorBulananService::ensureSnapshots($this->pdo, $uid, new DateTimeImmutable('2027-01-05'));
        $this->assertNull(SkorBulananService::get($this->pdo, $uid, '2026-12'));

        // Jika baris snapshot sudah pernah dibekukan (misalnya skor NULL manual), ensureSnapshots tidak menimpanya
        $this->pdo->prepare("INSERT INTO tb_skor_bulanan (user_id, periode, skor, status, keyakinan, rincian) VALUES (?, '2026-12', NULL, 'Belum ada data', NULL, NULL)")
            ->execute([$uid]);
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Baru', 3000000, 2900000, '2026-12-10 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Kat', 'kustom')")->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, '2026-12-12', 'Belanja', 100000)")
            ->execute([$uid, $bukuId, $katId]);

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
