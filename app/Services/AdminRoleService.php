<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Pengelolaan hak akses administrator dan pengangkatan pengguna menjadi admin oleh Super Admin.
 * Selalu memverifikasi peran langsung ke basis data.
 */
final class AdminRoleService
{
    /**
     * Memastikan user yang login berstatus admin langsung dari database.
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna dari sesi
     * @return array<string,mixed> Data akun admin terverifikasi
     */
    public static function requireAdminFromDb(PDO $pdo, int $userId): array
    {
        if ($userId <= 0) {
            throw new RuntimeException('Unauthorized. Silakan login terlebih dahulu.');
        }

        $stmt = $pdo->prepare("
            SELECT id, name, email, role, is_super_admin
            FROM tb_user
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user || (string) $user['role'] !== 'admin') {
            throw new RuntimeException('Forbidden. Akses khusus Administrator.');
        }

        return $user;
    }

    /**
     * Mengangkat user biasa menjadi admin. Hanya dapat dijalankan oleh Super Admin (role='admin' AND is_super_admin=1).
     *
     * @param PDO $pdo      Koneksi PDO
     * @param int $actorId  ID aktor (harus super admin di DB)
     * @param int $targetId ID pengguna target (harus role='user')
     * @return array<string,mixed> Data user yang telah diangkat
     */
    public static function promote(PDO $pdo, int $actorId, int $targetId): array
    {
        $stmtActor = $pdo->prepare("SELECT id, name, email, role, is_super_admin FROM tb_user WHERE id = ? LIMIT 1");
        $stmtActor->execute([$actorId]);
        $actor = $stmtActor->fetch();

        if (!$actor || (string) $actor['role'] !== 'admin' || (int) $actor['is_super_admin'] !== 1) {
            throw new RuntimeException('Forbidden. Hanya Super Admin yang dapat mengangkat pengguna menjadi admin.');
        }

        if ($targetId <= 0) {
            throw new InvalidArgumentException('ID pengguna target tidak valid.');
        }
        if ($targetId === $actorId) {
            throw new InvalidArgumentException('Tidak dapat mengangkat diri sendiri.');
        }

        $stmtTarget = $pdo->prepare("SELECT id, name, email, role, is_super_admin FROM tb_user WHERE id = ? LIMIT 1");
        $stmtTarget->execute([$targetId]);
        $target = $stmtTarget->fetch();

        if (!$target) {
            throw new RuntimeException('Pengguna target tidak ditemukan.');
        }
        if ((string) $target['role'] === 'admin') {
            throw new InvalidArgumentException('Pengguna tersebut sudah berperan sebagai admin.');
        }

        $stmtUpd = $pdo->prepare("UPDATE tb_user SET role = 'admin' WHERE id = ? AND role = 'user'");
        $stmtUpd->execute([$targetId]);

        SystemLogger::write(
            $pdo,
            (string) $actor['email'],
            "Super admin {$actor['name']} mengangkat {$target['name']} menjadi admin"
        );

        return [
            'id'             => (int) $target['id'],
            'name'           => (string) $target['name'],
            'email'          => (string) $target['email'],
            'role'           => 'admin',
            'is_super_admin' => (int) $target['is_super_admin'],
        ];
    }
}
