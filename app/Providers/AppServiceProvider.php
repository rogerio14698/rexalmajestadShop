<?php

namespace App\Providers;

use App\Contracts\InvoiceRegistrar;
use App\Listeners\MergeGuestCart;
use App\Models\Subscription;
use App\Services\NullInvoiceRegistrar;
use App\Support\FormTrap;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Cashier\Cashier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Los webhooks de Stripe se gestionan en StripeWebhookController; evita un segundo endpoint /stripe/webhook.
        Cashier::ignoreRoutes();
        Cashier::useSubscriptionModel(Subscription::class);
        $this->app->bind(InvoiceRegistrar::class, NullInvoiceRegistrar::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(Login::class, MergeGuestCart::class);

        VerifyEmail::toMailUsing(fn ($notifiable, string $url) => (new MailMessage)
            ->subject('Verifica tu correo · '.config('app.name'))
            ->greeting('Hola, '.$notifiable->name)
            ->line('Gracias por crear tu cuenta. Confirma tu correo electrónico para poder comprar y gestionar tus pedidos.')
            ->action('Verificar mi correo', $url)
            ->line('El enlace caduca en 60 minutos. Si no has creado una cuenta, puedes ignorar este mensaje.'));

        // Permite resolver vistas de la raíz como componentes: <x-app> usa resources/views/app.blade.php.
        Blade::anonymousComponentPath(resource_path('views'));

        $this->configureRateLimiting();
    }

    /**
     * Límites contra fuerza bruta y spam en formularios públicos. Cada límite compone varias claves:
     * por IP, por IP+correo (adivinar una contraseña) y por correo (ataque distribuido a una cuenta).
     */
    private function configureRateLimiting(): void
    {
        $email = fn (Request $request): string => Str::lower(trim((string) $request->input('email')));

        // Respuesta amable para personas: vuelve al formulario con el aviso y la cabecera Retry-After.
        $blocked = fn (string $field, string $message) => fn (Request $request, array $headers) => back()
            ->withInput($request->except(['password', 'password_confirmation', FormTrap::TOKEN_FIELD]))
            ->withErrors([$field => $message.' Inténtalo de nuevo en '.ceil(((int) ($headers['Retry-After'] ?? 60)) / 60).' min.'])
            ->withHeaders($headers);

        RateLimiter::for('mailclub-shipping', fn () => Limit::perMinute(5));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.$request->ip().'|'.$email($request))->response($blocked('email', 'Demasiados intentos de acceso.')),
            Limit::perMinute(20)->by('login-ip:'.$request->ip())->response($blocked('email', 'Demasiados intentos de acceso desde tu conexión.')),
            Limit::perHour(30)->by('login-email:'.$email($request))->response($blocked('email', 'Esta cuenta ha recibido demasiados intentos de acceso.')),
            Limit::perDay(300)->by('login-day:'.$request->ip())->response($blocked('email', 'Demasiados intentos de acceso.')),
        ]);

        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinute(3)->by('contact:'.$request->ip())->response($blocked('message', 'Estás enviando mensajes demasiado rápido.')),
            Limit::perHour(10)->by('contact-hour:'.$request->ip())->response($blocked('message', 'Has alcanzado el límite de mensajes por hora.')),
            Limit::perDay(30)->by('contact-day:'.$request->ip())->response($blocked('message', 'Has alcanzado el límite diario de mensajes.')),
        ]);

        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(3)->by('register:'.$request->ip())->response($blocked('email', 'Demasiados registros desde tu conexión.')),
            Limit::perHour(10)->by('register-hour:'.$request->ip())->response($blocked('email', 'Demasiados registros desde tu conexión.')),
            Limit::perDay(30)->by('register-day:'.$request->ip())->response($blocked('email', 'Demasiados registros desde tu conexión.')),
        ]);

        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(3)->by('reset:'.$request->ip())->response($blocked('email', 'Demasiadas solicitudes.')),
            Limit::perHour(6)->by('reset-email:'.$email($request))->response($blocked('email', 'Demasiadas solicitudes para este correo.')),
            Limit::perDay(30)->by('reset-day:'.$request->ip())->response($blocked('email', 'Demasiadas solicitudes.')),
        ]);
    }
}
