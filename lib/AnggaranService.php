<?php
declare(strict_types=1);

/**
 * Pengelolaan CRUD anggaran dengan dukungan tingkat anggaran dan periode bulanan (payload 7.3).
 */
final class AnggaranService
{
    /**
     * Membangun payload anggaran per buku untuk periode berjalan sesuai spesifikasi 7.3.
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

        $stmt = $pdo->prepare("
            SELECT a.id, a.buku_tabungan_id, a.nama_anggaran, a.batas_limit, a.tingkat_id,
                   a.created_at, a.updated_at,
                   t.nama_tingkat,
                   p.limit_dasar, p.bawa_sisa, p.limit_efektif,
                   COALESCE((
                       SELECT SUM(trx.nominal)
                       FROM tb_transaksi trx
                       WHERE trx.anggaran_id = a.id
                         AND trx.tanggal_transaksi >= ?
                         AND trx.tanggal_transaksi < ?
                   ), 0) AS terpakai_bulan_ini
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            JOIN tb_tingkat_anggaran t ON a.tingkat_id = t.id
            LEFT JOIN tb_periode_anggaran p ON p.anggaran_id = a.id AND p.periode = ?
            WHERE a.buku_tabungan_id = ? AND b.user_id = ?
            ORDER BY a.id ASC
        ");
        $stmt->execute([$monthStart, $nextMonthStart, $periode, $bukuTabunganId, $userId]);
        $rows = $stmt->fetchAll();

        $result = [];
        foreach ($rows as $r) {
            $limitDasar = $r['limit_dasar'] !== null ? (float) $r['limit_dasar'] : (float) $r['batas_limit'];
            $bawaSisa = $r['bawa_sisa'] !== null ? (float) $r['bawa_sisa'] : 0.0;
            $limitEfektif = $r['limit_efektif'] !== null ? (float) $r['limit_efektif'] : $limitDasar;
            $terpakai = (float) $r['terpakai_bulan_ini'];
            $persen = $limitEfektif > 0 ? round(($terpakai / $limitEfektif) * 100, 1) : 0.0;
            $statusLaju = BudgetPeriod::paceStatus($terpakai, $limitEfektif, $day, $daysInMonth);

            $result[] = [
                'id'                 => (int) $r['id'],
                'buku_tabungan_id'   => (int) $r['buku_tabungan_id'],
                'nama_anggaran'      => (string) $r['nama_anggaran'],
                'batas_limit'        => (string) $r['batas_limit'],
                'tingkat_id'         => (int) $r['tingkat_id'],
                'nama_tingkat'       => (string) $r['nama_tingkat'],
                'limit_dasar'        => $limitDasar,
                'bawa_sisa'          => $bawaSisa,
                'limit_efektif'      => $limitEfektif,
                'terpakai_bulan_ini' => $terpakai,
                'persen_terpakai'    => $persen,
                'status_laju'        => $statusLaju,
                'periode'            => $periode,
                'created_at'         => $r['created_at'],
                'updated_at'         => $r['updated_at'],
            ];
        }
        return $result;
    }

    /**
     * Membuat pos anggaran baru beserta baris periode bulan berjalan.
     *
     * @param PDO                    $pdo            Koneksi PDO
     * @param int                    $userId         ID pengguna
     * @param int                    $bukuTabunganId ID buku tabungan
     * @param string                 $namaAnggaran   Nama anggaran
     * @param float                  $batasLimit     Limit dasar anggaran
     * @param int|null               $tingkatId      ID tingkat (opsional; default Sekunder)
     * @param string|null            $actorEmail     Email aktor untuk log sistem
     * @param DateTimeImmutable|null $today          Tanggal acuan
     * @return array<string,mixed> Data anggaran baru berformat 7.3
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

        $stmtBook = $pdo->prepare("SELECT nama_buku, saldo_saat_ini FROM tb_buku_tabungan WHERE id = ? AND user_id = ?");
        $stmtBook->execute([$bukuTabunganId, $userId]);
        $book = $stmtBook->fetch();
        if (!$book) {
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
        if ($tingkatId === null || $tingkatId <= 0) {
            $tingkatId = TingkatService::getDefaultSekunderId($pdo, $userId);
        }
        $stmtTier = $pdo->prepare("SELECT id, nama_tingkat FROM tb_tingkat_anggaran WHERE id = ? AND user_id = ?");
        $stmtTier->execute([$tingkatId, $userId]);
        $tier = $stmtTier->fetch();
        if (!$tier) {
            throw new InvalidArgumentException('Tingkat anggaran tidak valid.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$bukuTabunganId, $namaAnggaran, $batasLimit, $tingkatId]);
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
        return [
            'id'                 => $newId,
            'buku_tabungan_id'   => $bukuTabunganId,
            'nama_anggaran'      => $namaAnggaran,
            'batas_limit'        => number_format($batasLimit, 2, '.', ''),
            'tingkat_id'         => $tingkatId,
            'nama_tingkat'       => (string) $tier['nama_tingkat'],
            'limit_dasar'        => $batasLimit,
            'bawa_sisa'          => 0.0,
            'limit_efektif'      => $batasLimit,
            'terpakai_bulan_ini' => 0.0,
            'persen_terpakai'    => 0.0,
            'status_laju'        => 'Normal',
            'periode'            => BudgetPeriod::periodKey($today),
        ];
    }

    /**
     * Memperbarui anggaran dan limit dasar periode berjalan.
     *
     * @param PDO                    $pdo          Koneksi PDO
     * @param int                    $userId       ID pengguna
     * @param int                    $id           ID anggaran
     * @param string                 $namaAnggaran Nama anggaran baru
     * @param float                  $batasLimit   Limit dasar baru
     * @param int|null               $tingkatId    ID tingkat baru (opsional)
     * @param string|null            $actorEmail   Email aktor untuk log sistem
     * @param DateTimeImmutable|null $today        Tanggal acuan
     * @return array<string,mixed> Data anggaran terbarui berformat 7.3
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
            WHERE a.id = ? AND b.user_id = ?
        ");
        $stmt->execute([$id, $userId]);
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

        $finalTingkatId = (int) $budget['tingkat_id'];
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
            WHERE a.id = ? AND b.user_id = ?
        ");
        $stmt->execute([$id, $userId]);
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
