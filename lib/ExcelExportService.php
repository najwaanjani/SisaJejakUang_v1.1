<?php
declare(strict_types=1);

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Layanan ekspor laporan keuangan detail ke Excel (.xlsx via OpenSpout) dan CSV,
 * terpecah per buku tabungan dengan kolom pemasukan, pengeluaran, rekap bulanan,
 * rekap tahunan, dan substitusi nilai 0 untuk nominal kosong.
 */
final class ExcelExportService
{
    /**
     * Membangun struktur data terpadu untuk pratinjau UI, ekspor XLSX, dan ekspor CSV.
     *
     * @return array<string, mixed>
     */
    public static function buildReportData(
        PDO $pdo,
        int $userId,
        string $startDate,
        string $endDate,
        ?int $bukuTabunganId = null
    ): array {
        $tz = new DateTimeZone('Asia/Jakarta');
        $startDt = DateTimeImmutable::createFromFormat('!Y-m-d', trim($startDate), $tz);
        $endDt = DateTimeImmutable::createFromFormat('!Y-m-d', trim($endDate), $tz);

        if (!$startDt || !$endDt || $startDt->format('Y-m-d') !== trim($startDate) || $endDt->format('Y-m-d') !== trim($endDate)) {
            throw new InvalidArgumentException('Format tanggal laporan harus YYYY-MM-DD.');
        }
        if ($startDt > $endDt) {
            throw new InvalidArgumentException('Tanggal awal tidak boleh melebihi tanggal akhir.');
        }

        $startStr = $startDt->format('Y-m-d');
        $endStr = $endDt->format('Y-m-d');

        $stmtBooks = $pdo->prepare("
            SELECT b.*, u.name AS owner_name
            FROM tb_buku_tabungan b
            JOIN tb_user u ON b.user_id = u.id
            WHERE b.user_id = ?
            ORDER BY b.id DESC
        ");
        $stmtBooks->execute([$userId]);
        $books = $stmtBooks->fetchAll();

        if ($bukuTabunganId !== null && $bukuTabunganId > 0) {
            $books = array_values(array_filter(
                $books,
                static fn (array $b): bool => (int) $b['id'] === $bukuTabunganId
            ));
        }

        $allTrx = TransaksiService::list($pdo, $userId, null, $endStr, $bukuTabunganId);
        $allInc = PemasukanService::list($pdo, $userId, null, $endStr, $bukuTabunganId);

        $trxByBook = [];
        foreach ($allTrx as $t) {
            $trxByBook[(int) $t['buku_tabungan_id']][] = $t;
        }
        $incByBook = [];
        foreach ($allInc as $inc) {
            $incByBook[(int) $inc['buku_tabungan_id']][] = $inc;
        }

        $globalMonthly = [];
        $globalYearly = [];
        $grandSaldoAwal = 0.0;
        $grandPemasukan = 0.0;
        $grandPengeluaran = 0.0;
        $grandSaldoAkhir = 0.0;
        $bookSections = [];

        foreach ($books as $book) {
            $bid = (int) $book['id'];
            $bookTrx = $trxByBook[$bid] ?? [];
            $bookInc = $incByBook[$bid] ?? [];

            $incBefore = 0.0;
            $expBefore = 0.0;
            $rows = [];
            $monthly = [];
            $yearly = [];
            $bookTotalPemasukan = 0.0;
            $bookTotalPengeluaran = 0.0;

            foreach ($bookInc as $inc) {
                $tgl = (string) $inc['tanggal_pemasukan'];
                $nom = round((float) ($inc['nominal'] ?? 0), 2);
                if ($tgl < $startStr) {
                    $incBefore += $nom;
                    continue;
                }
                if ($tgl > $endStr) {
                    continue;
                }

                $bookTotalPemasukan += $nom;
                $ym = substr($tgl, 0, 7);
                $yr = substr($tgl, 0, 4);

                self::accumulatePeriod($monthly, $ym, 'bulan', $nom, 0.0);
                self::accumulatePeriod($yearly, $yr, 'tahun', $nom, 0.0);
                self::accumulatePeriod($globalMonthly, $ym, 'bulan', $nom, 0.0);
                self::accumulatePeriod($globalYearly, $yr, 'tahun', $nom, 0.0);

                $modeTag = ($inc['mode_input'] ?? 'manual') === 'otomatis'
                    ? (($inc['jadwal_otomatis'] ?? 'sekali') === 'bulanan' ? 'Otomatis Bulanan' : 'Otomatis')
                    : 'Manual';

                $rows[] = [
                    'sort_date' => $tgl,
                    'sort_kind' => 0,
                    'sort_id' => (int) $inc['id'],
                    'type' => 'income',
                    'buku_tabungan' => (string) $book['nama_buku'],
                    'tanggal_pemasukan' => $tgl,
                    'nominal_pemasukan' => $nom,
                    'tanggal_pengeluaran' => '-',
                    'keterangan' => (string) ($inc['keterangan'] ?: 'Pemasukan') . " ({$modeTag})",
                    'kategori' => 'Pemasukan',
                    'prioritas' => '-',
                    'anggaran' => '-',
                    'nominal_pengeluaran' => 0.0,
                    'dicatat_oleh' => (string) ($inc['creator_name'] ?? '-'),
                ];
            }

            foreach ($bookTrx as $t) {
                $tgl = (string) $t['tanggal_transaksi'];
                $nom = round((float) ($t['nominal'] ?? 0), 2);
                if ($tgl < $startStr) {
                    $expBefore += $nom;
                    continue;
                }
                if ($tgl > $endStr) {
                    continue;
                }

                $bookTotalPengeluaran += $nom;
                $ym = substr($tgl, 0, 7);
                $yr = substr($tgl, 0, 4);

                self::accumulatePeriod($monthly, $ym, 'bulan', 0.0, $nom);
                self::accumulatePeriod($yearly, $yr, 'tahun', 0.0, $nom);
                self::accumulatePeriod($globalMonthly, $ym, 'bulan', 0.0, $nom);
                self::accumulatePeriod($globalYearly, $yr, 'tahun', 0.0, $nom);

                $rows[] = [
                    'sort_date' => $tgl,
                    'sort_kind' => 1,
                    'sort_id' => (int) $t['id'],
                    'type' => 'expense',
                    'buku_tabungan' => (string) $book['nama_buku'],
                    'tanggal_pemasukan' => '-',
                    'nominal_pemasukan' => 0.0,
                    'tanggal_pengeluaran' => $tgl,
                    'keterangan' => (string) $t['keterangan'],
                    'kategori' => (string) ($t['nama_kategori'] ?? '-'),
                    'prioritas' => (string) ($t['prioritas'] ?? 'Kebutuhan'),
                    'anggaran' => (string) ($t['nama_anggaran'] ?: 'Bebas'),
                    'nominal_pengeluaran' => $nom,
                    'dicatat_oleh' => (string) ($book['owner_name'] ?? '-'),
                ];
            }

            usort($rows, static function (array $a, array $b): int {
                return [$a['sort_date'], $a['sort_kind'], $a['sort_id']]
                    <=> [$b['sort_date'], $b['sort_kind'], $b['sort_id']];
            });
            foreach ($rows as &$r) {
                unset($r['sort_date'], $r['sort_kind'], $r['sort_id']);
            }
            unset($r);

            ksort($monthly);
            ksort($yearly);

            $saldoAwal = round((float) $book['saldo_awal'] + $incBefore - $expBefore, 2);
            $saldoAkhir = round($saldoAwal + $bookTotalPemasukan - $bookTotalPengeluaran, 2);

            $grandSaldoAwal += $saldoAwal;
            $grandPemasukan += $bookTotalPemasukan;
            $grandPengeluaran += $bookTotalPengeluaran;
            $grandSaldoAkhir += $saldoAkhir;

            $bookSections[] = [
                'buku_tabungan_id' => $bid,
                'nama_buku' => (string) $book['nama_buku'],
                'access_role' => 'owner',
                'owner_name' => (string) ($book['owner_name'] ?? ''),
                'saldo_awal' => $saldoAwal,
                'total_pemasukan' => round($bookTotalPemasukan, 2),
                'total_pengeluaran' => round($bookTotalPengeluaran, 2),
                'saldo_akhir' => $saldoAkhir,
                'rows' => $rows,
                'monthly_totals' => array_values($monthly),
                'yearly_totals' => array_values($yearly),
            ];
        }

        ksort($globalMonthly);
        ksort($globalYearly);

        return [
            'start_date' => $startStr,
            'end_date' => $endStr,
            'generated_at' => (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s'),
            'books' => $bookSections,
            'monthly_totals' => array_values($globalMonthly),
            'yearly_totals' => array_values($globalYearly),
            'grand_total' => [
                'saldo_awal' => round($grandSaldoAwal, 2),
                'total_pemasukan' => round($grandPemasukan, 2),
                'total_pengeluaran' => round($grandPengeluaran, 2),
                'saldo_akhir' => round($grandSaldoAkhir, 2),
            ],
        ];
    }

    /**
     * Membuat file Excel (.xlsx) di direktori temporary menggunakan OpenSpout dan mengembalikan path absolutnya.
     */
    public static function generateXlsxFile(
        PDO $pdo,
        int $userId,
        string $startDate,
        string $endDate,
        ?int $bukuTabunganId = null,
        ?string $userName = null
    ): string {
        $data = self::buildReportData($pdo, $userId, $startDate, $endDate, $bukuTabunganId);

        $tmpBase = tempnam(sys_get_temp_dir(), 'sju_xlsx_');
        if ($tmpBase === false) {
            throw new InvalidArgumentException('Gagal membuat berkas temporary Excel.');
        }
        @unlink($tmpBase);
        $filePath = $tmpBase . '.xlsx';

        $headerStyle = (new Style())
            ->setFontBold()
            ->setFontColor(Color::WHITE)
            ->setBackgroundColor('4F46E5');
        $sectionStyle = (new Style())
            ->setFontBold()
            ->setFontSize(12)
            ->setFontColor('1E1B4B')
            ->setBackgroundColor('E0E7FF');
        $subtotalStyle = (new Style())
            ->setFontBold()
            ->setBackgroundColor('F1F5F9');

        $writer = new Writer();
        $writer->openToFile($filePath);

        $usedSheetNames = [];

        // Sheet 1: Ringkasan Semua Buku
        $summarySheetName = self::uniqueSheetName('Ringkasan Semua Buku', $usedSheetNames);
        $writer->getCurrentSheet()->setName($summarySheetName);

        $writer->addRow(Row::fromValues(['LAPORAN KEUANGAN DETAIL SISAJEJAKUANG'], $sectionStyle));
        $writer->addRow(Row::fromValues(['Pemilik Sesi', $userName ?: "User #{$userId}", 'Periode', "{$data['start_date']} s.d. {$data['end_date']}"]));
        $writer->addRow(Row::fromValues(['Dibuat Pada', $data['generated_at'], 'Catatan', 'Nominal kosong diisi 0 secara otomatis']));
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues(['RINGKASAN PER BUKU TABUNGAN'], $sectionStyle));
        $writer->addRow(Row::fromValues(['Buku Tabungan', 'Peran Akses', 'Saldo Awal (Rp)', 'Total Pemasukan (Rp)', 'Total Pengeluaran (Rp)', 'Saldo Akhir (Rp)'], $headerStyle));

        if ($data['books'] === []) {
            $writer->addRow(Row::fromValues(['Belum ada buku tabungan', '-', 0.0, 0.0, 0.0, 0.0]));
        } else {
            foreach ($data['books'] as $b) {
                $writer->addRow(Row::fromValues([
                    $b['nama_buku'],
                    strtoupper($b['access_role']),
                    (float) ($b['saldo_awal'] ?? 0),
                    (float) ($b['total_pemasukan'] ?? 0),
                    (float) ($b['total_pengeluaran'] ?? 0),
                    (float) ($b['saldo_akhir'] ?? 0),
                ]));
            }
        }
        $gt = $data['grand_total'];
        $writer->addRow(Row::fromValues([
            'TOTAL KESELURUHAN',
            '-',
            (float) ($gt['saldo_awal'] ?? 0),
            (float) ($gt['total_pemasukan'] ?? 0),
            (float) ($gt['total_pengeluaran'] ?? 0),
            (float) ($gt['saldo_akhir'] ?? 0),
        ], $subtotalStyle));

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['REKAPITULASI PER BULAN (GABUNGAN)'], $sectionStyle));
        $writer->addRow(Row::fromValues(['Bulan (YYYY-MM)', 'Total Pemasukan (Rp)', 'Total Pengeluaran (Rp)', 'Arus Bersih (Rp)'], $headerStyle));
        if ($data['monthly_totals'] === []) {
            $writer->addRow(Row::fromValues(['-', 0.0, 0.0, 0.0]));
        } else {
            foreach ($data['monthly_totals'] as $m) {
                $writer->addRow(Row::fromValues([
                    $m['bulan'],
                    (float) ($m['total_pemasukan'] ?? 0),
                    (float) ($m['total_pengeluaran'] ?? 0),
                    (float) ($m['selisih'] ?? 0),
                ]));
            }
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['REKAPITULASI PER TAHUN (GABUNGAN)'], $sectionStyle));
        $writer->addRow(Row::fromValues(['Tahun (YYYY)', 'Total Pemasukan (Rp)', 'Total Pengeluaran (Rp)', 'Arus Bersih (Rp)'], $headerStyle));
        if ($data['yearly_totals'] === []) {
            $writer->addRow(Row::fromValues(['-', 0.0, 0.0, 0.0]));
        } else {
            foreach ($data['yearly_totals'] as $y) {
                $writer->addRow(Row::fromValues([
                    $y['tahun'],
                    (float) ($y['total_pemasukan'] ?? 0),
                    (float) ($y['total_pengeluaran'] ?? 0),
                    (float) ($y['selisih'] ?? 0),
                ]));
            }
        }

        // Sheet terpisah per Buku Tabungan
        foreach ($data['books'] as $b) {
            $writer->addNewSheetAndMakeItCurrent();
            $sheetName = self::uniqueSheetName($b['nama_buku'], $usedSheetNames);
            $writer->getCurrentSheet()->setName($sheetName);

            $writer->addRow(Row::fromValues(["BUKU TABUNGAN: {$b['nama_buku']}"], $sectionStyle));
            $writer->addRow(Row::fromValues(['Pemilik', $b['owner_name'] ?: '-', 'Peran', strtoupper($b['access_role']), 'Periode', "{$data['start_date']} s.d. {$data['end_date']}"]));
            $writer->addRow(Row::fromValues([
                'Saldo Awal',
                (float) ($b['saldo_awal'] ?? 0),
                'Total Pemasukan',
                (float) ($b['total_pemasukan'] ?? 0),
                'Total Pengeluaran',
                (float) ($b['total_pengeluaran'] ?? 0),
                'Saldo Akhir',
                (float) ($b['saldo_akhir'] ?? 0),
            ], $subtotalStyle));
            $writer->addRow(Row::fromValues([]));

            $writer->addRow(Row::fromValues([
                'No',
                'Tanggal Pemasukan',
                'Nominal Pemasukan (Rp)',
                'Tanggal Pengeluaran',
                'Keterangan',
                'Kategori',
                'Prioritas',
                'Anggaran',
                'Nominal Pengeluaran (Rp)',
                'Dicatat Oleh',
            ], $headerStyle));

            if ($b['rows'] === []) {
                $writer->addRow(Row::fromValues([1, '-', 0.0, '-', 'Tidak ada mutasi pemasukan/pengeluaran pada periode ini', '-', '-', '-', 0.0, '-']));
            } else {
                foreach ($b['rows'] as $i => $row) {
                    $writer->addRow(Row::fromValues([
                        $i + 1,
                        $row['tanggal_pemasukan'] ?: '-',
                        (float) ($row['nominal_pemasukan'] ?? 0),
                        $row['tanggal_pengeluaran'] ?: '-',
                        $row['keterangan'],
                        $row['kategori'],
                        $row['prioritas'],
                        $row['anggaran'],
                        (float) ($row['nominal_pengeluaran'] ?? 0),
                        $row['dicatat_oleh'] ?: '-',
                    ]));
                }
            }

            $writer->addRow(Row::fromValues([
                '',
                'SUBTOTAL BUKU',
                (float) ($b['total_pemasukan'] ?? 0),
                '',
                $b['nama_buku'],
                '',
                '',
                '',
                (float) ($b['total_pengeluaran'] ?? 0),
                '',
            ], $subtotalStyle));

            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(["SUBTOTAL PER BULAN - {$b['nama_buku']}"], $sectionStyle));
            $writer->addRow(Row::fromValues(['Bulan (YYYY-MM)', 'Total Pemasukan (Rp)', 'Total Pengeluaran (Rp)', 'Arus Bersih (Rp)'], $headerStyle));
            if ($b['monthly_totals'] === []) {
                $writer->addRow(Row::fromValues(['-', 0.0, 0.0, 0.0]));
            } else {
                foreach ($b['monthly_totals'] as $m) {
                    $writer->addRow(Row::fromValues([
                        $m['bulan'],
                        (float) ($m['total_pemasukan'] ?? 0),
                        (float) ($m['total_pengeluaran'] ?? 0),
                        (float) ($m['selisih'] ?? 0),
                    ]));
                }
            }

            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(["SUBTOTAL PER TAHUN - {$b['nama_buku']}"], $sectionStyle));
            $writer->addRow(Row::fromValues(['Tahun (YYYY)', 'Total Pemasukan (Rp)', 'Total Pengeluaran (Rp)', 'Arus Bersih (Rp)'], $headerStyle));
            if ($b['yearly_totals'] === []) {
                $writer->addRow(Row::fromValues(['-', 0.0, 0.0, 0.0]));
            } else {
                foreach ($b['yearly_totals'] as $y) {
                    $writer->addRow(Row::fromValues([
                        $y['tahun'],
                        (float) ($y['total_pemasukan'] ?? 0),
                        (float) ($y['total_pengeluaran'] ?? 0),
                        (float) ($y['selisih'] ?? 0),
                    ]));
                }
            }
        }

        $writer->close();

        return $filePath;
    }

    /**
     * Menghasilkan konten CSV (UTF-8 BOM) dengan pemisahan tabel per buku tabungan,
     * pemasukan + pengeluaran, subtotal per buku/bulan/tahun, dan nilai 0 untuk nominal kosong.
     */
    public static function generateCsvContent(
        PDO $pdo,
        int $userId,
        string $startDate,
        string $endDate,
        ?int $bukuTabunganId = null
    ): string {
        $data = self::buildReportData($pdo, $userId, $startDate, $endDate, $bukuTabunganId);
        $lines = [];

        $lines[] = self::csvLine(['LAPORAN KEUANGAN DETAIL SISAJEJAKUANG', "{$data['start_date']} s.d. {$data['end_date']}"]);

        foreach ($data['books'] as $b) {
            $lines[] = self::csvLine([]);
            $lines[] = self::csvLine([
                "BUKU TABUNGAN: {$b['nama_buku']}",
                'Saldo Awal',
                (float) ($b['saldo_awal'] ?? 0),
                'Total Pemasukan',
                (float) ($b['total_pemasukan'] ?? 0),
                'Total Pengeluaran',
                (float) ($b['total_pengeluaran'] ?? 0),
                'Saldo Akhir',
                (float) ($b['saldo_akhir'] ?? 0),
            ]);
            $lines[] = self::csvLine([
                'No',
                'Buku Tabungan',
                'Tanggal Pemasukan',
                'Nominal Pemasukan',
                'Tanggal Pengeluaran',
                'Keterangan',
                'Kategori',
                'Prioritas',
                'Anggaran',
                'Nominal Pengeluaran',
                'Dicatat Oleh',
            ]);

            if ($b['rows'] === []) {
                $lines[] = self::csvLine([1, $b['nama_buku'], '-', 0, '-', 'Tidak ada transaksi/pemasukan', '-', '-', '-', 0, '-']);
            } else {
                foreach ($b['rows'] as $i => $r) {
                    $lines[] = self::csvLine([
                        $i + 1,
                        $b['nama_buku'],
                        $r['tanggal_pemasukan'] ?: '-',
                        (float) ($r['nominal_pemasukan'] ?? 0),
                        $r['tanggal_pengeluaran'] ?: '-',
                        $r['keterangan'],
                        $r['kategori'],
                        $r['prioritas'],
                        $r['anggaran'],
                        (float) ($r['nominal_pengeluaran'] ?? 0),
                        $r['dicatat_oleh'] ?: '-',
                    ]);
                }
            }

            $lines[] = self::csvLine([
                '',
                $b['nama_buku'],
                'SUBTOTAL BUKU',
                (float) ($b['total_pemasukan'] ?? 0),
                '',
                '',
                '',
                '',
                '',
                (float) ($b['total_pengeluaran'] ?? 0),
                '',
            ]);

            foreach ($b['monthly_totals'] as $m) {
                $lines[] = self::csvLine(['', $b['nama_buku'], "Subtotal Bulan {$m['bulan']}", (float) ($m['total_pemasukan'] ?? 0), '', '', '', '', '', (float) ($m['total_pengeluaran'] ?? 0), '']);
            }
            foreach ($b['yearly_totals'] as $y) {
                $lines[] = self::csvLine(['', $b['nama_buku'], "Subtotal Tahun {$y['tahun']}", (float) ($y['total_pemasukan'] ?? 0), '', '', '', '', '', (float) ($y['total_pengeluaran'] ?? 0), '']);
            }
        }

        $lines[] = self::csvLine([]);
        $lines[] = self::csvLine(['REKAP GABUNGAN PER BULAN', 'Bulan', 'Total Pemasukan', 'Total Pengeluaran', 'Arus Bersih']);
        foreach ($data['monthly_totals'] as $m) {
            $lines[] = self::csvLine(['', $m['bulan'], (float) ($m['total_pemasukan'] ?? 0), (float) ($m['total_pengeluaran'] ?? 0), (float) ($m['selisih'] ?? 0)]);
        }

        $lines[] = self::csvLine(['REKAP GABUNGAN PER TAHUN', 'Tahun', 'Total Pemasukan', 'Total Pengeluaran', 'Arus Bersih']);
        foreach ($data['yearly_totals'] as $y) {
            $lines[] = self::csvLine(['', $y['tahun'], (float) ($y['total_pemasukan'] ?? 0), (float) ($y['total_pengeluaran'] ?? 0), (float) ($y['selisih'] ?? 0)]);
        }

        $gt = $data['grand_total'];
        $lines[] = self::csvLine([
            'TOTAL KESELURUHAN',
            'Saldo Awal',
            (float) ($gt['saldo_awal'] ?? 0),
            'Total Pemasukan',
            (float) ($gt['total_pemasukan'] ?? 0),
            'Total Pengeluaran',
            (float) ($gt['total_pengeluaran'] ?? 0),
            'Saldo Akhir',
            (float) ($gt['saldo_akhir'] ?? 0),
        ]);

        return "\xEF\xBB\xBF" . implode("\r\n", $lines);
    }

    /**
     * @param array<string, array<string, mixed>> $bucket
     */
    private static function accumulatePeriod(array &$bucket, string $key, string $labelKey, float $income, float $expense): void
    {
        if (!isset($bucket[$key])) {
            $bucket[$key] = [
                $labelKey => $key,
                'total_pemasukan' => 0.0,
                'total_pengeluaran' => 0.0,
                'selisih' => 0.0,
            ];
        }
        $bucket[$key]['total_pemasukan'] = round($bucket[$key]['total_pemasukan'] + $income, 2);
        $bucket[$key]['total_pengeluaran'] = round($bucket[$key]['total_pengeluaran'] + $expense, 2);
        $bucket[$key]['selisih'] = round($bucket[$key]['total_pemasukan'] - $bucket[$key]['total_pengeluaran'], 2);
    }

    /**
     * Menjamin nama worksheet Excel valid (<= 31 karakter, bebas simbol terlarang, dan unik).
     *
     * @param array<string, bool> $used
     */
    private static function uniqueSheetName(string $raw, array &$used): string
    {
        $clean = trim(preg_replace('/[\[\]\:\*\?\/\\\\]/', ' ', $raw) ?? '');
        if ($clean === '') {
            $clean = 'Buku Tabungan';
        }
        $base = mb_substr($clean, 0, 31);
        $candidate = $base;
        $counter = 2;
        while (isset($used[mb_strtolower($candidate)])) {
            $suffix = " ({$counter})";
            $candidate = mb_substr($base, 0, 31 - mb_strlen($suffix)) . $suffix;
            $counter++;
        }
        $used[mb_strtolower($candidate)] = true;
        return $candidate;
    }

    /**
     * @param array<int, string|int|float> $cells
     */
    private static function csvLine(array $cells): string
    {
        return implode(',', array_map(static function ($val): string {
            if (is_int($val) || is_float($val)) {
                return (string) $val;
            }
            $escaped = str_replace('"', '""', (string) ($val ?? ''));
            return "\"{$escaped}\"";
        }, $cells));
    }
}
