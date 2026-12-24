<?php
declare(strict_types=1);

/**
 * Pengelolaan CRUD transaksi pengeluaran secara atomik (v2 §6.6):
 * mengizinkan transaksi di bulan mana pun sejak bulan pembuatan buku hingga hari ini,
 * menjaga periode lampau dan snapshot skor tetap beku, serta mengevaluasi notifikasi hanya di bulan berjalan.
 */
final class TransaksiService
{
    /**
     * Memvalidasi format tanggal 'YYYY-MM-DD' dan memastikan tidak berada di masa depan.
     *
     * @param string                 $tanggal Tanggal format 'YYYY-MM-DD'
     * @param DateTimeImmutable|null $today   Tanggal acuan (default hari ini Asia/Jakarta)
     * @return string Tanggal tervalidasi ('Y-m-d')
     */
    public static function validateDate(string $tanggal, ?DateTimeImmutable $today = null): string
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $tanggal = trim($tanggal);

        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal, $tz);
        if (!$d || $d->format('Y-m-d') !== $tanggal) {
            throw new InvalidArgumentException('Format tanggal transaksi tidak valid.');
        }

        if ($tanggal > $today->format('Y-m-d')) {
            throw new InvalidArgumentException('Tanggal transaksi tidak boleh di masa depan.');
        }

        return $tanggal;
    }

    /**
     * Menyimpan bukti struk base64 ke folder privat storage/receipts/{user_id}/{YYYY-MM}/ atau mempertahankan path yang sudah valid.
     *
     * @param string|null $buktiRaw Data URI base64 atau path relatif gambar
     * @param string|null $rootDir  Direktori root proyek (opsional)
     * @param int|null    $userId   ID user (opsional untuk subfolder privat)
     * @param string|null $tanggal  Tanggal transaksi 'YYYY-MM-DD' (opsional untuk subfolder bulan)
     * @return string|null Path relatif untuk disimpan ke database, atau null
     */
    public static function saveReceipt(
        ?string $buktiRaw,
        ?string $rootDir = null,
        ?int $userId = null,
        ?string $tanggal = null
    ): ?string {
        if ($buktiRaw === null || trim($buktiRaw) === '') {
            return null;
        }
        $buktiRaw = trim($buktiRaw);
        if (preg_match('/^data:([^;]+);base64,(.*)$/', $buktiRaw, $matches)) {
            $baseDir = $rootDir ?? dirname(__DIR__);
            $uidPart = ($userId !== null && $userId > 0) ? (string) $userId : 'common';
            $monthPart = ($tanggal !== null && preg_match('/^\d{4}-\d{2}/', $tanggal))
                ? substr($tanggal, 0, 7)
                : date('Y-m');
            $relFolder = 'storage/receipts/' . $uidPart . '/' . $monthPart . '/';
            $uploadDir = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR
                . 'storage' . DIRECTORY_SEPARATOR . 'receipts' . DIRECTORY_SEPARATOR
                . $uidPart . DIRECTORY_SEPARATOR . $monthPart . DIRECTORY_SEPARATOR;
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }
            $decoded = base64_decode($matches[2], true);
            if ($decoded === false) {
                throw new InvalidArgumentException('Format gambar struk base64 tidak valid.');
            }
            $ext = 'png';
            if (strpos($matches[1], 'svg') !== false) {
                $ext = 'svg';
            } elseif (strpos($matches[1], 'webp') !== false) {
                $ext = 'webp';
            } elseif (strpos($matches[1], 'jpeg') !== false || strpos($matches[1], 'jpg') !== false) {
                $ext = 'jpg';
            }
            $newFileName = md5(microtime(true) . ':' . random_int(1, 999999)) . '.' . $ext;
            if (file_put_contents($uploadDir . $newFileName, $decoded) === false) {
                throw new RuntimeException('Gagal menyimpan file bukti struk.');
            }
            return $relFolder . $newFileName;
        }
        return mb_substr($buktiRaw, 0, 255);
    }

    /**
     * Memetakan path relatif bukti struk ke path absolut aman di storage/receipts/ atau uploads/receipts/.
     */
    public static function resolveReceiptFilePath(string $relativePath, ?string $rootDir = null): ?string
    {
        $clean = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($clean === '' || strpos($clean, '..') !== false || strpos($clean, 'data:') === 0) {
            return null;
        }

        $baseDir = rtrim($rootDir ?? dirname(__DIR__), '/\\');
        $candidates = [
            $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean),
            $baseDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean),
        ];

        $allowedRoots = array_filter([
            realpath($baseDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'receipts'),
            realpath($baseDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'receipts'),
        ]);

        foreach ($candidates as $cand) {
            $real = realpath($cand);
            if ($real === false || !is_file($real)) {
                continue;
            }
            foreach ($allowedRoots as $root) {
                if (strpos($real, $root) === 0) {
                    return $real;
                }
            }
        }

        return null;
    }

    /**
     * Menghapus berkas fisik struk lama secara aman dari storage/receipts atau uploads/receipts.
     */
    public static function deleteReceiptFile(?string $relativePath, ?string $rootDir = null): void
    {
        if ($relativePath === null || trim($relativePath) === '') {
            return;
        }
        $resolved = self::resolveReceiptFilePath($relativePath, $rootDir);
        if ($resolved !== null && is_file($resolved)) {
            @unlink($resolved);
        }
    }

    /**
     * Memvalidasi kepemilikan kategori, kepemilikan anggaran pada buku yang sama,
     * serta memastikan anggaran sudah memiliki periode pada bulan transaksi (v2 §6.6).
     *
     * @param PDO      $pdo            Koneksi PDO
     * @param int      $userId         ID pengguna
     * @param int      $bukuTabunganId ID buku tabungan
     * @param int      $kategoriId     ID kategori
     * @param int|null $anggaranId     ID anggaran (opsional)
     * @param string   $tanggal        Tanggal transaksi tervalidasi ('YYYY-MM-DD')
     * @return void
     */
    private static function validateReferences(
        PDO $pdo,
        int $userId,
        int $bukuTabunganId,
        int $kategoriId,
        ?int $anggaranId,
        string $tanggal
    ): void {
        $stmtCat = $pdo->prepare("SELECT id FROM tb_kategori WHERE id = ? AND (user_id IS NULL OR user_id = ?)");
        $stmtCat->execute([$kategoriId, $userId]);
        if (!$stmtCat->fetch()) {
            throw new InvalidArgumentException('Kategori tidak valid atau bukan milik Anda.');
        }

        if ($anggaranId !== null) {
            $stmtAng = $pdo->prepare("
                SELECT a.id, a.created_at,
                       (SELECT MIN(p.periode) FROM tb_periode_anggaran p WHERE p.anggaran_id = a.id) AS periode_pertama
                FROM tb_anggaran a
                JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
                WHERE a.id = ? AND a.buku_tabungan_id = ? AND b.user_id = ?
            ");
            $stmtAng->execute([$anggaranId, $bukuTabunganId, $userId]);
            $ang = $stmtAng->fetch();
            if (!$ang) {
                throw new InvalidArgumentException('Anggaran tidak ditemukan pada buku tabungan yang dipilih.');
            }

            $trxPeriode = substr($tanggal, 0, 7);
            $periodePertama = $ang['periode_pertama'] !== null
                ? (string) $ang['periode_pertama']
                : substr((string) $ang['created_at'], 0, 7);

            if ($trxPeriode < $periodePertama) {
                throw new InvalidArgumentException("Anggaran belum ada pada bulan transaksi. Pilih 'Bebas'.");
            }
        }
    }

    /**
     * Mengambil daftar transaksi milik user dengan filter opsional.
     *
     * @param PDO         $pdo            Koneksi PDO
     * @param int         $userId         ID pengguna
     * @param string|null $startDate      Tanggal awal inklusif (opsional)
     * @param string|null $endDate        Tanggal akhir inklusif (opsional)
     * @param int|null    $bukuTabunganId Filter buku tabungan (opsional)
     * @return array<int,array<string,mixed>> Daftar transaksi
     */
    public static function list(
        PDO $pdo,
        int $userId,
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $bukuTabunganId = null
    ): array {
        $query = "
            SELECT t.*, b.nama_buku, a.nama_anggaran, k.nama_kategori
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            LEFT JOIN tb_anggaran a ON t.anggaran_id = a.id
            JOIN tb_kategori k ON t.kategori_id = k.id
            WHERE b.user_id = ?
        ";
        $params = [$userId];

        if ($startDate && $endDate) {
            $query .= " AND t.tanggal_transaksi >= ? AND t.tanggal_transaksi <= ?";
            $params[] = $startDate;
            $params[] = $endDate;
        }
        if ($bukuTabunganId !== null && $bukuTabunganId > 0) {
            $query .= " AND t.buku_tabungan_id = ?";
            $params[] = $bukuTabunganId;
        }

        $query .= " ORDER BY t.tanggal_transaksi DESC, t.id DESC";
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Mencatat transaksi baru secara atomik, memotong saldo buku, dan mengevaluasi notifikasi bila di bulan berjalan.
     *
     * @param PDO                    $pdo        Koneksi PDO
     * @param int                    $userId     ID pengguna
     * @param array<string,mixed>    $input      Data transaksi dari request
     * @param string|null            $actorEmail Email aktor untuk log sistem
     * @param DateTimeImmutable|null $today      Tanggal acuan
     * @return array<string,mixed> Ringkasan transaksi baru beserta notifikasi baru
     */
    public static function create(
        PDO $pdo,
        int $userId,
        array $input,
        ?string $actorEmail = null,
        ?DateTimeImmutable $today = null
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);

        $bukuTabunganId = (int) ($input['buku_tabungan_id'] ?? 0);
        $anggaranId = !empty($input['anggaran_id']) ? (int) $input['anggaran_id'] : null;
        $kategoriId = (int) ($input['kategori_id'] ?? 0);
        $tanggalRaw = trim((string) ($input['tanggal_transaksi'] ?? $today->format('Y-m-d')));
        $keterangan = trim((string) ($input['keterangan'] ?? ''));
        $nominal = (float) ($input['nominal'] ?? 0);
        $prioritas = trim((string) ($input['prioritas'] ?? 'Kebutuhan'));

        if ($bukuTabunganId <= 0 || $kategoriId <= 0 || $keterangan === '' || $nominal <= 0) {
            throw new InvalidArgumentException('Harap isi seluruh field transaksi dengan benar.');
        }
        if (!in_array($prioritas, ['Kebutuhan', 'Keinginan'], true)) {
            $prioritas = 'Kebutuhan';
        }

        $tanggal = self::validateDate($tanggalRaw, $today);
        self::validateReferences($pdo, $userId, $bukuTabunganId, $kategoriId, $anggaranId, $tanggal);
        $buktiPath = self::saveReceipt($input['bukti_pengeluaran'] ?? null, null, $userId, $tanggal);

        $actor = $actorEmail ?? ("user:{$userId}");
        $useNestedSavepoint = $pdo->inTransaction();
        if ($useNestedSavepoint) {
            $pdo->exec('SAVEPOINT sp_trx_create');
        } else {
            $pdo->beginTransaction();
        }

        try {
            $stmtBook = $pdo->prepare("SELECT nama_buku, saldo_saat_ini FROM tb_buku_tabungan WHERE id = ? AND user_id = ? FOR UPDATE");
            $stmtBook->execute([$bukuTabunganId, $userId]);
            $book = $stmtBook->fetch();
            if (!$book) {
                throw new RuntimeException('Buku tabungan tidak ditemukan.');
            }

            if ($nominal > (float) $book['saldo_saat_ini']) {
                throw new InvalidArgumentException('Saldo buku tabungan tidak mencukupi untuk transaksi ini.');
            }

            $stmtIns = $pdo->prepare("
                INSERT INTO tb_transaksi
                (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal, prioritas, bukti_pengeluaran)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtIns->execute([
                $userId,
                $bukuTabunganId,
                $anggaranId,
                $kategoriId,
                $tanggal,
                $keterangan,
                $nominal,
                $prioritas,
                $buktiPath,
            ]);
            $newId = (int) $pdo->lastInsertId();

            $stmtUpd = $pdo->prepare("UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini - ? WHERE id = ?");
            $stmtUpd->execute([$nominal, $bukuTabunganId]);

            SystemLogger::write($pdo, $actor, "Mencatat transaksi: {$keterangan}");

            if ($useNestedSavepoint) {
                $pdo->exec('RELEASE SAVEPOINT sp_trx_create');
            } else {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($useNestedSavepoint) {
                $pdo->exec('ROLLBACK TO SAVEPOINT sp_trx_create');
            } elseif ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                SystemLogger::write($pdo, $actor, "Transaksi ditolak: {$e->getMessage()} ({$keterangan})", 'failed');
            }
            throw $e;
        }

        BudgetPeriodService::ensureForUser($pdo, $userId, $today);
        $newNotifications = [];
        $currentPeriode = BudgetPeriod::periodKey($today);
        if ($anggaranId !== null && substr($tanggal, 0, 7) === $currentPeriode) {
            $newNotifications = NotificationService::evaluateBudget($pdo, $userId, $anggaranId, $today);
        }

        return [
            'id'                => $newId,
            'buku_tabungan_id'  => $bukuTabunganId,
            'nominal'           => $nominal,
            'new_notifications' => $newNotifications,
        ];
    }

    /**
     * Memperbarui transaksi secara atomik (ID tetap, saldo disesuaikan untuk buku sama maupun berbeda),
     * dan melakukan rollback penuh bila ada kegagalan di tengah proses.
     *
     * @param PDO                    $pdo             Koneksi PDO
     * @param int                    $userId          ID pengguna
     * @param int                    $id              ID transaksi yang diubah
     * @param array<string,mixed>    $input           Data transaksi baru
     * @param string|null            $actorEmail      Email aktor untuk log sistem
     * @param DateTimeImmutable|null $today           Tanggal acuan
     * @param callable|null          $afterUpdateHook Hook opsional setelah UPDATE tb_transaksi (untuk uji rollback)
     * @return array<string,mixed> Ringkasan transaksi terbarui beserta notifikasi baru
     */
    public static function update(
        PDO $pdo,
        int $userId,
        int $id,
        array $input,
        ?string $actorEmail = null,
        ?DateTimeImmutable $today = null,
        ?callable $afterUpdateHook = null
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);

        $bukuTabunganId = (int) ($input['buku_tabungan_id'] ?? 0);
        $anggaranId = !empty($input['anggaran_id']) ? (int) $input['anggaran_id'] : null;
        $kategoriId = (int) ($input['kategori_id'] ?? 0);
        $tanggalRaw = trim((string) ($input['tanggal_transaksi'] ?? $today->format('Y-m-d')));
        $keterangan = trim((string) ($input['keterangan'] ?? ''));
        $nominal = (float) ($input['nominal'] ?? 0);
        $prioritas = trim((string) ($input['prioritas'] ?? 'Kebutuhan'));

        if ($id <= 0 || $bukuTabunganId <= 0 || $kategoriId <= 0 || $keterangan === '' || $nominal <= 0) {
            throw new InvalidArgumentException('Harap isi seluruh field transaksi dengan benar.');
        }
        if (!in_array($prioritas, ['Kebutuhan', 'Keinginan'], true)) {
            $prioritas = 'Kebutuhan';
        }

        $tanggal = self::validateDate($tanggalRaw, $today);
        self::validateReferences($pdo, $userId, $bukuTabunganId, $kategoriId, $anggaranId, $tanggal);

        $hapusBukti = !empty($input['hapus_bukti']);
        $buktiProvided = $hapusBukti || array_key_exists('bukti_pengeluaran', $input);
        $buktiPath = ($buktiProvided && !$hapusBukti)
            ? self::saveReceipt($input['bukti_pengeluaran'], null, $userId, $tanggal)
            : null;

        $actor = $actorEmail ?? ("user:{$userId}");
        $useNestedSavepoint = $pdo->inTransaction();
        if ($useNestedSavepoint) {
            $pdo->exec('SAVEPOINT sp_trx_update');
        } else {
            $pdo->beginTransaction();
        }

        $oldAnggaranId = null;
        $oldBuktiPath = null;
        $finalBuktiPath = null;

        try {
            $stmtOld = $pdo->prepare("
                SELECT t.*, b.saldo_saat_ini AS old_book_saldo
                FROM tb_transaksi t
                JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
                WHERE t.id = ? AND b.user_id = ?
                FOR UPDATE
            ");
            $stmtOld->execute([$id, $userId]);
            $oldTrx = $stmtOld->fetch();
            if (!$oldTrx) {
                throw new RuntimeException('Transaksi tidak ditemukan atau bukan milik Anda.');
            }

            $oldBukuId = (int) $oldTrx['buku_tabungan_id'];
            $oldNominal = (float) $oldTrx['nominal'];
            $oldAnggaranId = $oldTrx['anggaran_id'] !== null ? (int) $oldTrx['anggaran_id'] : null;
            $oldBuktiPath = $oldTrx['bukti_pengeluaran'] !== null ? trim((string) $oldTrx['bukti_pengeluaran']) : null;
            $finalBuktiPath = $buktiProvided ? $buktiPath : $oldTrx['bukti_pengeluaran'];

            if ($oldBukuId === $bukuTabunganId) {
                $stmtBook = $pdo->prepare("SELECT saldo_saat_ini FROM tb_buku_tabungan WHERE id = ? AND user_id = ? FOR UPDATE");
                $stmtBook->execute([$bukuTabunganId, $userId]);
                $bookRow = $stmtBook->fetch();
                if (!$bookRow) {
                    throw new RuntimeException('Buku tabungan tidak ditemukan.');
                }
                $newSaldo = (float) $bookRow['saldo_saat_ini'] + $oldNominal - $nominal;
                if ($newSaldo < 0) {
                    throw new InvalidArgumentException('Saldo buku tabungan tidak mencukupi untuk transaksi ini.');
                }
            } else {
                $idsToLock = [$oldBukuId, $bukuTabunganId];
                sort($idsToLock);
                $stmtLock = $pdo->prepare("SELECT id, saldo_saat_ini FROM tb_buku_tabungan WHERE id IN (?, ?) AND user_id = ? FOR UPDATE");
                $stmtLock->execute([$idsToLock[0], $idsToLock[1], $userId]);
                $lockedBooks = [];
                foreach ($stmtLock->fetchAll() as $lb) {
                    $lockedBooks[(int) $lb['id']] = $lb;
                }
                if (!isset($lockedBooks[$bukuTabunganId], $lockedBooks[$oldBukuId])) {
                    throw new RuntimeException('Buku tabungan tidak ditemukan.');
                }
                $newBookSaldo = (float) $lockedBooks[$bukuTabunganId]['saldo_saat_ini'] - $nominal;
                if ($newBookSaldo < 0) {
                    throw new InvalidArgumentException('Saldo buku tabungan tujuan tidak mencukupi untuk transaksi ini.');
                }
            }

            $stmtUpdTrx = $pdo->prepare("
                UPDATE tb_transaksi
                SET buku_tabungan_id = ?, anggaran_id = ?, kategori_id = ?, tanggal_transaksi = ?,
                    keterangan = ?, nominal = ?, prioritas = ?, bukti_pengeluaran = ?
                WHERE id = ?
            ");
            $stmtUpdTrx->execute([
                $bukuTabunganId,
                $anggaranId,
                $kategoriId,
                $tanggal,
                $keterangan,
                $nominal,
                $prioritas,
                $finalBuktiPath,
                $id,
            ]);

            if ($afterUpdateHook !== null) {
                $afterUpdateHook($pdo);
            }

            if ($oldBukuId === $bukuTabunganId) {
                $delta = $oldNominal - $nominal;
                $stmtBal = $pdo->prepare("UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini + ? WHERE id = ?");
                $stmtBal->execute([$delta, $bukuTabunganId]);
            } else {
                $stmtBalOld = $pdo->prepare("UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini + ? WHERE id = ?");
                $stmtBalOld->execute([$oldNominal, $oldBukuId]);

                $stmtBalNew = $pdo->prepare("UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini - ? WHERE id = ?");
                $stmtBalNew->execute([$nominal, $bukuTabunganId]);
            }

            SystemLogger::write($pdo, $actor, "Memperbarui transaksi ID {$id}: {$keterangan}");

            if ($useNestedSavepoint) {
                $pdo->exec('RELEASE SAVEPOINT sp_trx_update');
            } else {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($useNestedSavepoint) {
                $pdo->exec('ROLLBACK TO SAVEPOINT sp_trx_update');
            } elseif ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof InvalidArgumentException) {
                SystemLogger::write($pdo, $actor, "Update transaksi ditolak: {$e->getMessage()} ({$keterangan})", 'failed');
            }
            throw $e;
        }

        if ($buktiProvided && $oldBuktiPath !== null && $oldBuktiPath !== '' && $oldBuktiPath !== $finalBuktiPath) {
            self::deleteReceiptFile($oldBuktiPath);
        }

        BudgetPeriodService::ensureForUser($pdo, $userId, $today);
        $newNotifications = [];
        $currentPeriode = BudgetPeriod::periodKey($today);
        if (substr($tanggal, 0, 7) === $currentPeriode) {
            $evalIds = array_values(array_unique(array_filter([$anggaranId, $oldAnggaranId])));
            foreach ($evalIds as $aid) {
                foreach (NotificationService::evaluateBudget($pdo, $userId, (int) $aid, $today) as $n) {
                    $newNotifications[] = $n;
                }
            }
        }

        return [
            'id'                => $id,
            'buku_tabungan_id'  => $bukuTabunganId,
            'nominal'           => $nominal,
            'new_notifications' => $newNotifications,
        ];
    }

    /**
     * Menghapus transaksi secara atomik dan mengembalikan saldo buku tabungan terkait.
     * Berlaku untuk transaksi bulan berjalan maupun bulan lampau (tidak mengubah snapshot atau periode lampau).
     *
     * @param PDO                    $pdo        Koneksi PDO
     * @param int                    $userId     ID pengguna
     * @param int                    $id         ID transaksi
     * @param string|null            $actorEmail Email aktor untuk log sistem
     * @param DateTimeImmutable|null $today      Tanggal acuan
     * @return void
     */
    public static function delete(
        PDO $pdo,
        int $userId,
        int $id,
        ?string $actorEmail = null,
        ?DateTimeImmutable $today = null
    ): void {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID transaksi tidak valid.');
        }

        $actor = $actorEmail ?? ("user:{$userId}");
        $useNestedSavepoint = $pdo->inTransaction();
        if ($useNestedSavepoint) {
            $pdo->exec('SAVEPOINT sp_trx_delete');
        } else {
            $pdo->beginTransaction();
        }

        $oldBuktiToDelete = null;

        try {
            $stmt = $pdo->prepare("
                SELECT t.id, t.buku_tabungan_id, t.nominal, t.keterangan, t.bukti_pengeluaran
                FROM tb_transaksi t
                JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
                WHERE t.id = ? AND b.user_id = ?
                FOR UPDATE
            ");
            $stmt->execute([$id, $userId]);
            $trx = $stmt->fetch();
            if (!$trx) {
                throw new RuntimeException('Transaksi tidak ditemukan atau bukan milik Anda.');
            }

            $nominal = (float) $trx['nominal'];
            $bukuId = (int) $trx['buku_tabungan_id'];
            $keterangan = (string) $trx['keterangan'];
            $oldBuktiToDelete = $trx['bukti_pengeluaran'] !== null ? trim((string) $trx['bukti_pengeluaran']) : null;

            $stmtBal = $pdo->prepare("UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini + ? WHERE id = ?");
            $stmtBal->execute([$nominal, $bukuId]);

            $stmtDel = $pdo->prepare("DELETE FROM tb_transaksi WHERE id = ?");
            $stmtDel->execute([$id]);

            SystemLogger::write($pdo, $actor, "Menghapus transaksi: {$keterangan} (Reversal Saldo Rp {$nominal})");

            if ($useNestedSavepoint) {
                $pdo->exec('RELEASE SAVEPOINT sp_trx_delete');
            } else {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($useNestedSavepoint) {
                $pdo->exec('ROLLBACK TO SAVEPOINT sp_trx_delete');
            } elseif ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        if ($oldBuktiToDelete !== null && $oldBuktiToDelete !== '') {
            self::deleteReceiptFile($oldBuktiToDelete);
        }
    }
}
