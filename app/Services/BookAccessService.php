<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Pengelolaan hak akses kolaborasi buku tabungan (owner, editor, viewer)
 * beserta helper kondisi query terpusat.
 */
final class BookAccessService
{
    /**
     * Kondisi SQL untuk menyaring buku tabungan yang dimiliki user ATAU dibagikan kepadanya.
     * Memerlukan 2 binding parameter berurutan: [$userId, $userId].
     */
    public static function accessSqlCondition(string $bookAlias = 'b'): string
    {
        return "({$bookAlias}.user_id = ? OR EXISTS (
            SELECT 1 FROM tb_buku_tabungan_members btm
            WHERE btm.buku_tabungan_id = {$bookAlias}.id AND btm.user_id = ?
        ))";
    }

    /**
     * Mengembalikan peran user terhadap satu buku tabungan: 'owner', 'editor', 'viewer', atau null.
     */
    public static function roleForUser(PDO $pdo, int $bookId, int $userId): ?string
    {
        if ($bookId <= 0 || $userId <= 0) {
            return null;
        }

        $stmtOwner = $pdo->prepare('SELECT user_id FROM tb_buku_tabungan WHERE id = ? LIMIT 1');
        $stmtOwner->execute([$bookId]);
        $ownerId = $stmtOwner->fetchColumn();
        if ($ownerId === false) {
            return null;
        }
        if ((int) $ownerId === $userId) {
            return 'owner';
        }

        $stmtMember = $pdo->prepare('
            SELECT role
            FROM tb_buku_tabungan_members
            WHERE buku_tabungan_id = ? AND user_id = ?
            LIMIT 1
        ');
        $stmtMember->execute([$bookId, $userId]);
        $role = $stmtMember->fetchColumn();
        return $role !== false ? (string) $role : null;
    }

    public static function canView(PDO $pdo, int $bookId, int $userId): bool
    {
        return self::roleForUser($pdo, $bookId, $userId) !== null;
    }

    public static function canEdit(PDO $pdo, int $bookId, int $userId): bool
    {
        return in_array(self::roleForUser($pdo, $bookId, $userId), ['owner', 'editor'], true);
    }

    public static function isOwner(PDO $pdo, int $bookId, int $userId): bool
    {
        return self::roleForUser($pdo, $bookId, $userId) === 'owner';
    }

    /**
     * Mengembalikan daftar semua buku tabungan yang dapat diakses user beserta peran & nama pemilik.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listAccessibleBooks(PDO $pdo, int $userId): array
    {
        $cond = self::accessSqlCondition('b');
        $stmt = $pdo->prepare("
            SELECT b.*, u.name AS owner_name, u.email AS owner_email,
                   CASE
                       WHEN b.user_id = ? THEN 'owner'
                       ELSE COALESCE(m.role, 'viewer')
                   END AS access_role
            FROM tb_buku_tabungan b
            JOIN tb_user u ON b.user_id = u.id
            LEFT JOIN tb_buku_tabungan_members m ON m.buku_tabungan_id = b.id AND m.user_id = ?
            WHERE {$cond}
            ORDER BY (b.user_id = ?) DESC, b.id DESC
        ");
        $stmt->execute([$userId, $userId, $userId, $userId, $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Mengambil seluruh ID user yang berhak melihat buku (owner + seluruh member).
     *
     * @return array<int, int>
     */
    public static function bookUserIds(PDO $pdo, int $bookId): array
    {
        $stmtOwner = $pdo->prepare('SELECT user_id FROM tb_buku_tabungan WHERE id = ? LIMIT 1');
        $stmtOwner->execute([$bookId]);
        $ownerId = $stmtOwner->fetchColumn();
        if ($ownerId === false) {
            return [];
        }

        $ids = [(int) $ownerId];
        $stmtM = $pdo->prepare('SELECT user_id FROM tb_buku_tabungan_members WHERE buku_tabungan_id = ?');
        $stmtM->execute([$bookId]);
        foreach ($stmtM->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $ids[] = (int) $uid;
        }
        return array_values(array_unique($ids));
    }

    /**
     * Mengembalikan daftar anggota (owner + kolaborator) suatu buku tabungan.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function membersForBook(PDO $pdo, int $bookId): array
    {
        $stmt = $pdo->prepare("
            SELECT b.user_id AS id, u.name, u.email, 'owner' AS role, b.created_at AS joined_at
            FROM tb_buku_tabungan b
            JOIN tb_user u ON b.user_id = u.id
            WHERE b.id = ?
            UNION ALL
            SELECT m.user_id AS id, u.name, u.email, m.role, m.joined_at
            FROM tb_buku_tabungan_members m
            JOIN tb_user u ON m.user_id = u.id
            WHERE m.buku_tabungan_id = ? AND m.user_id <> (SELECT user_id FROM tb_buku_tabungan WHERE id = ?)
            ORDER BY FIELD(role, 'owner', 'editor', 'viewer'), name ASC
        ");
        $stmt->execute([$bookId, $bookId, $bookId]);
        return $stmt->fetchAll();
    }

    /**
     * Mengembalikan daftar undangan tertunda (pending & belum kedaluwarsa) untuk email pengguna.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function pendingInvitationsForEmail(PDO $pdo, string $email): array
    {
        $stmt = $pdo->prepare("
            SELECT i.id, i.buku_tabungan_id, i.invitee_email, i.role, i.token, i.expires_at,
                   b.nama_buku, u.name AS inviter_name, u.email AS inviter_email
            FROM tb_buku_tabungan_invitations i
            JOIN tb_buku_tabungan b ON i.buku_tabungan_id = b.id
            JOIN tb_user u ON i.inviter_id = u.id
            WHERE LOWER(i.invitee_email) = LOWER(?)
              AND i.status = 'pending'
              AND i.expires_at > NOW()
            ORDER BY i.id DESC
        ");
        $stmt->execute([trim($email)]);
        return $stmt->fetchAll();
    }
}
