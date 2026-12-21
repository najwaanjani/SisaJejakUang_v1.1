<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\BukuTabungan;
use App\Models\Kategori;
use App\Models\SkorBulanan;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\TingkatService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionClass;
use Tests\TestCase;

class Phase1And2EnhancementsTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $email): User
    {
        $user = User::create([
            'name' => 'Enhancement QA',
            'email' => $email,
            'password' => Hash::make('Passw0rd!'),
            'role' => 'user',
            'is_super_admin' => false,
        ]);
        TingkatService::ensureDefaults(DB::connection()->getPdo(), (int) $user->id);
        return $user;
    }

    public function test_csrf_meta_present_and_all_delete_routes_protected_by_web_csrf(): void
    {
        $this->get('/app')
            ->assertOk()
            ->assertSee('name="csrf-token"', false);

        $ref = new ReflectionClass(VerifyCsrfToken::class);
        $exceptProp = $ref->getProperty('except');
        $exceptProp->setAccessible(true);
        $this->assertSame([], $exceptProp->getValue(app(VerifyCsrfToken::class)));

        $deleteRoutes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('DELETE', $r->methods(), true));

        $this->assertGreaterThanOrEqual(7, $deleteRoutes->count());
        foreach ($deleteRoutes as $route) {
            $this->assertContains('web', $route->gatherMiddleware(), 'Missing web CSRF middleware on ' . $route->uri());
        }
    }

    public function test_receipt_stored_by_user_and_month_and_cleaned_up_on_update_and_delete(): void
    {
        Storage::fake('local');

        $user = $this->makeUser('receipt.cleanup@example.com');
        $book = BukuTabungan::create([
            'user_id' => $user->id,
            'nama_buku' => 'Dompet Struk',
            'saldo_awal' => 500000,
            'saldo_saat_ini' => 500000,
        ]);
        $cat = Kategori::create([
            'user_id' => $user->id,
            'nama_kategori' => 'Belanja QA',
            'jenis_kategori' => 'kustom',
        ]);

        $today = date('Y-m-d');
        $ym = substr($today, 0, 7);

        $file1 = UploadedFile::fake()->create('struk1.png', 15, 'image/png');
        $this->actingAs($user)
            ->post('/transactions', [
                'buku_tabungan_id' => $book->id,
                'kategori_id' => $cat->id,
                'nominal' => 25000,
                'keterangan' => 'Struk Pertama',
                'prioritas' => 'Kebutuhan',
                'tanggal_transaksi' => $today,
                'bukti_pengeluaran' => $file1,
            ])
            ->assertRedirect();

        $trx = Transaksi::where('user_id', $user->id)->firstOrFail();
        $path1 = (string) $trx->bukti_pengeluaran;
        $this->assertStringStartsWith("private/receipts/{$user->id}/{$ym}/", $path1);
        Storage::disk('local')->assertExists($path1);

        // Replace receipt on update -> old file deleted
        $file2 = UploadedFile::fake()->create('struk2.png', 15, 'image/png');
        $this->actingAs($user)
            ->put('/transactions/' . $trx->id, [
                'buku_tabungan_id' => $book->id,
                'kategori_id' => $cat->id,
                'nominal' => 30000,
                'keterangan' => 'Struk Kedua',
                'prioritas' => 'Kebutuhan',
                'tanggal_transaksi' => $today,
                'bukti_pengeluaran' => $file2,
            ])
            ->assertRedirect();

        $path2 = (string) $trx->fresh()->bukti_pengeluaran;
        $this->assertNotSame($path1, $path2);
        Storage::disk('local')->assertMissing($path1);
        Storage::disk('local')->assertExists($path2);

        // Delete transaction -> second file also deleted
        $this->actingAs($user)
            ->delete('/transactions/' . $trx->id)
            ->assertRedirect();

        Storage::disk('local')->assertMissing($path2);
    }

    public function test_dashboard_provides_full_month_daily_expense_chart_data(): void
    {
        $user = $this->makeUser('monthly.chart@example.com');
        $book = BukuTabungan::create([
            'user_id' => $user->id,
            'nama_buku' => 'Kas Bulanan',
            'saldo_awal' => 1000000,
            'saldo_saat_ini' => 920000,
        ]);
        $cat = Kategori::create([
            'user_id' => $user->id,
            'nama_kategori' => 'Makan',
            'jenis_kategori' => 'kustom',
        ]);

        $today = date('Y-m-d');
        $dayInt = (int) date('j');
        $daysInMonth = (int) date('t');

        Transaksi::create([
            'user_id' => $user->id,
            'buku_tabungan_id' => $book->id,
            'kategori_id' => $cat->id,
            'tanggal_transaksi' => $today,
            'keterangan' => 'Makan Siang',
            'nominal' => 80000,
            'prioritas' => 'Kebutuhan',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Dashboard')
                ->where('overview.monthly_daily_trend.days_in_month', $daysInMonth)
                ->has('overview.monthly_daily_trend.items', $daysInMonth)
                ->where('overview.monthly_daily_trend.items.' . ($dayInt - 1) . '.amount', 80000)
            );
    }

    public function test_score_recap_returns_12_months_with_fallback_label(): void
    {
        $user = $this->makeUser('recap.trail@example.com');

        SkorBulanan::create([
            'user_id' => $user->id,
            'periode' => '2026-11',
            'skor' => 85,
            'status' => 'Sehat',
            'keyakinan' => 'Tinggi',
            'rincian' => json_encode([]),
        ]);

        $this->actingAs($user)
            ->getJson('/transactions/score-recap?year=2026')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.year', 2026)
            ->assertJsonCount(12, 'data.months')
            ->assertJsonPath('data.months.0.name', 'Januari')
            ->assertJsonPath('data.months.0.score', null)
            ->assertJsonPath('data.months.0.label', 'Belum ada nilai')
            ->assertJsonPath('data.months.10.name', 'November')
            ->assertJsonPath('data.months.10.score', 85)
            ->assertJsonPath('data.months.10.status', 'Sehat');
    }
}
