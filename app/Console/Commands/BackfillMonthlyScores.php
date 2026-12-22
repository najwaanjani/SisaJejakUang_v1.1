<?php

namespace App\Console\Commands;

use App\Services\BudgetPeriodService;
use App\Services\SkorBulananService;
use App\Services\TingkatService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillMonthlyScores extends Command
{
    protected $signature = 'sju:backfill-scores {--user= : ID user tertentu (opsional)}';

    protected $description = 'Menghitung dan memasukkan snapshot skor bulanan ke tb_skor_bulanan berdasarkan transaksi historis yang sudah tercatat';

    public function handle(): int
    {
        $pdo = DB::connection()->getPdo();
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = new DateTimeImmutable('today', $tz);

        $onlyUser = $this->option('user');
        if ($onlyUser !== null && $onlyUser !== '') {
            $stmt = $pdo->prepare('SELECT id, email FROM tb_user WHERE id = ?');
            $stmt->execute([(int) $onlyUser]);
        } else {
            $stmt = $pdo->query("SELECT id, email FROM tb_user WHERE role = 'user' ORDER BY id ASC");
        }

        $users = $stmt ? $stmt->fetchAll() : [];
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM tb_skor_bulanan WHERE user_id = ?');

        $totalInserted = 0;
        foreach ($users as $u) {
            $uid = (int) $u['id'];
            $countStmt->execute([$uid]);
            $before = (int) $countStmt->fetchColumn();

            TingkatService::ensureDefaults($pdo, $uid);
            BudgetPeriodService::ensureForUser($pdo, $uid, $today);
            SkorBulananService::ensureSnapshots($pdo, $uid, $today);

            $countStmt->execute([$uid]);
            $after = (int) $countStmt->fetchColumn();
            $added = max(0, $after - $before);
            $totalInserted += $added;

            $this->line("User #{$uid} ({$u['email']}): +{$added} snapshot (total {$after}).");
        }

        $this->info("Backfill skor bulanan selesai: {$totalInserted} baris baru dimasukkan untuk " . count($users) . ' user.');
        return self::SUCCESS;
    }
}
