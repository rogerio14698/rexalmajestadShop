<?php

namespace App\Services\MailClub;

use App\Enums\MailClubShipmentStatus as Status;
use App\Models\MailClubEdition;
use App\Models\MailClubShipment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentService
{
    /** @var array<string, list<Status>> */
    private const TRANSITIONS = [
        'pending' => [Status::Prepared, Status::Cancelled],
        'prepared' => [Status::Shipped, Status::Cancelled],
        'shipped' => [Status::Delivered],
        'delivered' => [],
        'cancelled' => [],
    ];

    /** Suscripciones al corriente de pago que aún no tienen envío de esta edición. */
    public function eligibleSubscriptions(MailClubEdition $edition)
    {
        return Subscription::query()
            ->where('type', config('mailclub.subscription_type'))
            ->whereIn('stripe_status', ['active', 'trialing'])
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->whereDoesntHave('shipments', fn ($query) => $query->where('edition_id', $edition->getKey()))
            ->with('owner');
    }

    /**
     * Crea envíos en estado pendiente para que el administrador los revise; nunca los marca como enviados.
     */
    public function generateForEdition(MailClubEdition $edition, ?User $actor): int
    {
        $created = 0;

        foreach ($this->eligibleSubscriptions($edition)->get() as $subscription) {
            $created += DB::transaction(function () use ($edition, $subscription, $actor) {
                $shipment = MailClubShipment::query()->firstOrCreate(
                    ['subscription_id' => $subscription->getKey(), 'edition_id' => $edition->getKey()],
                    [
                        'user_id' => $subscription->user_id,
                        'status' => Status::Pending,
                        'address_snapshot' => $this->snapshot($subscription->owner),
                    ],
                );

                if ($shipment->wasRecentlyCreated) {
                    $shipment->events()->create(['actor_id' => $actor?->getKey(), 'to_status' => Status::Pending->value, 'note' => 'Envío generado para revisión']);
                }

                return (int) $shipment->wasRecentlyCreated;
            });
        }

        return $created;
    }

    /**
     * @param  array{carrier?: ?string, tracking_number?: ?string, shipped_at?: mixed, note?: ?string}  $data
     */
    public function transition(MailClubShipment $shipment, Status $to, ?User $actor, array $data = []): MailClubShipment
    {
        return DB::transaction(function () use ($shipment, $to, $actor, $data) {
            $locked = MailClubShipment::query()->lockForUpdate()->findOrFail($shipment->getKey());

            if (! in_array($to, self::TRANSITIONS[$locked->status->value], true)) {
                throw ValidationException::withMessages([
                    'status' => "No se puede pasar un envío de «{$locked->status->label()}» a «{$to->label()}».",
                ]);
            }

            if ($to === Status::Prepared && empty($locked->address_snapshot)) {
                throw ValidationException::withMessages(['status' => 'El suscriptor aún no tiene dirección de envío.']);
            }

            $attributes = ['status' => $to];

            match ($to) {
                Status::Prepared => $attributes['prepared_at'] = now(),
                Status::Shipped => $attributes += [
                    'shipped_at' => $data['shipped_at'] ?? now(),
                    'carrier' => $data['carrier'] ?? null,
                    'tracking_number' => $data['tracking_number'] ?? null,
                ],
                Status::Delivered => $attributes['delivered_at'] = now(),
                default => null,
            };

            $from = $locked->status;
            $locked->update($attributes);
            $locked->events()->create([
                'actor_id' => $actor?->getKey(),
                'from_status' => $from->value,
                'to_status' => $to->value,
                'note' => $data['note'] ?? null,
            ]);

            return $locked;
        });
    }

    /** Vuelve a copiar la dirección actual del suscriptor mientras el envío aún no ha salido. */
    public function refreshAddress(MailClubShipment $shipment, ?User $actor): MailClubShipment
    {
        if (! in_array($shipment->status, [Status::Pending, Status::Prepared], true)) {
            throw ValidationException::withMessages(['status' => 'La dirección de un envío ya enviado no se modifica.']);
        }

        $shipment->update(['address_snapshot' => $this->snapshot($shipment->user)]);
        $shipment->events()->create(['actor_id' => $actor?->getKey(), 'to_status' => $shipment->status->value, 'note' => 'Dirección actualizada desde la cuenta']);

        return $shipment;
    }

    /** @return array<string, ?string>|null */
    public function snapshot(?User $user): ?array
    {
        $address = $user?->defaultShippingAddress();

        return $address ? $address->only(['recipient', 'line_1', 'line_2', 'city', 'region_code', 'postal_code', 'country_code', 'phone']) : null;
    }
}
