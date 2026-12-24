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
        CsrfGuard::requireValid($input);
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
        $summary = DashboardService::adminUserSummary($pdo, $targetId);
        SystemLogger::write($pdo, (string) ($adminActor['name'] ?? 'Admin'), "Membuka ringkasan finansial user \"{$summary['name']}\".");
        echo json_encode(['status' => 'success', 'data' => $summary]);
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
            'tb_pemasukan',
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
