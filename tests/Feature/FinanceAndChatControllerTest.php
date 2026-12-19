<?php

namespace Tests\Feature;

use App\Models\Anggaran;
use App\Models\BukuTabungan;
use App\Models\Kategori;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\TingkatService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceAndChatControllerTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $email, string $role = 'user'): User
    {
        $user = User::create([
            'name' => ucfirst(explode('@', $email)[0]),
            'email' => $email,
            'password' => Hash::make('Passw0rd!'),
            'role' => $role,
            'is_super_admin' => false,
        ]);

        if ($role === 'user') {
            TingkatService::ensureDefaults(DB::connection()->getPdo(), (int) $user->id);
        }

        return $user;
    }

    public function test_user_can_crud_book_and_budget_with_nullable_tingkat(): void
    {
        $user = $this->makeUser('book.owner@example.com');
        $otherUser = $this->makeUser('book.other@example.com');

        $this->actingAs($user)
            ->post('/accounts', [
                'nama_buku' => 'Tabungan Harian',
                'saldo_awal' => 2500000,
            ])
            ->assertRedirect();

        $book = BukuTabungan::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(2500000.0, (float) $book->saldo_awal);

        // Ownership guard on another user's book
        $this->actingAs($otherUser)
            ->put('/accounts/' . $book->id, [
                'nama_buku' => 'Hack',
                'saldo_awal' => 100,
            ])
            ->assertStatus(403);

        // Budget with tingkat_id = null -> fallback Otomatis Tersier
        $this->actingAs($user)
            ->post('/budgets', [
                'buku_tabungan_id' => $book->id,
                'nama_anggaran' => 'Hiburan Akhir Pekan',
                'batas_limit' => 500000,
                'tingkat_id' => null,
            ])
            ->assertRedirect();

        $anggaran = Anggaran::where('buku_tabungan_id', $book->id)->firstOrFail();
        $this->assertNull($anggaran->tingkat_id);

        $this->actingAs($user)
            ->get('/accounts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Accounts')
                ->where('accounts.0.nama_buku', 'Tabungan Harian')
                ->where('accounts.0.budgets.0.tingkat_otomatis', true)
                ->where('accounts.0.budgets.0.nama_tingkat', 'Tersier')
            );
    }

    public function test_transactions_search_and_private_receipt_ownership(): void
    {
        Storage::fake('local');

        $user = $this->makeUser('trx.owner@example.com');
        $intruder = $this->makeUser('trx.intruder@example.com');

        $book = BukuTabungan::create([
            'user_id' => $user->id,
            'nama_buku' => 'Dompet Utama',
            'saldo_awal' => 1000000,
            'saldo_saat_ini' => 1000000,
        ]);

        $cat = Kategori::create([
            'user_id' => $user->id,
            'nama_kategori' => 'Kopi Harian',
            'jenis_kategori' => 'kustom',
        ]);

        $fakeReceipt = UploadedFile::fake()->create('struk.png', 10, 'image/png');
        $today = date('Y-m-d');

        $this->actingAs($user)
            ->post('/transactions', [
                'buku_tabungan_id' => $book->id,
                'kategori_id' => $cat->id,
                'nominal' => 45000,
                'keterangan' => 'Kopi Susu Gula Aren',
                'prioritas' => 'Keinginan',
                'tanggal_transaksi' => $today,
                'bukti_pengeluaran' => $fakeReceipt,
            ])
            ->assertRedirect();

        $trx = Transaksi::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(955000.0, (float) $book->fresh()->saldo_saat_ini);
        $this->assertStringStartsWith('private/receipts/', (string) $trx->bukti_pengeluaran);

        // Search JSON returns matching item
        $this->actingAs($user)
            ->getJson('/transactions/search?q=Gula')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(1, 'data');

        // Intruder cannot read receipt
        $this->actingAs($intruder)
            ->get('/transactions/' . $trx->id . '/receipt')
            ->assertStatus(403);

        // Owner can download/view receipt
        $this->actingAs($user)
            ->get('/transactions/' . $trx->id . '/receipt')
            ->assertOk();
    }

    public function test_chat_routes_require_auth_csrf_and_isolate_user_history(): void
    {
        $userA = $this->makeUser('chat.a@example.com');
        $userB = $this->makeUser('chat.b@example.com');
        $admin = $this->makeUser('chat.admin@example.com', 'admin');

        // Verify 'web' group (including VerifyCsrfToken) protects POST chat routes
        $sendMiddleware = app('router')->getRoutes()->getByName('chat.send')->gatherMiddleware();
        $this->assertContains('web', $sendMiddleware);
        $this->assertContains('auth', $sendMiddleware);
        $webGroup = app('router')->getMiddlewareGroups()['web'] ?? [];
        $this->assertContains(\App\Http\Middleware\VerifyCsrfToken::class, $webGroup);

        // Guest gets 401 JSON
        $this->get('/chat/history')->assertStatus(401);

        // User A sends message
        $this->actingAs($userA)
            ->postJson('/chat/send', ['message' => 'Halo admin dari A'])
            ->assertStatus(201)
            ->assertJsonPath('data.sender_role', 'user');

        // User B attempts to peek at User A by passing user_id query param — still sees only B's empty history
        $this->actingAs($userB)
            ->getJson('/chat/history?user_id=' . $userA->id)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // User cannot fetch admin conversations list
        $this->actingAs($userA)
            ->get('/chat/conversations')
            ->assertStatus(403);

        // Admin reads conversation and replies
        $this->actingAs($admin)
            ->getJson('/chat/conversations')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->actingAs($admin)
            ->postJson('/chat/send', [
                'user_id' => $userA->id,
                'message' => 'Halo A, ada yang bisa dibantu?',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.sender_role', 'admin');

        $this->actingAs($userA)
            ->getJson('/chat/unread')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);
    }

    public function test_admin_export_sql_includes_all_11_tables(): void
    {
        $admin = $this->makeUser('export.admin@example.com', 'admin');

        $response = $this->actingAs($admin)->get('/admin/export-sql');

        $response->assertOk();
        $sql = $response->streamedContent();

        foreach ([
            'tb_user',
            'tb_buku_tabungan',
            'tb_tingkat_anggaran',
            'tb_anggaran',
            'tb_periode_anggaran',
            'tb_kategori',
            'tb_transaksi',
            'tb_notifikasi',
            'tb_skor_bulanan',
            'tb_chat_messages',
            'tb_system_logs',
        ] as $table) {
            $this->assertStringContainsString("`{$table}`", $sql);
        }
    }

    public function test_tiers_categories_notifications_and_admin_pages(): void
    {
        $user = $this->makeUser('extra.user@example.com');
        $admin = $this->makeUser('extra.admin@example.com', 'admin');

        // Custom Tier & Category
        $this->actingAs($user)
            ->post('/tiers', [
                'nama_tingkat' => 'Darurat Khusus',
                'urutan' => 4,
                'batas_porsi' => 15,
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post('/categories', ['nama_kategori' => 'Hobi Fotografi'])
            ->assertRedirect();

        $cat = Kategori::where('user_id', $user->id)
            ->where('nama_kategori', 'Hobi Fotografi')
            ->firstOrFail();

        $this->actingAs($user)
            ->delete('/categories/' . $cat->id)
            ->assertRedirect();

        // Notifications page & read-all
        $this->actingAs($user)
            ->get('/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('User/Notifications')->has('notifications'));

        $this->actingAs($user)->post('/notifications/read-all')->assertRedirect();

        // Admin Users Summary JSON, Master Category, Logs, Chats, Guide, Settings
        $this->actingAs($admin)
            ->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Users')->has('users'));

        $this->actingAs($admin)
            ->getJson('/admin/users/' . $user->id . '/summary')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.email', 'extra.user@example.com');

        $this->actingAs($admin)
            ->post('/admin/categories', ['nama_kategori' => 'Master Investasi'])
            ->assertRedirect();

        $masterCat = Kategori::whereNull('user_id')
            ->where('nama_kategori', 'Master Investasi')
            ->firstOrFail();

        $this->actingAs($admin)->delete('/admin/categories/' . $masterCat->id)->assertRedirect();

        $this->actingAs($admin)
            ->get('/admin/logs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Logs')->has('logs.data'));

        $this->actingAs($admin)
            ->get('/admin/chats')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Chats')->has('conversations'));

        $this->actingAs($admin)
            ->get('/admin/guide')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Guide'));

        $this->actingAs($admin)
            ->get('/admin/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Settings'));
    }
}
