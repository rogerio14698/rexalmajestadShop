<?php

namespace App\Jobs;

use App\Enums\MailClubShipmentStatus as Status;
use App\Mail\MailClubShipped;
use App\Models\MailClubShipment;
use App\Services\MailClub\ShipmentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avisa al suscriptor de que su envío ha salido. Va por cola, limitado a 5 correos por minuto
 * (limitador «mailclub-shipping») para no saturar el servidor ni caer en spam.
 */
class SendMailClubShipmentNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $maxExceptions = 3;

    public function __construct(
        public int $shipmentId,
        public int $markedAt,
    ) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [(new RateLimited('mailclub-shipping'))->releaseAfter(15)];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(ShipmentService $shipments): void
    {
        $shipment = MailClubShipment::query()->with(['user', 'edition'])->find($this->shipmentId);

        // Si se desmarcó, ya se avisó o la marca cambió, este aviso ya no procede.
        if (! $shipment
            || $shipment->shipment_marked_at === null
            || $shipment->shipment_marked_at->getTimestamp() !== $this->markedAt
            || $shipment->shipment_notified_at !== null
            || $shipment->status === Status::Cancelled
        ) {
            return;
        }

        // Reclamo atómico: dos procesos nunca envían el mismo aviso.
        $claimed = MailClubShipment::query()
            ->whereKey($shipment->getKey())
            ->whereNull('shipment_notified_at')
            ->update(['shipment_notified_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        try {
            if ($shipment->status === Status::Pending) {
                $shipment = $shipments->transition($shipment, Status::Prepared, null, ['note' => 'Preparado al marcar el envío']);
            }
            if ($shipment->status === Status::Prepared) {
                $shipment = $shipments->transition($shipment, Status::Shipped, null, ['note' => 'Enviado; aviso al cliente']);
            }

            Mail::to($shipment->user->email)->send(new MailClubShipped($shipment));
        } catch (Throwable $e) {
            // Libera el reclamo para que un reintento pueda enviar el aviso.
            MailClubShipment::query()->whereKey($shipment->getKey())->update(['shipment_notified_at' => null]);

            throw $e;
        }
    }
}
