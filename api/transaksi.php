<?php
// api/transaksi.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/autoload.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$actor = (string) ($_SESSION['email'] ?? "user:{$userId}");
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';

        if ($action === 'calendar') {
            $month = $_GET['month'] ?? null;
            $data = DailyExpenseService::month($pdo, $userId, $month);
            echo json_encode(['status' => 'success', 'data' => $data]);
            exit;
        }

        if ($action === 'search') {
            $q = (string) ($_GET['q'] ?? '');
            $data = DailyExpenseService::search($pdo, $userId, $q);
            echo json_encode(['status' => 'success', 'data' => $data]);
            exit;
        }

        if ($action === 'receipt') {
            $id = (int) ($_GET['id'] ?? 0);
            $receipt = DailyExpenseService::receipt($pdo, $userId, $id);
            echo json_encode([
                'status' => 'success',
                'data'   => ['id' => $id, 'bukti_pengeluaran' => $receipt],
            ]);
            exit;
        }

        $startDate = $_GET['start_date'] ?? null;
        $endDate = $_GET['end_date'] ?? null;
        $bukuTabunganId = isset($_GET['buku_tabungan_id']) && $_GET['buku_tabungan_id'] !== ''
            ? (int) $_GET['buku_tabungan_id']
            : null;

        $transactions = TransaksiService::list($pdo, $userId, $startDate, $endDate, $bukuTabunganId);
        echo json_encode(['status' => 'success', 'data' => $transactions]);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        $action = $_GET['action'] ?? $input['action'] ?? 'create';

        if ($action === 'create') {
            $res = TransaksiService::create($pdo, $userId, $input, $actor);
            echo json_encode([
                'status' => 'success',
                'message' => 'Transaksi berhasil dicatat.',
                'new_notifications' => $res['new_notifications'],
                'data' => [
                    'id' => $res['id'],
                    'buku_tabungan_id' => $res['buku_tabungan_id'],
                    'nominal' => $res['nominal'],
                ],
            ]);
            exit;
        }

        if ($action === 'update') {
            $id = (int) ($input['id'] ?? 0);
            $res = TransaksiService::update($pdo, $userId, $id, $input, $actor);
            echo json_encode([
                'status' => 'success',
                'message' => 'Transaksi berhasil diperbarui.',
                'new_notifications' => $res['new_notifications'],
                'data' => [
                    'id' => $res['id'],
                    'buku_tabungan_id' => $res['buku_tabungan_id'],
                    'nominal' => $res['nominal'],
                ],
            ]);
            exit;
        }

        if ($action === 'delete') {
            $id = (int) ($input['id'] ?? 0);
            TransaksiService::delete($pdo, $userId, $id, $actor);
            echo json_encode([
                'status' => 'success',
                'message' => 'Transaksi berhasil dihapus dan saldo tabungan telah dipulihkan.',
            ]);
            exit;
        }

        echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenali.']);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
