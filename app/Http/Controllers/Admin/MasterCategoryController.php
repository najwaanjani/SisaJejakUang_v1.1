<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Models\Kategori;
use App\Services\SystemLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MasterCategoryController extends Controller
{
    public function index(): Response
    {
        $categories = Kategori::orderByDesc('jenis_kategori')
            ->orderBy('nama_kategori')
            ->get()
            ->toArray();

        return Inertia::render('Admin/Categories', [
            'categories' => $categories,
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $nama = trim((string) $request->validated('nama_kategori'));

        $exists = Kategori::whereNull('user_id')
            ->where('nama_kategori', $nama)
            ->exists();

        if ($exists) {
            return back()
                ->withErrors(['nama_kategori' => 'Kategori master sudah terdaftar.'])
                ->with('error', 'Kategori master sudah terdaftar.');
        }

        Kategori::create([
            'user_id' => null,
            'nama_kategori' => $nama,
            'jenis_kategori' => 'master',
        ]);

        SystemLogger::write($this->pdo(), $this->actor($request), "Membuat Kategori Master: {$nama}");

        return back()->with('success', 'Kategori master berhasil ditambahkan.');
    }

    public function destroy(Request $request, Kategori $kategori): RedirectResponse
    {
        $nama = (string) $kategori->nama_kategori;
        $kategori->delete();

        SystemLogger::write($this->pdo(), $this->actor($request), "Menghapus Kategori: {$nama}");

        return back()->with('info', 'Kategori berhasil dihapus.');
    }
}
