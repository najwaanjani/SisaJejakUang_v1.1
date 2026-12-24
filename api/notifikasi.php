<?php
// api/notifikasi.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/autoload.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}
$action = $_GET['action'] ?? $input['action'] ?? 'list';
if (!in_array($action, ['list', 'unread_count'], true) || $_SERVER['REQUEST_METHOD'] !== 'GET') {
    CsrfGuard::requireValid($input);
}

try {
    if ($action === 'list') {
        $list = NotificationService::list($pdo, $userId);
        $unread = NotificationService::unreadCount($pdo, $userId);
        echo json_encode([
            'status' => 'success',
            'data' => $list,
            'unread_count' => $unread,
        ]);
        exit;
    }

    if ($action === 'unread_count') {
        $unread = NotificationService::unreadCount($pdo, $userId);
        echo json_encode([
            'status' => 'success',
            'data' => ['unread_count' => $unread],
        ]);
        exit;
    }

    if ($action === 'mark_read') {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0 || !NotificationService::markRead($pdo, $userId, $id)) {
            echo json_encode(['status' => 'error', 'message' => 'Notifikasi tidak ditemukan.']);
            exit;
        }
        echo json_encode([
            'status' => 'success',
            'message' => 'Notifikasi ditandai sudah dibaca.',
            'data' => ['unread_count' => NotificationService::unreadCount($pdo, $userId)],
        ]);
        exit;
    }

    if ($action === 'mark_all_read') {
        NotificationService::markAllRead($pdo, $userId);
        echo json_encode([
            'status' => 'success',
            'message' => 'Semua notifikasi ditandai sudah dibaca.',
            'data' => ['unread_count' => 0],
        ]);
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($input['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0 || !NotificationService::delete($pdo, $userId, $id)) {
            echo json_encode(['status' => 'error', 'message' => 'Notifikasi tidak ditemukan.']);
            exit;
        }
        echo json_encode([
            'status' => 'success',
            'message' => 'Notifikasi berhasil dihapus.',
            'data' => ['unread_count' => NotificationService::unreadCount($pdo, $userId)],
        ]);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenali.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal memproses notifikasi: ' . $e->getMessage()]);
}
