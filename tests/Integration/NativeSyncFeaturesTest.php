<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class NativeSyncFeaturesTest extends TestCase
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

    /** @return array{uid:int,book1:int,book2:int,katId:int} */
    private function seedUserWithTwoBooks(string $email, string $createdAt = '2026-01-05 08:00:00'): array
    {
        $uid = AuthService::register($this->pdo, [
            'name' => 'Sync Tester',
            'email' => $email,
            'password' => 'Passw0rd!',
        ]);
        $this->pdo->prepare('UPDATE tb_user SET created_at = ? WHERE id = ?')->execute([$createdAt, $uid]);

        $stmtBook = $this->pdo->prepare('INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, ?, ?, ?, ?)');
        $stmtBook->execute([$uid, 'Dompet A', 1000000.0, 1000000.0, $createdAt]);
        $book1 = (int) $this->pdo->lastInsertId();
        $stmtBook->execute([$uid, 'Bank B', 2000000.0, 2000000.0, $createdAt]);
        $book2 = (int) $this->pdo->lastInsertId();

        $katId = (int) $this->pdo->query("SELECT id FROM tb_kategori WHERE user_id = {$uid} LIMIT 1")->fetchColumn();

        return compact('uid', 'book1', 'book2', 'katId');
    }

    public function testCsrfGuardTokenGenerationAndValidation(): void
    {
        $prevSession = $_SESSION ?? [];
        $prevServer = $_SERVER;

        try {
            $_SESSION = [];
            $token = CsrfGuard::token();
            $this->assertSame(64, strlen($token));
            $this->assertSame($token, CsrfGuard::token());

            $_SERVER['REQUEST_METHOD'] = 'GET';
            unset($_SERVER['HTTP_X_CSRF_TOKEN']);
            $this->assertTrue(CsrfGuard::isValid());

            $_SERVER['REQUEST_METHOD'] = 'POST';
            $this->assertFalse(CsrfGuard::isValid([]));

            $_SERVER['HTTP_X_CSRF_TOKEN'] = 'wrong-token';
            $this->assertFalse(CsrfGuard::isValid([]));

            $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
            $this->assertTrue(CsrfGuard::isValid([]));

            unset($_SERVER['HTTP_X_CSRF_TOKEN']);
            $this->assertTrue(CsrfGuard::isValid(['_token' => $token]));
        } finally {
            $_SESSION = $prevSession;
            $_SERVER = $prevServer;
        }
    }

    public function testPemasukanBatchAddAndIdempotentMonthlySchedule(): void
    {
        $s = $this->seedUserWithTwoBooks('inc_sync@example.com', '2026-01-05 08:00:00');

        // Batch 2 kolom: book1=500rb, book2=0 (dilewati)
        $res = PemasukanService::batchAdd(
            $this->pdo,
            $s['uid'],
            [
                ['buku_tabungan_id' => $s['book1'], 'nominal' => 500000],
                ['buku_tabungan_id' => $s['book2'], 'nominal' => 0],
            ],
            '2026-01-31',
            'otomatis',
            'bulanan',
            'Gaji Rutin',
            'inc_sync@example.com',
            new DateTimeImmutable('2026-01-31')
        );

        $this->assertSame(1, $res['added_count']);
        $this->assertEqualsWithDelta(500000.0, $res['total_nominal'], 0.01);

        $bal1 = (float) $this->pdo->query("SELECT saldo_saat_ini FROM tb_buku_tabungan WHERE id = {$s['book1']}")->fetchColumn();
        $bal2 = (float) $this->pdo->query("SELECT saldo_saat_ini FROM tb_buku_tabungan WHERE id = {$s['book2']}")->fetchColumn();
        $this->assertEqualsWithDelta(1500000.0, $bal1, 0.01);
        $this->assertEqualsWithDelta(2000000.0, $bal2, 0.01);

        // Masuk Maret 2026 -> otomatis materialisasi Februari (28 hari!) dan Maret (31 atau sampai 2026-03-15 -> tgl 31 belum lewat!)
        $gen = PemasukanService::ensureScheduledIncomes($this->pdo, $s['uid'], new DateTimeImmutable('2026-03-15'));
        $this->assertSame(1, $gen); // Hanya 2026-02-28 karena 2026-03-31 > 2026-03-15

        $bal1AfterFeb = (float) $this->pdo->query("SELECT saldo_saat_ini FROM tb_buku_tabungan WHERE id = {$s['book1']}")->fetchColumn();
        $this->assertEqualsWithDelta(2000000.0, $bal1AfterFeb, 0.01);

        // Idempotensi: panggil ulang di tanggal yang sama tidak menambah saldo lagi
        $genAgain = PemasukanService::ensureScheduledIncomes($this->pdo, $s['uid'], new DateTimeImmutable('2026-03-15'));
        $this->assertSame(0, $genAgain);

        // Masuk April 2026 -> Maret & April terbuat (total +2 kali)
        $genApr = PemasukanService::ensureScheduledIncomes($this->pdo, $s['uid'], new DateTimeImmutable('2026-04-30'));
        $this->assertSame(2, $genApr);
    }

    public function testExcelExportXlsxCsvAndDashboardUserMonthlyTrendAndScoreRecap(): void
    {
        $s = $this->seedUserWithTwoBooks('exp_sync@example.com', '2026-01-01 08:00:00');
        $today = new DateTimeImmutable('2026-02-15');

        PemasukanService::batchAdd(
            $this->pdo,
            $s['uid'],
            [['buku_tabungan_id' => $s['book1'], 'nominal' => 400000]],
            '2026-02-02',
            'manual',
            'sekali',
            'Bonus Proyek',
            'exp_sync@example.com',
            $today
        );

        TransaksiService::create($this->pdo, $s['uid'], [
            'buku_tabungan_id' => $s['book1'],
            'kategori_id' => $s['katId'],
            'tanggal_transaksi' => '2026-01-10',
            'keterangan' => 'Belanja Jan',
            'nominal' => 150000,
        ], 'exp_sync@example.com', $today);

        TransaksiService::create($this->pdo, $s['uid'], [
            'buku_tabungan_id' => $s['book1'],
            'kategori_id' => $s['katId'],
            'tanggal_transaksi' => '2026-02-10',
            'keterangan' => 'Belanja Feb',
            'nominal' => 250000,
        ], 'exp_sync@example.com', $today);

        // 1. User monthly daily trend
        $ov = DashboardService::userOverview($this->pdo, $s['uid'], $today);
        $this->assertSame('2026-02', $ov['monthly_daily_trend']['periode']);
        $this->assertSame(28, $ov['monthly_daily_trend']['days_in_month']);
        $this->assertCount(28, $ov['monthly_daily_trend']['items']);
        $this->assertEqualsWithDelta(250000.0, $ov['monthly_daily_trend']['items'][9]['amount'], 0.01);

        // 2. Score yearly recap ("Your Money Trail") & kalender bulan lampau
        $calJan = DailyExpenseService::month($this->pdo, $s['uid'], '2026-01', $today);
        $this->assertTrue($calJan['bulan_lampau']);
        $this->assertTrue($calJan['skor_bulan']['tersedia']);
        $this->assertIsInt($calJan['skor_bulan']['skor']);

        SkorBulananService::ensureSnapshots($this->pdo, $s['uid'], $today);
        $recap = SkorBulananService::yearlyRecap($this->pdo, $s['uid'], 2026);
        $this->assertSame(2026, $recap['year']);
        $this->assertCount(12, $recap['months']);
        $this->assertNotNull($recap['months'][0]['score']); // Jan
        $this->assertNull($recap['months'][1]['score']);    // Feb (bulan berjalan)
        $this->assertSame('Belum ada nilai', $recap['months'][1]['label']);

        // 3. BuildReportData + CSV + XLSX via OpenSpout
        $report = ExcelExportService::buildReportData($this->pdo, $s['uid'], '2026-02-01', '2026-02-15', $s['book1']);
        $this->assertCount(1, $report['books']);
        // book1 saldo awal 1jt - 150rb Jan = 850rb awal Feb
        $this->assertEqualsWithDelta(850000.0, $report['books'][0]['saldo_awal'], 0.01);
        $this->assertEqualsWithDelta(400000.0, $report['books'][0]['total_pemasukan'], 0.01);
        $this->assertEqualsWithDelta(250000.0, $report['books'][0]['total_pengeluaran'], 0.01);
        $this->assertEqualsWithDelta(1000000.0, $report['books'][0]['saldo_akhir'], 0.01);

        $csv = ExcelExportService::generateCsvContent($this->pdo, $s['uid'], '2026-02-01', '2026-02-15');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Bonus Proyek (Manual)', $csv);
        $this->assertStringContainsString('Belanja Feb', $csv);

        $xlsxPath = ExcelExportService::generateXlsxFile($this->pdo, $s['uid'], '2026-02-01', '2026-02-15', null, 'Sync Tester');
        try {
            $this->assertFileExists($xlsxPath);
            $bytes = file_get_contents($xlsxPath);
            $this->assertIsString($bytes);
            $this->assertGreaterThan(500, strlen($bytes));
            $this->assertStringStartsWith('PK', $bytes);
        } finally {
            @unlink($xlsxPath);
        }
    }
}
