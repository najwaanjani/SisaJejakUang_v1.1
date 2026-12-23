<?php
// api/admin.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/autoload.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
    exit;
}

try {
    $adminActor = AdminRoleService::requireAdminFromDb($pdo, (int) $_SESSION['user_id']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}

$action = $_GET['action'] ?? 'logs';

try {
    if ($action === 'logs') {
        $stmt = $pdo->query("SELECT * FROM tb_system_logs ORDER BY id DESC LIMIT 100");
        echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]);
        exit;
    }

    if ($action === 'users') {
        $result = DashboardService::adminUsers($pdo);
        echo json_encode(['status' => 'success', 'data' => $result]);
        exit;
    }

    if ($action === 'promote') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        $targetId = (int) ($input['id'] ?? $_GET['id'] ?? 0);
        $promoted = AdminRoleService::promote($pdo, (int) $adminActor['id'], $targetId);
        echo json_encode([
            'status'  => 'success',
            'message' => $promoted['name'] . ' berhasil diangkat menjadi admin.',
            'data'    => $promoted,
        ]);
        exit;
    }

    if ($action === 'user_summary') {
        $targetId = (int) ($_GET['id'] ?? 0);
        if ($targetId <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'ID user tidak ditemukan.']);
            exit;
        }

        // Pastikan target adalah user biasa (bukan admin lain)
        $stmtUser = $pdo->prepare("SELECT id, name, email FROM tb_user WHERE id = ? AND role = 'user'");
        $stmtUser->execute([$targetId]);
        $targetUser = $stmtUser->fetch();
        if (!$targetUser) {
            echo json_encode(['status' => 'error', 'message' => 'User tidak ditemukan.']);
            exit;
        }

        // Total pengeluaran bulan ini
        $stmtMonth = $pdo->prepare("
            SELECT COALESCE(SUM(nominal), 0) as total
            FROM tb_transaksi
            WHERE user_id = ? AND MONTH(tanggal_transaksi) = MONTH(CURDATE()) AND YEAR(tanggal_transaksi) = YEAR(CURDATE())
        ");
        $stmtMonth->execute([$targetId]);
        $totalBulanIni = (float) $stmtMonth->fetch()['total'];

        // Breakdown Kebutuhan vs Keinginan (bulan ini)
        $stmtPrio = $pdo->prepare("
            SELECT prioritas, COALESCE(SUM(nominal), 0) as total
            FROM tb_transaksi
            WHERE user_id = ? AND MONTH(tanggal_transaksi) = MONTH(CURDATE()) AND YEAR(tanggal_transaksi) = YEAR(CURDATE())
            GROUP BY prioritas
        ");
        $stmtPrio->execute([$targetId]);
        $prioRows = $stmtPrio->fetchAll();
        $needs = 0; $wants = 0;
        foreach ($prioRows as $p) {
            if ($p['prioritas'] === 'Kebutuhan') $needs = (float) $p['total'];
            if ($p['prioritas'] === 'Keinginan') $wants = (float) $p['total'];
        }

        // Kategori pengeluaran terbesar (bulan ini)
        $stmtTopCat = $pdo->prepare("
            SELECT k.nama_kategori, SUM(t.nominal) as total
            FROM tb_transaksi t
            JOIN tb_kategori k ON t.kategori_id = k.id
            WHERE t.user_id = ? AND MONTH(t.tanggal_transaksi) = MONTH(CURDATE()) AND YEAR(t.tanggal_transaksi) = YEAR(CURDATE())
            GROUP BY k.id
            ORDER BY total DESC
            LIMIT 1
        ");
        $stmtTopCat->execute([$targetId]);
        $topCat = $stmtTopCat->fetch();

        // Skor kesehatan finansial (rumus sama seperti action=users)
        $stmtHealth = $pdo->prepare("
            SELECT 
                COALESCE(SUM(b.saldo_awal), 0) as initial,
                (SELECT COALESCE(SUM(nominal), 0) FROM tb_transaksi WHERE user_id = ?) as expense
            FROM tb_buku_tabungan b WHERE b.user_id = ?
        ");
        $stmtHealth->execute([$targetId, $targetId]);
        $h = $stmtHealth->fetch();
        $initial = (float) $h['initial'];
        $expense = (float) $h['expense'];
        $healthScore = $initial > 0 ? max(0, min(100, round((1 - ($expense / $initial)) * 100))) : 100;

        // Status kepatuhan anggaran (berapa dari total pos anggaran yang masih di bawah limit)
        $stmtBudgets = $pdo->prepare("
            SELECT a.id, a.batas_limit, COALESCE(SUM(t.nominal), 0) as terpakai
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            LEFT JOIN tb_transaksi t ON t.anggaran_id = a.id
            WHERE b.user_id = ?
            GROUP BY a.id
        ");
        $stmtBudgets->execute([$targetId]);
        $budgetRows = $stmtBudgets->fetchAll();
        $totalBudgets = count($budgetRows);
        $compliantBudgets = 0;
        foreach ($budgetRows as $b) {
            if ((float) $b['terpakai'] <= (float) $b['batas_limit']) $compliantBudgets++;
        }
        $complianceRate = $totalBudgets > 0 ? round(($compliantBudgets / $totalBudgets) * 100) : 100;

        // Breakdown prioritas anggaran user (Primer, Sekunder, Tersier)
        $stmtUserP = $pdo->prepare("
            SELECT a.id, a.prioritas, a.batas_limit, COALESCE(SUM(t.nominal), 0) as spent
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            LEFT JOIN tb_transaksi t ON t.anggaran_id = a.id
            WHERE b.user_id = ?
            GROUP BY a.id, a.prioritas, a.batas_limit
        ");
        $stmtUserP->execute([$targetId]);
        $targetUserPBudgets = summarizeBudgetPriorities($stmtUserP->fetchAll());

        // WAJIB: catat setiap kali admin membuka ringkasan finansial seorang user
        writeLog($pdo, $_SESSION['name'] ?? 'Admin', "Membuka ringkasan finansial user \"{$targetUser['name']}\".");

        echo json_encode([
            'status' => 'success',
            'data' => [
                'name' => $targetUser['name'],
                'email' => $targetUser['email'],
                'total_bulan_ini' => $totalBulanIni,
                'needs_total' => $needs,
                'wants_total' => $wants,
                'kategori_terbesar' => $topCat ? $topCat['nama_kategori'] : null,
                'kategori_terbesar_total' => $topCat ? (float) $topCat['total'] : 0,
                'health_score' => $healthScore,
                'compliance_rate' => $complianceRate,
                'total_budgets' => $totalBudgets,
                'compliant_budgets' => $compliantBudgets,
                'priority_budgets' => $targetUserPBudgets
            ]
        ]);
        exit;
    }

    if ($action === 'dump_sql') {
        $tables = [
            'tb_user',
            'tb_buku_tabungan',
            'tb_tingkat_anggaran',
            'tb_anggaran',
            'tb_periode_anggaran',
            'tb_kategori',
            'tb_transaksi',
            'tb_notifikasi',
            'tb_skor_bulanan',
            'tb_chat_messages',
            'tb_system_logs',
        ];

        $sqlDump = "-- SisaJejakUang Database Dump\n";
        $sqlDump .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $sqlDump .= "-- Host: 127.0.0.1:3307\n\n";
        $sqlDump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $table) {
            $stmt = $pdo->query("SHOW CREATE TABLE `{$table}`");
            $row = $stmt->fetch();
            $sqlDump .= "DROP TABLE IF EXISTS `{$table}`;\n";
            $sqlDump .= $row['Create Table'] . ";\n\n";

            $stmtRows = $pdo->query("SELECT * FROM `{$table}`");
            $rows = $stmtRows->fetchAll();

            if (count($rows) > 0) {
                $columns = array_keys($rows[0]);
                $sqlDump .= "INSERT INTO `{$table}` (";
                $sqlDump .= implode(', ', array_map(static fn($c) => "`{$c}`", $columns));
                $sqlDump .= ") VALUES\n";

                $valArr = [];
                foreach ($rows as $r) {
                    $escapedVals = [];
                    foreach ($columns as $col) {
                        $val = $r[$col];
                        $escapedVals[] = $val === null ? 'NULL' : $pdo->quote((string) $val);
                    }
                    $valArr[] = '(' . implode(', ', $escapedVals) . ')';
                }
                $sqlDump .= implode(",\n", $valArr) . ";\n\n";
            }
        }
        $sqlDump .= "SET FOREIGN_KEY_CHECKS=1;\n";

        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="dump_sisajejakuang_' . date('Ymd_His') . '.sql"');
        header('Content-Length: ' . strlen($sqlDump));
        echo $sqlDump;
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenali.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal memproses data admin: ' . $e->getMessage()]);
}
