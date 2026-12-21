<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\SaveTransactionRequest;
use App\Models\Kategori;
use App\Models\Transaksi;
use App\Services\BookAccessService;
use App\Services\BudgetPeriodService;
use App\Services\DailyExpenseService;
use App\Services\ExcelExportService;
use App\Services\PemasukanService;
use App\Services\SkorBulananService;
use App\Services\TingkatService;
use App\Services\TransaksiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class TransactionController extends Controller
{
    public function index(Request $request): Response
    {
        $uid = (int) $request->user()->id;
        $pdo = $this->pdo();

        TingkatService::ensureDefaults($pdo, $uid);
        PemasukanService::ensureScheduledIncomes($pdo, $uid);
        BudgetPeriodService::ensureForUser($pdo, $uid);

        $month = $request->query('month');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $rawBukuId = $request->query('buku_tabungan_id');
        $bukuId = ($rawBukuId !== null && $rawBukuId !== '') ? (int) $rawBukuId : null;

        return Inertia::render('User/Transactions', [
            'calendar' => fn () => DailyExpenseService::month($pdo, $uid, is_string($month) ? $month : null),
            'accounts' => $this->userAccountsWithBudgets($uid),
            'categories' => Kategori::whereNull('user_id')
                ->orWhere('user_id', $uid)
                ->orderByDesc('jenis_kategori')
                ->orderBy('nama_kategori')
                ->get()
                ->toArray(),
            'transactions' => TransaksiService::list(
                $pdo,
                $uid,
                is_string($startDate) ? $startDate : null,
                is_string($endDate) ? $endDate : null,
                $bukuId
            ),
            'incomes' => PemasukanService::list(
                $pdo,
                $uid,
                is_string($startDate) ? $startDate : null,
                is_string($endDate) ? $endDate : null,
                $bukuId
            ),
            'filters' => [
                'month' => is_string($month) ? $month : null,
                'start_date' => is_string($startDate) ? $startDate : null,
                'end_date' => is_string($endDate) ? $endDate : null,
                'buku_tabungan_id' => $bukuId,
            ],
        ]);
    }

    public function store(SaveTransactionRequest $request): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $bukuId = (int) $request->validated('buku_tabungan_id');
        if (BookAccessService::roleForUser($this->pdo(), $bukuId, $uid) === 'viewer') {
            abort(403, 'Akses Viewer hanya diperbolehkan melihat transaksi.');
        }

        $actor = $this->actor($request);
        $payload = $this->prepareTransactionPayload($request);

        return $this->runMutation(function () use ($uid, $payload, $actor) {
            $res = TransaksiService::create($this->pdo(), $uid, $payload, $actor);

            $redirect = back()->with('success', 'Transaksi berhasil dicatat.');
            if (!empty($res['new_notifications'])) {
                $redirect->with('new_notifications', $res['new_notifications']);
            }
            return $redirect;
        }, 'Transaksi berhasil dicatat.');
    }

    public function update(SaveTransactionRequest $request, Transaksi $transaksi): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $pdo = $this->pdo();
        if (
            BookAccessService::roleForUser($pdo, (int) $transaksi->buku_tabungan_id, $uid) === 'viewer' ||
            BookAccessService::roleForUser($pdo, (int) $request->validated('buku_tabungan_id'), $uid) === 'viewer'
        ) {
            abort(403, 'Akses Viewer hanya diperbolehkan melihat transaksi.');
        }

        $actor = $this->actor($request);
        $oldBukti = $transaksi->bukti_pengeluaran ? trim((string) $transaksi->bukti_pengeluaran) : null;
        $payload = $this->prepareTransactionPayload($request);
        $replacingOrRemoving = array_key_exists('bukti_pengeluaran', $payload);

        return $this->runMutation(function () use ($transaksi, $uid, $payload, $actor, $oldBukti, $replacingOrRemoving) {
            $res = TransaksiService::update($this->pdo(), $uid, (int) $transaksi->id, $payload, $actor);

            if ($replacingOrRemoving && $oldBukti !== null && $oldBukti !== ($payload['bukti_pengeluaran'] ?? null)) {
                $this->deleteReceiptFile($oldBukti);
            }

            $redirect = back()->with('success', 'Transaksi berhasil diperbarui.');
            if (!empty($res['new_notifications'])) {
                $redirect->with('new_notifications', $res['new_notifications']);
            }
            return $redirect;
        }, 'Transaksi berhasil diperbarui.');
    }

    public function destroy(Request $request, Transaksi $transaksi): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        if (BookAccessService::roleForUser($this->pdo(), (int) $transaksi->buku_tabungan_id, $uid) === 'viewer') {
            abort(403, 'Akses Viewer hanya diperbolehkan melihat transaksi.');
        }

        $actor = $this->actor($request);
        $oldBukti = $transaksi->bukti_pengeluaran ? trim((string) $transaksi->bukti_pengeluaran) : null;

        return $this->runMutation(function () use ($transaksi, $uid, $actor, $oldBukti) {
            TransaksiService::delete($this->pdo(), $uid, (int) $transaksi->id, $actor);
            if ($oldBukti !== null) {
                $this->deleteReceiptFile($oldBukti);
            }
        }, 'Transaksi berhasil dihapus dan saldo tabungan telah dipulihkan.', 'info');
    }

    public function search(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');
        $data = DailyExpenseService::search($this->pdo(), (int) $request->user()->id, $q);

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function scoreRecap(Request $request): JsonResponse
    {
        $rawYear = $request->query('year');
        $year = is_numeric($rawYear) ? (int) $rawYear : (int) date('Y');
        if ($year < 2000 || $year > 2100) {
            $year = (int) date('Y');
        }

        $data = SkorBulananService::yearlyRecap($this->pdo(), (int) $request->user()->id, $year);

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function receipt(Request $request, Transaksi $transaksi): SymfonyResponse
    {
        abort_if(
            !BookAccessService::canView($this->pdo(), (int) $transaksi->buku_tabungan_id, (int) $request->user()->id),
            403,
            'Akses bukti struk ditolak.'
        );

        $val = trim((string) ($transaksi->bukti_pengeluaran ?? ''));
        if ($val === '') {
            abort(404, 'Bukti struk tidak tersedia.');
        }

        if (preg_match('/^data:([^;]+);base64,(.*)$/', $val, $matches)) {
            $decoded = base64_decode($matches[2], true);
            if ($decoded === false) {
                abort(404, 'Format struk tidak valid.');
            }
            return response($decoded, 200, ['Content-Type' => $matches[1]]);
        }

        $resolved = $this->resolveReceiptPath($val);
        if ($resolved === null) {
            abort(404, 'File bukti struk tidak ditemukan.');
        }

        return response()->file($resolved);
    }

    /**
     * Mengembalikan data pratinjau laporan terpecah per buku tabungan (pemasukan + pengeluaran + rekap).
     */
    public function ledgerPreview(Request $request): JsonResponse
    {
        [$start, $end, $bukuId] = $this->resolveExportFilters($request);
        $data = ExcelExportService::buildReportData($this->pdo(), (int) $request->user()->id, $start, $end, $bukuId);

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    /**
     * Mengunduh laporan detail Excel (.xlsx) terpecah per sheet buku tabungan via OpenSpout.
     */
    public function exportExcel(Request $request): BinaryFileResponse
    {
        [$start, $end, $bukuId] = $this->resolveExportFilters($request);
        $user = $request->user();
        $path = ExcelExportService::generateXlsxFile(
            $this->pdo(),
            (int) $user->id,
            $start,
            $end,
            $bukuId,
            (string) $user->name
        );

        $filename = "SisaJejakUang_Laporan_{$start}_sd_{$end}.xlsx";
        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Mengunduh laporan detail CSV (UTF-8 BOM) terpecah per tabel buku tabungan.
     */
    public function exportCsv(Request $request): SymfonyResponse
    {
        [$start, $end, $bukuId] = $this->resolveExportFilters($request);
        $csv = ExcelExportService::generateCsvContent(
            $this->pdo(),
            (int) $request->user()->id,
            $start,
            $end,
            $bukuId
        );

        $filename = "SisaJejakUang_Laporan_{$start}_sd_{$end}.csv";
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: int|null}
     */
    private function resolveExportFilters(Request $request): array
    {
        $tz = new \DateTimeZone('Asia/Jakarta');
        $today = new \DateTimeImmutable('today', $tz);
        $start = trim((string) $request->query('start_date', $today->format('Y-m-01')));
        $end = trim((string) $request->query('end_date', $today->format('Y-m-d')));
        $rawBuku = $request->query('buku_tabungan_id');
        $bukuId = ($rawBuku !== null && $rawBuku !== '') ? (int) $rawBuku : null;

        return [$start, $end, $bukuId];
    }

    /**
     * Menyiapkan payload transaksi serta menyimpan unggahan struk baru ke storage privat.
     *
     * @return array<string, mixed>
     */
    private function prepareTransactionPayload(SaveTransactionRequest $request): array
    {
        $validated = $request->validated();
        unset($validated['hapus_bukti']);

        $uid = (int) $request->user()->id;
        $month = substr((string) ($validated['tanggal_transaksi'] ?? date('Y-m-d')), 0, 7);
        $targetFolder = "private/receipts/{$uid}/{$month}";

        $file = $request->file('bukti_pengeluaran');
        if ($file instanceof UploadedFile) {
            $validated['bukti_pengeluaran'] = Storage::disk('local')->putFile($targetFolder, $file);
            return $validated;
        }

        if ($request->boolean('hapus_bukti')) {
            $validated['bukti_pengeluaran'] = null;
            return $validated;
        }

        $raw = $validated['bukti_pengeluaran'] ?? null;
        if (is_string($raw) && preg_match('/^data:([^;]+);base64,(.*)$/', trim($raw), $matches)) {
            $decoded = base64_decode($matches[2], true);
            if ($decoded !== false) {
                $ext = str_contains($matches[1], 'svg') ? 'svg' : (str_contains($matches[1], 'jpeg') || str_contains($matches[1], 'jpg') ? 'jpg' : 'png');
                $filename = $targetFolder . '/' . md5(microtime(true) . ':' . random_int(1, 999999)) . '.' . $ext;
                Storage::disk('local')->put($filename, $decoded);
                $validated['bukti_pengeluaran'] = $filename;
                return $validated;
            }
        }

        if ($raw === null || trim((string) $raw) === '') {
            unset($validated['bukti_pengeluaran']);
        }

        return $validated;
    }

    /**
     * Menghapus berkas struk fisik dari storage privat maupun fallback public/uploads secara aman.
     */
    private function deleteReceiptFile(string $relativePath): void
    {
        $clean = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($clean === '' || str_starts_with($clean, 'data:') || str_contains($clean, '..')) {
            return;
        }

        if (Storage::disk('local')->exists($clean)) {
            Storage::disk('local')->delete($clean);
        }

        $privateNested = 'private/' . $clean;
        if (Storage::disk('local')->exists($privateNested)) {
            Storage::disk('local')->delete($privateNested);
        }

        $publicCandidate = realpath(public_path($clean));
        $publicRoot = realpath(public_path('uploads'));
        if ($publicCandidate !== false && $publicRoot !== false && str_starts_with($publicCandidate, $publicRoot) && is_file($publicCandidate)) {
            @unlink($publicCandidate);
        }
    }

    /**
     * Memetakan path struk relatif ke lokasi aman pada storage privat atau fallback public/uploads.
     */
    private function resolveReceiptPath(string $relativePath): ?string
    {
        $clean = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return null;
        }

        if (Storage::disk('local')->exists($clean)) {
            return Storage::disk('local')->path($clean);
        }

        $candidates = [
            storage_path('app/' . $clean),
            storage_path('app/private/' . $clean),
            storage_path('app/private/receipts/' . basename($clean)),
            public_path($clean),
        ];

        $allowedRoots = array_filter([
            realpath(storage_path('app')),
            realpath(public_path('uploads')),
        ]);

        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if ($real === false || !is_file($real)) {
                continue;
            }
            foreach ($allowedRoots as $root) {
                if (str_starts_with($real, $root)) {
                    return $real;
                }
            }
        }

        return null;
    }
}
