<div class="space-y-2">
    @forelse ($shipment->events as $event)
        <p>
            {{ $event->created_at?->format('d/m/Y H:i') }} ·
            {{ \App\Enums\MailClubShipmentStatus::from($event->to_status)->label() }}
            @if ($event->note) — {{ $event->note }} @endif
            @if ($event->actor) · {{ $event->actor->name }} @endif
        </p>
    @empty
        <p>Sin movimientos.</p>
    @endforelse
</div>
