<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\SaveTierRequest;
use App\Models\TingkatAnggaran;
use App\Services\SystemLogger;
use App\Services\TingkatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TierController extends Controller
{
    public function store(SaveTierRequest $request): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $actor = $this->actor($request);
        $rawBatas = $request->validated('batas_porsi');
        $batasPorsi = ($rawBatas !== null && $rawBatas !== '') ? (float) $rawBatas : null;
        $nama = trim((string) $request->validated('nama_tingkat'));

        return $this->runMutation(function () use ($request, $uid, $actor, $nama, $batasPorsi) {
            TingkatService::create(
                $this->pdo(),
                $uid,
                $nama,
                (int) $request->validated('urutan'),
                $batasPorsi
            );
            SystemLogger::write($this->pdo(), $actor, "Membuat Tingkat Anggaran: {$nama}");
        }, 'Tingkat anggaran berhasil ditambahkan.');
    }

    public function update(SaveTierRequest $request, TingkatAnggaran $tingkat): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $actor = $this->actor($request);
        $rawBatas = $request->validated('batas_porsi');
        $batasPorsi = ($rawBatas !== null && $rawBatas !== '') ? (float) $rawBatas : null;

        return $this->runMutation(function () use ($request, $tingkat, $uid, $actor, $batasPorsi) {
            TingkatService::update(
                $this->pdo(),
                $uid,
                (int) $tingkat->id,
                trim((string) $request->validated('nama_tingkat')),
                (int) $request->validated('urutan'),
                $batasPorsi
            );
            SystemLogger::write($this->pdo(), $actor, "Memperbarui Tingkat Anggaran ID {$tingkat->id}");
        }, 'Tingkat anggaran berhasil diperbarui.');
    }

    public function destroy(Request $request, TingkatAnggaran $tingkat): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $actor = $this->actor($request);

        return $this->runMutation(function () use ($tingkat, $uid, $actor) {
            $nama = TingkatService::delete($this->pdo(), $uid, (int) $tingkat->id);
            SystemLogger::write($this->pdo(), $actor, "Menghapus Tingkat Anggaran: {$nama}");
        }, 'Tingkat anggaran berhasil dihapus.', 'info');
    }
}
