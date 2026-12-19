<?php
declare(strict_types=1);

namespace App\Services;

use App\Domain\ScoringConfig;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Pengelolaan tingkat anggaran (Primer, Sekunder, Tersier, dan kustom) per pengguna.
 */
final class TingkatService
{
    /**
     * Menanamkan tiga tingkat bawaan (Primer, Sekunder, Tersier) untuk user baru secara idempoten.
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @return void
     */
    public static function seedDefaults(PDO $pdo, int $userId): void
    {
        $stmt = $pdo->prepare("
            INSERT IGNORE INTO tb_tingkat_anggaran (user_id, nama_tingkat, urutan, batas_porsi, is_default)
            VALUES (?, ?, ?, ?, 1)
        ");
        $defaults = [
            ['Primer', 1, null],
            ['Sekunder', 2, 30.00],
            ['Tersier', 3, 20.00],
        ];
        foreach ($defaults as [$nama, $urutan, $batas]) {
            $stmt->execute([$userId, $nama, $urutan, $batas]);
        }
    }

    /**
     * Memastikan user memiliki tingkat bawaan (lazy seeding untuk user lama).
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @return void
     */
    public static function ensureDefaults(PDO $pdo, int $userId): void
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM tb_tingkat_anggaran WHERE user_id = ? AND is_default = 1");
        $stmt->execute([$userId]);
        if ((int) $stmt->fetchColumn() < 3) {
            self::seedDefaults($pdo, $userId);
        }
    }

    /**
     * Mengambil ID tingkat bawaan 'Sekunder' milik user.
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @return int ID tingkat Sekunder
     */
    public static function getDefaultSekunderId(PDO $pdo, int $userId): int
    {
        self::ensureDefaults($pdo, $userId);
        $stmt = $pdo->prepare("
            SELECT id FROM tb_tingkat_anggaran
            WHERE user_id = ? AND nama_tingkat = 'Sekunder' AND is_default = 1
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $stmtAny = $pdo->prepare("SELECT id FROM tb_tingkat_anggaran WHERE user_id = ? ORDER BY urutan ASC, id ASC LIMIT 1");
        $stmtAny->execute([$userId]);
        return (int) $stmtAny->fetchColumn();
    }

    /**
     * Mengambil ID tingkat fallback (bawaan bernama ScoringConfig['tingkat_fallback'], yaitu Tersier) milik user.
     *
     * @param PDO                      $pdo    Koneksi PDO
     * @param int                      $userId ID pengguna
     * @param array<string,mixed>|null $cfg    Konfigurasi parameter rumus
     * @return int ID tingkat fallback
     */
    public static function fallbackTierId(PDO $pdo, int $userId, ?array $cfg = null): int
    {
        self::ensureDefaults($pdo, $userId);
        $cfg = $cfg ?? ScoringConfig::defaults();
        $fallbackName = (string) ($cfg['tingkat_fallback'] ?? 'Tersier');

        $stmt = $pdo->prepare("
            SELECT id FROM tb_tingkat_anggaran
            WHERE user_id = ? AND nama_tingkat = ? AND is_default = 1
            LIMIT 1
        ");
        $stmt->execute([$userId, $fallbackName]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }

        $stmtAny = $pdo->prepare("SELECT id FROM tb_tingkat_anggaran WHERE user_id = ? ORDER BY urutan DESC, id DESC LIMIT 1");
        $stmtAny->execute([$userId]);
        return (int) $stmtAny->fetchColumn();
    }

    /**
     * Mengambil seluruh daftar tingkat anggaran milik user, diurutkan menurut (urutan, id).
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @return array<int,array<string,mixed>> Daftar tingkat anggaran
     */
    public static function list(PDO $pdo, int $userId): array
    {
        self::ensureDefaults($pdo, $userId);
        $stmt = $pdo->prepare("
            SELECT t.id, t.user_id, t.nama_tingkat, t.urutan, t.batas_porsi, t.is_default,
                   t.created_at, t.updated_at,
                   COUNT(a.id) AS usage_count
            FROM tb_tingkat_anggaran t
            LEFT JOIN tb_anggaran a ON a.tingkat_id = t.id
            WHERE t.user_id = ?
            GROUP BY t.id
            ORDER BY t.urutan ASC, t.id ASC
        ");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['user_id'] = (int) $r['user_id'];
            $r['urutan'] = (int) $r['urutan'];
            $r['batas_porsi'] = $r['batas_porsi'] !== null ? (float) $r['batas_porsi'] : null;
            $r['is_default'] = (int) $r['is_default'];
            $r['usage_count'] = (int) $r['usage_count'];
        }
        return $rows;
    }

    /**
     * Membuat tingkat anggaran kustom baru untuk user.
     *
     * @param PDO        $pdo        Koneksi PDO
     * @param int        $userId     ID pengguna
     * @param string     $nama       Nama tingkat (unik per user)
     * @param int        $urutan     Urutan prioritas (1..20)
     * @param float|null $batasPorsi Batas porsi 0..100 atau null (tanpa batas)
     * @return array<string,mixed> Data tingkat yang baru dibuat
     */
    public static function create(PDO $pdo, int $userId, string $nama, int $urutan, ?float $batasPorsi): array
    {
        self::ensureDefaults($pdo, $userId);
        $nama = trim($nama);
        if ($nama === '' || mb_strlen($nama) > 50) {
            throw new InvalidArgumentException('Nama tingkat wajib diisi (maksimal 50 karakter).');
        }
        if ($urutan < 1 || $urutan > 20) {
            throw new InvalidArgumentException('Urutan harus bernilai antara 1 sampai 20.');
        }
        if ($batasPorsi !== null && ($batasPorsi < 0 || $batasPorsi > 100)) {
            throw new InvalidArgumentException('Batas porsi harus antara 0 sampai 100 atau dikosongkan.');
        }

        $stmtDup = $pdo->prepare("SELECT id FROM tb_tingkat_anggaran WHERE user_id = ? AND LOWER(nama_tingkat) = LOWER(?)");
        $stmtDup->execute([$userId, $nama]);
        if ($stmtDup->fetch()) {
            throw new InvalidArgumentException('Nama tingkat sudah terdaftar.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO tb_tingkat_anggaran (user_id, nama_tingkat, urutan, batas_porsi, is_default)
            VALUES (?, ?, ?, ?, 0)
        ");
        $stmt->execute([$userId, $nama, $urutan, $batasPorsi]);
        $newId = (int) $pdo->lastInsertId();

        return [
            'id' => $newId,
            'user_id' => $userId,
            'nama_tingkat' => $nama,
            'urutan' => $urutan,
            'batas_porsi' => $batasPorsi,
            'is_default' => 0,
            'usage_count' => 0,
        ];
    }

    /**
     * Memperbarui tingkat anggaran milik user. Tingkat bawaan hanya boleh mengubah batas_porsi.
     *
     * @param PDO        $pdo        Koneksi PDO
     * @param int        $userId     ID pengguna
     * @param int        $id         ID tingkat anggaran
     * @param string     $nama       Nama baru (diabaikan untuk tingkat bawaan)
     * @param int        $urutan     Urutan baru (diabaikan untuk tingkat bawaan)
     * @param float|null $batasPorsi Batas porsi baru (0..100 atau null)
     * @return array<string,mixed> Data tingkat setelah diperbarui
     */
    public static function update(PDO $pdo, int $userId, int $id, string $nama, int $urutan, ?float $batasPorsi): array
    {
        $stmt = $pdo->prepare("SELECT * FROM tb_tingkat_anggaran WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $existing = $stmt->fetch();
        if (!$existing) {
            throw new RuntimeException('Tingkat anggaran tidak ditemukan.');
        }

        if ($batasPorsi !== null && ($batasPorsi < 0 || $batasPorsi > 100)) {
            throw new InvalidArgumentException('Batas porsi harus antara 0 sampai 100 atau dikosongkan.');
        }

        $isDefault = (int) $existing['is_default'] === 1;
        if ($isDefault) {
            $stmtUpd = $pdo->prepare("UPDATE tb_tingkat_anggaran SET batas_porsi = ? WHERE id = ? AND user_id = ?");
            $stmtUpd->execute([$batasPorsi, $id, $userId]);
            $namaFinal = $existing['nama_tingkat'];
            $urutanFinal = (int) $existing['urutan'];
        } else {
            $nama = trim($nama);
            if ($nama === '' || mb_strlen($nama) > 50) {
                throw new InvalidArgumentException('Nama tingkat wajib diisi (maksimal 50 karakter).');
            }
            if ($urutan < 1 || $urutan > 20) {
                throw new InvalidArgumentException('Urutan harus bernilai antara 1 sampai 20.');
            }
            $stmtDup = $pdo->prepare("
                SELECT id FROM tb_tingkat_anggaran
                WHERE user_id = ? AND LOWER(nama_tingkat) = LOWER(?) AND id != ?
            ");
            $stmtDup->execute([$userId, $nama, $id]);
            if ($stmtDup->fetch()) {
                throw new InvalidArgumentException('Nama tingkat sudah terdaftar.');
            }
            $stmtUpd = $pdo->prepare("
                UPDATE tb_tingkat_anggaran
                SET nama_tingkat = ?, urutan = ?, batas_porsi = ?
                WHERE id = ? AND user_id = ?
            ");
            $stmtUpd->execute([$nama, $urutan, $batasPorsi, $id, $userId]);
            $namaFinal = $nama;
            $urutanFinal = $urutan;
        }

        return [
            'id' => $id,
            'user_id' => $userId,
            'nama_tingkat' => $namaFinal,
            'urutan' => $urutanFinal,
            'batas_porsi' => $batasPorsi,
            'is_default' => $isDefault ? 1 : 0,
        ];
    }

    /**
     * Menghapus tingkat anggaran kustom milik user jika tidak sedang dipakai anggaran mana pun.
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @param int $id     ID tingkat anggaran
     * @return string Nama tingkat yang dihapus
     */
    public static function delete(PDO $pdo, int $userId, int $id): string
    {
        $stmt = $pdo->prepare("SELECT id, nama_tingkat, is_default FROM tb_tingkat_anggaran WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $existing = $stmt->fetch();
        if (!$existing) {
            throw new RuntimeException('Tingkat anggaran tidak ditemukan.');
        }
        if ((int) $existing['is_default'] === 1) {
            throw new InvalidArgumentException('Tingkat bawaan tidak dapat dihapus.');
        }

        $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM tb_anggaran WHERE tingkat_id = ?");
        $stmtCnt->execute([$id]);
        $used = (int) $stmtCnt->fetchColumn();
        if ($used > 0) {
            throw new InvalidArgumentException("Tingkat masih dipakai oleh {$used} anggaran.");
        }

        $stmtDel = $pdo->prepare("DELETE FROM tb_tingkat_anggaran WHERE id = ? AND user_id = ?");
        $stmtDel->execute([$id, $userId]);

        return $existing['nama_tingkat'];
    }
}
