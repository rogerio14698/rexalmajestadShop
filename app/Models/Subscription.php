<?php

namespace App\Models;

use Laravel\Cashier\Subscription as CashierSubscription;

class Subscription extends CashierSubscription
{
    protected static function booted(): void
    {
        parent::booted();

        // La edición a la que da derecho se fija al crear la fila (alta en Stripe), según el día de corte.
        static::creating(function (Subscription $subscription) {
            if ($subscription->type === config('mailclub.subscription_type') && $subscription->mailclub_period === null) {
                $subscription->mailclub_period = MailClubSetting::current()->targetPeriod();
            }
        });
    }

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'current_period_end' => 'datetime',
            'last_stripe_event_at' => 'datetime',
            'mailclub_period' => 'date',
        ]);
    }

    public function shipments()
    {
        return $this->hasMany(MailClubShipment::class, 'subscription_id');
    }

    /** Estado real sincronizado desde Stripe, en lenguaje de cliente. */
    public function statusLabel(): string
    {
        if ($this->onGracePeriod()) {
            return 'Cancelada · activa hasta el '.$this->ends_at->format('d/m/Y');
        }

        return match ($this->stripe_status) {
            'active' => 'Activa',
            'trialing' => 'En periodo de prueba',
            'past_due' => 'Pago pendiente',
            'unpaid' => 'Impagada',
            'canceled' => 'Cancelada',
            'incomplete' => 'Pago sin completar',
            'incomplete_expired' => 'Caducada',
            'paused' => 'En pausa',
            default => ucfirst((string) $this->stripe_status),
        };
    }
}
