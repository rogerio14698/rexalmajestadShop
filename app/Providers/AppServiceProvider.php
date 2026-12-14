<?php

namespace App\Providers;

use App\Contracts\InvoiceRegistrar;
use App\Listeners\MergeGuestCart;
use App\Models\Subscription;
use App\Services\NullInvoiceRegistrar;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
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
    }
}
