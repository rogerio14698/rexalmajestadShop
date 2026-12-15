<?php

namespace App\Services\MailClub;

use App\Enums\MailClubShipmentStatus as Status;
use App\Jobs\SendMailClubShipmentNotice;
use App\Models\MailClubEdition;
use App\Models\MailClubShipment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentService
{
    /** Minutos de espera antes de avisar al cliente, para poder deshacer una marca por error. */
    public const NOTICE_DELAY_MINUTES = 4;

    /** @var array<string, list<Status>> */
    private const TRANSITIONS = [
        'pending' => [Status::Prepared, Status::Cancelled],
        'prepared' => [Status::Shipped, Status::Cancelled],
        'shipped' => [Status::Delivered],
        'delivered' => [],
        'cancelled' => [],
    ];

    /** Suscripciones al corriente de pago, con derecho a esta edición, que aún no tienen envío de ella. */
    public function eligibleSubscriptions(MailClubEdition $edition)
    {
        return Subscription::query()
            ->where('type', config('mailclub.subscription_type'))
            ->whereIn('stripe_status', ['active', 'trialing'])
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($query) => $query->whereNull('mailclub_period')->orWhere('mailclub_period', '<=', $edition->period_on))
            ->whereDoesntHave('shipments', fn ($query) => $query->where('edition_id', $edition->getKey()))
            ->with('owner');
    }

    /**
     * Marca o desmarca un envío en el checklist. Marcar programa el aviso al cliente dentro de unos minutos
     * (ver SendMailClubShipmentNotice), para poder corregir un error antes de que salga el correo.
     */
    public function setShipmentMark(Subscription $subscription, MailClubEdition $edition, ?User $actor, bool $marked): MailClubShipment
    {
        $changed = false;

        $shipment = DB::transaction(function () use ($subscription, $edition, $actor, $marked, &$changed) {
            $shipment = MailClubShipment::query()->firstOrCreate(
                ['subscription_id' => $subscription->getKey(), 'edition_id' => $edition->getKey()],
                [
                    'user_id' => $subscription->user_id,
                    'status' => Status::Pending,
                    'address_snapshot' => $this->snapshot($subscription->owner),
                ],
            );

            $locked = MailClubShipment::query()->lockForUpdate()->findOrFail($shipment->getKey());

            if ($shipment->wasRecentlyCreated) {
                $locked->events()->create(['actor_id' => $actor?->getKey(), 'to_status' => Status::Pending->value, 'note' => 'Envío generado para revisión']);
            }

            if ($marked === ($locked->shipment_marked_at !== null)) {
                return $locked;
            }

            if (! $marked && $locked->shipment_notified_at !== null) {
                throw ValidationException::withMessages(['shipment' => 'El aviso de envío ya se ha enviado al cliente; no se puede desmarcar.']);
            }

            // Envíos creados antes de que el suscriptor tuviera dirección: se completa el snapshot ahora.
            if (empty($locked->address_snapshot) && $locked->status !== Status::Cancelled) {
                $locked->update(['address_snapshot' => $this->snapshot($subscription->owner)]);
            }

            if ($marked && ($locked->status === Status::Cancelled || empty($locked->address_snapshot))) {
                throw ValidationException::withMessages(['shipment' => 'No se puede marcar: el envío está cancelado o el suscriptor no tiene dirección de envío.']);
            }

            $locked->update(['shipment_marked_at' => $marked ? now() : null]);
            $locked->events()->create([
                'actor_id' => $actor?->getKey(),
                'to_status' => $locked->status->value,
                'note' => $marked ? 'Marcado como enviado' : 'Marca de envío retirada',
            ]);
            $changed = true;

            return $locked;
        });

        if ($changed && $marked) {
            SendMailClubShipmentNotice::dispatch($shipment->getKey(), $shipment->shipment_marked_at->getTimestamp())
                ->delay(now()->addMinutes(self::NOTICE_DELAY_MINUTES));
        }

        return $shipment;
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
                $locked->address_snapshot = $this->snapshot($locked->user);
                $locked->save();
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
        if (! $user) {
            return null;
        }

        $fields = ['recipient', 'line_1', 'line_2', 'city', 'region_code', 'postal_code', 'country_code', 'phone'];

        if ($address = $user->defaultShippingAddress()) {
            return $address->only($fields);
        }

        // La compra en la tienda guarda la dirección solo en el pedido, no en la libreta del cliente:
        // se usa la del último pedido pagado como respaldo.
        $fromOrder = $user->orders()
            ->whereIn('status', ['paid', 'preparing', 'shipped', 'delivered'])
            ->whereNotNull('shipping_address_snapshot')
            ->latest('id')
            ->value('shipping_address_snapshot');

        if (is_string($fromOrder)) {
            $fromOrder = json_decode($fromOrder, true);
        }

        if (! is_array($fromOrder) || empty($fromOrder['line_1'])) {
            return null;
        }

        $snapshot = array_intersect_key($fromOrder + ['phone' => $user->phone], array_flip($fields));

        return array_merge(array_fill_keys($fields, null), $snapshot);
    }
}
