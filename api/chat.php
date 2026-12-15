<?php
session_start();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

function chatRespond($statusCode, array $payload) {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function chatRequireMethod($method) {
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

    $stmt = $pdo->prepare('SELECT role FROM tb_user WHERE id = ?');
    $stmt->execute([$sessionUserId]);
    $currentRole = $stmt->fetchColumn();
    if (!in_array($currentRole, ['user', 'admin'], true)) {
        chatRespond(401, ['status' => 'error', 'message' => 'Sesi login tidak valid.']);
    }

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
        $message = trim($input['message']);
        if ($message === '' || mb_strlen($message, 'UTF-8') > 2000) {
            chatRespond(422, ['status' => 'error', 'message' => 'Pesan wajib diisi dan maksimal 2.000 karakter.']);
        }

        if ($currentRole === 'admin') {
            $userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$userId) {
                chatRespond(422, ['status' => 'error', 'message' => 'Pengguna tujuan tidak valid.']);
            }
        } else {
            $userId = $sessionUserId;
        }

        $stmt = $pdo->prepare("SELECT id FROM tb_user WHERE id = ? AND role = 'user'");
        $stmt->execute([$userId]);
        if (!$stmt->fetchColumn()) {
            chatRespond(404, ['status' => 'error', 'message' => 'Percakapan pengguna tidak ditemukan.']);
        }

        $stmt = $pdo->prepare('INSERT INTO tb_chat_messages (user_id, sender_role, message) VALUES (?, ?, ?)');
        $stmt->execute([$userId, $currentRole, $message]);
        $messageId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare('SELECT id, user_id, sender_role, message, is_read, created_at FROM tb_chat_messages WHERE id = ?');
        $stmt->execute([$messageId]);
        chatRespond(201, ['status' => 'success', 'data' => $stmt->fetch()]);
    }

    if ($action === 'mark_read') {
        chatRequireMethod('POST');
        if ($currentRole === 'admin') {
            $userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$userId) {
                chatRespond(422, ['status' => 'error', 'message' => 'Pengguna tidak valid.']);
            }
        } else {
            $userId = $sessionUserId;
        }

        $stmt = $pdo->prepare("SELECT id FROM tb_user WHERE id = ? AND role = 'user'");
        $stmt->execute([$userId]);
        if (!$stmt->fetchColumn()) {
            chatRespond(404, ['status' => 'error', 'message' => 'Percakapan pengguna tidak ditemukan.']);
        }

        $senderRole = $currentRole === 'admin' ? 'user' : 'admin';
        $stmt = $pdo->prepare('UPDATE tb_chat_messages SET is_read = 1 WHERE user_id = ? AND sender_role = ? AND is_read = 0');
        $stmt->execute([$userId, $senderRole]);
        chatRespond(200, ['status' => 'success', 'data' => ['updated' => $stmt->rowCount()]]);
    }

    if ($action === 'history') {
        chatRequireMethod('GET');
        if ($currentRole === 'admin') {
            $userId = filter_var($_GET['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$userId) {
                chatRespond(422, ['status' => 'error', 'message' => 'Pengguna tidak valid.']);
            }
        } else {
            $userId = $sessionUserId;
        }

        $stmt = $pdo->prepare("SELECT id FROM tb_user WHERE id = ? AND role = 'user'");
        $stmt->execute([$userId]);
        if (!$stmt->fetchColumn()) {
            chatRespond(404, ['status' => 'error', 'message' => 'Percakapan pengguna tidak ditemukan.']);
        }

        $stmt = $pdo->prepare('
            SELECT id, user_id, sender_role, message, is_read, created_at
            FROM (
                SELECT id, user_id, sender_role, message, is_read, created_at
                FROM tb_chat_messages
                WHERE user_id = ?
                ORDER BY id DESC
                LIMIT 200
            ) AS recent_messages
            ORDER BY id ASC
        ');
        $stmt->execute([$userId]);
        chatRespond(200, ['status' => 'success', 'data' => $stmt->fetchAll()]);
    }

    if ($action === 'unread') {
        chatRequireMethod('GET');
        if ($currentRole !== 'user') {
            chatRespond(403, ['status' => 'error', 'message' => 'Akses khusus pengguna.']);
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM tb_chat_messages WHERE user_id = ? AND sender_role = 'admin' AND is_read = 0");
        $stmt->execute([$sessionUserId]);
        chatRespond(200, ['status' => 'success', 'data' => ['unread_count' => (int) $stmt->fetchColumn()]]);
    }

    if ($action === 'conversations') {
        chatRequireMethod('GET');
        if ($currentRole !== 'admin') {
            chatRespond(403, ['status' => 'error', 'message' => 'Akses khusus administrator.']);
        }
        $stmt = $pdo->query("
            SELECT
                u.id AS user_id,
                u.name,
                (SELECT m.message FROM tb_chat_messages m WHERE m.user_id = u.id ORDER BY m.id DESC LIMIT 1) AS last_message,
                (SELECT m.created_at FROM tb_chat_messages m WHERE m.user_id = u.id ORDER BY m.id DESC LIMIT 1) AS last_message_at,
                (SELECT COUNT(*) FROM tb_chat_messages m WHERE m.user_id = u.id AND m.sender_role = 'user' AND m.is_read = 0) AS unread_count
            FROM tb_user u
            WHERE u.role = 'user'
            ORDER BY last_message_at DESC, u.name ASC
        ");
        chatRespond(200, ['status' => 'success', 'data' => $stmt->fetchAll()]);
    }

    chatRespond(404, ['status' => 'error', 'message' => 'Aksi chat tidak ditemukan.']);
} catch (Throwable $e) {
    error_log('Chat API error: ' . $e->getMessage());
    chatRespond(500, ['status' => 'error', 'message' => 'Chat tidak dapat diproses saat ini.']);
}
