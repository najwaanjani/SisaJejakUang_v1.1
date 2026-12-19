<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Models\Kategori;
use App\Services\SystemLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CustomCategoryController extends Controller
{
    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $nama = trim((string) $request->validated('nama_kategori'));

        $exists = Kategori::where('nama_kategori', $nama)
            ->where(function ($q) use ($uid) {
                $q->whereNull('user_id')->orWhere('user_id', $uid);
            })
            ->exists();

        if ($exists) {
            return back()
                ->withErrors(['nama_kategori' => 'Nama kategori sudah terdaftar.'])
                ->with('error', 'Nama kategori sudah terdaftar.');
        }

        Kategori::create([
            'user_id' => $uid,
            'nama_kategori' => $nama,
            'jenis_kategori' => 'kustom',
        ]);

        SystemLogger::write($this->pdo(), $this->actor($request), "Membuat Kategori Kustom: {$nama}");

        return back()->with('success', 'Kategori kustom berhasil ditambahkan.');
    }

    public function destroy(Request $request, Kategori $kategori): RedirectResponse
    {
        $uid = (int) $request->user()->id;

        if ($kategori->jenis_kategori !== 'kustom' || (int) $kategori->user_id !== $uid) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus kategori ini.');
        }

        $nama = (string) $kategori->nama_kategori;
        $kategori->delete();

        SystemLogger::write($this->pdo(), $this->actor($request), "Menghapus Kategori: {$nama}");

        return back()->with('info', 'Kategori berhasil dihapus.');
    }
}
