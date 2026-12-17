<?php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/autoload.php';

header('Content-Type: application/json; charset=utf-8');

function chatRespond(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function chatRequireMethod(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        chatRespond(405, ['status' => 'error', 'message' => 'Metode permintaan tidak diizinkan.']);
    }
}

if (!isset($_SESSION['user_id'])) {
    chatRespond(401, ['status' => 'error', 'message' => 'Silakan masuk untuk menggunakan chat.']);
}

try {
    $sessionUserId = filter_var($_SESSION['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$sessionUserId) {
        chatRespond(401, ['status' => 'error', 'message' => 'Sesi login tidak valid.']);
    }

    $stmt = $pdo->prepare('SELECT role FROM tb_user WHERE id = ? LIMIT 1');
    $stmt->execute([$sessionUserId]);
    $currentRole = $stmt->fetchColumn();
    if (!in_array($currentRole, ['user', 'admin'], true)) {
        chatRespond(401, ['status' => 'error', 'message' => 'Sesi login tidak valid.']);
    }
    $_SESSION['role'] = $currentRole;

    $action = $_GET['action'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!isset($_SESSION['chat_csrf_token']) || !hash_equals($_SESSION['chat_csrf_token'], $csrfToken)) {
            chatRespond(403, ['status' => 'error', 'message' => 'Sesi keamanan tidak valid. Muat ulang halaman dan coba lagi.']);
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            chatRespond(400, ['status' => 'error', 'message' => 'Format permintaan tidak valid.']);
        }
    } else {
        $input = [];
    }

    if ($action === 'send') {
        chatRequireMethod('POST');
        if (!isset($input['message']) || !is_string($input['message'])) {
            chatRespond(422, ['status' => 'error', 'message' => 'Pesan harus berupa teks.']);
        }
        $targetUserId = null;
        if ($currentRole === 'admin') {
            $parsedId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$parsedId) {
                chatRespond(422, ['status' => 'error', 'message' => 'Pengguna tujuan tidak valid.']);
            }
            $targetUserId = (int) $parsedId;
        }
        $saved = ChatService::send($pdo, (int) $sessionUserId, $currentRole, $targetUserId, $input['message']);
        chatRespond(201, ['status' => 'success', 'data' => $saved]);
    }

    if ($action === 'mark_read') {
        chatRequireMethod('POST');
        $targetUserId = null;
        if ($currentRole === 'admin') {
            $parsedId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$parsedId) {
                chatRespond(422, ['status' => 'error', 'message' => 'Pengguna tidak valid.']);
            }
            $targetUserId = (int) $parsedId;
        }
        $updated = ChatService::markRead($pdo, (int) $sessionUserId, $currentRole, $targetUserId);
        chatRespond(200, ['status' => 'success', 'data' => ['updated' => $updated]]);
    }

    if ($action === 'history') {
        chatRequireMethod('GET');
        $targetUserId = null;
        if ($currentRole === 'admin') {
            $parsedId = filter_var($_GET['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$parsedId) {
                chatRespond(422, ['status' => 'error', 'message' => 'Pengguna tidak valid.']);
            }
            $targetUserId = (int) $parsedId;
        }
        $rows = ChatService::history($pdo, (int) $sessionUserId, $currentRole, $targetUserId);
        chatRespond(200, ['status' => 'success', 'data' => $rows]);
    }

    if ($action === 'unread') {
        chatRequireMethod('GET');
        if ($currentRole !== 'user') {
            chatRespond(403, ['status' => 'error', 'message' => 'Akses khusus pengguna.']);
        }
        $count = ChatService::unreadForUser($pdo, (int) $sessionUserId);
        chatRespond(200, ['status' => 'success', 'data' => ['unread_count' => $count]]);
    }

    if ($action === 'conversations') {
        chatRequireMethod('GET');
        if ($currentRole !== 'admin') {
            chatRespond(403, ['status' => 'error', 'message' => 'Akses khusus administrator.']);
        }
        chatRespond(200, ['status' => 'success', 'data' => ChatService::conversations($pdo)]);
    }

    chatRespond(404, ['status' => 'error', 'message' => 'Aksi chat tidak ditemukan.']);
} catch (InvalidArgumentException $e) {
    chatRespond(422, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (RuntimeException $e) {
    chatRespond(404, ['status' => 'error', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Chat API error: ' . $e->getMessage());
    chatRespond(500, ['status' => 'error', 'message' => 'Chat tidak dapat diproses saat ini.']);
}
