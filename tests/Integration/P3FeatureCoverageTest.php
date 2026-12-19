<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Domain\KalenderFormat;
use App\Services\AdminRoleService;
use App\Services\AnggaranService;
use App\Services\AuthService;
use App\Services\BudgetPeriodService;
use App\Services\BukuTabunganService;
use App\Services\DailyExpenseService;
use App\Services\FinancialHealthService;
use App\Services\SkorBulananService;
use App\Services\TingkatService;
use App\Services\TransaksiService;


final class P3FeatureCoverageTest extends TestCase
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

    // --- KELOMPOK M5..M8: Tingkat opsional (NULL -> Tersier) ---
    public function testScenarioM5ToM8NullableTierAndScoreImpact(): void
    {
        $uid = AuthService::register($this->pdo, [
            'name'     => 'Tier User',
            'email'    => 'm58@example.com',
            'password' => 'Passw0rd!',
        ]);
        $book = BukuTabunganService::create($this->pdo, $uid, 'Utama', 3000000.0, 'm58@example.com');
        $katId = (int) $this->pdo->query("SELECT id FROM tb_kategori WHERE user_id = {$uid} LIMIT 1")->fetchColumn();
        $today = new DateTimeImmutable('2026-12-15');

        // M5: Membuat anggaran tanpa tingkat -> tingkat_id tetap NULL & otomatis Tersier
        $ang = AnggaranService::create($this->pdo, $uid, $book['id'], 'Hobi', 1000000.0, null, 'm58@example.com', $today);
        $this->assertNull($ang['tingkat_id']);
        $this->assertTrue($ang['tingkat_otomatis']);
        $this->assertSame('Tersier', $ang['nama_tingkat']);

        $rawTid = $this->pdo->query("SELECT tingkat_id FROM tb_anggaran WHERE id = {$ang['id']}")->fetchColumn();
        $this->assertNull($rawTid);

        // Tambah anggaran Primer yang patuh penuh + transaksi penuh di 'Hobi' (over 150%)
        $tiers = TingkatService::list($this->pdo, $uid);
        $primerId = $tiers[0]['id'];
        AnggaranService::create($this->pdo, $uid, $book['id'], 'Pokok', 1000000.0, $primerId, null, $today);

        TransaksiService::create($this->pdo, $uid, [
            'buku_tabungan_id'  => $book['id'],
            'anggaran_id'       => $ang['id'],
            'kategori_id'       => $katId,
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Hobi Boros',
            'nominal'           => 1500000,
        ], null, $today);

        $beforeScore = FinancialHealthService::forUser($this->pdo, $uid, $today)['indicators']['anggaran']['score'];

        // M6: Mengganti tingkat anggaran NULL -> Primer (bobot 3) menurunkan S2 karena penalti berbobot lebih besar
        $updated = AnggaranService::update($this->pdo, $uid, $ang['id'], 'Hobi', 1000000.0, $primerId, null, $today);
        $this->assertSame($primerId, $updated['tingkat_id']);
        $this->assertFalse($updated['tingkat_otomatis']);

        $afterScore = FinancialHealthService::forUser($this->pdo, $uid, $today)['indicators']['anggaran']['score'];
        $this->assertLessThan($beforeScore, $afterScore);

        // M7: Limit dasar melebihi saldo buku ditolak
        $this->expectException(InvalidArgumentException::class);
        AnggaranService::create($this->pdo, $uid, $book['id'], 'Kelebihan', 9000000.0, null, null, $today);
    }

    // --- KELOMPOK N1..N9: Edit Buku Tabungan ---
    public function testScenarioN1ToN9BukuTabunganUpdate(): void
    {
        $uid1 = AuthService::register($this->pdo, ['name' => 'Book Owner', 'email' => 'n19a@example.com', 'password' => 'Passw0rd!']);
        $uid2 = AuthService::register($this->pdo, ['name' => 'Other', 'email' => 'n19b@example.com', 'password' => 'Passw0rd!']);

        $this->pdo->prepare("UPDATE tb_user SET created_at = '2026-11-01 08:00:00' WHERE id = ?")->execute([$uid1]);
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Dompet', 1000000, 1000000, '2026-12-01 08:00:00')")
            ->execute([$uid1]);
        $bookId = (int) $this->pdo->lastInsertId();
        $katId = (int) $this->pdo->query("SELECT id FROM tb_kategori WHERE user_id = {$uid1} LIMIT 1")->fetchColumn();

        // Pakai 600rb => saldo_saat_ini = 400rb
        TransaksiService::create($this->pdo, $uid1, [
            'buku_tabungan_id'  => $bookId,
            'kategori_id'       => $katId,
            'tanggal_transaksi' => '2026-12-10',
            'keterangan'        => 'Belanja',
            'nominal'           => 600000,
        ], 'n19a@example.com', new DateTimeImmutable('2026-12-15'));

        // Pastikan snapshot 2026-12 terbuat saat masuk Jan 2027
        BudgetPeriodService::ensureForUser($this->pdo, $uid1, new DateTimeImmutable('2027-01-05'));
        $snapDesBefore = SkorBulananService::get($this->pdo, $uid1, '2026-12');

        // N1 & N2: Edit nama dan saldo awal naik (1jt -> 1,5jt) => saldo_saat_ini = 900rb
        $up1 = BukuTabunganService::update($this->pdo, $uid1, $bookId, 'Dompet Utama', 1500000.0, 'n19a@example.com');
        $this->assertSame('Dompet Utama', $up1['nama_buku']);
        $this->assertEqualsWithDelta(900000.0, $up1['saldo_saat_ini'], 0.01);

        // N8: Snapshot bulan lalu tetap beku tidak berubah setelah edit buku
        $snapDesAfter = SkorBulananService::get($this->pdo, $uid1, '2026-12');
        $this->assertSame($snapDesBefore['score'], $snapDesAfter['score']);

        // N7: Edit tercatat di log
        $logCount = (int) $this->pdo->query("SELECT COUNT(*) FROM tb_system_logs WHERE actor = 'n19a@example.com' AND action LIKE '%Dompet%'")->fetchColumn();
        $this->assertGreaterThanOrEqual(1, $logCount);

        // N9: Buat anggaran limit 800rb lalu turunkan saldo awal ke 700rb (saldo_saat_ini = 100rb < 800rb => N3 + N9 peringatan)
        AnggaranService::create($this->pdo, $uid1, $bookId, 'Makan', 800000.0, null, null, new DateTimeImmutable('2027-01-05'));
        $up2 = BukuTabunganService::update($this->pdo, $uid1, $bookId, 'Dompet Utama', 700000.0, 'n19a@example.com');
        $this->assertEqualsWithDelta(100000.0, $up2['saldo_saat_ini'], 0.01);
        $this->assertNotNull($up2['peringatan']);

        // N4: Saldo baru negatif (saldo awal 500rb saat terpakai 600rb => -100rb) ditolak tanpa mengubah data
        $negRejected = false;
        try {
            BukuTabunganService::update($this->pdo, $uid1, $bookId, 'Gagal Negatif', 500000.0, 'n19a@example.com');
        } catch (InvalidArgumentException $e) {
            $negRejected = true;
        }
        $this->assertTrue($negRejected);
        $curSaldo = (float) $this->pdo->query("SELECT saldo_saat_ini FROM tb_buku_tabungan WHERE id = {$bookId}")->fetchColumn();
        $this->assertEqualsWithDelta(100000.0, $curSaldo, 0.01);

        // N5: Buku milik user lain ditolak
        $otherRejected = false;
        try {
            BukuTabunganService::update($this->pdo, $uid2, $bookId, 'Bajakan', 900000.0);
        } catch (RuntimeException $e) {
            $otherRejected = true;
        }
        $this->assertTrue($otherRejected);

        // N6: Rollback penuh saat hook gagal di tengah proses
        $hookFailed = false;
        try {
            BukuTabunganService::update($this->pdo, $uid1, $bookId, 'Rollback Nama', 2000000.0, null, static function () {
                throw new RuntimeException('Simulasi gagal tengah proses');
            });
        } catch (RuntimeException $e) {
            $hookFailed = true;
        }
        $this->assertTrue($hookFailed);
        $rowAfter = $this->pdo->query("SELECT nama_buku, saldo_awal FROM tb_buku_tabungan WHERE id = {$bookId}")->fetch();
        $this->assertSame('Dompet Utama', $rowAfter['nama_buku']);
        $this->assertEqualsWithDelta(700000.0, (float) $rowAfter['saldo_awal'], 0.01);
    }

    // --- KELOMPOK O1..O12: Kalender & Pencarian ---
    public function testScenarioO1ToO12KalenderFormatAndDailyExpenseService(): void
    {
        // O1: labelK exact checks
        $this->assertSame('', KalenderFormat::labelK(0));
        $this->assertSame('<1k', KalenderFormat::labelK(999));
        $this->assertSame('1k', KalenderFormat::labelK(1000));
        $this->assertSame('1k', KalenderFormat::labelK(1499));
        $this->assertSame('2k', KalenderFormat::labelK(1500));
        $this->assertSame('32k', KalenderFormat::labelK(32000));
        $this->assertSame('1.200k', KalenderFormat::labelK(1200000));

        // O2: level 0..4
        $this->assertSame(0, KalenderFormat::level(0, 100000));
        $this->assertSame(1, KalenderFormat::level(10000, 100000));
        $this->assertSame(2, KalenderFormat::level(50000, 100000));
        $this->assertSame(4, KalenderFormat::level(100000, 100000));

        // Seed 2 user untuk O3..O12
        $u1 = AuthService::register($this->pdo, ['name' => 'Cal 1', 'email' => 'o1@example.com', 'password' => 'Passw0rd!']);
        $u2 = AuthService::register($this->pdo, ['name' => 'Cal 2', 'email' => 'o2@example.com', 'password' => 'Passw0rd!']);
        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Buku', 5000000, 5000000, '2024-01-01 08:00:00')")->execute([$u1]);
        $b1 = (int) $this->pdo->lastInsertId();
        $kat1 = (int) $this->pdo->query("SELECT id FROM tb_kategori WHERE user_id = {$u1} LIMIT 1")->fetchColumn();

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Buku2', 5000000, 5000000, '2024-01-01 08:00:00')")->execute([$u2]);
        $b2 = (int) $this->pdo->lastInsertId();
        $kat2 = (int) $this->pdo->query("SELECT id FROM tb_kategori WHERE user_id = {$u2} LIMIT 1")->fetchColumn();

        $today = new DateTimeImmutable('2026-12-15');
        // O4: Feb kabisat 2024 (29 hari) & Feb biasa 2025 (28 hari)
        $febLeap = DailyExpenseService::month($this->pdo, $u1, '2024-02', $today);
        $this->assertSame(29, $febLeap['hari_dalam_bulan']);
        $this->assertFalse($febLeap['skor_bulan']['tersedia']);
        $this->assertSame('sebelum_fitur', $febLeap['skor_bulan']['alasan']);
        $febNormal = DailyExpenseService::month($this->pdo, $u1, '2025-02', $today);
        $this->assertSame(28, $febNormal['hari_dalam_bulan']);

        // Tambah transaksi di 2026-12-01, 2026-12-05 (2x dengan karakter % & _ dan struk), & user lain
        $trx1 = TransaksiService::create($this->pdo, $u1, [
            'buku_tabungan_id'  => $b1,
            'kategori_id'       => $kat1,
            'tanggal_transaksi' => '2026-12-01',
            'keterangan'        => 'Diskon 50%_promo',
            'nominal'           => 32000,
            'bukti_pengeluaran' => 'uploads/receipts/demo.png',
        ], null, $today);
        TransaksiService::create($this->pdo, $u1, [
            'buku_tabungan_id'  => $b1,
            'kategori_id'       => $kat1,
            'tanggal_transaksi' => '2026-12-05',
            'keterangan'        => 'Beli Biasa',
            'nominal'           => 68000,
        ], null, $today);
        TransaksiService::create($this->pdo, $u2, [
            'buku_tabungan_id'  => $b2,
            'kategori_id'       => $kat2,
            'tanggal_transaksi' => '2026-12-05',
            'keterangan'        => 'Milik User 2 50%_promo',
            'nominal'           => 99000,
        ], null, $today);

        // O3, O6, O8, O11, O12 pada bulan berjalan
        $calCur = DailyExpenseService::month($this->pdo, $u1, '2026-12', $today);
        $this->assertNull($calCur['skor_bulan']);
        $this->assertCount(2, $calCur['hari']);
        $this->assertCount(2, $calCur['transaksi']); // O11: user 2 tidak ikut
        $this->assertTrue($calCur['transaksi'][0]['ada_struk']);
        $this->assertArrayNotHasKey('bukti_pengeluaran', $calCur['transaksi'][0]);
        $this->assertSame('32k', $calCur['hari'][0]['label_k']);
        $this->assertSame(4, $calCur['hari'][1]['level']);
        $this->assertEqualsWithDelta(100000.0, $calCur['ringkasan']['total_bulan'], 0.01);
        $this->assertSame((int) round(100000 / 15), $calCur['ringkasan']['rata_rata_harian']); // O12: 15 hari berjalan

        // O8: Skor bulan lampau terisi jika snapshot ada (masuk Jan 2027)
        BudgetPeriodService::ensureForUser($this->pdo, $u1, new DateTimeImmutable('2027-01-05'));
        $calPast = DailyExpenseService::month($this->pdo, $u1, '2026-12', new DateTimeImmutable('2027-01-05'));
        $this->assertTrue($calPast['skor_bulan']['tersedia']);
        $this->assertIsInt($calPast['skor_bulan']['skor']);
        $this->assertSame((int) round(100000 / 31), $calPast['ringkasan']['rata_rata_harian']); // bulan lampau: 31 hari penuh

        // O7: receipt hanya untuk milik user
        $this->assertSame('uploads/receipts/demo.png', DailyExpenseService::receipt($this->pdo, $u1, $trx1['id']));
        $receiptDenied = false;
        try {
            DailyExpenseService::receipt($this->pdo, $u2, $trx1['id']);
        } catch (RuntimeException $e) {
            $receiptDenied = true;
        }
        $this->assertTrue($receiptDenied);

        // O10: search escape % dan _ serta isolasi user
        $searchHits = DailyExpenseService::search($this->pdo, $u1, '50%_');
        $this->assertCount(1, $searchHits);
        $this->assertSame('Diskon 50%_promo', $searchHits[0]['keterangan']);

        // O9: bulan masa depan ditolak
        $this->expectException(InvalidArgumentException::class);
        DailyExpenseService::month($this->pdo, $u1, '2027-01', $today);
    }

    // --- KELOMPOK P1..P9 & Q1..Q3: Super Admin & Konsistensi ---
    public function testScenarioP1ToP9AndQ3SuperAdminPromoteAndGuard(): void
    {
        $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role, is_super_admin) VALUES ('Super', 'superp1@example.com', 'h', 'admin', 1)")->execute();
        $superId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role, is_super_admin) VALUES ('Admin Biasa', 'regadmin@example.com', 'h', 'admin', 0)")->execute();
        $regAdminId = (int) $this->pdo->lastInsertId();
        $userId = AuthService::register($this->pdo, ['name' => 'Target User', 'email' => 'targetp@example.com', 'password' => 'Passw0rd!']);
        $otherUserId = AuthService::register($this->pdo, ['name' => 'Biasa', 'email' => 'biasap@example.com', 'password' => 'Passw0rd!']);

        // P2: Admin biasa ditolak mengangkat
        $rP2 = false;
        try { AdminRoleService::promote($this->pdo, $regAdminId, $userId); } catch (RuntimeException $e) { $rP2 = true; }
        $this->assertTrue($rP2);

        // P3: User biasa ditolak mengangkat
        $rP3 = false;
        try { AdminRoleService::promote($this->pdo, $otherUserId, $userId); } catch (RuntimeException $e) { $rP3 = true; }
        $this->assertTrue($rP3);

        // P6: Mengangkat diri sendiri ditolak
        $rP6 = false;
        try { AdminRoleService::promote($this->pdo, $superId, $superId); } catch (InvalidArgumentException $e) { $rP6 = true; }
        $this->assertTrue($rP6);

        // P5: Target tidak ada ditolak
        $rP5 = false;
        try { AdminRoleService::promote($this->pdo, $superId, 9999999); } catch (RuntimeException $e) { $rP5 = true; }
        $this->assertTrue($rP5);

        // P1 & P7: Super admin mengangkat user -> role = admin dan tercatat di log
        $res = AdminRoleService::promote($this->pdo, $superId, $userId);
        $this->assertSame('admin', $res['role']);
        $dbRole = $this->pdo->query("SELECT role FROM tb_user WHERE id = {$userId}")->fetchColumn();
        $this->assertSame('admin', $dbRole);
        $logCnt = (int) $this->pdo->query("SELECT COUNT(*) FROM tb_system_logs WHERE action LIKE '%mengangkat Target User menjadi admin%'")->fetchColumn();
        $this->assertSame(1, $logCnt);

        // P4: Target sudah admin ditolak
        $rP4 = false;
        try { AdminRoleService::promote($this->pdo, $superId, $userId); } catch (InvalidArgumentException $e) { $rP4 = true; }
        $this->assertTrue($rP4);

        // P8: Guard admin membaca role langsung dari DB (ketika role di-reset ke user di DB, requireAdminFromDb menolak)
        $this->pdo->prepare("UPDATE tb_user SET role = 'user' WHERE id = ?")->execute([$otherUserId]);
        $rP8 = false;
        try { AdminRoleService::requireAdminFromDb($this->pdo, $otherUserId); } catch (RuntimeException $e) { $rP8 = true; }
        $this->assertTrue($rP8);
        $verifiedAdmin = AdminRoleService::requireAdminFromDb($this->pdo, $superId);
        $this->assertSame(1, (int) $verifiedAdmin['is_super_admin']);

        // P9: Super admin terakhir tidak bisa menghapus akunnya
        // (Hapus sementara super admin lain dari seed agar tersisa 1 super admin di dalam transaksi ini)
        $this->pdo->prepare("UPDATE tb_user SET is_super_admin = 0 WHERE id != ?")->execute([$superId]);
        $rP9 = false;
        try { AuthService::deleteAccount($this->pdo, $superId, 'superp1@example.com'); } catch (InvalidArgumentException $e) { $rP9 = true; }
        $this->assertTrue($rP9);

        // Q3: Hapus akun user biasa dengan snapshot di tb_skor_bulanan berjalan bersih tanpa error
        SkorBulananService::ensureSnapshots($this->pdo, $otherUserId, new DateTimeImmutable('2027-01-05'));
        AuthService::deleteAccount($this->pdo, $otherUserId, 'biasap@example.com');
        $cntUser = (int) $this->pdo->query("SELECT COUNT(*) FROM tb_user WHERE id = {$otherUserId}")->fetchColumn();
        $cntSnap = (int) $this->pdo->query("SELECT COUNT(*) FROM tb_skor_bulanan WHERE user_id = {$otherUserId}")->fetchColumn();
        $this->assertSame(0, $cntUser);
        $this->assertSame(0, $cntSnap);
    }
}
