<?php

namespace Tests\Feature;

use App\Models\BukuTabungan;
use App\Models\Kategori;
use App\Models\Pemasukan;
use App\Models\User;
use App\Services\BukuTabunganService;
use App\Services\FinancialHealthService;
use App\Services\PemasukanService;
use App\Services\TingkatService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class IncomeAndExcelExportTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $email): User
    {
        $user = User::create([
            'name' => ucfirst(explode('@', $email)[0]),
            'email' => $email,
            'password' => Hash::make('Passw0rd!'),
            'role' => 'user',
            'is_super_admin' => false,
        ]);
        TingkatService::ensureDefaults(DB::connection()->getPdo(), (int) $user->id);
        return $user;
    }

    public function test_batch_income_adds_multiple_books_skips_empty_and_zero_inputs(): void
    {
        $user = $this->makeUser('income.batch@example.com');
        $pdo = DB::connection()->getPdo();

        $b1 = BukuTabunganService::create($pdo, (int) $user->id, 'Dana Operasional', 1000000);
        $b2 = BukuTabunganService::create($pdo, (int) $user->id, 'Dana Darurat', 2000000);
        $b3 = BukuTabunganService::create($pdo, (int) $user->id, 'Dana Liburan', 500000);

        $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');

        $this->actingAs($user)
            ->post('/incomes/batch', [
                'entries' => [
                    ['buku_tabungan_id' => $b1['id'], 'nominal' => 500000],
                    ['buku_tabungan_id' => $b2['id'], 'nominal' => ''],
                    ['buku_tabungan_id' => $b3['id'], 'nominal' => 0],
                ],
                'tanggal_pemasukan' => $today,
                'mode_input' => 'manual',
                'keterangan' => 'Gaji Bulan Ini',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1500000.0, (float) BukuTabungan::findOrFail($b1['id'])->saldo_saat_ini);
        $this->assertSame(2000000.0, (float) BukuTabungan::findOrFail($b2['id'])->saldo_saat_ini);
        $this->assertSame(500000.0, (float) BukuTabungan::findOrFail($b3['id'])->saldo_saat_ini);
        $this->assertSame(1, Pemasukan::where('user_id', $user->id)->count());
    }

    public function test_scheduled_monthly_income_materializes_once_idempotently(): void
    {
        $user = $this->makeUser('income.auto@example.com');
        $pdo = DB::connection()->getPdo();
        $tz = new DateTimeZone('Asia/Jakarta');

        $book = BukuTabunganService::create($pdo, (int) $user->id, 'Gaji Bulanan', 100000);
        $pdo->prepare("UPDATE tb_buku_tabungan SET created_at = '2025-01-01 00:00:00' WHERE id = ?")
            ->execute([$book['id']]);

        $today = new DateTimeImmutable('2026-12-15', $tz);
        PemasukanService::batchAdd(
            $pdo,
            (int) $user->id,
            [['buku_tabungan_id' => $book['id'], 'nominal' => 250000]],
            '2026-10-05',
            'otomatis',
            'bulanan',
            'Gaji Rutin',
            $user->email,
            $today
        );

        // First call should generate 2026-11 and 2026-12 occurrences
        $createdFirst = PemasukanService::ensureScheduledIncomes($pdo, (int) $user->id, $today);
        $this->assertSame(2, $createdFirst);

        // Second call must be strictly idempotent
        $createdSecond = PemasukanService::ensureScheduledIncomes($pdo, (int) $user->id, $today);
        $this->assertSame(0, $createdSecond);

        // 100,000 initial + 3 * 250,000 (Oct, Nov, Dec) = 850,000
        $this->assertSame(850000.0, (float) BukuTabungan::findOrFail($book['id'])->saldo_saat_ini);
        $this->assertSame(3, Pemasukan::where('buku_tabungan_id', $book['id'])->count());
    }

    public function test_financial_health_reconstructs_historical_balance_with_pemasukan(): void
    {
        $user = $this->makeUser('income.health@example.com');
        $pdo = DB::connection()->getPdo();
        $tz = new DateTimeZone('Asia/Jakarta');

        $book = BukuTabunganService::create($pdo, (int) $user->id, 'Rekening Utama', 100000);
        $pdo->prepare("UPDATE tb_buku_tabungan SET created_at = '2026-09-01 00:00:00' WHERE id = ?")
            ->execute([$book['id']]);

        $katId = (int) (Kategori::whereNull('user_id')->first()?->id ?? Kategori::create(['user_id' => null, 'nama_kategori' => 'Umum QA', 'jenis_kategori' => 'master'])->id);
        $refToday = new DateTimeImmutable('2026-12-20', $tz);

        PemasukanService::batchAdd(
            $pdo,
            (int) $user->id,
            [['buku_tabungan_id' => $book['id'], 'nominal' => 500000]],
            '2026-10-10',
            'manual',
            'sekali',
            'Pemasukan Okt',
            $user->email,
            $refToday
        );

        \App\Services\TransaksiService::create($pdo, (int) $user->id, [
            'buku_tabungan_id' => $book['id'],
            'kategori_id' => $katId,
            'tanggal_transaksi' => '2026-10-15',
            'keterangan' => 'Belanja Habis Okt',
            'nominal' => 600000,
            'prioritas' => 'Kebutuhan',
        ], $user->email, $refToday);

        PemasukanService::batchAdd(
            $pdo,
            (int) $user->id,
            [['buku_tabungan_id' => $book['id'], 'nominal' => 1000000]],
            '2026-11-05',
            'manual',
            'sekali',
            'Pemasukan Nov',
            $user->email,
            $refToday
        );

        // Current balance: 100,000 + 500,000 - 600,000 + 1,000,000 = 1,000,000
        $this->assertSame(1000000.0, (float) BukuTabungan::findOrFail($book['id'])->saldo_saat_ini);

        // Historical as of 2026-10-20 MUST exclude 2026-11-05 income -> reconstructed saldo = 0 -> saldo score 0.0
        $healthOct = FinancialHealthService::forUser($pdo, (int) $user->id, new DateTimeImmutable('2026-10-20', $tz), null, false);
        $this->assertSame(0.0, (float) $healthOct['indicators']['saldo']['score']);

        $reportOct = \App\Services\ExcelExportService::buildReportData($pdo, (int) $user->id, '2026-10-01', '2026-10-20');
        $this->assertSame(0.0, (float) $reportOct['grand_total']['saldo_akhir']);
    }

    public function test_excel_xlsx_csv_and_preview_split_per_book_with_totals_and_zero_nulls(): void
    {
        $user = $this->makeUser('export.excel@example.com');
        $pdo = DB::connection()->getPdo();
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = new DateTimeImmutable('today', $tz);
        $start = $today->format('Y-m-01');
        $end = $today->format('Y-m-d');

        $b1 = BukuTabunganService::create($pdo, (int) $user->id, 'Kas Harian', 1000000);
        $b2 = BukuTabunganService::create($pdo, (int) $user->id, 'Tabungan Cadangan', 500000);
        $katId = (int) (Kategori::whereNull('user_id')->first()?->id ?? Kategori::create(['user_id' => null, 'nama_kategori' => 'Umum QA', 'jenis_kategori' => 'master'])->id);

        PemasukanService::batchAdd(
            $pdo,
            (int) $user->id,
            [['buku_tabungan_id' => $b1['id'], 'nominal' => 750000]],
            $end,
            'manual',
            'sekali',
            'Bonus Kerja',
            $user->email,
            $today
        );

        \App\Services\TransaksiService::create($pdo, (int) $user->id, [
            'buku_tabungan_id' => $b1['id'],
            'kategori_id' => $katId,
            'tanggal_transaksi' => $end,
            'keterangan' => 'Makan Siang Tim',
            'nominal' => 125000,
            'prioritas' => 'Kebutuhan',
        ], $user->email, $today);

        // 1. Preview JSON endpoint
        $previewRes = $this->actingAs($user)
            ->getJson("/transactions/ledger-preview?start_date={$start}&end_date={$end}")
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $previewRes['books']);
        $this->assertSame(750000.0, (float) $previewRes['grand_total']['total_pemasukan']);
        $this->assertSame(125000.0, (float) $previewRes['grand_total']['total_pengeluaran']);
        $this->assertNotEmpty($previewRes['monthly_totals']);
        $this->assertNotEmpty($previewRes['yearly_totals']);

        // 2. Real XLSX download & inspect via OpenSpout Reader
        $xlsxRes = $this->actingAs($user)
            ->get("/transactions/export-excel?start_date={$start}&end_date={$end}");
        $xlsxRes->assertOk();
        $xlsxFile = $xlsxRes->baseResponse->getFile()->getPathname();

        $reader = new Reader();
        $reader->open($xlsxFile);
        $sheetNames = [];
        $allText = '';
        $foundZeroNominal = false;
        $detailHeaderFound = false;

        foreach ($reader->getSheetIterator() as $sheet) {
            $sheetNames[] = $sheet->getName();
            foreach ($sheet->getRowIterator() as $row) {
                $cells = $row->toArray();
                $allText .= implode(' | ', array_map('strval', $cells)) . "\n";
                if (in_array('Tanggal Pemasukan', $cells, true) && in_array('Nominal Pemasukan (Rp)', $cells, true)) {
                    $detailHeaderFound = true;
                }
                foreach ($cells as $c) {
                    if ($c === 0 || $c === 0.0) {
                        $foundZeroNominal = true;
                    }
                }
            }
        }
        $reader->close();
        @unlink($xlsxFile);

        $this->assertCount(3, $sheetNames);
        $this->assertContains('Ringkasan Semua Buku', $sheetNames);
        $this->assertTrue($detailHeaderFound);
        $this->assertTrue($foundZeroNominal);
        $this->assertStringContainsString('SUBTOTAL BUKU', $allText);
        $this->assertStringContainsString('SUBTOTAL PER BULAN', $allText);
        $this->assertStringContainsString('SUBTOTAL PER TAHUN', $allText);
        $this->assertStringContainsString('Bonus Kerja', $allText);
        $this->assertStringContainsString('Makan Siang Tim', $allText);

        // 3. CSV export
        $csvRes = $this->actingAs($user)
            ->get("/transactions/export-csv?start_date={$start}&end_date={$end}");
        $csvRes->assertOk();
        $csv = $csvRes->getContent();
        $this->assertStringContainsString('BUKU TABUNGAN: Kas Harian', $csv);
        $this->assertStringContainsString('BUKU TABUNGAN: Tabungan Cadangan', $csv);
        $this->assertStringContainsString('Tanggal Pemasukan', $csv);
        $this->assertStringContainsString('Nominal Pemasukan', $csv);
        $this->assertStringContainsString('SUBTOTAL BUKU', $csv);
    }
}
