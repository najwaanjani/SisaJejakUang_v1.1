<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\SaveTransactionRequest;
use App\Models\Kategori;
use App\Models\Transaksi;
use App\Services\BudgetPeriodService;
use App\Services\DailyExpenseService;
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
        $actor = $this->actor($request);
        $payload = $this->prepareTransactionPayload($request);

        return $this->runMutation(function () use ($transaksi, $uid, $payload, $actor) {
            $res = TransaksiService::update($this->pdo(), $uid, (int) $transaksi->id, $payload, $actor);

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
        $actor = $this->actor($request);

        return $this->runMutation(function () use ($transaksi, $uid, $actor) {
            TransaksiService::delete($this->pdo(), $uid, (int) $transaksi->id, $actor);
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

    public function receipt(Request $request, Transaksi $transaksi): SymfonyResponse
    {
        $transaksi->loadMissing('bukuTabungan');
        $ownerId = $transaksi->bukuTabungan?->user_id;
        abort_if((int) $ownerId !== (int) $request->user()->id, 403, 'Akses bukti struk ditolak.');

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
     * Menyiapkan payload transaksi serta menyimpan unggahan struk baru ke storage privat.
     *
     * @return array<string, mixed>
     */
    private function prepareTransactionPayload(SaveTransactionRequest $request): array
    {
        $validated = $request->validated();
        unset($validated['hapus_bukti']);

        $file = $request->file('bukti_pengeluaran');
        if ($file instanceof UploadedFile) {
            $validated['bukti_pengeluaran'] = Storage::disk('local')->putFile('private/receipts', $file);
            return $validated;
        }

        if ($request->boolean('hapus_bukti')) {
            $validated['bukti_pengeluaran'] = null;
            return $validated;
        }

        $raw = $validated['bukti_pengeluaran'] ?? null;
        if (is_string($raw) && str_starts_with(trim($raw), 'data:')) {
            $validated['bukti_pengeluaran'] = TransaksiService::saveReceipt($raw, storage_path('app/private'));
            return $validated;
        }

        if ($raw === null || trim((string) $raw) === '') {
            unset($validated['bukti_pengeluaran']);
        }

        return $validated;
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
