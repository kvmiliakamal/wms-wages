<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email = 'admin@example.test', string $role = 'admin'): User
    {
        return User::create(['name' => 'Test account', 'email' => $email,
            'password' => 'Original-password-2026', 'role' => $role]);
    }

    public function test_only_signed_in_users_can_open_or_submit_account_settings(): void
    {
        $this->get('/account/credentials')->assertRedirect('/login');
        $this->post('/account/credentials', [])->assertRedirect('/login');
    }

    public function test_email_and_password_update_own_account_and_require_new_login(): void
    {
        $user = $this->user();
        $other = $this->user('other@example.test', 'supervisor');
        $this->post('/login', ['email' => $user->email, 'password' => 'Original-password-2026'])->assertRedirect('/');
        $this->get('/account/credentials')->assertOk()->assertSee('Account settings');
        $this->post('/account/credentials', [
            'email' => 'updated@example.test', 'current_password' => 'Original-password-2026',
            'password' => 'Updated-password-2026', 'password_confirmation' => 'Updated-password-2026',
            'user_id' => $other->id, 'role' => 'supervisor',
        ])->assertRedirect('/login')->assertSessionHas('status');
        $this->assertGuest();
        $user->refresh();
        $this->assertSame('updated@example.test', $user->email);
        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('Updated-password-2026', $user->password));
        $this->assertFalse(Hash::check('Original-password-2026', $user->password));
        $this->assertSame('other@example.test', $other->fresh()->email);
        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'Original-password-2026'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'updated@example.test', 'password' => 'Updated-password-2026'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_current_password_and_duplicate_email_are_rejected(): void
    {
        $user = $this->user();
        $this->user('taken@example.test');
        $this->actingAs($user)->post('/account/credentials', [
            'email' => 'new@example.test', 'current_password' => 'wrong',
            'password' => 'Updated-password-2026', 'password_confirmation' => 'Updated-password-2026',
        ])->assertSessionHasErrors('current_password');
        $this->assertSame('admin@example.test', $user->fresh()->email);
        $this->assertTrue(Hash::check('Original-password-2026', $user->fresh()->password));
        $this->post('/account/credentials', ['email' => 'taken@example.test',
            'current_password' => 'Original-password-2026'])->assertSessionHasErrors('email');
        $this->assertSame('admin@example.test', $user->fresh()->email);
    }

    public function test_supervisor_can_change_email_without_changing_password(): void
    {
        $user = $this->user('supervisor@example.test', 'supervisor');
        $oldHash = $user->password;
        $this->actingAs($user)->post('/account/credentials', [
            'email' => 'supervisor2@example.test', 'current_password' => 'Original-password-2026',
            'password' => '', 'password_confirmation' => '',
        ])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame($oldHash, $user->fresh()->password);
        $this->assertSame('supervisor2@example.test', $user->fresh()->email);
    }

    public function test_password_confirmation_and_length_are_validated(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post('/account/credentials', [
            'email' => $user->email, 'current_password' => 'Original-password-2026',
            'password' => 'short', 'password_confirmation' => 'different',
        ])->assertSessionHasErrors('password');
        $this->post('/account/credentials', [
            'email' => $user->email, 'current_password' => 'Original-password-2026',
            'password' => 'Password-only-2026', 'password_confirmation' => 'Password-only-2026',
        ])->assertRedirect('/login');
        $this->assertTrue(Hash::check('Password-only-2026', $user->fresh()->password));
        $this->assertSame('admin@example.test', $user->fresh()->email);
    }
}
