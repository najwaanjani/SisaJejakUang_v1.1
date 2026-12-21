<?php
declare(strict_types=1);

namespace App\Services;

use App\Domain\BudgetPeriod;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Pengelolaan evaluasi aturan pemicu notifikasi anggaran dan CRUD notifikasi dalam aplikasi.
 */
final class NotificationService
{
    /**
     * Mengevaluasi satu anggaran pada bulan berjalan dan menyisipkan notifikasi baru bila memenuhi aturan 4.9.
     *
     * @param PDO                    $pdo        Koneksi PDO
     * @param int                    $userId     ID pengguna pemilik anggaran
     * @param int                    $anggaranId ID anggaran
     * @param DateTimeImmutable|null $today      Tanggal acuan (default hari ini Asia/Jakarta)
     * @return array<int,array<string,mixed>> Daftar notifikasi yang baru dibuat pada evaluasi ini
     */
    public static function evaluateBudget(
        PDO $pdo,
        int $userId,
        int $anggaranId,
        ?DateTimeImmutable $today = null
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $periode = BudgetPeriod::periodKey($today);
        $monthStart = $today->format('Y-m-01');
        $nextMonthStart = (new DateTimeImmutable($monthStart, $tz))->modify('+1 month')->format('Y-m-d');
        $day = (int) $today->format('j');
        $daysInMonth = (int) $today->format('t');

        $stmt = $pdo->prepare("
            SELECT a.id, a.buku_tabungan_id, a.nama_anggaran, a.batas_limit,
                   p.limit_efektif,
                   COALESCE((
                       SELECT SUM(t.nominal)
                       FROM tb_transaksi t
                       WHERE t.anggaran_id = a.id
                         AND t.tanggal_transaksi >= ?
                         AND t.tanggal_transaksi < ?
                   ), 0) AS terpakai
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            LEFT JOIN tb_periode_anggaran p ON p.anggaran_id = a.id AND p.periode = ?
            WHERE a.id = ? AND (b.user_id = ? OR EXISTS (SELECT 1 FROM tb_buku_tabungan_members btm WHERE btm.buku_tabungan_id = b.id AND btm.user_id = ?))
        ");
        $stmt->execute([$monthStart, $nextMonthStart, $periode, $anggaranId, $userId, $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return [];
        }

        $limit = $row['limit_efektif'] !== null ? (float) $row['limit_efektif'] : (float) $row['batas_limit'];
        if ($limit <= 0) {
            return [];
        }

        $terpakai = (float) $row['terpakai'];
        $u = $terpakai / $limit;
        $nama = (string) $row['nama_anggaran'];

        $jenis = null;
        $judul = '';
        $pesan = '';

        if ($u >= 1.0) {
            $jenis = 'BUDGET_100';
            $pct = round($u * 100, 1);
            $judul = "Anggaran {$nama} Terlampaui";
            $pesan = "Pemakaian anggaran {$nama} telah mencapai {$pct}% dari limit efektif bulan {$periode}.";
        } elseif ($u >= 0.8) {
            $jenis = 'BUDGET_80';
            $pct = round($u * 100, 1);
            $judul = "Anggaran {$nama} Mencapai {$pct}%";
            $pesan = "Pemakaian anggaran {$nama} sudah melewati 80% ({$pct}%) dari limit efektif bulan {$periode}.";
        } else {
            $pace = BudgetPeriod::paceStatus($terpakai, $limit, $day, $daysInMonth);
            if ($pace === 'Kritis') {
                $jenis = 'BUDGET_KRITIS';
                $judul = "Laju Anggaran {$nama} Kritis";
                $pesan = "Dengan laju pengeluaran saat ini, anggaran {$nama} diperkirakan melebihi 120% limit sebelum akhir bulan.";
            } elseif ($pace === 'Waspada') {
                $jenis = 'BUDGET_WASPADA';
                $judul = "Laju Anggaran {$nama} Waspada";
                $pesan = "Dengan laju pengeluaran saat ini, anggaran {$nama} diperkirakan melewati limit sebelum akhir bulan.";
            }
        }

        if ($jenis === null) {
            return [];
        }

        $targetUsers = BookAccessService::bookUserIds($pdo, (int) $row['buku_tabungan_id']);
        if ($targetUsers === []) {
            $targetUsers = [$userId];
        }

        $stmtIns = $pdo->prepare("
            INSERT IGNORE INTO tb_notifikasi (user_id, anggaran_id, jenis, periode, judul, pesan)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $judulShort = mb_substr($judul, 0, 120);
        $pesanShort = mb_substr($pesan, 0, 500);

        $inserted = [];
        foreach ($targetUsers as $uid) {
            $stmtIns->execute([
                $uid,
                $anggaranId,
                $jenis,
                $periode,
                $judulShort,
                $pesanShort,
            ]);

            if ($stmtIns->rowCount() === 1) {
                $inserted[] = [
                    'id' => (int) $pdo->lastInsertId(),
                    'user_id' => $uid,
                    'anggaran_id' => $anggaranId,
                    'jenis' => $jenis,
                    'periode' => $periode,
                    'judul' => $judulShort,
                    'pesan' => $pesanShort,
                    'is_read' => 0,
                ];
            }
        }

        return $inserted;
    }

    /**
     * Mengevaluasi seluruh anggaran milik user dan buku bersama di bulan berjalan.
     *
     * @param PDO                    $pdo    Koneksi PDO
     * @param int                    $userId ID pengguna
     * @param DateTimeImmutable|null $today  Tanggal acuan
     * @return array<int,array<string,mixed>> Daftar notifikasi baru yang tercipta
     */
    public static function evaluateAll(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): array
    {
        $cond = BookAccessService::accessSqlCondition('b');
        $stmt = $pdo->prepare("
            SELECT a.id
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            WHERE {$cond}
        ");
        $stmt->execute([$userId, $userId]);
        $created = [];
        foreach ($stmt->fetchAll() as $row) {
            foreach (self::evaluateBudget($pdo, $userId, (int) $row['id'], $today) as $n) {
                $created[] = $n;
            }
        }
        return $created;
    }

    /**
     * Mengambil daftar notifikasi milik user.
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @return array<int,array<string,mixed>> Daftar notifikasi milik user
     */
    public static function list(PDO $pdo, int $userId): array
    {
        $stmt = $pdo->prepare("
            SELECT n.id, n.user_id, n.anggaran_id, n.jenis, n.periode, n.judul, n.pesan, n.is_read, n.created_at,
                   a.nama_anggaran
            FROM tb_notifikasi n
            LEFT JOIN tb_anggaran a ON n.anggaran_id = a.id
            WHERE n.user_id = ?
            ORDER BY n.is_read ASC, n.created_at DESC, n.id DESC
        ");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['user_id'] = (int) $r['user_id'];
            $r['anggaran_id'] = (int) $r['anggaran_id'];
            $r['is_read'] = (int) $r['is_read'];
        }
        return $rows;
    }

    /**
     * Menghitung jumlah notifikasi yang belum dibaca milik user.
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @return int Jumlah notifikasi belum dibaca
     */
    public static function unreadCount(PDO $pdo, int $userId): int
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM tb_notifikasi WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Menandai satu notifikasi milik user sebagai sudah dibaca.
     *
     * @param PDO $pdo     Koneksi PDO
     * @param int $userId  ID pengguna
     * @param int $notifId ID notifikasi
     * @return bool True jika notifikasi ditemukan (milik user)
     */
    public static function markRead(PDO $pdo, int $userId, int $notifId): bool
    {
        $stmt = $pdo->prepare("SELECT id FROM tb_notifikasi WHERE id = ? AND user_id = ?");
        $stmt->execute([$notifId, $userId]);
        if (!$stmt->fetch()) {
            return false;
        }
        $upd = $pdo->prepare("UPDATE tb_notifikasi SET is_read = 1 WHERE id = ? AND user_id = ?");
        $upd->execute([$notifId, $userId]);
        return true;
    }

    /**
     * Menandai seluruh notifikasi milik user sebagai sudah dibaca.
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @return int Jumlah baris yang berubah
     */
    public static function markAllRead(PDO $pdo, int $userId): int
    {
        $stmt = $pdo->prepare("UPDATE tb_notifikasi SET is_read = 1 WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
        return $stmt->rowCount();
    }

    /**
     * Menghapus satu notifikasi milik user.
     *
     * @param PDO $pdo     Koneksi PDO
     * @param int $userId  ID pengguna
     * @param int $notifId ID notifikasi
     * @return bool True jika berhasil dihapus, false jika tidak ditemukan atau bukan milik user
     */
    public static function delete(PDO $pdo, int $userId, int $notifId): bool
    {
        $stmt = $pdo->prepare("DELETE FROM tb_notifikasi WHERE id = ? AND user_id = ?");
        $stmt->execute([$notifId, $userId]);
        return $stmt->rowCount() > 0;
    }
}
