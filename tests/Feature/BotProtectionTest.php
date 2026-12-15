<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\User;
use App\Support\FormTrap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BotProtectionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function contact(array $extra = []): array
    {
        return $extra + [
            '_form_token' => $this->formToken(),
            'name' => 'Persona', 'email' => 'persona@example.test', 'message' => 'Hola, quisiera información.',
        ];
    }

    public function test_forms_render_the_hidden_trap_fields(): void
    {
        foreach (['contact.create', 'login', 'register', 'password.request'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('name="'.FormTrap::TOKEN_FIELD.'"', false)
                ->assertSee('name="'.FormTrap::HONEYPOT_FIELD.'"', false)
                ->assertSee('class="checkout-form__honeypot" aria-hidden="true" hidden', false);
        }
    }

    public function test_a_valid_submission_goes_through(): void
    {
        $this->post(route('contact.store'), $this->contact())->assertSessionHas('status');

        $this->assertSame(1, ContactMessage::query()->count());
    }

    public function test_submissions_without_a_valid_trap_token_are_rejected_without_storing_anything(): void
    {
        $cases = [
            'sin token' => ['_form_token' => null],
            'token manipulado' => ['_form_token' => 'abc.def'],
            'demasiado rápido' => ['_form_token' => FormTrap::issue(now())],
            'caducado' => ['_form_token' => FormTrap::issue(now()->subHours(13))],
            'señuelo relleno' => ['website' => 'https://spam.example'],
        ];

        foreach ($cases as $override) {
            $this->flushSession();
            $payload = array_filter($this->contact($override), fn ($value) => $value !== null);

            $this->post(route('contact.store'), $payload)->assertSessionHasErrors('message');
        }

        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_contact_is_limited_per_connection_and_tells_the_user_when_to_retry(): void
    {
        foreach (range(1, 3) as $i) {
            $this->post(route('contact.store'), $this->contact())->assertSessionHas('status');
        }

        $this->post(route('contact.store'), $this->contact())
            ->assertSessionHasErrors('message')
            ->assertHeader('Retry-After');

        $this->assertSame(3, ContactMessage::query()->count());
        $this->assertStringContainsString('demasiado rápido', session('errors')->first('message'));
    }

    public function test_login_locks_after_repeated_failures_even_with_the_right_password(): void
    {
        User::factory()->create(['email' => 'victima@example.test', 'password' => 'ClaveCorrecta123']);
        $attempt = fn (string $password) => $this->post(route('login.store'), [
            '_form_token' => $this->formToken(), 'email' => 'victima@example.test', 'password' => $password,
        ]);

        foreach (range(1, 5) as $i) {
            $attempt('mala-'.$i)->assertSessionHasErrors('email');
        }

        $attempt('ClaveCorrecta123')->assertSessionHasErrors('email')->assertHeader('Retry-After');
        $this->assertGuest();
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('email'));
    }

    public function test_login_limit_per_connection_stops_password_spraying_across_many_emails(): void
    {
        foreach (range(1, 20) as $i) {
            $this->post(route('login.store'), ['_form_token' => $this->formToken(), 'email' => "usuario{$i}@example.test", 'password' => 'x'])
                ->assertSessionHasErrors('email');
        }

        $this->post(route('login.store'), ['_form_token' => $this->formToken(), 'email' => 'otro@example.test', 'password' => 'x'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString('desde tu conexión', session('errors')->first('email'));
    }

    public function test_a_distributed_attack_on_one_account_is_limited_per_email(): void
    {
        $limited = 0;

        foreach (range(1, 40) as $i) {
            // Cada intento "viene" de una IP distinta: solo el límite por cuenta puede pararlo.
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])
                ->post(route('login.store'), ['_form_token' => $this->formToken(), 'email' => 'objetivo@example.test', 'password' => 'x'])
                ->assertSessionHasErrors('email');

            if (str_contains((string) session('errors')?->first('email'), 'Esta cuenta')) {
                $limited++;
            }
        }

        $this->assertGreaterThan(0, $limited, 'Tras 30 intentos por hora la cuenta se protege.');
    }

    public function test_registration_and_password_reset_are_limited_and_trapped(): void
    {
        $this->post(route('register.store'), ['name' => 'Bot', 'email' => 'bot@example.test', 'password' => 'FuertePassword123', 'password_confirmation' => 'FuertePassword123'])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'bot@example.test']);

        foreach (range(1, 3) as $i) {
            $this->post(route('password.email'), ['_form_token' => $this->formToken(), 'email' => "x{$i}@example.test"]);
        }

        $this->post(route('password.email'), ['_form_token' => $this->formToken(), 'email' => 'x4@example.test'])
            ->assertSessionHasErrors('email')->assertHeader('Retry-After');
    }

    public function test_honeypot_field_is_visually_hidden_in_the_stylesheet(): void
    {
        $scss = file_get_contents(resource_path('scss/components/_forms.scss'));

        $this->assertStringContainsString('.checkout-form__honeypot', $scss);
        $this->assertMatchesRegularExpression('/checkout-form__honeypot[^{]*\{[^}]*visually-hidden/s', $scss);
    }
}
