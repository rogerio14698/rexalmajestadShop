<?php

namespace App\Filament\Resources\MailClubShipments;

use App\Enums\MailClubShipmentStatus as Status;
use App\Filament\Resources\MailClubShipments\Pages\ManageMailClubShipments;
use App\Models\MailClubShipment;
use App\Services\MailClub\ShipmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Enums\FontWeight;
use Illuminate\Support\HtmlString;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class MailClubShipmentResource extends Resource
{
    protected static ?string $model = MailClubShipment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = 'Envíos';

    protected static ?string $modelLabel = 'envío';

    protected static ?string $pluralModelLabel = 'envíos';

    protected static string|\UnitEnum|null $navigationGroup = 'Mail Club';

    protected static ?int $navigationSort = 7;

    public static function table(Table $table): Table
    {
        $move = function (MailClubShipment $record, Status $to, array $data = []) {
            try {
                app(ShipmentService::class)->transition($record, $to, auth()->user(), $data);
                Notification::make()->title('Envío actualizado')->success()->send();
            } catch (ValidationException $exception) {
                Notification::make()->title(collect($exception->errors())->flatten()->first())->danger()->send();
            }
        };

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'edition']))
            ->columns([
                TextColumn::make('edition.title')->label('Edición')->searchable()->wrap()->grow(false),
                TextColumn::make('user.name')->label('Suscriptor')->weight(FontWeight::SemiBold)
                    ->description(fn (MailClubShipment $record) => $record->user?->email)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('user.email')->label('Email')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => $state instanceof Status ? $state->label() : (string) $state)
                    ->color(fn ($state) => match ($state) {
                        Status::Pending => 'warning',
                        Status::Prepared => 'info',
                        Status::Shipped => 'primary',
                        Status::Delivered => 'success',
                        default => 'gray',
                    })
                    ->grow(false),
                TextColumn::make('address_snapshot')->label('Dirección de envío')
                    ->state(function (MailClubShipment $record) {
                        $saved = is_array($record->address_snapshot) && array_filter($record->address_snapshot);
                        $address = $saved ? $record->address_snapshot : app(ShipmentService::class)->snapshot($record->user);

                        if (! $address) {
                            return null;
                        }

                        return new HtmlString(
                            '<div style="min-width:14rem;line-height:1.45">'
                            .'<strong>'.e($address['recipient'] ?? '').'</strong><br>'
                            .e(implode(', ', array_filter([$address['line_1'] ?? null, $address['line_2'] ?? null]))).'<br>'
                            .e(trim(($address['postal_code'] ?? '').' '.($address['city'] ?? '')).' ('.($address['region_code'] ?? '').'), '.($address['country_code'] ?? ''))
                            .(! empty($address['phone']) ? '<br>Tel. '.e($address['phone']) : '')
                            .($saved ? '' : '<br><em>Sin fijar: se guarda al preparar.</em>')
                            .'</div>'
                        );
                    })
                    ->placeholder('SIN DIRECCIÓN')
                    ->color(fn ($state) => $state === null ? 'danger' : null)
                    ->html(),
                TextColumn::make('carrier')->label('Transporte')
                    ->description(fn (MailClubShipment $record) => $record->tracking_number ? 'Seg.: '.$record->tracking_number : null)
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('shipped_at')->label('Enviado')->dateTime('d/m/Y')->placeholder('—')->toggleable(),
            ])
            ->striped()
            ->recordActionsColumnLabel('Acciones')
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('edition_id')->label('Edición')->relationship('edition', 'title'),
                SelectFilter::make('status')->label('Estado')
                    ->options(collect(Status::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])),
            ])
            ->recordActions([
                Action::make('prepare')->label('Marcar preparado')
                    ->visible(fn (MailClubShipment $record) => $record->status === Status::Pending)
                    ->action(fn (MailClubShipment $record) => $move($record, Status::Prepared)),
                Action::make('ship')->label('Marcar enviado')
                    ->visible(fn (MailClubShipment $record) => $record->status === Status::Prepared)
                    ->schema([
                        TextInput::make('carrier')->label('Empresa de transporte')->maxLength(80),
                        TextInput::make('tracking_number')->label('Número de seguimiento')->maxLength(120),
                        DateTimePicker::make('shipped_at')->label('Fecha de envío')->default(now())->required(),
                    ])
                    ->action(fn (MailClubShipment $record, array $data) => $move($record, Status::Shipped, $data)),
                Action::make('deliver')->label('Marcar entregado')
                    ->visible(fn (MailClubShipment $record) => $record->status === Status::Shipped)
                    ->requiresConfirmation()
                    ->action(fn (MailClubShipment $record) => $move($record, Status::Delivered)),
                ActionGroup::make([
                    Action::make('refreshAddress')->label('Actualizar dirección')->icon(Heroicon::OutlinedMapPin)
                        ->visible(fn (MailClubShipment $record) => in_array($record->status, [Status::Pending, Status::Prepared], true))
                        ->requiresConfirmation()
                        ->modalDescription('Se copiará la dirección actual del suscriptor a este envío.')
                        ->action(function (MailClubShipment $record) {
                            app(ShipmentService::class)->refreshAddress($record, auth()->user());
                            Notification::make()->title('Dirección actualizada')->success()->send();
                        }),
                    Action::make('history')->label('Historial')->icon(Heroicon::OutlinedClock)
                        ->modalHeading('Historial del envío')
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Cerrar')
                        ->modalContent(fn (MailClubShipment $record) => view('filament.mail-club.shipment-history', ['shipment' => $record->load('events.actor')])),
                    Action::make('cancel')->label('Cancelar envío')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (MailClubShipment $record) => in_array($record->status, [Status::Pending, Status::Prepared], true))
                        ->requiresConfirmation()
                        ->action(fn (MailClubShipment $record) => $move($record, Status::Cancelled)),
                ])->label('Más')->icon(Heroicon::OutlinedEllipsisVertical)->button()->color('gray')->size('sm'),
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
        return ['index' => ManageMailClubShipments::route('/')];
    }
}
