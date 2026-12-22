<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\SkorBulanan;
use App\Models\TingkatAnggaran;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthAndRoleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_public_register_forces_user_role_and_seeds_defaults(): void
    {
        $response = $this->post('/register', [
            'name' => 'Pengguna Baru',
            'email' => 'baru.register@example.com',
            'password' => 'Passw0rd!',
            'role' => 'admin',
        ]);

        $response->assertRedirect(route('login', ['tab' => 'login']));

        $user = User::where('email', 'baru.register@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('user', $user->role);
        $this->assertFalse((bool) $user->is_super_admin);

        $this->assertGreaterThanOrEqual(3, TingkatAnggaran::where('user_id', $user->id)->count());
        $this->assertSame(2, Kategori::where('user_id', $user->id)->count());
    }

    public function test_user_login_runs_domain_hooks_and_redirects_to_user_dashboard(): void
    {
        $user = User::create([
            'name' => 'User Hook Test',
            'email' => 'hook.user@example.com',
            'password' => password_hash('Rahasia123', PASSWORD_DEFAULT),
            'role' => 'user',
            'created_at' => '2026-10-01 00:00:00',
        ]);

        $response = $this->post('/login', [
            'email' => 'hook.user@example.com',
            'password' => 'Rahasia123',
        ]);

        $response->assertRedirect(route('user.dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->assertGreaterThanOrEqual(3, TingkatAnggaran::where('user_id', $user->id)->count());
        $this->assertGreaterThanOrEqual(0, SkorBulanan::where('user_id', $user->id)->count());

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Dashboard')
                ->where('auth.user.email', 'hook.user@example.com')
                ->where('auth.user.role', 'user')
                ->has('overview')
                ->has('health')
                ->has('badges.unread_notifications')
                ->has('badges.unread_chat_user')
            );
    }

    public function test_admin_login_redirects_to_admin_dashboard_and_supports_dual_mode(): void
    {
        $admin = User::create([
            'name' => 'Admin Dual Mode',
            'email' => 'dual.admin@example.com',
            'password' => Hash::make('AdminPass123'),
            'role' => 'admin',
            'is_super_admin' => false,
        ]);

        $this->post('/login', [
            'email' => 'dual.admin@example.com',
            'password' => 'AdminPass123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->has('overview')
                ->has('recentLogs')
            );

        // Dual-Mode: admin dapat mengakses halaman mode user
        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('User/Dashboard'));
    }

    public function test_admin_routes_reject_regular_user_and_promote_requires_super_admin(): void
    {
        $regularUser = User::create([
            'name' => 'Biasa',
            'email' => 'biasa.guard@example.com',
            'password' => Hash::make('Secret123'),
            'role' => 'user',
            'is_super_admin' => false,
        ]);

        $regularAdmin = User::create([
            'name' => 'Admin Biasa',
            'email' => 'admin.biasa@example.com',
            'password' => Hash::make('Secret123'),
            'role' => 'admin',
            'is_super_admin' => false,
        ]);

        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'super.guard@example.com',
            'password' => Hash::make('Secret123'),
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $this->actingAs($regularUser)
            ->get('/admin/dashboard')
            ->assertStatus(403);

        $this->actingAs($regularUser)
            ->get('/admin/users/' . $regularAdmin->id . '/summary')
            ->assertStatus(403);

        $this->actingAs($regularAdmin)
            ->post('/admin/users/' . $regularUser->id . '/promote')
            ->assertStatus(403);

        $this->actingAs($superAdmin)
            ->post('/admin/users/' . $regularUser->id . '/promote')
            ->assertRedirect();

        $this->assertSame('admin', $regularUser->fresh()->role);
    }

    public function test_update_account_and_prevent_deleting_last_super_admin(): void
    {
        // Pastikan hanya ada tepat 1 super admin di transaksi pengujian ini
        User::where('is_super_admin', 1)->update(['is_super_admin' => 0]);

        $superAdmin = User::create([
            'name' => 'Last Super',
            'email' => 'last.super@example.com',
            'password' => Hash::make('Secret123'),
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $this->actingAs($superAdmin)
            ->put('/settings/account', [
                'name' => 'Last Super Updated',
                'email' => 'last.super.updated@example.com',
                'password' => 'NewSecret123',
            ])
            ->assertRedirect();

        $fresh = $superAdmin->fresh();
        $this->assertSame('Last Super Updated', $fresh->name);
        $this->assertTrue(Hash::check('NewSecret123', $fresh->password));

        $this->actingAs($fresh)
            ->delete('/settings/account')
            ->assertSessionHasErrors('form');

        $this->assertNotNull(User::find($fresh->id));
        $this->assertAuthenticatedAs($fresh);
    }

    public function test_regular_user_can_delete_own_account(): void
    {
        $user = User::create([
            'name' => 'Hapus Saya',
            'email' => 'hapus.saya@example.com',
            'password' => Hash::make('Secret123'),
            'role' => 'user',
            'is_super_admin' => false,
        ]);

        $response = $this->actingAs($user)->delete('/settings/account');

        $response->assertRedirect('/');
        $this->assertNull(User::find($user->id));
        $this->assertGuest();
    }

    public function test_logout_and_delete_account_use_inertia_location_when_inertia_request(): void
    {
        $user = User::create([
            'name' => 'Logout Inertia Test',
            'email' => 'logout.inertia@example.com',
            'password' => Hash::make('Secret123'),
            'role' => 'user',
            'is_super_admin' => false,
        ]);

        // Inertia XHR logout must return 409 + X-Inertia-Location: / so full-page navigation runs without HTML iframe modal
        $logoutRes = $this->actingAs($user)
            ->withHeaders(['X-Inertia' => 'true'])
            ->post('/logout');

        $logoutRes->assertStatus(409);
        $logoutRes->assertHeader('X-Inertia-Location', '/');
        $this->assertGuest();

        // Inertia XHR delete account must also return 409 + X-Inertia-Location: /
        $delRes = $this->actingAs($user)
            ->withHeaders(['X-Inertia' => 'true'])
            ->delete('/settings/account');

        $delRes->assertStatus(409);
        $delRes->assertHeader('X-Inertia-Location', '/');
        $this->assertNull(User::find($user->id));
        $this->assertGuest();
    }
}
