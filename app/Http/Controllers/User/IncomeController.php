<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreBatchIncomeRequest;
use App\Services\PemasukanService;
use Illuminate\Http\RedirectResponse;

class IncomeController extends Controller
{
    /**
     * Menambahkan pemasukan sekaligus untuk 1 atau banyak buku tabungan dari modal 2 kolom.
     * Input kosong/0 otomatis dilewati tanpa error.
     */
    public function batchStore(StoreBatchIncomeRequest $request): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $actor = $this->actor($request);
        $validated = $request->validated();

        return $this->runMutation(function () use ($uid, $actor, $validated) {
            $res = PemasukanService::batchAdd(
                $this->pdo(),
                $uid,
                $validated['entries'],
                $validated['tanggal_pemasukan'] ?? null,
                (string) ($validated['mode_input'] ?? 'manual'),
                (string) ($validated['jadwal_otomatis'] ?? 'sekali'),
                $validated['keterangan'] ?? null,
                $actor
            );

            if (($res['added_count'] ?? 0) === 0) {
                return back()->with('info', 'Tidak ada nominal pemasukan yang diisi (nilai 0 dilewati).');
            }

            $totalFmt = number_format((float) $res['total_nominal'], 0, ',', '.');
            return back()->with('success', "Pemasukan Rp {$totalFmt} berhasil ditambahkan ke {$res['added_count']} buku tabungan.");
        }, 'Pemasukan berhasil disimpan.');
    }
}
