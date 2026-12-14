<?php

namespace App\Services\MailClub;

use App\Exceptions\AlreadySubscribedException;
use App\Exceptions\CommerceConfigurationException;
use App\Models\MailClubSetting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use RuntimeException;
use Stripe\Exception\InvalidRequestException;

/** Operaciones contra Stripe Billing (Checkout y Customer Portal) vía Laravel Cashier. */
class SubscriptionGateway
{
    private const ALLOWED_CHECKOUT_HOST = 'checkout.stripe.com';

    public function checkoutUrl(User $user): string
    {
        if (blank(config('cashier.secret'))) {
            throw new RuntimeException('Stripe no está configurado: falta STRIPE_SECRET.');
        }

        $priceId = MailClubSetting::priceId()
            ?? throw new CommerceConfigurationException('El Price de Stripe del Mail Club no está configurado.');

        // Fuente de verdad: Stripe. Cubre el hueco entre pagar y recibir el webhook, cuando la BD local aún no tiene la suscripción.
        $this->assertNoLiveStripeSubscription($user);

        // Un segundo intento mientras hay un Checkout abierto reutiliza esa sesión: no se pueden pagar dos altas.
        if (is_string($pending = Cache::get(self::pendingCheckoutKey($user)))) {
            return $pending;
        }

        // Nunca se abre un Checkout con un Price inexistente, inactivo, no mensual o en otra moneda.
        $this->assertSellablePrice();

        $session = $user->newSubscription(config('mailclub.subscription_type'), $priceId)->checkout([
            'success_url' => route('account.mailclub').'?checkout=success',
            'cancel_url' => route('mailclub.index').'?checkout=cancelled',
            'locale' => 'es',
        ])->asStripeCheckoutSession();

        $url = (string) $session->url;
        $parts = parse_url($url);

        if (($parts['scheme'] ?? null) !== 'https' || strtolower($parts['host'] ?? '') !== self::ALLOWED_CHECKOUT_HOST) {
            throw new RuntimeException('Stripe devolvió un dominio de pago no autorizado.');
        }

        Cache::put(self::pendingCheckoutKey($user), $url, now()->addMinutes(20));

        return $url;
    }

    public static function pendingCheckoutKey(User $user): string
    {
        return 'mailclub.checkout.'.$user->getKey();
    }

    /**
     * @throws AlreadySubscribedException si el cliente ya tiene una suscripción viva en Stripe
     *                                    (activa, con cancelación programada, en prueba, impagada o en pausa).
     */
    private function assertNoLiveStripeSubscription(User $user): void
    {
        if (! $user->hasStripeId()) {
            return;
        }

        $subscriptions = Cashier::stripe()->subscriptions->all(['customer' => $user->stripeId(), 'status' => 'all', 'limit' => 20]);

        foreach ($subscriptions->data as $subscription) {
            if (in_array($subscription->status, ['active', 'trialing', 'past_due', 'unpaid', 'paused'], true)) {
                throw new AlreadySubscribedException('El cliente ya tiene una suscripción viva en Stripe.');
            }
        }
    }

    public function portalUrl(User $user): string
    {
        if (blank(config('cashier.secret')) || ! $user->hasStripeId()) {
            throw new RuntimeException('El cliente todavía no existe en Stripe.');
        }

        return $user->billingPortalUrl(route('account.mailclub'));
    }

    /**
     * Lectura (sin cambios en Stripe) del Price configurado. Stripe es la única fuente del importe y la moneda.
     *
     * @return array{summary: ?string, amount_cents: ?int, problems: list<string>}
     */
    public function inspectPrice(): array
    {
        if (blank(config('cashier.secret'))) {
            throw new RuntimeException('Stripe no está configurado: falta STRIPE_SECRET.');
        }

        $priceId = MailClubSetting::priceId()
            ?? throw new CommerceConfigurationException('MAIL_CLUB_STRIPE_PRICE_ID no está configurado o no empieza por price_.');

        try {
            $price = Cashier::stripe()->prices->retrieve($priceId);
        } catch (InvalidRequestException $exception) {
            if ($exception->getHttpStatus() === 404) {
                return ['summary' => null, 'amount_cents' => null, 'problems' => ['El Price no existe en Stripe (revisa que la clave y el Price sean del mismo modo, test o live).']];
            }

            throw $exception;
        }

        $problems = [];
        $recurring = $price->recurring ?? null;
        $currency = strtoupper((string) $price->currency);
        $amount = $price->unit_amount !== null ? (int) $price->unit_amount : null;

        if (! $price->active) {
            $problems[] = 'El Price está inactivo.';
        }

        if (($price->type ?? null) !== 'recurring' || ! $recurring) {
            $problems[] = 'El Price no es recurrente.';
        } else {
            if (($recurring->interval ?? null) !== 'month' || (int) ($recurring->interval_count ?? 1) !== 1) {
                $problems[] = 'El Price no tiene periodicidad mensual (1 mes).';
            }

            if (($recurring->usage_type ?? 'licensed') !== 'licensed') {
                $problems[] = 'El Price es de uso medido; debe ser de importe fijo.';
            }
        }

        if ($currency !== strtoupper((string) config('commerce.currency', 'EUR'))) {
            $problems[] = "La moneda del Price es {$currency}; debe ser ".strtoupper((string) config('commerce.currency', 'EUR')).'.';
        }

        if ($amount === null || $amount <= 0 || ($price->billing_scheme ?? 'per_unit') !== 'per_unit') {
            $problems[] = 'El Price no tiene un importe fijo por unidad.';
        }

        return [
            'summary' => sprintf(
                '%s %s cada %s%s',
                number_format(((int) $amount) / 100, 2, ',', '.'),
                $currency,
                (string) ($recurring->interval ?? 'pago único'),
                $price->active ? '' : ' (inactivo)',
            ),
            'amount_cents' => $amount,
            'problems' => $problems,
        ];
    }

    public function assertSellablePrice(): void
    {
        $inspection = $this->inspectPrice();

        if ($inspection['problems'] !== []) {
            throw new CommerceConfigurationException('Price de Stripe no válido: '.implode(' ', $inspection['problems']));
        }
    }

    /** Texto para el panel: informa del Price real y avisa si el precio mostrado no menciona ese importe. */
    public function priceSummary(?array $inspection = null): string
    {
        $inspection ??= $this->inspectPrice();
        $text = $inspection['summary'] ?? 'Price no encontrado';

        if ($inspection['problems'] !== []) {
            return $text.' · PROBLEMAS: '.implode(' ', $inspection['problems']);
        }

        $amount = $inspection['amount_cents'] / 100;
        $label = MailClubSetting::current()->price_label;
        $mentionsAmount = str_contains($label, number_format($amount, 0, ',', '')) || str_contains($label, number_format($amount, 2, ',', ''));

        return $text.' · válido para vender'.($mentionsAmount ? '' : ". Aviso: el precio mostrado («{$label}») no menciona este importe; actualízalo.");
    }

    /** Reactiva en Stripe una suscripción cancelada pendiente de finalizar; el estado local lo confirma Stripe. */
    public function resume(Subscription $subscription): void
    {
        $subscription->resume();
    }
}
