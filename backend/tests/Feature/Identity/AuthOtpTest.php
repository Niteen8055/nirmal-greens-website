<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Infrastructure\Mail\OtpCodeMail;
use App\Domain\Identity\Infrastructure\Persistence\Eloquent\OtpChallenge;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthOtpTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_request_stores_hashed_otp_and_sends_email(): void
    {
        Mail::fake();

        $response = $this->stateful()->postJson('/api/v1/auth/otp/request', [
            'email' => 'New@Example.com',
        ]);

        $response->assertStatus(202);
        $challenge = OtpChallenge::sole();

        $this->assertSame('new@example.com', $challenge->identifier);
        $this->assertSame(0, $challenge->attempts);
        $this->assertSame(5, $challenge->max_attempts);
        $this->assertNull($challenge->consumed_at);
        $this->assertTrue($challenge->expires_at->between(now()->addMinutes(9), now()->addMinutes(11)));

        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail) use ($challenge): bool {
            return $mail->hasTo('new@example.com')
                && Hash::check($mail->code, $challenge->code_hash)
                && $mail->code !== $challenge->code_hash;
        });
    }

    public function test_new_user_registers_with_verified_email_name_phone_and_customer_role(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $code = $this->requestCode('new@example.com');

        $response = $this->stateful()->postJson('/api/v1/auth/otp/verify', [
            'email' => 'New@Example.com',
            'code' => $code,
            'name' => 'New Customer',
            'phone' => '98765 43210',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.phone', '+919876543210')
            ->assertJsonPath('data.roles.0', 'customer');

        $user = User::where('email', 'new@example.com')->firstOrFail();

        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('customer'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_existing_user_can_log_in_without_sending_name(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create([
            'email' => 'existing@example.com',
            'password' => null,
        ]);
        $user->assignRole('customer');
        $code = $this->requestCode('EXISTING@example.com');

        $response = $this->stateful()->postJson('/api/v1/auth/otp/verify', [
            'email' => 'EXISTING@example.com',
            'code' => $code,
        ]);

        $response->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertSame(1, User::where('email', 'existing@example.com')->count());
        $this->assertAuthenticatedAs($user);
    }

    public function test_new_account_requires_name_after_otp_verification(): void
    {
        $code = $this->requestCode('no-name@example.com');

        $this->stateful()->postJson('/api/v1/auth/otp/verify', [
            'email' => 'no-name@example.com',
            'code' => $code,
        ])->assertStatus(422)->assertJsonValidationErrors('name');

        $this->assertSame(0, User::where('email', 'no-name@example.com')->count());
    }

    public function test_otp_request_does_not_reveal_account_existence(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'known@example.com']);

        $known = $this->stateful()->postJson('/api/v1/auth/otp/request', [
            'email' => 'known@example.com',
        ]);

        $unknown = $this->stateful()->postJson('/api/v1/auth/otp/request', [
            'email' => 'unknown@example.com',
        ]);

        $known->assertStatus(202)->assertExactJson([
            'message' => 'If the email is valid, a login code has been sent.',
        ]);
        $unknown->assertStatus(202)->assertExactJson($known->json());
    }

    public function test_otp_expiration_is_rejected(): void
    {
        OtpChallenge::create([
            'identifier_type' => 'email',
            'identifier' => 'expired@example.com',
            'purpose' => 'auth',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->subMinute(),
            'attempts' => 0,
            'max_attempts' => 5,
            'last_sent_at' => now()->subMinutes(11),
        ]);

        $this->stateful()->postJson('/api/v1/auth/otp/verify', [
            'email' => 'expired@example.com',
            'code' => '123456',
            'name' => 'Expired',
        ])->assertStatus(422);
    }

    public function test_otp_attempt_limit_is_enforced(): void
    {
        OtpChallenge::create([
            'identifier_type' => 'email',
            'identifier' => 'limited@example.com',
            'purpose' => 'auth',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
            'attempts' => 5,
            'max_attempts' => 5,
            'last_sent_at' => now(),
        ]);

        $this->stateful()->postJson('/api/v1/auth/otp/verify', [
            'email' => 'limited@example.com',
            'code' => '123456',
            'name' => 'Limited',
        ])->assertStatus(422);
    }

    public function test_invalid_code_increments_attempts(): void
    {
        $challenge = OtpChallenge::create([
            'identifier_type' => 'email',
            'identifier' => 'wrong-code@example.com',
            'purpose' => 'auth',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
            'attempts' => 0,
            'max_attempts' => 5,
            'last_sent_at' => now(),
        ]);

        $this->stateful()->postJson('/api/v1/auth/otp/verify', [
            'email' => 'wrong-code@example.com',
            'code' => '000000',
            'name' => 'Wrong Code',
        ])->assertStatus(422);

        $this->assertSame(1, $challenge->fresh()->attempts);
    }

    public function test_otp_resend_cooldown_is_enforced(): void
    {
        Mail::fake();
        $email = 'cooldown@example.com';

        $this->stateful()->postJson('/api/v1/auth/otp/request', ['email' => $email])
            ->assertStatus(202);

        RateLimiter::clear('otp-request-email:'.$email);
        RateLimiter::clear('otp-request-email-hour:'.$email);
        RateLimiter::clear('otp-request-ip:127.0.0.1');

        $this->stateful()->postJson('/api/v1/auth/otp/request', ['email' => $email])
            ->assertStatus(429);

        $this->assertDatabaseCount('otp_challenges', 1);
    }

    public function test_otp_cannot_be_consumed_twice(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $code = $this->requestCode('single-use@example.com');

        $payload = [
            'email' => 'single-use@example.com',
            'code' => $code,
            'name' => 'Single Use',
        ];

        $this->stateful()->postJson('/api/v1/auth/otp/verify', $payload)->assertOk();
        $this->stateful()->postJson('/api/v1/auth/otp/verify', $payload)->assertStatus(422);

        $this->assertSame(1, User::where('email', 'single-use@example.com')->count());
    }

    public function test_duplicate_phone_is_rejected(): void
    {
        $this->seed(RolePermissionSeeder::class);
        User::factory()->create([
            'email' => 'first@example.com',
            'phone' => '+919876543210',
            'password' => null,
        ]);
        $code = $this->requestCode('second@example.com');

        $this->stateful()->postJson('/api/v1/auth/otp/verify', [
            'email' => 'second@example.com',
            'code' => $code,
            'name' => 'Second',
            'phone' => '9876543210',
        ])->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_soft_deleted_account_cannot_authenticate(): void
    {
        $user = User::factory()->create([
            'email' => 'deleted@example.com',
            'password' => null,
        ]);
        $user->delete();
        $code = $this->requestCode('deleted@example.com');

        $this->stateful()->postJson('/api/v1/auth/otp/verify', [
            'email' => 'deleted@example.com',
            'code' => $code,
        ])->assertStatus(422);

        $this->assertSoftDeleted($user);
        $this->assertGuest();
    }

    public function test_authenticated_user_can_fetch_profile_and_logout(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $code = $this->requestCode('logout@example.com');

        $this->stateful()->postJson('/api/v1/auth/otp/verify', [
            'email' => 'logout@example.com',
            'code' => $code,
            'name' => 'Logout User',
        ])->assertOk();

        $user = User::where('email', 'logout@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);

        $this->stateful()->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->stateful()->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        $this->app['auth']->forgetGuards();

        $this->stateful()->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    private function requestCode(string $email): string
    {
        Mail::fake();
        $normalizedEmail = strtolower(trim($email));

        $this->stateful()->postJson('/api/v1/auth/otp/request', [
            'email' => $email,
        ])->assertStatus(202);

        $code = null;

        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail) use ($normalizedEmail, &$code): bool {
            if (! $mail->hasTo($normalizedEmail)) {
                return false;
            }

            $code = $mail->code;

            return true;
        });

        return $code;
    }

    private function stateful(): static
    {
        return $this->withHeader('Origin', 'http://localhost');
    }
}
