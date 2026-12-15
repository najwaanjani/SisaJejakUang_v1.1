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
$role = (string) $_SESSION['role'];
$mode = $_GET['mode'] ?? 'user';

if ($mode === 'admin' && $role !== 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Forbidden. Akses khusus Administrator.']);
    exit;
}

try {
    if ($mode === 'admin') {
        $data = DashboardService::adminOverview($pdo);
        echo json_encode(['status' => 'success', 'data' => $data]);
        exit;
    }

    $data = DashboardService::userOverview($pdo, $userId);
    echo json_encode(['status' => 'success', 'data' => $data]);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal mengambil data dashboard: ' . $e->getMessage()]);
}
