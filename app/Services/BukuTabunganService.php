<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Pengelolaan buku tabungan (pembuatan dan pembaruan atomik nama & saldo awal).
 */
final class BukuTabunganService
{
    /**
     * Membuat buku tabungan baru milik user.
     *
     * @param PDO         $pdo        Koneksi PDO
     * @param int         $userId     ID pengguna
     * @param string      $namaBuku   Nama buku tabungan (1..100 karakter)
     * @param float       $saldoAwal  Saldo awal (>= 0)
     * @param string|null $actorEmail Email aktor untuk log sistem
     * @return array<string,mixed> Data buku tabungan baru
     */
    public static function create(
        PDO $pdo,
        int $userId,
        string $namaBuku,
        float $saldoAwal,
        ?string $actorEmail = null
    ): array {
        $namaBuku = trim($namaBuku);
        if ($namaBuku === '' || mb_strlen($namaBuku) > 100) {
            throw new InvalidArgumentException('Nama buku tabungan wajib diisi (1 sampai 100 karakter).');
        }
        if ($saldoAwal < 0.0) {
            throw new InvalidArgumentException('Saldo awal tidak boleh negatif.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $namaBuku, $saldoAwal, $saldoAwal]);
        $newBookId = (int) $pdo->lastInsertId();

        $stmtMember = $pdo->prepare("
            INSERT IGNORE INTO tb_buku_tabungan_members (buku_tabungan_id, user_id, role)
            VALUES (?, ?, 'owner')
        ");
        $stmtMember->execute([$newBookId, $userId]);

        SystemLogger::write($pdo, $actorEmail ?? "user:{$userId}", "Membuat Buku Tabungan: {$namaBuku}");

        return [
            'id'             => $newBookId,
            'nama_buku'      => $namaBuku,
            'saldo_awal'     => $saldoAwal,
            'saldo_saat_ini' => $saldoAwal,
        ];
    }

    /**
     * Memperbarui nama dan saldo awal buku tabungan secara atomik.
     * Selisih saldo awal langsung menyesuaikan saldo_saat_ini (ditolak bila saldo baru negatif).
     *
     * @param PDO           $pdo             Koneksi PDO
     * @param int           $userId          ID pengguna
     * @param int           $id              ID buku tabungan
     * @param string        $namaBukuBaru    Nama buku baru (1..100 karakter)
     * @param float         $saldoAwalBaru   Saldo awal baru (>= 0)
     * @param string|null   $actorEmail      Email aktor untuk log sistem
     * @param callable|null $afterUpdateHook Hook opsional setelah UPDATE tb_buku_tabungan (uji rollback)
     * @return array<string,mixed> Data buku tabungan terbarui serta field 'peringatan' bila limit > saldo baru
     */
    public static function update(
        PDO $pdo,
        int $userId,
        int $id,
        string $namaBukuBaru,
        float $saldoAwalBaru,
        ?string $actorEmail = null,
        ?callable $afterUpdateHook = null
    ): array {
        $namaBukuBaru = trim($namaBukuBaru);
        if ($id <= 0) {
            throw new InvalidArgumentException('ID buku tabungan tidak valid.');
        }
        if ($namaBukuBaru === '' || mb_strlen($namaBukuBaru) > 100) {
            throw new InvalidArgumentException('Nama buku tabungan wajib diisi (1 sampai 100 karakter).');
        }
        if ($saldoAwalBaru < 0.0) {
            throw new InvalidArgumentException('Saldo awal tidak boleh negatif.');
        }

        $actor = $actorEmail ?? "user:{$userId}";
        $useNestedSavepoint = $pdo->inTransaction();
        if ($useNestedSavepoint) {
            $pdo->exec('SAVEPOINT sp_book_update');
        } else {
            $pdo->beginTransaction();
        }

        try {
            $stmtSel = $pdo->prepare("
                SELECT id, nama_buku, saldo_awal, saldo_saat_ini
                FROM tb_buku_tabungan
                WHERE id = ? AND user_id = ?
                FOR UPDATE
            ");
            $stmtSel->execute([$id, $userId]);
            $book = $stmtSel->fetch();
            if (!$book) {
                throw new RuntimeException('Buku tabungan tidak ditemukan atau bukan milik Anda.');
            }

            $namaLama = (string) $book['nama_buku'];
            $saldoAwalLama = (float) $book['saldo_awal'];
            $saldoSaatIniLama = (float) $book['saldo_saat_ini'];

            $delta = $saldoAwalBaru - $saldoAwalLama;
            $saldoBaru = round($saldoSaatIniLama + $delta, 2);
            if ($saldoBaru < 0.0) {
                throw new InvalidArgumentException('Saldo awal terlalu kecil: pengeluaran tercatat melebihi saldo awal tersebut.');
            }

            $stmtUpd = $pdo->prepare("
                UPDATE tb_buku_tabungan
                SET nama_buku = ?, saldo_awal = ?, saldo_saat_ini = ?
                WHERE id = ? AND user_id = ?
            ");
            $stmtUpd->execute([$namaBukuBaru, $saldoAwalBaru, $saldoBaru, $id, $userId]);

            if ($afterUpdateHook !== null) {
                $afterUpdateHook($pdo);
            }

            SystemLogger::write(
                $pdo,
                $actor,
                sprintf(
                    'Mengubah Buku "%s" -> "%s"; saldo awal Rp %s -> Rp %s',
                    $namaLama,
                    $namaBukuBaru,
                    number_format($saldoAwalLama, 0, ',', '.'),
                    number_format($saldoAwalBaru, 0, ',', '.')
                )
            );

            if ($useNestedSavepoint) {
                $pdo->exec('RELEASE SAVEPOINT sp_book_update');
            } else {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($useNestedSavepoint) {
                $pdo->exec('ROLLBACK TO SAVEPOINT sp_book_update');
            } elseif ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // Cek anggaran yang limit dasarnya melebihi saldo baru (hanya peringatan, tidak memblokir)
        $stmtWarn = $pdo->prepare("
            SELECT nama_anggaran, batas_limit
            FROM tb_anggaran
            WHERE buku_tabungan_id = ? AND batas_limit > ?
        ");
        $stmtWarn->execute([$id, $saldoBaru]);
        $overBudgets = $stmtWarn->fetchAll();

        $peringatan = null;
        if ($overBudgets !== []) {
            $names = array_map(static fn($r) => (string) $r['nama_anggaran'], $overBudgets);
            $peringatan = 'Peringatan: limit dasar anggaran (' . implode(', ', $names) . ') melebihi saldo saat ini yang baru.';
        }

        return [
            'id'             => $id,
            'nama_buku'      => $namaBukuBaru,
            'saldo_awal'     => $saldoAwalBaru,
            'saldo_saat_ini' => $saldoBaru,
            'peringatan'     => $peringatan,
        ];
    }
}
