<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Pengelolaan registrasi publik yang aman dan penghapusan akun lengkap beserta seluruh tabel terkait.
 */
final class AuthService
{
    /**
     * Mendaftarkan pengguna baru dengan peran dipaksa 'user' (menolak registrasi publik role 'admin').
     *
     * @param PDO                 $pdo   Koneksi PDO
     * @param array<string,mixed> $input Data pendaftaran (name, email, password, role opsional)
     * @return int ID pengguna baru
     */
    public static function register(PDO $pdo, array $input): int
    {
        $name = trim((string) ($input['name'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $requestedRole = isset($input['role']) ? trim((string) $input['role']) : 'user';

        if ($requestedRole !== '' && $requestedRole !== 'user') {
            throw new InvalidArgumentException('Registrasi publik hanya diizinkan untuk peran pengguna biasa.');
        }

        if ($name === '' || $email === '' || $password === '') {
            throw new InvalidArgumentException('Semua kolom pendaftaran wajib diisi.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Format email tidak valid.');
        }

        $stmtCheck = $pdo->prepare("SELECT id FROM tb_user WHERE email = ?");
        $stmtCheck->execute([$email]);
        if ($stmtCheck->fetch()) {
            throw new InvalidArgumentException('Email sudah terdaftar.');
        }

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        $stmtIns = $pdo->prepare("INSERT INTO tb_user (name, email, password, role) VALUES (?, ?, ?, 'user')");
        $stmtIns->execute([$name, $email, $hashedPassword]);
        $newUserId = (int) $pdo->lastInsertId();

        // Seed kategori kustom bawaan dan tingkat anggaran bawaan
        $stmtKat = $pdo->prepare("INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, ?, 'kustom')");
        $stmtKat->execute([$newUserId, 'Kopi & Nongkrong']);
        $stmtKat->execute([$newUserId, 'Skincare']);

        TingkatService::seedDefaults($pdo, $newUserId);
        SystemLogger::write($pdo, $email, 'Registrasi akun baru berhasil', 'success');

        return $newUserId;
    }

    /**
     * Menghapus akun beserta seluruh data terkait dalam urutan eksplisit untuk menghindari
     * bentrok ON DELETE RESTRICT pada tb_anggaran.tingkat_id.
     *
     * @param PDO    $pdo    Koneksi PDO
     * @param int    $userId ID pengguna yang dihapus
     * @param string $email  Email pengguna untuk log audit
     * @return void
     */
    public static function deleteAccount(PDO $pdo, int $userId, string $email): void
    {
        $stmtSelf = $pdo->prepare("SELECT id, is_super_admin FROM tb_user WHERE id = ? LIMIT 1");
        $stmtSelf->execute([$userId]);
        $userRow = $stmtSelf->fetch();
        if ($userRow && (int) $userRow['is_super_admin'] === 1) {
            $superCount = (int) $pdo->query("SELECT COUNT(*) FROM tb_user WHERE is_super_admin = 1")->fetchColumn();
            if ($superCount <= 1) {
                throw new InvalidArgumentException('Super admin terakhir tidak dapat menghapus akun.');
            }
        }

        $useNestedSavepoint = $pdo->inTransaction();
        if ($useNestedSavepoint) {
            $pdo->exec('SAVEPOINT sp_del_account');
        } else {
            $pdo->beginTransaction();
        }

        try {
            $pdo->prepare("DELETE FROM tb_chat_messages WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("DELETE FROM tb_notifikasi WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("DELETE FROM tb_skor_bulanan WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("
                DELETE p FROM tb_periode_anggaran p
                JOIN tb_anggaran a ON p.anggaran_id = a.id
                JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
                WHERE b.user_id = ?
            ")->execute([$userId]);
            $pdo->prepare("
                DELETE i FROM tb_buku_tabungan_invitations i
                JOIN tb_buku_tabungan b ON i.buku_tabungan_id = b.id
                WHERE b.user_id = ? OR i.inviter_id = ?
            ")->execute([$userId, $userId]);
            $pdo->prepare("
                DELETE m FROM tb_buku_tabungan_members m
                JOIN tb_buku_tabungan b ON m.buku_tabungan_id = b.id
                WHERE b.user_id = ? OR m.user_id = ?
            ")->execute([$userId, $userId]);
            $pdo->prepare("DELETE FROM tb_pemasukan WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("DELETE FROM tb_transaksi WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("
                DELETE a FROM tb_anggaran a
                JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
                WHERE b.user_id = ?
            ")->execute([$userId]);
            $pdo->prepare("DELETE FROM tb_buku_tabungan WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("DELETE FROM tb_kategori WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("DELETE FROM tb_tingkat_anggaran WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("DELETE FROM tb_user WHERE id = ?")->execute([$userId]);

            SystemLogger::write($pdo, $email, 'Akun dihapus oleh pengguna', 'success');

            if ($useNestedSavepoint) {
                $pdo->exec('RELEASE SAVEPOINT sp_del_account');
            } else {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($useNestedSavepoint) {
                $pdo->exec('ROLLBACK TO SAVEPOINT sp_del_account');
            } elseif ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
