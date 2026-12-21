<?php
declare(strict_types=1);

namespace App\Services;

use App\Domain\BudgetPeriod;
use App\Domain\KalenderFormat;
use App\Domain\ScoringConfig;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Layanan data kalender pengeluaran bulanan, pencarian lintas bulan, dan pengambilan struk.
 */
final class DailyExpenseService
{
    /**
     * Mengambil data kalender pengeluaran satu bulan untuk pengguna (payload v2 §7.4).
     *
     * @param PDO                    $pdo     Koneksi PDO
     * @param int                    $userId  ID pengguna
     * @param string|null            $periode Periode 'YYYY-MM' (default bulan berjalan)
     * @param DateTimeImmutable|null $today   Tanggal acuan (default hari ini Asia/Jakarta)
     * @return array<string,mixed> Payload kalender bulanan lengkap
     */
    public static function month(
        PDO $pdo,
        int $userId,
        ?string $periode = null,
        ?DateTimeImmutable $today = null
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = $today ?? new DateTimeImmutable('today', $tz);
        $currentKey = BudgetPeriod::periodKey($today);
        $periode = ($periode !== null && trim($periode) !== '') ? trim($periode) : $currentKey;

        $monthDate = DateTimeImmutable::createFromFormat('!Y-m', $periode, $tz);
        if (!$monthDate || $monthDate->format('Y-m') !== $periode) {
            throw new InvalidArgumentException('Format bulan kalender harus YYYY-MM.');
        }
        if ($periode > $currentKey) {
            throw new InvalidArgumentException('Bulan kalender tidak boleh berada di masa depan.');
        }

        $bulanLampau = $periode < $currentKey;
        $hariDalamBulan = (int) $monthDate->format('t');
        $monthStart = $monthDate->format('Y-m-01');
        $nextMonthStart = $monthDate->modify('+1 month')->format('Y-m-01');

        $cfg = ScoringConfig::defaults();
        $fallbackName = (string) ($cfg['tingkat_fallback'] ?? 'Tersier');

        $bookCond = BookAccessService::accessSqlCondition('b');
        $stmt = $pdo->prepare("
            SELECT t.id, t.tanggal_transaksi AS tanggal, t.keterangan, t.nominal,
                   t.prioritas, t.buku_tabungan_id, t.anggaran_id, t.kategori_id,
                   u.name AS creator_name,
                   k.nama_kategori AS kategori,
                   COALESCE(a.nama_anggaran, 'Bebas') AS anggaran,
                   CASE WHEN a.id IS NULL THEN ? ELSE COALESCE(ta.nama_tingkat, ?) END AS tingkat,
                   b.nama_buku AS buku,
                   CASE WHEN t.bukti_pengeluaran IS NOT NULL AND t.bukti_pengeluaran <> '' THEN 1 ELSE 0 END AS ada_struk
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            LEFT JOIN tb_user u ON t.user_id = u.id
            JOIN tb_kategori k ON t.kategori_id = k.id
            LEFT JOIN tb_anggaran a ON t.anggaran_id = a.id
            LEFT JOIN tb_tingkat_anggaran ta ON a.tingkat_id = ta.id
            WHERE ({$bookCond})
              AND t.tanggal_transaksi >= ?
              AND t.tanggal_transaksi < ?
            ORDER BY t.tanggal_transaksi ASC, t.id DESC
        ");
        $stmt->execute([$fallbackName, $fallbackName, $userId, $userId, $monthStart, $nextMonthStart]);
        $rows = $stmt->fetchAll();

        $dailyAgg = [];
        $transaksi = [];
        $totalBulan = 0.0;

        foreach ($rows as $r) {
            $tgl = (string) $r['tanggal'];
            $nom = (float) $r['nominal'];
            $totalBulan += $nom;

            if (!isset($dailyAgg[$tgl])) {
                $dailyAgg[$tgl] = ['total' => 0.0, 'jumlah' => 0];
            }
            $dailyAgg[$tgl]['total'] += $nom;
            $dailyAgg[$tgl]['jumlah']++;

            $transaksi[] = [
                'id'               => (int) $r['id'],
                'tanggal'          => $tgl,
                'keterangan'       => (string) $r['keterangan'],
                'nominal'          => $nom,
                'kategori'         => (string) $r['kategori'],
                'anggaran'         => (string) $r['anggaran'],
                'tingkat'          => (string) $r['tingkat'],
                'buku'             => (string) $r['buku'],
                'buku_tabungan_id' => (int) $r['buku_tabungan_id'],
                'anggaran_id'      => $r['anggaran_id'] !== null ? (int) $r['anggaran_id'] : null,
                'kategori_id'      => (int) $r['kategori_id'],
                'prioritas'        => (string) $r['prioritas'],
                'creator_name'     => (string) ($r['creator_name'] ?? ''),
                'ada_struk'        => ((int) $r['ada_struk']) === 1,
            ];
        }

        $maxHarian = 0.0;
        $hariTerboros = null;
        foreach ($dailyAgg as $tgl => $agg) {
            if ($agg['total'] > $maxHarian) {
                $maxHarian = $agg['total'];
                $hariTerboros = ['tanggal' => $tgl, 'total' => round($agg['total'], 2)];
            }
        }

        $hari = [];
        foreach ($dailyAgg as $tgl => $agg) {
            $tot = round($agg['total'], 2);
            $hari[] = [
                'tanggal' => $tgl,
                'total'   => $tot,
                'label_k' => KalenderFormat::labelK($tot),
                'jumlah'  => $agg['jumlah'],
                'level'   => KalenderFormat::level($tot, $maxHarian),
            ];
        }

        $elapsedDays = $bulanLampau ? $hariDalamBulan : max(1, (int) $today->format('j'));
        $rataRataHarian = (int) round($totalBulan / $elapsedDays);

        $skorBulan = null;
        if ($bulanLampau) {
            $fiturMulai = SkorBulananService::fiturMulai($currentKey);
            if ($periode < $fiturMulai) {
                $skorBulan = ['tersedia' => false, 'alasan' => 'sebelum_fitur'];
            } else {
                $snap = SkorBulananService::get($pdo, $userId, $periode);
                if ($snap === null || $snap['score'] === null) {
                    $skorBulan = ['tersedia' => false, 'alasan' => 'tanpa_data'];
                } else {
                    $skorBulan = [
                        'tersedia'  => true,
                        'skor'      => $snap['score'],
                        'status'    => $snap['status'],
                        'keyakinan' => $snap['keyakinan'],
                        'rincian'   => $snap['rincian'],
                    ];
                }
            }
        }

        return [
            'periode'          => $periode,
            'bulan_lampau'     => $bulanLampau,
            'hari_dalam_bulan' => $hariDalamBulan,
            'hari'             => $hari,
            'transaksi'        => $transaksi,
            'ringkasan'        => [
                'total_bulan'      => round($totalBulan, 2),
                'hari_tercatat'    => count($dailyAgg),
                'rata_rata_harian' => $rataRataHarian,
                'hari_terboros'    => $hariTerboros,
            ],
            'skor_bulan'       => $skorBulan,
        ];
    }

    /**
     * Mencari transaksi milik user lintas semua bulan berdasarkan keterangan (minimal 2 karakter).
     *
     * @param PDO    $pdo    Koneksi PDO
     * @param int    $userId ID pengguna
     * @param string $q      Kata kunci pencarian
     * @param int    $limit  Batas maksimum hasil (1..20)
     * @return array<int,array{id:int,tanggal:string,keterangan:string,nominal:float}>
     */
    public static function search(PDO $pdo, int $userId, string $q, int $limit = 20): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            throw new InvalidArgumentException('Kata kunci pencarian minimal 2 karakter.');
        }
        $limit = max(1, min(20, $limit));
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $pattern = '%' . $escaped . '%';

        $bookCond = BookAccessService::accessSqlCondition('b');
        $stmt = $pdo->prepare("
            SELECT t.id, t.tanggal_transaksi AS tanggal, t.keterangan, t.nominal
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE ({$bookCond})
              AND t.keterangan LIKE ? ESCAPE '\\\\'
            ORDER BY t.tanggal_transaksi DESC, t.id DESC
            LIMIT ?
        ");
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $userId, PDO::PARAM_INT);
        $stmt->bindValue(3, $pattern, PDO::PARAM_STR);
        $stmt->bindValue(4, $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id'         => (int) $r['id'],
                'tanggal'    => (string) $r['tanggal'],
                'keterangan' => (string) $r['keterangan'],
                'nominal'    => (float) $r['nominal'],
            ];
        }
        return $out;
    }

    /**
     * Mengambil bukti struk (bukti_pengeluaran) untuk satu transaksi milik user.
     *
     * @param PDO $pdo    Koneksi PDO
     * @param int $userId ID pengguna
     * @param int $trxId  ID transaksi
     * @return string|null Path/data bukti struk atau null jika tidak ada foto
     */
    public static function receipt(PDO $pdo, int $userId, int $trxId): ?string
    {
        if ($trxId <= 0) {
            throw new InvalidArgumentException('ID transaksi tidak valid.');
        }

        $bookCond = BookAccessService::accessSqlCondition('b');
        $stmt = $pdo->prepare("
            SELECT t.bukti_pengeluaran
            FROM tb_transaksi t
            JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
            WHERE t.id = ? AND ({$bookCond})
            LIMIT 1
        ");
        $stmt->execute([$trxId, $userId, $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Transaksi tidak ditemukan atau bukan milik Anda.');
        }

        $val = $row['bukti_pengeluaran'] ?? null;
        return ($val !== null && $val !== '') ? (string) $val : null;
    }
}
