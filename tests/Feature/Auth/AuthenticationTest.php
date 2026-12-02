<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('Username Portal (NIP/NIDN) atau Username Internal');
        $response->assertSee('MASUK');
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        Http::fake();
        $user = User::factory()->create([
            'username' => 'admin_uji_' . uniqid(),
            'auth_source' => User::AUTH_SOURCE_LOCAL,
            'is_active' => true,
        ]);

        $response = $this->post('/login', [
            'identity' => $user->username,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        Http::assertNothingSent();
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        Http::fake();
        $user = User::factory()->create([
            'username' => 'local_uji_' . uniqid(),
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $this->post('/login', [
            'identity' => $user->username,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_email_cannot_be_used_as_login_identity(): void
    {
        Http::fake();
        $user = User::factory()->create([
            'username' => 'user_no_email_' . uniqid(),
            'auth_source' => User::AUTH_SOURCE_LOCAL,
        ]);

        $response = $this->post('/login', [
            'identity' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('identity');
        Http::assertNothingSent();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
