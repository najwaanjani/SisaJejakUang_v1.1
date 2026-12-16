<?php
// api/kesehatan_finansial.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/autoload.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$mode = $_GET['mode'] ?? 'me';

try {
    if ($mode === 'me') {
        $data = FinancialHealthService::forUser($pdo, $userId);
        echo json_encode(['status' => 'success', 'data' => $data]);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Mode tidak dikenali.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal menghitung kesehatan finansial: ' . $e->getMessage()]);
}
