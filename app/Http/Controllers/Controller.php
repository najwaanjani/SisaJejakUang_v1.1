<?php

namespace App\Http\Controllers;

use App\Models\BukuTabungan;
use App\Services\AnggaranService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDO;
use RuntimeException;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /**
     * Mengembalikan instance PDO aktif dari koneksi database Laravel.
     */
    protected function pdo(): PDO
    {
        return DB::connection()->getPdo();
    }

    /**
     * Mengembalikan identitas actor (email/nama) untuk SystemLogger.
     */
    protected function actor(Request $request): string
    {
        $user = $request->user();
        return (string) ($user?->email ?: $user?->name ?: 'System');
    }

    /**
     * Menjalankan aksi mutasi domain dan memetakan exception bisnis ke redirect back Inertia.
     *
     * @param callable(): mixed $fn
     */
    protected function runMutation(callable $fn, string $defaultSuccess, string $flashKey = 'success'): RedirectResponse
    {
        try {
            $result = $fn();
            if ($result instanceof RedirectResponse) {
                return $result;
            }
            return back()->with($flashKey, $defaultSuccess);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return back()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Mengambil daftar buku tabungan milik user beserta anggaran periode berjalan.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function userAccountsWithBudgets(int $uid): array
    {
        $pdo = $this->pdo();

        return BukuTabungan::where('user_id', $uid)
            ->orderByDesc('id')
            ->get()
            ->map(function (BukuTabungan $book) use ($pdo, $uid) {
                $arr = $book->toArray();
                $arr['budgets'] = AnggaranService::listByBook($pdo, $uid, (int) $book->id);
                return $arr;
            })
            ->values()
            ->all();
    }
}
