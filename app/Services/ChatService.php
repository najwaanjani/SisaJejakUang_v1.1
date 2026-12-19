<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Pengelolaan pesan chat dua arah antara pengguna dan administrator.
 */
final class ChatService
{
    private static function assertConversationUserExists(PDO $pdo, int $userId): void
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Pengguna tidak valid.');
        }

        $stmt = $pdo->prepare("SELECT id FROM tb_user WHERE id = ? AND role = 'user' LIMIT 1");
        $stmt->execute([$userId]);
        if (!$stmt->fetchColumn()) {
            throw new RuntimeException('Percakapan pengguna tidak ditemukan.');
        }
    }

    /**
     * Mengirim pesan baru pada percakapan pengguna.
     *
     * @param PDO      $pdo           Koneksi PDO
     * @param int      $sessionUserId ID akun yang sedang login
     * @param string   $senderRole    'user'|'admin'
     * @param int|null $targetUserId  ID pengguna tujuan (wajib bila senderRole='admin')
     * @param string   $messageRaw    Teks pesan (1..2000 karakter)
     * @return array<string,mixed> Data baris pesan yang tersimpan
     */
    public static function send(
        PDO $pdo,
        int $sessionUserId,
        string $senderRole,
        ?int $targetUserId,
        string $messageRaw
    ): array {
        if (!in_array($senderRole, ['user', 'admin'], true)) {
            throw new InvalidArgumentException('Peran pengirim chat tidak valid.');
        }

        $message = trim($messageRaw);
        if ($message === '' || mb_strlen($message, 'UTF-8') > 2000) {
            throw new InvalidArgumentException('Pesan wajib diisi dan maksimal 2.000 karakter.');
        }

        $conversationUserId = $senderRole === 'admin' ? (int) ($targetUserId ?? 0) : $sessionUserId;
        if ($senderRole === 'admin' && $conversationUserId <= 0) {
            throw new InvalidArgumentException('Pengguna tujuan tidak valid.');
        }

        self::assertConversationUserExists($pdo, $conversationUserId);

        $stmt = $pdo->prepare("INSERT INTO tb_chat_messages (user_id, sender_role, message) VALUES (?, ?, ?)");
        $stmt->execute([$conversationUserId, $senderRole, $message]);
        $messageId = (int) $pdo->lastInsertId();

        $stmtRow = $pdo->prepare("
            SELECT id, user_id, sender_role, message, is_read, created_at
            FROM tb_chat_messages
            WHERE id = ?
            LIMIT 1
        ");
        $stmtRow->execute([$messageId]);
        $row = $stmtRow->fetch();

        return $row ?: [
            'id'          => $messageId,
            'user_id'     => $conversationUserId,
            'sender_role' => $senderRole,
            'message'     => $message,
            'is_read'     => 0,
            'created_at'  => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Menandai seluruh pesan masuk sebagai sudah dibaca.
     *
     * @param PDO      $pdo           Koneksi PDO
     * @param int      $sessionUserId ID akun yang sedang login
     * @param string   $readerRole    'user'|'admin'
     * @param int|null $targetUserId  ID pengguna percakapan (wajib bila readerRole='admin')
     * @return int Jumlah baris pesan yang diperbarui
     */
    public static function markRead(
        PDO $pdo,
        int $sessionUserId,
        string $readerRole,
        ?int $targetUserId = null
    ): int {
        if (!in_array($readerRole, ['user', 'admin'], true)) {
            throw new InvalidArgumentException('Peran pembaca chat tidak valid.');
        }

        $conversationUserId = $readerRole === 'admin' ? (int) ($targetUserId ?? 0) : $sessionUserId;
        self::assertConversationUserExists($pdo, $conversationUserId);

        $senderRole = $readerRole === 'admin' ? 'user' : 'admin';
        $stmt = $pdo->prepare("
            UPDATE tb_chat_messages
            SET is_read = 1
            WHERE user_id = ? AND sender_role = ? AND is_read = 0
        ");
        $stmt->execute([$conversationUserId, $senderRole]);
        return $stmt->rowCount();
    }

    /**
     * Mengambil riwayat percakapan (maksimum 200 pesan terbaru secara kronologis).
     *
     * @param PDO      $pdo           Koneksi PDO
     * @param int      $sessionUserId ID akun yang sedang login
     * @param string   $viewerRole    'user'|'admin'
     * @param int|null $targetUserId  ID pengguna percakapan (wajib bila viewerRole='admin')
     * @param int      $limit         Batas pesan terbaru (1..200)
     * @return array<int,array<string,mixed>>
     */
    public static function history(
        PDO $pdo,
        int $sessionUserId,
        string $viewerRole,
        ?int $targetUserId = null,
        int $limit = 200
    ): array {
        if (!in_array($viewerRole, ['user', 'admin'], true)) {
            throw new InvalidArgumentException('Peran pengakses chat tidak valid.');
        }

        $conversationUserId = $viewerRole === 'admin' ? (int) ($targetUserId ?? 0) : $sessionUserId;
        self::assertConversationUserExists($pdo, $conversationUserId);

        $limit = max(1, min(200, $limit));
        $stmt = $pdo->prepare("
            SELECT id, user_id, sender_role, message, is_read, created_at
            FROM (
                SELECT id, user_id, sender_role, message, is_read, created_at
                FROM tb_chat_messages
                WHERE user_id = ?
                ORDER BY id DESC
                LIMIT ?
            ) AS recent_messages
            ORDER BY id ASC
        ");
        $stmt->bindValue(1, $conversationUserId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Menghitung jumlah pesan admin yang belum dibaca oleh pengguna.
     */
    public static function unreadForUser(PDO $pdo, int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM tb_chat_messages
            WHERE user_id = ? AND sender_role = 'admin' AND is_read = 0
        ");
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Mengambil daftar percakapan seluruh pengguna beserta jumlah pesan belum dibaca untuk admin.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function conversations(PDO $pdo): array
    {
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
        return $stmt->fetchAll();
    }
}
