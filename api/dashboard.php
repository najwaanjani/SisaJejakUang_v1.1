<?php
// api/dashboard.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/autoload.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$mode = $_GET['mode'] ?? 'user';

try {
    if ($mode === 'admin') {
        AdminRoleService::requireAdminFromDb($pdo, $userId);
        $data = DashboardService::adminOverview($pdo);
        echo json_encode(['status' => 'success', 'data' => $data]);
        exit;
    }

    PemasukanService::ensureScheduledIncomes($pdo, $userId);
    $data = DashboardService::userOverview($pdo, $userId);
    echo json_encode(['status' => 'success', 'data' => $data]);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal mengambil data dashboard: ' . $e->getMessage()]);
}
