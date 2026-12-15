<?php

namespace App\Filament\Resources\MailClubSubscribers;

use App\Filament\Resources\MailClubSubscribers\Pages\ManageMailClubSubscribers;
use App\Models\MailClubEdition;
use App\Models\MailClubSetting;
use App\Models\MailClubShipment;
use App\Models\Subscription;
use App\Services\MailClub\ShipmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Vista de solo lectura: el estado lo gobierna Stripe y llega por webhook firmado.
 * No hay edición manual del estado desde el panel.
 */
class MailClubSubscriberResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Suscriptores';

    protected static ?string $modelLabel = 'suscriptor';

    protected static ?string $pluralModelLabel = 'suscriptores';

    protected static string|\UnitEnum|null $navigationGroup = 'Mail Club';

    protected static ?int $navigationSort = 5;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('type', config('mailclub.subscription_type'))
            ->with('owner');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description(function ($livewire) {
                $period = self::selectedPeriod($livewire);

                if ($period === null) {
                    return 'Elige una edición en el filtro para poder marcar envíos.';
                }

                return self::editionFor($period) === null
                    ? 'No existe edición para este mes: créala en Mail Club → Ediciones para poder marcar envíos.'
                    : 'La casilla "Enviado" marca el envío de la edición elegida y avisa por email al cliente pasados unos minutos.';
            })
            ->columns([
                ToggleColumn::make('shipment_marked')
                    ->label('Enviado')
                    ->getStateUsing(fn (Subscription $record, $livewire) => self::shipmentMarked($record, self::selectedPeriod($livewire)))
                    ->updateStateUsing(function (Subscription $record, bool $state, $livewire) {
                        $edition = self::editionFor(self::selectedPeriod($livewire));

                        if (! $edition) {
                            throw new Halt;
                        }

                        try {
                            app(ShipmentService::class)->setShipmentMark($record, $edition, auth()->user(), $state);
                        } catch (ValidationException $exception) {
                            Notification::make()->title('No se pudo guardar')->body(collect($exception->errors())->flatten()->first())->danger()->send();

                            throw new Halt;
                        }

                        Notification::make()->success()
                            ->title($state ? 'Marcado como enviado' : 'Marca de envío retirada')
                            ->body($state ? 'El cliente recibirá el aviso por email en '.ShipmentService::NOTICE_DELAY_MINUTES.' minutos. Hasta entonces puedes desmarcarlo.' : null)
                            ->send();

                        return $state;
                    })
                    ->disabled(fn ($livewire) => self::editionFor(self::selectedPeriod($livewire)) === null)
                    ->tooltip(fn ($livewire) => self::editionFor(self::selectedPeriod($livewire)) === null
                        ? 'Desactivado: elige en el filtro "Edición" un mes que tenga edición creada.'
                        : 'Marca esta suscripción como enviada para la edición elegida en el filtro.'),
                TextColumn::make('owner.name')->label('Usuario')->searchable(),
                TextColumn::make('owner.email')->label('Email')->searchable(),
                TextColumn::make('owner.phone')->label('Teléfono')->placeholder('Sin teléfono')->toggleable(),
                TextColumn::make('address')->label('Dirección de envío')
                    ->state(function (Subscription $record) {
                        $snapshot = app(ShipmentService::class)->snapshot($record->owner);

                        return $snapshot ? implode(', ', array_filter($snapshot)) : 'SIN DIRECCIÓN';
                    })
                    ->wrap(),
                TextColumn::make('owner.stripe_id')->label('Cliente Stripe')->copyable()->toggleable(),
                TextColumn::make('stripe_id')->label('Suscripción Stripe')->copyable()->searchable()->toggleable(),
                TextColumn::make('stripe_status')->label('Estado Stripe')->badge(),
                TextColumn::make('mailclub_period')->label('Recibe desde')->date('F Y')->placeholder('Histórico')->sortable(),
                TextColumn::make('created_at')->label('Alta')->dateTime('d/m/Y')->sortable(),
                TextColumn::make('current_period_end')->label('Próxima renovación')->dateTime('d/m/Y'),
                TextColumn::make('ends_at')->label('Finaliza')->dateTime('d/m/Y'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('edition')
                    ->label('Edición')
                    ->options(fn () => self::editionOptions())
                    ->default(fn () => MailClubSetting::current()->targetPeriod()->toDateString())
                    ->query(fn (Builder $query, array $data) => $data['value'] ?? null
                        ? $query->where(fn ($q) => $q->whereNull('mailclub_period')->orWhereDate('mailclub_period', '<=', $data['value']))
                        : $query)
                    ->placeholder('Todas'),
                SelectFilter::make('stripe_status')->label('Estado')->options([
                    'active' => 'Activa', 'trialing' => 'En prueba', 'past_due' => 'Pago pendiente',
                    'unpaid' => 'Impagada', 'canceled' => 'Cancelada', 'incomplete' => 'Incompleta',
                ]),
            ])
            ->recordActions([
                Action::make('details')
                    ->label('Dirección y pagos')
                    ->modalHeading('Detalle del suscriptor')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->modalContent(fn (Subscription $record) => view('filament.mail-club.subscriber-details', ['subscription' => $record])),
            ]);
    }

    /** Fecha (Y-m-d) de la edición elegida en el filtro, o null si no hay filtro. */
    private static function selectedPeriod($livewire): ?string
    {
        $value = $livewire->tableFilters['edition']['value'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function editionFor(?string $period): ?MailClubEdition
    {
        return $period ? MailClubEdition::query()->whereDate('period_on', $period)->first() : null;
    }

    private static function shipmentMarked(Subscription $record, ?string $period): bool
    {
        $edition = self::editionFor($period);

        return $edition !== null && MailClubShipment::query()
            ->where('subscription_id', $record->getKey())
            ->where('edition_id', $edition->getKey())
            ->whereNotNull('shipment_marked_at')
            ->exists();
    }

    /** Desde 1 mes antes hasta 6 meses después del mes en curso, con aviso si no hay edición creada. */
    private static function editionOptions(): array
    {
        $base = MailClubSetting::current()->targetPeriod()->startOfMonth();
        $existing = MailClubEdition::query()->pluck('period_on')->map(fn ($date) => $date->toDateString())->all();
        $options = [];

        for ($offset = -1; $offset <= 6; $offset++) {
            $period = $base->addMonths($offset);
            $label = ucfirst($period->translatedFormat('F Y'));
            $options[$period->toDateString()] = in_array($period->toDateString(), $existing, true) ? $label : "{$label} (sin edición)";
        }

        return $options;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageMailClubSubscribers::route('/')];
    }
}
