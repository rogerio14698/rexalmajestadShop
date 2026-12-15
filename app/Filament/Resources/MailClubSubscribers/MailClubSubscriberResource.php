<?php

namespace App\Filament\Resources\MailClubSubscribers;

use App\Filament\Resources\MailClubSubscribers\Pages\ManageMailClubSubscribers;
use App\Models\Subscription;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
            ->columns([
                TextColumn::make('owner.name')->label('Usuario')->searchable(),
                TextColumn::make('owner.email')->label('Email')->searchable(),
                TextColumn::make('owner.phone')->label('Teléfono')->placeholder('Sin teléfono')->toggleable(),
                TextColumn::make('owner.stripe_id')->label('Cliente Stripe')->copyable()->toggleable(),
                TextColumn::make('stripe_id')->label('Suscripción Stripe')->copyable()->searchable()->toggleable(),
                TextColumn::make('stripe_status')->label('Estado Stripe')->badge(),
                TextColumn::make('created_at')->label('Alta')->dateTime('d/m/Y')->sortable(),
                TextColumn::make('current_period_end')->label('Próxima renovación')->dateTime('d/m/Y'),
                TextColumn::make('ends_at')->label('Finaliza')->dateTime('d/m/Y'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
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
