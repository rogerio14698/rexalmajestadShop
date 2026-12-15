<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\Order;
use App\Services\OrderRefundService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use Throwable;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Pedidos';

    protected static ?string $modelLabel = 'pedido';

    protected static ?string $pluralModelLabel = 'pedidos';

    protected static string|\UnitEnum|null $navigationGroup = 'Tienda';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Placeholder::make('number')->label('Número')->content(fn (?Order $record) => $record?->number ?? ''),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('Pedido')->searchable()->sortable(),
                TextColumn::make('email')->label('Correo')->searchable(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => $state instanceof OrderStatus ? $state->label() : (string) $state),
                TextColumn::make('shipping_address_snapshot')->label('Dirección de envío')
                    ->formatStateUsing(fn ($state) => is_array($state)
                        ? implode(', ', array_filter([$state['recipient'] ?? null, $state['line_1'] ?? null, $state['line_2'] ?? null, trim(($state['postal_code'] ?? '').' '.($state['city'] ?? '')), $state['region_code'] ?? null, $state['country_code'] ?? null]))
                        : '—')
                    ->wrap(),
                TextColumn::make('tracking_number')->label('Seguimiento')->placeholder('—'),
                TextColumn::make('total_cents')->label('Total')
                    ->formatStateUsing(fn ($state, Order $record) => number_format((int) $state / 100, 2, ',', '.').' '.$record->currency),
                TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options([
                    'pending' => 'Pendiente',
                    'paid' => 'Pagado',
                    'preparing' => 'Preparando',
                    'shipped' => 'Enviado',
                    'delivered' => 'Entregado',
                    'cancelled' => 'Cancelado',
                    'refunded' => 'Reembolsado',
                ]),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Abrir pedido')
                    ->url(fn (Order $record) => route('admin.orders.show', $record))
                    ->openUrlInNewTab(),
                Action::make('preparing')
                    ->label('Marcar preparando')
                    ->visible(fn (Order $record) => $record->status === OrderStatus::Paid)
                    ->action(function (Order $record) {
                        $record->update(['status' => OrderStatus::Preparing]);
                        Notification::make()->title('Pedido en preparación')->success()->send();
                    }),
                Action::make('ship')
                    ->label('Marcar enviado')
                    ->visible(fn (Order $record) => in_array($record->status, [OrderStatus::Paid, OrderStatus::Preparing], true))
                    ->form([TextInput::make('tracking_number')->label('Nº de seguimiento')->maxLength(255)])
                    ->action(function (Order $record, array $data) {
                        $record->update([
                            'status' => OrderStatus::Shipped,
                            'tracking_number' => $data['tracking_number'] ?? null,
                        ]);
                        Notification::make()->title('Pedido marcado como enviado')->success()->send();
                    }),
                Action::make('delivered')
                    ->label('Marcar entregado')
                    ->visible(fn (Order $record) => $record->status === OrderStatus::Shipped)
                    ->action(function (Order $record) {
                        $record->update(['status' => OrderStatus::Delivered]);
                        Notification::make()->title('Pedido marcado como entregado')->success()->send();
                    }),
                Action::make('refund')
                    ->label('Reembolsar')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Se devolverá el importe completo al cliente a través del proveedor de pago. Esta acción no se puede deshacer.')
                    ->visible(fn (Order $record) => in_array($record->status, [OrderStatus::Paid, OrderStatus::Preparing, OrderStatus::Shipped, OrderStatus::Delivered], true))
                    ->form([
                        Toggle::make('restock')->label('Devolver la obra al stock')->default(true),
                        Textarea::make('reason')->label('Motivo (consta en la factura rectificativa)')->required()->maxLength(255),
                    ])
                    ->action(function (Order $record, array $data) {
                        try {
                            app(OrderRefundService::class)->refund($record, (bool) $data['restock'], $data['reason']);
                            Notification::make()->title('Pedido reembolsado')->success()->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->title(collect($exception->errors())->flatten()->first())->danger()->send();
                        } catch (Throwable $exception) {
                            report($exception);
                            Notification::make()->title('El proveedor no pudo procesar el reembolso')->body('Revisa el panel de Stripe/PayPal y los logs.')->danger()->send();
                        }
                    }),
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
        return [
            'index' => ManageOrders::route('/'),
        ];
    }
}
