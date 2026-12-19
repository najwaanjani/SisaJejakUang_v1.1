<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Services\AnggaranService;
use App\Services\BudgetPeriodService;
use App\Services\NotificationService;
use App\Services\TingkatService;
use App\Services\TransaksiService;


final class NotificationServiceTest extends TestCase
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

    /** @return array{uid:int,bukuId:int,anggaranId:int,katId:int} */
    private function seedBudget(string $email, float $limit = 1000000.0, string $periode = '2026-12'): array
    {
        $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role) VALUES ('Notif User', ?, 'hash', 'user')")
            ->execute([$email]);
        $uid = (int) $this->pdo->lastInsertId();
        TingkatService::seedDefaults($this->pdo, $uid);
        $sekunderId = TingkatService::getDefaultSekunderId($this->pdo, $uid);

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini) VALUES (?, 'Utama', 5000000, 5000000)")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id) VALUES (?, 'Makan', ?, ?)")
            ->execute([$bukuId, $limit, $sekunderId]);
        $anggaranId = (int) $this->pdo->lastInsertId();

        BudgetPeriodService::ensurePeriodOnCreate($this->pdo, $anggaranId, $limit, new DateTimeImmutable($periode . '-01'));

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Makanan', 'kustom')")
            ->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        return compact('uid', 'bukuId', 'anggaranId', 'katId');
    }

    private function addTrx(array $s, string $date, float $nominal): void
    {
        $this->pdo->prepare("INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal) VALUES (?, ?, ?, ?, ?, 'Tes', ?)")
            ->execute([$s['uid'], $s['bukuId'], $s['anggaranId'], $s['katId'], $date, $nominal]);
    }

    public function testScenario38Exceeding80PercentCreatesExactlyOneBudget80(): void
    {
        $s = $this->seedBudget('n38@example.com');
        $this->addTrx($s, '2026-12-20', 850000.0);
        $created = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], new DateTimeImmutable('2026-12-25'));

        $this->assertCount(1, $created);
        $this->assertSame('BUDGET_80', $created[0]['jenis']);
    }

    public function testScenario39SubsequentTransactionAfter80CreatesNoDuplicate(): void
    {
        $s = $this->seedBudget('n39@example.com');
        $today = new DateTimeImmutable('2026-12-25');
        $this->addTrx($s, '2026-12-20', 820000.0);
        $first = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], $today);
        $this->assertCount(1, $first);

        $this->addTrx($s, '2026-12-21', 50000.0);
        $second = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], $today);
        $this->assertCount(0, $second);
        $this->assertCount(1, NotificationService::list($this->pdo, $s['uid']));
    }

    public function testScenario40Exceeding100PercentCreatesExactlyOneBudget100(): void
    {
        $s = $this->seedBudget('n40@example.com');
        $today = new DateTimeImmutable('2026-12-25');
        $this->addTrx($s, '2026-12-20', 850000.0);
        NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], $today);

        $this->addTrx($s, '2026-12-22', 200000.0);
        $created = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], $today);
        $this->assertCount(1, $created);
        $this->assertSame('BUDGET_100', $created[0]['jenis']);

        // Tidak ada duplikat jika dievaluasi ulang
        $dup = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], $today);
        $this->assertCount(0, $dup);
    }

    public function testScenario41JumpFrom70To110CreatesOnlyBudget100(): void
    {
        $s = $this->seedBudget('n41@example.com');
        $today = new DateTimeImmutable('2026-12-25');
        $this->addTrx($s, '2026-12-24', 700000.0);
        $this->assertCount(0, NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], $today));

        $this->addTrx($s, '2026-12-25', 400000.0);
        $created = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], $today);
        $this->assertCount(1, $created);
        $this->assertSame('BUDGET_100', $created[0]['jenis']);

        $all = NotificationService::list($this->pdo, $s['uid']);
        $this->assertCount(1, $all);
        $this->assertSame('BUDGET_100', $all[0]['jenis']);
    }

    public function testScenario42NextMonthAllowsSameNotificationTypeAgain(): void
    {
        $s = $this->seedBudget('n42@example.com', 1000000.0, '2026-11');
        $this->addTrx($s, '2026-11-25', 850000.0);
        $nov = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], new DateTimeImmutable('2026-11-28'));
        $this->assertCount(1, $nov);
        $this->assertSame('2026-11', $nov[0]['periode']);

        BudgetPeriodService::ensureForUser($this->pdo, $s['uid'], new DateTimeImmutable('2026-12-25'));
        $this->addTrx($s, '2026-12-20', 950000.0);
        $dec = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], new DateTimeImmutable('2026-12-25'));
        $this->assertCount(1, $dec);
        $this->assertSame('BUDGET_80', $dec[0]['jenis']);
        $this->assertSame('2026-12', $dec[0]['periode']);
    }

    public function testScenario43WaspadaPaceCreatesOneBudgetWaspada(): void
    {
        // Hari 10 dari 31, limit 1.000.000, pakai 350.000 (u=0.35 < 0.8, proyeksi = 1.085.000 >= 1.0M dan < 1.2M)
        $s = $this->seedBudget('n43@example.com');
        $this->addTrx($s, '2026-12-08', 350000.0);
        $created = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], new DateTimeImmutable('2026-12-10'));
        $this->assertCount(1, $created);
        $this->assertSame('BUDGET_WASPADA', $created[0]['jenis']);
    }

    public function testScenario44KritisPaceCreatesOneBudgetKritis(): void
    {
        // Hari 10 dari 31, limit 1.000.000, pakai 450.000 (u=0.45 < 0.8, proyeksi = 1.395.000 >= 1.2M)
        $s = $this->seedBudget('n44@example.com');
        $this->addTrx($s, '2026-12-08', 450000.0);
        $created = NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], new DateTimeImmutable('2026-12-10'));
        $this->assertCount(1, $created);
        $this->assertSame('BUDGET_KRITIS', $created[0]['jenis']);
    }

    public function testScenario45MarkReadMarkAllReadDeleteUnreadCount(): void
    {
        $s = $this->seedBudget('n45@example.com');
        $today = new DateTimeImmutable('2026-12-10');
        $this->addTrx($s, '2026-12-05', 450000.0); // BUDGET_KRITIS
        NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], $today);
        $this->addTrx($s, '2026-12-06', 400000.0); // BUDGET_80
        NotificationService::evaluateBudget($this->pdo, $s['uid'], $s['anggaranId'], $today);

        $this->assertSame(2, NotificationService::unreadCount($this->pdo, $s['uid']));
        $list = NotificationService::list($this->pdo, $s['uid']);
        $this->assertCount(2, $list);

        $this->assertTrue(NotificationService::markRead($this->pdo, $s['uid'], $list[0]['id']));
        $this->assertSame(1, NotificationService::unreadCount($this->pdo, $s['uid']));

        $this->assertSame(1, NotificationService::markAllRead($this->pdo, $s['uid']));
        $this->assertSame(0, NotificationService::unreadCount($this->pdo, $s['uid']));

        $this->assertTrue(NotificationService::delete($this->pdo, $s['uid'], $list[0]['id']));
        $this->assertCount(1, NotificationService::list($this->pdo, $s['uid']));
    }

    public function testScenario46UserCannotReadOrDeleteOtherUserNotification(): void
    {
        $s1 = $this->seedBudget('n46a@example.com');
        $s2 = $this->seedBudget('n46b@example.com');

        $this->addTrx($s1, '2026-12-20', 850000.0);
        NotificationService::evaluateBudget($this->pdo, $s1['uid'], $s1['anggaranId'], new DateTimeImmutable('2026-12-25'));
        $list1 = NotificationService::list($this->pdo, $s1['uid']);
        $notifId = $list1[0]['id'];

        $this->assertCount(0, NotificationService::list($this->pdo, $s2['uid']));
        $this->assertFalse(NotificationService::markRead($this->pdo, $s2['uid'], $notifId));
        $this->assertFalse(NotificationService::delete($this->pdo, $s2['uid'], $notifId));
        $this->assertCount(1, NotificationService::list($this->pdo, $s1['uid']));
    }

    public function testScenarioK8PastMonthTransactionDoesNotTriggerNotification(): void
    {
        $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role, created_at) VALUES ('K8 User', 'k8@example.com', 'hash', 'user', '2026-11-01 08:00:00')")
            ->execute();
        $uid = (int) $this->pdo->lastInsertId();
        TingkatService::seedDefaults($this->pdo, $uid);

        $this->pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at) VALUES (?, 'Utama', 5000000, 5000000, '2026-11-01 08:00:00')")
            ->execute([$uid]);
        $bukuId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, 'Umum', 'kustom')")->execute([$uid]);
        $katId = (int) $this->pdo->lastInsertId();

        $ang = AnggaranService::create($this->pdo, $uid, $bukuId, 'Makan', 500000.0, null, null, new DateTimeImmutable('2026-11-01'));
        BudgetPeriodService::ensureForUser($this->pdo, $uid, new DateTimeImmutable('2026-12-15'));

        // Transaksi 110% limit bertanggal November 2026 saat hari acuan Desember 2026 -> tidak boleh memicu notifikasi
        $res = TransaksiService::create($this->pdo, $uid, [
            'buku_tabungan_id'  => $bukuId,
            'anggaran_id'       => $ang['id'],
            'kategori_id'       => $katId,
            'tanggal_transaksi' => '2026-11-20',
            'keterangan'        => 'Makan Lampau',
            'nominal'           => 550000,
        ], null, new DateTimeImmutable('2026-12-15'));

        $this->assertCount(0, $res['new_notifications']);
        $this->assertCount(0, NotificationService::list($this->pdo, $uid));
    }
}
