<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreAccountRequest;
use App\Http\Requests\User\UpdateAccountRequest;
use App\Models\BukuTabungan;
use App\Services\BookAccessService;
use App\Services\BudgetPeriodService;
use App\Services\BukuTabunganService;
use App\Services\PemasukanService;
use App\Services\SystemLogger;
use App\Services\TingkatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        $uid = (int) $request->user()->id;
        $pdo = $this->pdo();

        TingkatService::ensureDefaults($pdo, $uid);
        PemasukanService::ensureScheduledIncomes($pdo, $uid);
        BudgetPeriodService::ensureForUser($pdo, $uid);

        return Inertia::render('User/Accounts', [
            'accounts' => $this->userAccountsWithBudgets($uid),
            'tiers' => TingkatService::list($pdo, $uid),
            'pending_invitations' => BookAccessService::pendingInvitationsForEmail($pdo, (string) $request->user()->email),
            'incomes' => PemasukanService::list($pdo, $uid),
        ]);
    }

    public function store(StoreAccountRequest $request): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $actor = $this->actor($request);

        return $this->runMutation(function () use ($request, $uid, $actor) {
            BukuTabunganService::create(
                $this->pdo(),
                $uid,
                (string) $request->validated('nama_buku'),
                (float) $request->validated('saldo_awal'),
                $actor
            );
        }, 'Buku Tabungan berhasil dibuat.');
    }

    public function update(UpdateAccountRequest $request, BukuTabungan $buku): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        abort_if((int) $buku->user_id !== $uid, 403, 'Buku tabungan bukan milik Anda.');

        $actor = $this->actor($request);

        return $this->runMutation(function () use ($request, $buku, $uid, $actor) {
            $data = BukuTabunganService::update(
                $this->pdo(),
                $uid,
                (int) $buku->id,
                (string) $request->validated('nama_buku'),
                (float) $request->validated('saldo_awal'),
                $actor
            );

            $redirect = back()->with('success', 'Buku Tabungan berhasil diperbarui.');
            if (!empty($data['peringatan'])) {
                $redirect->with('warning', (string) $data['peringatan']);
            }
            return $redirect;
        }, 'Buku Tabungan berhasil diperbarui.');
    }

    public function destroy(Request $request, BukuTabungan $buku): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        abort_if((int) $buku->user_id !== $uid, 403, 'Buku tabungan bukan milik Anda.');

        $nama = (string) $buku->nama_buku;
        $buku->delete();
        SystemLogger::write($this->pdo(), $this->actor($request), "Menghapus Buku Tabungan: {$nama}");

        return back()->with('info', 'Buku Tabungan berhasil dihapus.');
    }
}
