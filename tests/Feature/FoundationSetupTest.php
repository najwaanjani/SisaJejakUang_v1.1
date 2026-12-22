<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FoundationSetupTest extends TestCase
{
    public function test_landing_page_renders_successfully(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('SisaJejakUang');
    }

    public function test_inertia_auth_route_renders_login_register_component(): void
    {
        $response = $this->get('/app');

        $response->assertStatus(200);
        $response->assertSee('LoginRegister');
    }

    public function test_laravel_config_timezone_and_database_connection(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        $dbRow = DB::selectOne('SELECT DATABASE() AS db');
        $this->assertNotNull($dbRow);
        $this->assertSame('sisajejakuang_test', $dbRow->db);

        $tzRow = DB::selectOne('SELECT @@session.time_zone AS tz');
        $this->assertNotNull($tzRow);
        $this->assertSame('+07:00', $tzRow->tz);

        $this->assertGreaterThanOrEqual(0, User::count());
    }
}
