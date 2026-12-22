<?php
declare(strict_types=1);

namespace App\Services;

use App\Domain\BudgetPeriod;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Layanan pengelolaan pemasukan buku tabungan (manual & otomatis terjadwal)
 * dengan pembaruan saldo atomik (FOR UPDATE + SAVEPOINT).
 */
final class PemasukanService
{
    /**
     * Mencatat pemasukan secara batch 2 kolom (daftar buku tabungan + nominal masing-masing).
     * Nominal kosong / 0 dilewati tanpa error.
     *
     * @param PDO                    $pdo            Koneksi PDO
     * @param int                    $userId         ID pengguna penginput
     * @param array<int,array>       $entries        Daftar ['buku_tabungan_id' => int, 'nominal' => float]
     * @param string|null            $tanggalRaw     Tanggal pemasukan ('YYYY-MM-DD', default hari ini)
     * @param string                 $modeInput      'manual' | 'otomatis'
     * @param string                 $jadwalOtomatis 'sekali' | 'bulanan'
     * @param string|null            $keterangan     Keterangan pemasukan
     * @param string|null            $actorEmail     Email aktor untuk log sistem
     * @param DateTimeImmutable|null $today          Tanggal acuan
     * @return array<string, mixed>
     */
    public static function batchAdd(
        PDO $pdo,
        int $userId,
        array $entries,
        ?string $tanggalRaw = null,
        string $modeInput = 'manual',
        string $jadwalOtomatis = 'sekali',
        ?string $keterangan = null,
        ?string $actorEmail = null,
        ?DateTimeImmutable $today = null
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $tanggal = TransaksiService::validateDate($tanggalRaw ?: $today->format('Y-m-d'), $today);

        $modeInput = $modeInput === 'otomatis' ? 'otomatis' : 'manual';
        $jadwalOtomatis = ($modeInput === 'otomatis' && $jadwalOtomatis === 'bulanan') ? 'bulanan' : 'sekali';
        $cleanNote = trim((string) ($keterangan ?? ''));
        if ($cleanNote === '') {
            $cleanNote = $modeInput === 'otomatis' ? 'Pemasukan otomatis' : 'Pemasukan manual';
        }
        $cleanNote = mb_substr($cleanNote, 0, 255);

        $normalized = [];
        foreach ($entries as $entry) {
            $bookId = (int) ($entry['buku_tabungan_id'] ?? 0);
            $rawNom = $entry['nominal'] ?? 0;
            $nom = ($rawNom === '' || $rawNom === null) ? 0.0 : round((float) $rawNom, 2);
            if ($nom < 0.0) {
                throw new InvalidArgumentException('Nominal pemasukan tidak boleh negatif.');
            }
            if ($bookId > 0 && $nom > 0.0) {
                $normalized[$bookId] = ($normalized[$bookId] ?? 0.0) + $nom;
            }
        }

        if ($normalized === []) {
            return [
                'added_count' => 0,
                'total_nominal' => 0.0,
                'items' => [],
            ];
        }

        // Urutkan ID buku tabungan untuk mencegah deadlock lintas transaksi paralel
        ksort($normalized);

        $actor = $actorEmail ?? "user:{$userId}";
        $useNestedSavepoint = $pdo->inTransaction();
        if ($useNestedSavepoint) {
            $pdo->exec('SAVEPOINT sp_income_batch');
        } else {
            $pdo->beginTransaction();
        }

        $items = [];
        $totalNominal = 0.0;

        try {
            $stmtBook = $pdo->prepare('
                SELECT id, nama_buku, saldo_saat_ini, created_at
                FROM tb_buku_tabungan
                WHERE id = ?
                FOR UPDATE
            ');
            $stmtIns = $pdo->prepare('
                INSERT INTO tb_pemasukan
                (user_id, buku_tabungan_id, nominal, tanggal_pemasukan, keterangan, mode_input, jadwal_otomatis, parent_schedule_id, periode_auto)
                VALUES (?, ?, ?, ?, ?, ?, ?, NULL, NULL)
            ');
            $stmtUpdBal = $pdo->prepare('UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini + ? WHERE id = ?');

            foreach ($normalized as $bookId => $nom) {
                $stmtBook->execute([$bookId]);
                $book = $stmtBook->fetch();
                if (!$book || !BookAccessService::canEdit($pdo, $bookId, $userId)) {
                    throw new RuntimeException('Buku tabungan tidak ditemukan atau Anda tidak memiliki akses edit.');
                }

                self::validateBookMonth($tanggal, (string) ($book['created_at'] ?? ''));

                $stmtIns->execute([
                    $userId,
                    $bookId,
                    $nom,
                    $tanggal,
                    $cleanNote,
                    $modeInput,
                    $jadwalOtomatis,
                ]);
                $incomeId = (int) $pdo->lastInsertId();

                $stmtUpdBal->execute([$nom, $bookId]);
                $totalNominal += $nom;

                SystemLogger::write(
                    $pdo,
                    $actor,
                    sprintf('Pemasukan %s ke "%s": Rp %s (%s)', $modeInput, $book['nama_buku'], number_format($nom, 0, ',', '.'), $cleanNote)
                );

                $items[] = [
                    'id' => $incomeId,
                    'buku_tabungan_id' => $bookId,
                    'nama_buku' => (string) $book['nama_buku'],
                    'nominal' => $nom,
                    'tanggal_pemasukan' => $tanggal,
                ];
            }

            if ($useNestedSavepoint) {
                $pdo->exec('RELEASE SAVEPOINT sp_income_batch');
            } else {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($useNestedSavepoint) {
                $pdo->exec('ROLLBACK TO SAVEPOINT sp_income_batch');
            } elseif ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'added_count' => count($items),
            'total_nominal' => round($totalNominal, 2),
            'items' => $items,
        ];
    }

    /**
     * Mematerialisasikan pemasukan otomatis bulanan (mode_input = 'otomatis' & jadwal_otomatis = 'bulanan')
     * secara idempoten (aman terhadap login/load paralel via unique key uq_pemasukan_auto_month).
     */
    public static function ensureScheduledIncomes(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): int
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $currentYm = BudgetPeriod::periodKey($today);
        $todayStr = $today->format('Y-m-d');
        $cond = BookAccessService::accessSqlCondition('b');

        $stmtTemplates = $pdo->prepare("
            SELECT p.id, p.user_id, p.buku_tabungan_id, p.nominal, p.tanggal_pemasukan, p.keterangan
            FROM tb_pemasukan p
            JOIN tb_buku_tabungan b ON p.buku_tabungan_id = b.id
            WHERE {$cond}
              AND p.mode_input = 'otomatis'
              AND p.jadwal_otomatis = 'bulanan'
              AND p.parent_schedule_id IS NULL
              AND DATE_FORMAT(p.tanggal_pemasukan, '%Y-%m') < ?
        ");
        $stmtTemplates->execute([$userId, $userId, $currentYm]);
        $templates = $stmtTemplates->fetchAll();

        if ($templates === []) {
            return 0;
        }

        $createdCount = 0;
        $stmtIns = $pdo->prepare("
            INSERT IGNORE INTO tb_pemasukan
            (user_id, buku_tabungan_id, nominal, tanggal_pemasukan, keterangan, mode_input, jadwal_otomatis, parent_schedule_id, periode_auto)
            VALUES (?, ?, ?, ?, ?, 'otomatis', 'bulanan', ?, ?)
        ");
        $stmtUpdBal = $pdo->prepare('UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini + ? WHERE id = ?');

        foreach ($templates as $tpl) {
            $tplId = (int) $tpl['id'];
            $bookId = (int) $tpl['buku_tabungan_id'];
            $tplUserId = (int) $tpl['user_id'];
            $nominal = (float) $tpl['nominal'];
            $tplDate = (string) $tpl['tanggal_pemasukan'];
            $tplDay = (int) substr($tplDate, 8, 2);
            $startYm = substr($tplDate, 0, 7);

            $months = BudgetPeriod::monthsBetween($startYm, $currentYm);
            $count = count($months);
            for ($i = 1; $i < $count; $i++) {
                $targetYm = $months[$i];
                $daysInTarget = (int) (new DateTimeImmutable($targetYm . '-01', $tz))->format('t');
                $day = str_pad((string) min($tplDay, $daysInTarget), 2, '0', STR_PAD_LEFT);
                $targetDate = "{$targetYm}-{$day}";
                if ($targetDate > $todayStr) {
                    continue;
                }

                $useNested = $pdo->inTransaction();
                if ($useNested) {
                    $pdo->exec('SAVEPOINT sp_auto_inc');
                } else {
                    $pdo->beginTransaction();
                }

                try {
                    $stmtIns->execute([
                        $tplUserId,
                        $bookId,
                        $nominal,
                        $targetDate,
                        (string) ($tpl['keterangan'] ?: 'Pemasukan otomatis bulanan'),
                        $tplId,
                        $targetYm,
                    ]);
                    if ($stmtIns->rowCount() === 1) {
                        $stmtUpdBal->execute([$nominal, $bookId]);
                        $createdCount++;
                    }
                    if ($useNested) {
                        $pdo->exec('RELEASE SAVEPOINT sp_auto_inc');
                    } else {
                        $pdo->commit();
                    }
                } catch (Throwable $e) {
                    if ($useNested) {
                        $pdo->exec('ROLLBACK TO SAVEPOINT sp_auto_inc');
                    } elseif ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            }
        }

        return $createdCount;
    }

    /**
     * Mengambil riwayat pemasukan untuk semua buku yang dapat diakses user.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function list(
        PDO $pdo,
        int $userId,
        ?string $startDate = null,
        ?string $endDate = null,
        ?int $bukuTabunganId = null
    ): array {
        $cond = BookAccessService::accessSqlCondition('b');
        $query = "
            SELECT p.*, b.nama_buku, u.name AS creator_name
            FROM tb_pemasukan p
            JOIN tb_buku_tabungan b ON p.buku_tabungan_id = b.id
            JOIN tb_user u ON p.user_id = u.id
            WHERE {$cond}
        ";
        $params = [$userId, $userId];

        if ($startDate && $endDate) {
            $query .= ' AND p.tanggal_pemasukan >= ? AND p.tanggal_pemasukan <= ?';
            $params[] = $startDate;
            $params[] = $endDate;
        }
        if ($bukuTabunganId !== null && $bukuTabunganId > 0) {
            $query .= ' AND p.buku_tabungan_id = ?';
            $params[] = $bukuTabunganId;
        }

        $query .= ' ORDER BY p.tanggal_pemasukan DESC, p.id DESC';
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Memastikan tanggal pemasukan tidak mendahului bulan pembuatan buku tabungan.
     */
    private static function validateBookMonth(string $tanggal, string $bookCreatedAt): void
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $fallbackYm = (new DateTimeImmutable('today', $tz))->format('Y-m');
        $bookPeriode = trim($bookCreatedAt) !== '' ? substr($bookCreatedAt, 0, 7) : $fallbackYm;
        $incPeriode = substr($tanggal, 0, 7);
        if ($incPeriode < $bookPeriode) {
            throw new InvalidArgumentException('Tanggal pemasukan tidak boleh sebelum bulan pembuatan buku tabungan.');
        }
    }
}
