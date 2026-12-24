<?php
declare(strict_types=1);

/**
 * Pengelolaan 3 tingkat anggaran tetap (Primer, Sekunder, Tersier) beserta skor penalti harian kustom per pengguna.
 */
final class TingkatService
{
    /**
     * Menanamkan tiga tingkat bawaan (Primer, Sekunder, Tersier) beserta penalti default (1, 3, 5).
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @return void
     */
    public static function seedDefaults(PDO $pdo, int $userId): void
    {
        $cfg = ScoringConfig::defaults();
        $stmt = $pdo->prepare("
            INSERT IGNORE INTO tb_tingkat_anggaran (user_id, nama_tingkat, urutan, skor_penalti, is_default)
            VALUES (?, ?, ?, ?, 1)
        ");
        $defaults = [
            ['Primer', 1, (float) $cfg['penalti_default_primer']],
            ['Sekunder', 2, (float) $cfg['penalti_default_sekunder']],
            ['Tersier', 3, (float) $cfg['penalti_default_tersier']],
        ];
        foreach ($defaults as [$nama, $urutan, $penalti]) {
            $stmt->execute([$userId, $nama, $urutan, $penalti]);
        }
    }

    /**
     * Memastikan user memiliki 3 tingkat tetap (lazy seeding untuk user lama).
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
     * Mengambil 3 tingkat tetap milik user, diurutkan menurut (urutan, id).
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @return array<int,array<string,mixed>> Daftar tingkat anggaran
     */
    public static function list(PDO $pdo, int $userId): array
    {
        self::ensureDefaults($pdo, $userId);
        $stmt = $pdo->prepare("
            SELECT t.id, t.user_id, t.nama_tingkat, t.urutan, t.skor_penalti, t.is_default,
                   t.created_at, t.updated_at,
                   COUNT(a.id) AS usage_count
            FROM tb_tingkat_anggaran t
            LEFT JOIN tb_anggaran a ON a.tingkat_id = t.id
            WHERE t.user_id = ? AND t.is_default = 1
            GROUP BY t.id
            ORDER BY t.urutan ASC, t.id ASC
        ");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['user_id'] = (int) $r['user_id'];
            $r['urutan'] = (int) $r['urutan'];
            $r['skor_penalti'] = (float) $r['skor_penalti'];
            $r['is_default'] = (int) $r['is_default'];
            $r['usage_count'] = (int) $r['usage_count'];
        }
        return $rows;
    }

    /**
     * Penambahan tingkat baru dinonaktifkan (hanya 3 tingkat tetap: Primer, Sekunder, Tersier).
     *
     * @throws InvalidArgumentException Selalu dilempar karena tingkat dikunci 3 jenis tetap
     */
    public static function create(PDO $pdo, int $userId, string $nama, int $urutan, float $skorPenalti): array
    {
        throw new InvalidArgumentException(
            'Penambahan tingkat anggaran baru tidak diizinkan. Hanya tersedia 3 tingkat tetap: Primer, Sekunder, dan Tersier.'
        );
    }

    /**
     * Memperbarui skor penalti harian milik salah satu dari 3 tingkat tetap user.
     * Nama dan urutan tingkat tetap dikunci.
     *
     * @param PDO   $pdo         Koneksi PDO
     * @param int   $userId      ID pengguna
     * @param int   $id          ID tingkat anggaran
     * @param float $skorPenalti Besaran penalti per hari pinjam (0..100, nilai negatif dinormalisasi ke besaran positif)
     * @return array<string,mixed> Data tingkat setelah diperbarui
     */
    public static function update(PDO $pdo, int $userId, int $id, float $skorPenalti): array
    {
        self::ensureDefaults($pdo, $userId);
        $stmt = $pdo->prepare("SELECT * FROM tb_tingkat_anggaran WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $existing = $stmt->fetch();
        if (!$existing) {
            throw new RuntimeException('Tingkat anggaran tidak ditemukan.');
        }

        if (!is_finite($skorPenalti) || abs($skorPenalti) > 100.0) {
            throw new InvalidArgumentException('Skor penalti harian harus bernilai antara 0 sampai 100 poin per hari.');
        }

        $besaran = round(abs($skorPenalti), 2);
        $stmtUpd = $pdo->prepare("UPDATE tb_tingkat_anggaran SET skor_penalti = ? WHERE id = ? AND user_id = ?");
        $stmtUpd->execute([$besaran, $id, $userId]);

        return [
            'id'           => $id,
            'user_id'      => $userId,
            'nama_tingkat' => (string) $existing['nama_tingkat'],
            'urutan'       => (int) $existing['urutan'],
            'skor_penalti' => $besaran,
            'is_default'   => (int) $existing['is_default'],
        ];
    }

    /**
     * Penghapusan tingkat dinonaktifkan (ketiga tingkat tetap tidak dapat dihapus).
     *
     * @throws RuntimeException|InvalidArgumentException
     */
    public static function delete(PDO $pdo, int $userId, int $id): string
    {
        $stmt = $pdo->prepare("SELECT id FROM tb_tingkat_anggaran WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        if (!$stmt->fetch()) {
            throw new RuntimeException('Tingkat anggaran tidak ditemukan.');
        }
        throw new InvalidArgumentException('Tingkat bawaan (Primer, Sekunder, Tersier) tidak dapat dihapus.');
    }
}
