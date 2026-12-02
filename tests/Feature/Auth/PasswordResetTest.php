<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_portal_user_cannot_reset_local_password(): void
    {
        Notification::fake();

        $portalUser = User::factory()->create([
            'auth_source' => User::AUTH_SOURCE_PORTAL,
            'is_penyusun' => true,
            'password' => \Illuminate\Support\Facades\Hash::make('portal-secret-initial'),
        ]);
        $originalHash = $portalUser->password;

        $this->post('/forgot-password', ['email' => $portalUser->email]);
        Notification::assertNothingSentTo($portalUser);

        // Bahkan jika token reset tersedia langsung di broker, NewPasswordController harus tetap menolak
        $token = \Illuminate\Support\Facades\Password::broker()->createToken($portalUser);

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $portalUser->email,
            'password' => 'new-local-password',
            'password_confirmation' => 'new-local-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertSame($originalHash, $portalUser->fresh()->password);
    }
}
