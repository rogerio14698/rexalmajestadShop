<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_requires_strong_password_and_sends_verification(): void
    {
        Notification::fake();

        $this->get(route('login'))->assertOk();
        $this->post(route('register.store'), [
            '_form_token' => $this->formToken(),
            'name' => 'Cliente',
            'email' => 'cliente@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');

        $this->post(route('register.store'), [
            '_form_token' => $this->formToken(),
            'name' => 'Cliente',
            'email' => 'cliente@example.test',
            'password' => 'FuertePassword123',
            'password_confirmation' => 'FuertePassword123',
        ])->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'cliente@example.test')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_database_seeder_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(\RuntimeException::class);
        (new DatabaseSeeder)->run();
    }

    public function test_verification_email_is_in_spanish_with_a_signed_link(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Ana']);

        $mail = (new VerifyEmail)->toMail($user);

        $this->assertStringContainsString('Verifica tu correo', $mail->subject);
        $this->assertSame('Verificar mi correo', $mail->actionText);
        $this->assertStringContainsString('/verificar-correo/'.$user->getKey().'/', $mail->actionUrl);
        $this->assertStringContainsString('signature=', $mail->actionUrl);
    }

    public function test_profile_phone_can_be_saved_displayed_exported_and_removed(): void
    {
        $user = User::factory()->create();
        $payload = ['name' => $user->name, 'email' => $user->email, 'phone' => '+34 600 123 456'];

        $this->actingAs($user)->patch(route('profile.update'), $payload)->assertSessionHasNoErrors();
        $this->assertSame($payload['phone'], $user->fresh()->phone);
        $this->get(route('profile.edit'))->assertOk()
            ->assertSee('name="phone"', false)
            ->assertSee('value="+34 600 123 456"', false);
        $this->assertStringContainsString($payload['phone'], $this->get(route('account.export'))->streamedContent());

        $this->patch(route('profile.update'), array_merge($payload, ['phone' => '']))->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->phone);
    }

    public function test_profile_rejects_invalid_phone_without_changing_saved_data(): void
    {
        $user = User::factory()->create(['phone' => '+34 600 123 456']);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '<script>',
        ])->assertSessionHasErrors('phone');

        $this->assertSame('+34 600 123 456', $user->fresh()->phone);
    }

    public function test_verification_and_password_reset_emails_use_the_brand_theme(): void
    {
        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotification();
        $user->sendPasswordResetNotification('test-token');

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);
        foreach ($messages as $message) {
            $html = $message->getOriginalMessage()->getHtmlBody();
            $this->assertStringContainsString('#1f2a9e', $html);
            $this->assertStringContainsString('#f4efe6', $html);
            $this->assertStringContainsString('<a ', $html);
        }
    }

    public function test_registration_survives_a_smtp_failure_and_tells_the_user_to_resend(): void
    {
        Event::listen(Registered::class, fn () => throw new TransportException('SMTP caído'), true);

        $this->post(route('register.store'), [
            '_form_token' => $this->formToken(),
            'name' => 'Cliente', 'email' => 'smtp-caido@example.test',
            'password' => 'FuertePassword123', 'password_confirmation' => 'FuertePassword123',
        ])->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'no hemos podido enviar'));

        $this->assertDatabaseHas('users', ['email' => 'smtp-caido@example.test']);
    }

    public function test_resending_the_verification_email_reports_smtp_failures_without_a_500(): void
    {
        $user = User::factory()->unverified()->create();
        $mock = \Mockery::mock($user)->makePartial();
        $mock->shouldReceive('sendEmailVerificationNotification')->andThrow(new TransportException('SMTP caído'));

        $this->actingAs($mock)->post(route('verification.send'))->assertSessionHasErrors('email');
    }

    public function test_unverified_users_cannot_access_account_and_verified_users_can_export_data(): void
    {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->get(route('account.dashboard'))->assertRedirect(route('verification.notice'));

        $user->markEmailAsVerified();
        $response = $this->actingAs($user)->get(route('account.export'));
        $response->assertOk()->assertDownload('rex-almajestad-datos.json');
    }

    public function test_customer_cannot_modify_another_users_address(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $address = Address::query()->create([
            'user_id' => $owner->getKey(),
            'type' => 'shipping',
            'recipient' => 'Cliente',
            'line_1' => 'Calle 1',
            'city' => 'Madrid',
            'region_code' => 'MD',
            'postal_code' => '28001',
            'country_code' => 'ES',
        ]);
        $otherUser->markEmailAsVerified();

        $this->actingAs($otherUser)
            ->patch(route('account.addresses.update', $address), [
                'type' => 'shipping',
                'recipient' => 'Cambio no autorizado',
                'line_1' => 'Calle 2',
                'city' => 'Madrid',
                'region_code' => 'MD',
                'postal_code' => '28001',
                'country_code' => 'ES',
            ])
            ->assertNotFound();

        $this->assertSame('Cliente', $address->fresh()->recipient);
    }
}
