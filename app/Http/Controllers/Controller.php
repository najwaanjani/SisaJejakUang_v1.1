<?php

namespace App\Http\Controllers;

use App\Models\BukuTabungan;
use App\Services\AnggaranService;
use App\Services\BookAccessService;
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
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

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
    protected function runMutation(callable $fn, string $defaultSuccess, string $flashKey = 'success'): SymfonyResponse
    {
        try {
            $result = $fn();
            if ($result instanceof SymfonyResponse) {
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
     * Mengambil daftar buku tabungan yang dapat diakses user beserta anggaran, anggota, dan undangan aktif.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function userAccountsWithBudgets(int $uid): array
    {
        $pdo = $this->pdo();
        $books = BookAccessService::listAccessibleBooks($pdo, $uid);

        $stmtPending = $pdo->prepare("
            SELECT id, buku_tabungan_id, invitee_email, role, expires_at, created_at
            FROM tb_buku_tabungan_invitations
            WHERE buku_tabungan_id = ? AND status = 'pending' AND expires_at > NOW()
            ORDER BY id DESC
        ");

        foreach ($books as &$arr) {
            $bid = (int) $arr['id'];
            $arr['budgets'] = AnggaranService::listByBook($pdo, $uid, $bid);
            $arr['members'] = BookAccessService::membersForBook($pdo, $bid);
            if (($arr['access_role'] ?? '') === 'owner') {
                $stmtPending->execute([$bid]);
                $arr['pending_invitations'] = $stmtPending->fetchAll();
            } else {
                $arr['pending_invitations'] = [];
            }
        }
        unset($arr);

        return $books;
    }
}
