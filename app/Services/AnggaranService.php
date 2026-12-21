<?php
declare(strict_types=1);

namespace App\Services;

use App\Domain\BudgetPeriod;
use App\Domain\ScoringConfig;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Pengelolaan CRUD anggaran dengan dukungan tingkat anggaran opsional (nullable -> fallback Tersier)
 * dan periode bulanan (payload v2 §7.3).
 */
final class AnggaranService
{
    /**
     * Membangun payload anggaran per buku untuk periode berjalan sesuai spesifikasi v2 §7.3.
     *
     * @param PDO                    $pdo            Koneksi PDO
     * @param int                    $userId         ID pengguna
     * @param int                    $bukuTabunganId ID buku tabungan
     * @param DateTimeImmutable|null $today          Tanggal acuan
     * @return array<int,array<string,mixed>> Daftar anggaran lengkap dengan field periode
     */
    public static function listByBook(
        PDO $pdo,
        int $userId,
        int $bukuTabunganId,
        ?DateTimeImmutable $today = null
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $periode = BudgetPeriod::periodKey($today);
        $monthStart = $today->format('Y-m-01');
        $nextMonthStart = (new DateTimeImmutable($monthStart, $tz))->modify('+1 month')->format('Y-m-d');
        $day = (int) $today->format('j');
        $daysInMonth = (int) $today->format('t');
        $cfg = ScoringConfig::defaults();
        $fallbackName = (string) ($cfg['tingkat_fallback'] ?? 'Tersier');

        $stmt = $pdo->prepare("
            SELECT a.id, a.buku_tabungan_id, a.nama_anggaran, a.batas_limit, a.tingkat_id,
                   a.created_at, a.updated_at,
                   t.nama_tingkat,
                   p.limit_dasar, p.bawa_sisa, p.limit_efektif,
                   (
                       SELECT MIN(p0.periode)
                       FROM tb_periode_anggaran p0
                       WHERE p0.anggaran_id = a.id
                   ) AS periode_pertama,
                   COALESCE((
                       SELECT SUM(trx.nominal)
                       FROM tb_transaksi trx
                       WHERE trx.anggaran_id = a.id
                         AND trx.tanggal_transaksi >= ?
                         AND trx.tanggal_transaksi < ?
                   ), 0) AS terpakai_bulan_ini
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            LEFT JOIN tb_tingkat_anggaran t ON a.tingkat_id = t.id
            LEFT JOIN tb_periode_anggaran p ON p.anggaran_id = a.id AND p.periode = ?
            WHERE a.buku_tabungan_id = ? AND (b.user_id = ? OR EXISTS (SELECT 1 FROM tb_buku_tabungan_members btm WHERE btm.buku_tabungan_id = b.id AND btm.user_id = ?))
            ORDER BY a.id ASC
        ");
        $stmt->execute([$monthStart, $nextMonthStart, $periode, $bukuTabunganId, $userId, $userId]);
        $rows = $stmt->fetchAll();

        $result = [];
        foreach ($rows as $r) {
            $limitDasar = $r['limit_dasar'] !== null ? (float) $r['limit_dasar'] : (float) $r['batas_limit'];
            $bawaSisa = $r['bawa_sisa'] !== null ? (float) $r['bawa_sisa'] : 0.0;
            $limitEfektif = $r['limit_efektif'] !== null ? (float) $r['limit_efektif'] : $limitDasar;
            $terpakai = (float) $r['terpakai_bulan_ini'];
            $persen = $limitEfektif > 0 ? round(($terpakai / $limitEfektif) * 100, 1) : 0.0;
            $statusLaju = BudgetPeriod::paceStatus($terpakai, $limitEfektif, $day, $daysInMonth, $cfg);

            $tingkatId = $r['tingkat_id'] !== null ? (int) $r['tingkat_id'] : null;
            $tingkatOtomatis = $tingkatId === null;
            $namaTingkat = $tingkatOtomatis ? $fallbackName : (string) $r['nama_tingkat'];
            $periodePertama = $r['periode_pertama'] !== null
                ? (string) $r['periode_pertama']
                : substr((string) $r['created_at'], 0, 7);

            $result[] = [
                'id'                 => (int) $r['id'],
                'buku_tabungan_id'   => (int) $r['buku_tabungan_id'],
                'nama_anggaran'      => (string) $r['nama_anggaran'],
                'batas_limit'        => (string) $r['batas_limit'],
                'tingkat_id'         => $tingkatId,
                'nama_tingkat'       => $namaTingkat,
                'tingkat_otomatis'   => $tingkatOtomatis,
                'limit_dasar'        => $limitDasar,
                'bawa_sisa'          => $bawaSisa,
                'limit_efektif'      => $limitEfektif,
                'terpakai_bulan_ini' => $terpakai,
                'persen_terpakai'    => $persen,
                'status_laju'        => $statusLaju,
                'periode'            => $periode,
                'periode_pertama'    => $periodePertama,
                'created_at'         => $r['created_at'],
                'updated_at'         => $r['updated_at'],
            ];
        }
        return $result;
    }

    /**
     * Membuat pos anggaran baru beserta baris periode bulan berjalan.
     * Bila $tingkatId null/kosong, tingkat_id dibiarkan NULL (otomatis dihitung Tersier saat dibaca).
     *
     * @param PDO                    $pdo            Koneksi PDO
     * @param int                    $userId         ID pengguna
     * @param int                    $bukuTabunganId ID buku tabungan
     * @param string                 $namaAnggaran   Nama anggaran
     * @param float                  $batasLimit     Limit dasar anggaran
     * @param int|null               $tingkatId      ID tingkat (opsional; NULL = otomatis Tersier)
     * @param string|null            $actorEmail     Email aktor untuk log sistem
     * @param DateTimeImmutable|null $today          Tanggal acuan
     * @return array<string,mixed> Data anggaran baru berformat v2 §7.3
     */
    public static function create(
        PDO $pdo,
        int $userId,
        int $bukuTabunganId,
        string $namaAnggaran,
        float $batasLimit,
        ?int $tingkatId = null,
        ?string $actorEmail = null,
        ?DateTimeImmutable $today = null
    ): array {
        $namaAnggaran = trim($namaAnggaran);
        if ($bukuTabunganId <= 0 || $namaAnggaran === '' || $batasLimit <= 0) {
            throw new InvalidArgumentException('Semua kolom anggaran wajib diisi dengan valid.');
        }

        $stmtBook = $pdo->prepare("SELECT nama_buku, saldo_saat_ini FROM tb_buku_tabungan WHERE id = ?");
        $stmtBook->execute([$bukuTabunganId]);
        $book = $stmtBook->fetch();
        if (!$book || !BookAccessService::canEdit($pdo, $bukuTabunganId, $userId)) {
            throw new RuntimeException('Buku tabungan tidak ditemukan.');
        }

        if ($batasLimit > (float) $book['saldo_saat_ini']) {
            throw new InvalidArgumentException(
                'Gagal: Batas anggaran (Rp ' . number_format($batasLimit, 0, ',', '.')
                . ') tidak boleh melebihi saldo buku tabungan saat ini (Rp '
                . number_format((float) $book['saldo_saat_ini'], 0, ',', '.') . ').'
            );
        }

        TingkatService::ensureDefaults($pdo, $userId);
        $finalTingkatId = null;
        if ($tingkatId !== null && $tingkatId > 0) {
            $stmtTier = $pdo->prepare("SELECT id FROM tb_tingkat_anggaran WHERE id = ? AND user_id = ?");
            $stmtTier->execute([$tingkatId, $userId]);
            if (!$stmtTier->fetch()) {
                throw new InvalidArgumentException('Tingkat anggaran tidak valid.');
            }
            $finalTingkatId = $tingkatId;
        }

        $stmt = $pdo->prepare("
            INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$bukuTabunganId, $namaAnggaran, $batasLimit, $finalTingkatId]);
        $newId = (int) $pdo->lastInsertId();

        BudgetPeriodService::ensurePeriodOnCreate($pdo, $newId, $batasLimit, $today);

        if ($actorEmail !== null) {
            SystemLogger::write($pdo, $actorEmail, "Membuat Anggaran: {$namaAnggaran} di buku " . $book['nama_buku']);
        }

        $list = self::listByBook($pdo, $userId, $bukuTabunganId, $today);
        foreach ($list as $item) {
            if ($item['id'] === $newId) {
                return $item;
            }
        }

        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $cfg = ScoringConfig::defaults();
        return [
            'id'                 => $newId,
            'buku_tabungan_id'   => $bukuTabunganId,
            'nama_anggaran'      => $namaAnggaran,
            'batas_limit'        => number_format($batasLimit, 2, '.', ''),
            'tingkat_id'         => $finalTingkatId,
            'nama_tingkat'       => (string) ($cfg['tingkat_fallback'] ?? 'Tersier'),
            'tingkat_otomatis'   => $finalTingkatId === null,
            'limit_dasar'        => $batasLimit,
            'bawa_sisa'          => 0.0,
            'limit_efektif'      => $batasLimit,
            'terpakai_bulan_ini' => 0.0,
            'persen_terpakai'    => 0.0,
            'status_laju'        => 'Normal',
            'periode'            => BudgetPeriod::periodKey($today),
            'periode_pertama'    => BudgetPeriod::periodKey($today),
        ];
    }

    /**
     * Memperbarui anggaran, tingkat (boleh NULL = otomatis Tersier), dan limit dasar periode berjalan.
     *
     * @param PDO                    $pdo          Koneksi PDO
     * @param int                    $userId       ID pengguna
     * @param int                    $id           ID anggaran
     * @param string                 $namaAnggaran Nama anggaran baru
     * @param float                  $batasLimit   Limit dasar baru
     * @param int|null               $tingkatId    ID tingkat baru (null = otomatis Tersier)
     * @param string|null            $actorEmail   Email aktor untuk log sistem
     * @param DateTimeImmutable|null $today        Tanggal acuan
     * @return array<string,mixed> Data anggaran terbarui berformat v2 §7.3
     */
    public static function update(
        PDO $pdo,
        int $userId,
        int $id,
        string $namaAnggaran,
        float $batasLimit,
        ?int $tingkatId = null,
        ?string $actorEmail = null,
        ?DateTimeImmutable $today = null
    ): array {
        $namaAnggaran = trim($namaAnggaran);
        if ($id <= 0 || $namaAnggaran === '' || $batasLimit <= 0) {
            throw new InvalidArgumentException('Semua kolom anggaran wajib diisi dengan valid.');
        }

        $stmt = $pdo->prepare("
            SELECT a.id, a.buku_tabungan_id, a.tingkat_id, b.nama_buku, b.saldo_saat_ini
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            WHERE a.id = ? AND (b.user_id = ? OR EXISTS (SELECT 1 FROM tb_buku_tabungan_members btm WHERE btm.buku_tabungan_id = b.id AND btm.user_id = ? AND btm.role IN ('owner', 'editor')))
        ");
        $stmt->execute([$id, $userId, $userId]);
        $budget = $stmt->fetch();
        if (!$budget) {
            throw new RuntimeException('Anggaran tidak ditemukan atau bukan milik Anda.');
        }

        if ($batasLimit > (float) $budget['saldo_saat_ini']) {
            throw new InvalidArgumentException(
                'Gagal: Batas anggaran (Rp ' . number_format($batasLimit, 0, ',', '.')
                . ') tidak boleh melebihi saldo buku tabungan saat ini (Rp '
                . number_format((float) $budget['saldo_saat_ini'], 0, ',', '.') . ').'
            );
        }

        $finalTingkatId = null;
        if ($tingkatId !== null && $tingkatId > 0) {
            $stmtTier = $pdo->prepare("SELECT id FROM tb_tingkat_anggaran WHERE id = ? AND user_id = ?");
            $stmtTier->execute([$tingkatId, $userId]);
            if (!$stmtTier->fetch()) {
                throw new InvalidArgumentException('Tingkat anggaran tidak valid.');
            }
            $finalTingkatId = $tingkatId;
        }

        $stmtUpd = $pdo->prepare("
            UPDATE tb_anggaran
            SET nama_anggaran = ?, batas_limit = ?, tingkat_id = ?
            WHERE id = ?
        ");
        $stmtUpd->execute([$namaAnggaran, $batasLimit, $finalTingkatId, $id]);

        BudgetPeriodService::updateLimitDasar($pdo, $id, $batasLimit, $today);

        if ($actorEmail !== null) {
            SystemLogger::write(
                $pdo,
                $actorEmail,
                "Mengubah Anggaran ID {$id}: {$namaAnggaran} menjadi limit Rp " . number_format($batasLimit, 0, ',', '.')
            );
        }

        $list = self::listByBook($pdo, $userId, (int) $budget['buku_tabungan_id'], $today);
        foreach ($list as $item) {
            if ($item['id'] === $id) {
                return $item;
            }
        }
        return ['id' => $id, 'buku_tabungan_id' => (int) $budget['buku_tabungan_id']];
    }

    /**
     * Menghapus anggaran milik user.
     *
     * @param PDO         $pdo        Koneksi PDO
     * @param int         $userId     ID pengguna
     * @param int         $id         ID anggaran
     * @param string|null $actorEmail Email aktor untuk log sistem
     * @return void
     */
    public static function delete(PDO $pdo, int $userId, int $id, ?string $actorEmail = null): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID anggaran tidak valid.');
        }

        $stmt = $pdo->prepare("
            SELECT a.nama_anggaran, b.nama_buku
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            WHERE a.id = ? AND (b.user_id = ? OR EXISTS (SELECT 1 FROM tb_buku_tabungan_members btm WHERE btm.buku_tabungan_id = b.id AND btm.user_id = ? AND btm.role IN ('owner', 'editor')))
        ");
        $stmt->execute([$id, $userId, $userId]);
        $budget = $stmt->fetch();
        if (!$budget) {
            throw new RuntimeException('Anggaran tidak ditemukan atau bukan milik Anda.');
        }

        $stmtDel = $pdo->prepare("DELETE FROM tb_anggaran WHERE id = ?");
        $stmtDel->execute([$id]);

        if ($actorEmail !== null) {
            SystemLogger::write($pdo, $actorEmail, "Menghapus Anggaran: " . $budget['nama_anggaran'] . " dari " . $budget['nama_buku']);
        }
    }
}
