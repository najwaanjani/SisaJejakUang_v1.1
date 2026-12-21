<?php

namespace Tests\Feature;

use App\Mail\BookShareInvitationMail;
use App\Models\BukuTabunganInvitation;
use App\Models\Kategori;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\BookAccessService;
use App\Services\BukuTabunganService;
use App\Services\DashboardService;
use App\Services\PemasukanService;
use App\Services\TingkatService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class BookSharingTest extends TestCase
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

    public function test_owner_can_invite_and_editor_collaborator_operates_safely(): void
    {
        Mail::fake();
        Storage::fake('local');
        $pdo = DB::connection()->getPdo();

        $alice = $this->makeUser('alice.share@example.com');
        $bob = $this->makeUser('bob.editor@example.com');
        $charlie = $this->makeUser('charlie.outsider@example.com');

        $book = BukuTabunganService::create($pdo, (int) $alice->id, 'Tabungan Keluarga', 2000000, $alice->email);
        $bookId = (int) $book['id'];

        // Non-owner cannot send invitation
        $this->actingAs($bob)
            ->post("/accounts/{$bookId}/share/invite", [
                'email' => 'someone@example.com',
                'role' => 'editor',
            ])
            ->assertStatus(403);

        // Alice invites Bob as editor
        $this->actingAs($alice)
            ->post("/accounts/{$bookId}/share/invite", [
                'email' => $bob->email,
                'role' => 'editor',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertSent(BookShareInvitationMail::class, static function (BookShareInvitationMail $mail) use ($bob) {
            return $mail->hasTo($bob->email);
        });

        $inv = BukuTabunganInvitation::where('buku_tabungan_id', $bookId)
            ->where('invitee_email', $bob->email)
            ->firstOrFail();

        // Outsider Charlie gets 403 when trying to accept Bob's invitation
        $this->actingAs($charlie)
            ->post("/invitations/{$inv->token}/accept")
            ->assertStatus(403);

        // Bob views and accepts invitation
        $this->actingAs($bob)
            ->get("/invitations/{$inv->token}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/InvitationAccept')
                ->where('state', 'pending')
                ->where('email_mismatch', false)
            );

        $this->actingAs($bob)
            ->post("/invitations/{$inv->token}/accept")
            ->assertRedirect('/accounts');

        $this->assertSame('editor', BookAccessService::roleForUser($pdo, $bookId, (int) $bob->id));

        // Bob records expense with receipt & batch income on shared book
        $katId = (int) (Kategori::whereNull('user_id')->first()?->id ?? Kategori::create(['user_id' => null, 'nama_kategori' => 'Umum QA', 'jenis_kategori' => 'master'])->id);
        $today = date('Y-m-d');
        $fakeReceipt = UploadedFile::fake()->createWithContent('struk.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"></svg>');

        $this->actingAs($bob)
            ->post('/transactions', [
                'buku_tabungan_id' => $bookId,
                'kategori_id' => $katId,
                'nominal' => 150000,
                'keterangan' => 'Belanja Dapur Bersama',
                'prioritas' => 'Kebutuhan',
                'tanggal_transaksi' => $today,
                'bukti_pengeluaran' => $fakeReceipt,
            ])
            ->assertRedirect();

        $this->actingAs($bob)
            ->post('/incomes/batch', [
                'entries' => [
                    ['buku_tabungan_id' => $bookId, 'nominal' => 50000],
                ],
                'tanggal_pemasukan' => $today,
                'mode_input' => 'manual',
                'keterangan' => 'Patungan Bob',
            ])
            ->assertRedirect();

        // Expected balance: 2,000,000 - 150,000 + 50,000 = 1,900,000
        $this->assertSame(
            1900000.0,
            (float) DB::table('tb_buku_tabungan')->where('id', $bookId)->value('saldo_saat_ini')
        );

        // Receipt readable by both Alice and Bob, blocked for outsider Charlie
        $trx = Transaksi::where('buku_tabungan_id', $bookId)->firstOrFail();
        $this->actingAs($alice)->get("/transactions/{$trx->id}/receipt")->assertOk();
        $this->actingAs($bob)->get("/transactions/{$trx->id}/receipt")->assertOk();
        $this->actingAs($charlie)->get("/transactions/{$trx->id}/receipt")->assertStatus(403);

        // Bob CAN ALSO trigger shared budget notifications for both Owner and Editor
        $budget = \App\Services\AnggaranService::create($pdo, (int) $bob->id, $bookId, 'Anggaran Dapur Bersama', 200000, null, $bob->email);
        $this->actingAs($bob)
            ->post('/transactions', [
                'buku_tabungan_id' => $bookId,
                'anggaran_id' => $budget['id'],
                'kategori_id' => $katId,
                'nominal' => 170000,
                'keterangan' => 'Stok Sembako 85%',
                'prioritas' => 'Kebutuhan',
                'tanggal_transaksi' => $today,
            ])
            ->assertRedirect();

        $notifUsers = DB::table('tb_notifikasi')
            ->where('anggaran_id', $budget['id'])
            ->where('jenis', 'BUDGET_80')
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $this->assertContains((int) $alice->id, $notifUsers);
        $this->assertContains((int) $bob->id, $notifUsers);

        // Editor Bob still cannot rename or delete book itself (owner-only)
        $this->actingAs($bob)
            ->put("/accounts/{$bookId}", ['nama_buku' => 'Rename Hack', 'saldo_awal' => 100])
            ->assertStatus(403);
        $this->actingAs($bob)
            ->delete("/accounts/{$bookId}")
            ->assertStatus(403);
    }

    public function test_viewer_collaborator_blocked_from_mutations(): void
    {
        Mail::fake();
        $pdo = DB::connection()->getPdo();

        $alice = $this->makeUser('alice.viewer@example.com');
        $vera = $this->makeUser('vera.viewer@example.com');

        $book = BukuTabunganService::create($pdo, (int) $alice->id, 'Buku ReadOnly', 1000000, $alice->email);
        $bookId = (int) $book['id'];
        $katId = (int) (Kategori::whereNull('user_id')->first()?->id ?? Kategori::create(['user_id' => null, 'nama_kategori' => 'Umum QA', 'jenis_kategori' => 'master'])->id);

        $this->actingAs($alice)
            ->post("/accounts/{$bookId}/share/invite", [
                'email' => $vera->email,
                'role' => 'viewer',
            ]);
        $inv = BukuTabunganInvitation::where('buku_tabungan_id', $bookId)->firstOrFail();
        $this->actingAs($vera)->post("/invitations/{$inv->token}/accept")->assertRedirect('/accounts');

        $this->assertSame('viewer', BookAccessService::roleForUser($pdo, $bookId, (int) $vera->id));

        // Viewer CAN read pages and exports
        $this->actingAs($vera)->get('/accounts')->assertOk();
        $this->actingAs($vera)->get('/transactions')->assertOk();
        $this->actingAs($vera)->get('/dashboard')->assertOk();

        // Viewer CANNOT create transactions or budgets
        $this->actingAs($vera)
            ->post('/transactions', [
                'buku_tabungan_id' => $bookId,
                'kategori_id' => $katId,
                'nominal' => 50000,
                'keterangan' => 'Percobaan Viewer',
                'prioritas' => 'Kebutuhan',
                'tanggal_transaksi' => date('Y-m-d'),
            ])
            ->assertStatus(403);

        $this->actingAs($vera)
            ->post('/budgets', [
                'buku_tabungan_id' => $bookId,
                'nama_anggaran' => 'Anggaran Viewer',
                'batas_limit' => 200000,
            ])
            ->assertStatus(403);

        $this->expectException(RuntimeException::class);
        PemasukanService::batchAdd($pdo, (int) $vera->id, [['buku_tabungan_id' => $bookId, 'nominal' => 100000]]);
    }

    public function test_revoke_remove_member_and_admin_overview_no_double_counting(): void
    {
        Mail::fake();
        $pdo = DB::connection()->getPdo();

        $beforeOverview = DashboardService::adminOverview($pdo);
        $baseTotalBalance = (float) $beforeOverview['total_eco_balance'];

        $alice = $this->makeUser('alice.revoke@example.com');
        $bob = $this->makeUser('bob.revoke@example.com');

        $book = BukuTabunganService::create($pdo, (int) $alice->id, 'Buku Bersama Audit', 3000000, $alice->email);
        $bookId = (int) $book['id'];

        $this->actingAs($alice)
            ->post("/accounts/{$bookId}/share/invite", ['email' => $bob->email, 'role' => 'editor']);
        $inv = BukuTabunganInvitation::where('buku_tabungan_id', $bookId)->firstOrFail();
        $this->actingAs($bob)->post("/invitations/{$inv->token}/accept")->assertRedirect('/accounts');

        // Admin total balance must increase by 3,000,000 ONCE (never doubled for Bob!)
        $afterShareOverview = DashboardService::adminOverview($pdo);
        $this->assertSame($baseTotalBalance + 3000000.0, (float) $afterShareOverview['total_eco_balance']);

        // Alice revokes Bob's membership
        $this->actingAs($alice)
            ->delete("/accounts/{$bookId}/share/members/{$bob->id}")
            ->assertRedirect();

        $this->assertNull(BookAccessService::roleForUser($pdo, $bookId, (int) $bob->id));

        // Invite someone else and revoke pending invitation before accept
        $this->actingAs($alice)
            ->post("/accounts/{$bookId}/share/invite", ['email' => 'pending.revoke@example.com', 'role' => 'viewer']);
        $pendingInv = BukuTabunganInvitation::where('buku_tabungan_id', $bookId)
            ->where('invitee_email', 'pending.revoke@example.com')
            ->firstOrFail();

        $this->actingAs($alice)
            ->delete("/accounts/{$bookId}/share/invitations/{$pendingInv->id}")
            ->assertRedirect();

        $this->assertSame('revoked', (string) $pendingInv->fresh()->status);
    }
}
