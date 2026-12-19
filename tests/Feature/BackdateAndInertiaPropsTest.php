<?php

namespace Tests\Feature;

use App\Models\Anggaran;
use App\Models\BukuTabungan;
use App\Models\Kategori;
use App\Models\Notifikasi;
use App\Models\PeriodeAnggaran;
use App\Models\SkorBulanan;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\BudgetPeriodService;
use App\Services\TingkatService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BackdateAndInertiaPropsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_backdate_crud_does_not_trigger_notifications_or_alter_frozen_snapshot(): void
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        $today = new DateTimeImmutable('today', $tz);
        $lastMonth = (new DateTimeImmutable($today->format('Y-m-01'), $tz))->modify('-1 month');
        $lastMonthYm = $lastMonth->format('Y-m');
        $lastMonthMid = $lastMonth->format('Y-m-15');
        $currentYm = $today->format('Y-m');
        $bookCreated = $lastMonth->modify('-1 month')->format('Y-m-01 08:00:00');

        $user = User::create([
            'name' => 'Backdate Tester',
            'email' => 'backdate.qa@example.com',
            'password' => Hash::make('Passw0rd!'),
            'role' => 'user',
            'is_super_admin' => false,
        ]);
        DB::table('tb_user')->where('id', $user->id)->update(['created_at' => $bookCreated]);

        $pdo = DB::connection()->getPdo();
        TingkatService::ensureDefaults($pdo, (int) $user->id);

        $book = BukuTabungan::create([
            'user_id' => $user->id,
            'nama_buku' => 'Tabungan QA',
            'saldo_awal' => 2000000,
            'saldo_saat_ini' => 2000000,
        ]);
        DB::table('tb_buku_tabungan')->where('id', $book->id)->update(['created_at' => $bookCreated]);

        $anggaran = Anggaran::create([
            'buku_tabungan_id' => $book->id,
            'nama_anggaran' => 'Makan Bulanan',
            'batas_limit' => 500000,
            'tingkat_id' => null,
        ]);
        DB::table('tb_anggaran')->where('id', $anggaran->id)->update(['created_at' => $bookCreated]);

        BudgetPeriodService::ensureForUser($pdo, (int) $user->id, $today);

        $frozenSnap = SkorBulanan::create([
            'user_id' => $user->id,
            'periode' => $lastMonthYm,
            'skor' => 82,
            'status' => 'Sehat',
            'keyakinan' => 'Tinggi',
            'rincian' => json_encode(['note' => 'frozen']),
        ]);

        $currentPeriodBefore = PeriodeAnggaran::where('anggaran_id', $anggaran->id)
            ->where('periode', $currentYm)
            ->firstOrFail();
        $bawaSisaBefore = (float) $currentPeriodBefore->bawa_sisa;

        $cat = Kategori::create([
            'user_id' => $user->id,
            'nama_kategori' => 'Makan Siang',
            'jenis_kategori' => 'kustom',
        ]);

        // 1. POST backdate 100% melebihi limit anggaran di bulan lampau -> TIDAK boleh memicu notifikasi
        $this->actingAs($user)
            ->post('/transactions', [
                'buku_tabungan_id' => $book->id,
                'anggaran_id' => $anggaran->id,
                'kategori_id' => $cat->id,
                'nominal' => 450000,
                'keterangan' => 'Traktiran Lampau',
                'prioritas' => 'Keinginan',
                'tanggal_transaksi' => $lastMonthMid,
            ])
            ->assertRedirect();

        $trx = Transaksi::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(1550000.0, (float) $book->fresh()->saldo_saat_ini);
        $this->assertSame(0, Notifikasi::where('user_id', $user->id)->count());
        $this->assertSame(82, (int) SkorBulanan::findOrFail($frozenSnap->id)->skor);
        $this->assertSame($bawaSisaBefore, (float) $currentPeriodBefore->fresh()->bawa_sisa);

        // 2. Partial reload kalender bulan lampau menampilkan data transaksi & skor beku
        $this->actingAs($user)
            ->get('/transactions?month=' . $lastMonthYm)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Transactions')
                ->where('calendar.periode', $lastMonthYm)
                ->where('calendar.bulan_lampau', true)
                ->where('calendar.transaksi.0.keterangan', 'Traktiran Lampau')
            );

        // 3. PUT edit transaksi backdate -> saldo disesuaikan, tetap 0 notifikasi, snapshot utuh
        $this->actingAs($user)
            ->put('/transactions/' . $trx->id, [
                'buku_tabungan_id' => $book->id,
                'anggaran_id' => $anggaran->id,
                'kategori_id' => $cat->id,
                'nominal' => 300000,
                'keterangan' => 'Traktiran Lampau Revisi',
                'prioritas' => 'Keinginan',
                'tanggal_transaksi' => $lastMonthMid,
            ])
            ->assertRedirect();

        $this->assertSame(1700000.0, (float) $book->fresh()->saldo_saat_ini);
        $this->assertSame(0, Notifikasi::where('user_id', $user->id)->count());
        $this->assertSame(82, (int) SkorBulanan::findOrFail($frozenSnap->id)->skor);

        // 4. DELETE transaksi backdate -> saldo pulih penuh
        $this->actingAs($user)
            ->delete('/transactions/' . $trx->id)
            ->assertRedirect();

        $this->assertSame(2000000.0, (float) $book->fresh()->saldo_saat_ini);
        $this->assertSame(82, (int) SkorBulanan::findOrFail($frozenSnap->id)->skor);
    }

    public function test_all_remaining_inertia_pages_render_with_expected_props(): void
    {
        $user = User::create([
            'name' => 'Inertia Props User',
            'email' => 'props.user@example.com',
            'password' => Hash::make('Passw0rd!'),
            'role' => 'user',
            'is_super_admin' => false,
        ]);

        $admin = User::create([
            'name' => 'Inertia Props Admin',
            'email' => 'props.admin@example.com',
            'password' => Hash::make('Passw0rd!'),
            'role' => 'admin',
            'is_super_admin' => false,
        ]);

        $this->actingAs($user)
            ->get('/transactions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Transactions')
                ->has('calendar.periode')
                ->has('accounts')
                ->has('categories')
                ->has('transactions')
            );

        $this->actingAs($user)
            ->get('/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('User/Settings'));

        $this->actingAs($admin)
            ->get('/admin/categories')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Categories')
                ->has('categories')
            );
    }
}
