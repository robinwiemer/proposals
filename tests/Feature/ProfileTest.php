<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Password};
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_profile_contains_an_editable_email_field(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('type="email" name="email"', false)
            ->assertSee('value="'.$user->email.'"', false);
    }

    public function test_email_change_preserves_password_and_uses_new_address_for_login(): void
    {
        $user = User::factory()->create(['email' => 'old@example.test']);
        $oldHash = $user->password;
        $oldRememberToken = $user->remember_token;
        Password::createToken($user);
        DB::table('sessions')->insert(['id' => 'other-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.update'), [
            'name' => 'Neuer Name', 'email' => ' New@Example.Test ', 'current_password' => 'password',
            'role' => 'admin', 'active' => false,
        ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('new@example.test', $user->email);
        $this->assertSame('Neuer Name', $user->name);
        $this->assertSame($oldHash, $user->password);
        $this->assertSame('member', $user->role);
        $this->assertTrue($user->active);
        $this->assertNull($user->email_verified_at);
        $this->assertNotSame($oldRememberToken, $user->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'old@example.test']);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'));
        $this->post('/login', ['email' => 'old@example.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'new@example.test', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_email_change_requires_the_correct_current_password(): void
    {
        $user = User::factory()->create();
        foreach ([null, 'incorrect-password'] as $password) {
            $this->actingAs($user)->put(route('profile.update'), [
                'name' => 'Must not save', 'email' => 'new@example.test', 'current_password' => $password,
            ])->assertSessionHasErrors('current_password');
            $this->assertSame($user->email, $user->fresh()->email);
            $this->assertSame($user->name, $user->fresh()->name);
        }
    }

    public function test_invalid_and_duplicate_emails_are_rejected_without_saving(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['email' => 'taken@example.test']);
        foreach (['', 'invalid-address', 'TAKEN@EXAMPLE.TEST', ['invalid-array']] as $email) {
            $this->actingAs($user)->put(route('profile.update'), [
                'name' => 'Must not save', 'email' => $email, 'current_password' => 'password',
            ])->assertSessionHasErrors('email');
            $this->assertSame($user->email, $user->fresh()->email);
            $this->assertSame($user->name, $user->fresh()->name);
        }
        $this->assertSame('taken@example.test', $other->fresh()->email);
    }

    public function test_unchanged_email_allows_name_change_without_password(): void
    {
        $user = User::factory()->create();
        $verifiedAt = $user->email_verified_at;
        $this->actingAs($user)->put(route('profile.update'), [
            'name' => 'Neuer Name', 'email' => $user->email,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Neuer Name', $user->fresh()->name);
        $this->assertTrue($verifiedAt->equalTo($user->fresh()->email_verified_at));
    }

    public function test_email_and_password_can_be_changed_together(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name, 'email' => 'new@example.test', 'current_password' => 'password',
            'password' => 'new-strong-password', 'password_confirmation' => 'new-strong-password',
        ])->assertSessionHasNoErrors();
        $this->assertSame('new@example.test', $user->fresh()->email);
        $this->assertTrue(Hash::check('new-strong-password', $user->fresh()->password));
    }

    public function test_password_confirmation_failure_does_not_save_email(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name, 'email' => 'new@example.test', 'current_password' => 'password',
            'password' => 'new-strong-password', 'password_confirmation' => 'different-password',
        ])->assertSessionHasErrors('password');
        $this->assertSame($user->email, $user->fresh()->email);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_guests_cannot_update_a_profile(): void
    {
        $this->put(route('profile.update'), ['name' => 'Name', 'email' => 'new@example.test'])
            ->assertRedirect(route('login'));
    }
}
