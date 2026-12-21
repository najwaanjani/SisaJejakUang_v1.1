<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreBudgetRequest;
use App\Http\Requests\User\UpdateBudgetRequest;
use App\Models\Anggaran;
use App\Services\AnggaranService;
use App\Services\BookAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BudgetController extends Controller
{
    public function store(StoreBudgetRequest $request): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $bukuId = (int) $request->validated('buku_tabungan_id');
        if (BookAccessService::roleForUser($this->pdo(), $bukuId, $uid) === 'viewer') {
            abort(403, 'Akses Viewer hanya dapat melihat anggaran.');
        }

        $actor = $this->actor($request);
        $rawTingkat = $request->validated('tingkat_id');
        $tingkatId = ($rawTingkat !== null && $rawTingkat !== '') ? (int) $rawTingkat : null;

        return $this->runMutation(function () use ($request, $uid, $tingkatId, $actor) {
            AnggaranService::create(
                $this->pdo(),
                $uid,
                (int) $request->validated('buku_tabungan_id'),
                (string) $request->validated('nama_anggaran'),
                (float) $request->validated('batas_limit'),
                $tingkatId,
                $actor
            );
        }, 'Anggaran berhasil ditambahkan.');
    }

    public function update(UpdateBudgetRequest $request, Anggaran $anggaran): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        if (BookAccessService::roleForUser($this->pdo(), (int) $anggaran->buku_tabungan_id, $uid) === 'viewer') {
            abort(403, 'Akses Viewer hanya dapat melihat anggaran.');
        }

        $actor = $this->actor($request);
        $rawTingkat = $request->validated('tingkat_id');
        $tingkatId = ($rawTingkat !== null && $rawTingkat !== '') ? (int) $rawTingkat : null;

        return $this->runMutation(function () use ($request, $anggaran, $uid, $tingkatId, $actor) {
            AnggaranService::update(
                $this->pdo(),
                $uid,
                (int) $anggaran->id,
                (string) $request->validated('nama_anggaran'),
                (float) $request->validated('batas_limit'),
                $tingkatId,
                $actor
            );
        }, 'Anggaran berhasil diperbarui.');
    }

    public function destroy(Request $request, Anggaran $anggaran): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        if (BookAccessService::roleForUser($this->pdo(), (int) $anggaran->buku_tabungan_id, $uid) === 'viewer') {
            abort(403, 'Akses Viewer hanya dapat melihat anggaran.');
        }

        $actor = $this->actor($request);

        return $this->runMutation(function () use ($anggaran, $uid, $actor) {
            AnggaranService::delete($this->pdo(), $uid, (int) $anggaran->id, $actor);
        }, 'Anggaran berhasil dihapus.', 'info');
    }
}
