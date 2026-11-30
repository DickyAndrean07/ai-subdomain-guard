<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperatorLoginWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_login_access_dashboard_and_logout(): void
    {
        // 1. Buat akun operator Dicky Andrean
        $operator = User::factory()->create([
            'name' => 'Dicky Andrean',
            'email' => 'dicky@diskominfo.local',
        ]);

        // 2. Akses halaman login
        $loginPageResponse = $this->get('/login');
        $loginPageResponse->assertOk();

        // 3. Login sebagai operator
        $loginResponse = $this->post('/login', [
            'email' => 'dicky@diskominfo.local',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($operator);
        $loginResponse->assertRedirect(route('dashboard', absolute: false));

        // 4. Akses dashboard setelah terautentikasi
        $dashboardResponse = $this->actingAs($operator)->get('/dashboard');
        $dashboardResponse->assertOk();

        // 5. Logout
        $logoutResponse = $this->post('/logout');
        $this->assertGuest();
        $logoutResponse->assertRedirect('/');

        // 6. Guest mencoba akses dashboard lagi -> diarahkan ke login
        $unauthenticatedResponse = $this->get('/dashboard');
        $unauthenticatedResponse->assertRedirect('/login');
    }
}
