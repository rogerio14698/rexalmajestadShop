<?php

namespace App\Services\MailClub;

use App\Models\MailClubPayment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sincroniza el estado local con lo que Stripe notifica por webhook firmado.
 * Es la única vía por la que cambia el estado de una suscripción del Mail Club.
 */
class SubscriptionSync
{
    /**
     * @param  array<string, mixed>  $stripeSubscription  data.object de customer.subscription.*
     */
    public function syncSubscription(array $stripeSubscription, int $eventCreated, bool $deleted = false): void
    {
        $user = User::query()->where('stripe_id', $stripeSubscription['customer'] ?? null)->first();

        if (! $user) {
            return;
        }

        $type = data_get($stripeSubscription, 'metadata.type') ?? data_get($stripeSubscription, 'metadata.name');
        // Bloqueo de fila: dos webhooks simultáneos de la misma suscripción se procesan en serie.
        $subscription = Subscription::query()->where('stripe_id', $stripeSubscription['id'])->lockForUpdate()->first();

        // Solo se gestionan las suscripciones del Mail Club.
        if (($subscription?->type ?? $type) !== config('mailclub.subscription_type')) {
            return;
        }

        $eventAt = Carbon::createFromTimestamp($eventCreated);

        if ($subscription?->last_stripe_event_at?->gt($eventAt)) {
            return;
        }

        $status = $deleted ? 'canceled' : (string) ($stripeSubscription['status'] ?? 'incomplete');

        if ($status === 'incomplete_expired') {
            $subscription?->items()->delete();
            $subscription?->delete();

            return;
        }

        $subscription ??= new Subscription(['stripe_id' => $stripeSubscription['id']]);

        if (! $subscription->exists) {
            Cache::forget(SubscriptionGateway::pendingCheckoutKey($user));

            // Dos suscripciones vivas para el mismo cliente implican doble cobro: se avisa para cancelar una a mano.
            if (! in_array($status, ['canceled', 'incomplete', 'incomplete_expired'], true) && $user->hasLiveMailClubSubscription()) {
                Log::critical('Mail Club: suscripción duplicada detectada; requiere revisión manual y cancelar una de ellas en Stripe.', [
                    'user_id' => $user->getKey(),
                    'new_subscription' => $stripeSubscription['id'],
                    'existing_subscription' => $user->liveMailClubSubscription()?->stripe_id,
                ]);
            }
        }
        $items = data_get($stripeSubscription, 'items.data', []);
        $first = $items[0] ?? [];
        $periodEnd = data_get($stripeSubscription, 'current_period_end') ?? data_get($first, 'current_period_end');

        $subscription->user_id = $user->getKey();
        $subscription->type = config('mailclub.subscription_type');
        $subscription->stripe_status = $status;
        $subscription->stripe_price = count($items) === 1 ? data_get($first, 'price.id') : null;
        $subscription->quantity = count($items) === 1 ? data_get($first, 'quantity') : null;
        $subscription->trial_ends_at = ($trialEnd = data_get($stripeSubscription, 'trial_end')) ? Carbon::createFromTimestamp($trialEnd) : null;
        $subscription->current_period_end = $periodEnd ? Carbon::createFromTimestamp($periodEnd) : null;
        $subscription->ends_at = $this->endsAt($stripeSubscription, $status, $subscription->current_period_end);
        $subscription->last_stripe_event_at = $eventAt;
        $subscription->save();

        foreach ($items as $item) {
            $subscription->items()->updateOrCreate(['stripe_id' => $item['id']], [
                'stripe_product' => data_get($item, 'price.product'),
                'stripe_price' => data_get($item, 'price.id'),
                'quantity' => $item['quantity'] ?? null,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $invoice  data.object de invoice.paid / invoice.payment_failed
     */
    public function recordInvoice(array $invoice, string $status): void
    {
        $subscriptionId = $invoice['subscription']
            ?? data_get($invoice, 'parent.subscription_details.subscription')
            ?? data_get($invoice, 'lines.data.0.parent.subscription_item_details.subscription');

        // Las facturas que no pertenecen a una suscripción no son del Mail Club.
        if (! is_string($subscriptionId) || ! is_string($invoice['id'] ?? null)) {
            return;
        }

        $existing = MailClubPayment::query()->where('stripe_invoice_id', $invoice['id'])->first();

        if ($existing?->status === 'paid' && $status !== 'paid') {
            return;
        }

        $user = User::query()->where('stripe_id', $invoice['customer'] ?? null)->first();
        $paid = $status === 'paid';
        $paidAt = data_get($invoice, 'status_transitions.paid_at');
        $start = data_get($invoice, 'lines.data.0.period.start') ?? ($invoice['period_start'] ?? null);
        $end = data_get($invoice, 'lines.data.0.period.end') ?? ($invoice['period_end'] ?? null);

        MailClubPayment::query()->updateOrCreate(['stripe_invoice_id' => $invoice['id']], [
            'user_id' => $user?->getKey(),
            'stripe_subscription_id' => $subscriptionId,
            'status' => $status,
            'amount_cents' => (int) ($paid ? ($invoice['amount_paid'] ?? 0) : ($invoice['amount_due'] ?? 0)),
            'currency' => strtoupper((string) ($invoice['currency'] ?? 'eur')),
            'hosted_invoice_url' => $invoice['hosted_invoice_url'] ?? null,
            'attempt_count' => (int) ($invoice['attempt_count'] ?? 0),
            'paid_at' => $paid ? Carbon::createFromTimestamp($paidAt ?? time()) : null,
            'period_start' => $start ? Carbon::createFromTimestamp($start) : null,
            'period_end' => $end ? Carbon::createFromTimestamp($end) : null,
        ]);
    }

    private function endsAt(array $stripeSubscription, string $status, ?Carbon $periodEnd): ?Carbon
    {
        if ($status === 'canceled') {
            $ended = $stripeSubscription['ended_at'] ?? $stripeSubscription['canceled_at'] ?? null;

            return $ended ? Carbon::createFromTimestamp($ended) : now();
        }

        if (! empty($stripeSubscription['cancel_at'])) {
            return Carbon::createFromTimestamp($stripeSubscription['cancel_at']);
        }

        return ($stripeSubscription['cancel_at_period_end'] ?? false) ? $periodEnd : null;
    }
}
