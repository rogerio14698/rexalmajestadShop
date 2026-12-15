<?php

namespace App\Filament\Resources\MailClubSettings;

use App\Filament\Resources\MailClubSettings\Pages\ManageMailClubSettings;
use App\Models\MailClubSetting;
use App\Services\MailClub\SubscriptionGateway;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;

class MailClubSettingResource extends Resource
{
    protected static ?string $model = MailClubSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $navigationLabel = 'Configuración';

    protected static ?string $modelLabel = 'configuración del Mail Club';

    protected static ?string $pluralModelLabel = 'configuración del Mail Club';

    protected static string|\UnitEnum|null $navigationGroup = 'Mail Club';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nombre del Mail Club')->required()->maxLength(120),
            TextInput::make('tagline')->label('Frase breve')->maxLength(255),
            Textarea::make('description')->label('Descripción (SEO y resumen)')->rows(3)->maxLength(500),
            Textarea::make('intro_text')->label('Texto de presentación')->rows(5)->maxLength(2000),
            FileUpload::make('hero_image')->label('Imagen principal')->image()->disk('public')->directory('mail-club')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(6144)
                ->getUploadedFileUsing(static function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                    $upload = $component->getUploadedFile($file, $storedFileNames);

                    if ($upload === null) {
                        return null;
                    }

                    // FilePond descarga la imagen desde el panel, no desde el dominio público de APP_URL (evita CORS).
                    $path = parse_url($upload['url'], PHP_URL_PATH);

                    return is_string($path) && str_starts_with($path, '/') ? [...$upload, 'url' => $path] : null;
                }),
            TextInput::make('price_label')->label('Precio mostrado')->required()->maxLength(60)
                ->helperText('Solo texto informativo. El importe que se cobra lo define el Price de Stripe (MAIL_CLUB_STRIPE_PRICE_ID en el servidor); cambiar este texto no cambia el cobro.'),
            Textarea::make('how_it_works')->label('Información general de funcionamiento')->rows(4)->maxLength(2000),
            Textarea::make('shipping_info')->label('Información de envío')->rows(3)->maxLength(2000),
            TextInput::make('cutoff_info')->label('Fecha de corte')->maxLength(255)->helperText('Déjalo vacío mientras no esté definida: la web mostrará «Por definir».'),
            TextInput::make('cutoff_day')->label('Día de corte del mes')->numeric()->required()->minValue(1)->maxValue(28)->default(15)
                ->helperText('A las 00:00 (hora de Madrid) de este día, las suscripciones pasan a la edición del mes siguiente. Máximo 28.'),
            TextInput::make('billing_info')->label('Fecha/condiciones de cobro')->maxLength(255)->helperText('Déjalo vacío mientras no esté definido.'),
            Textarea::make('cancellation_info')->label('Condiciones de cancelación')->rows(3)->maxLength(2000),
            Toggle::make('is_active')->label('Suscripciones abiertas')
                ->helperText(fn () => MailClubSetting::priceId()
                    ? 'Price de Stripe configurado en el servidor.'
                    : 'Falta MAIL_CLUB_STRIPE_PRICE_ID en el servidor: aunque actives esto, nadie podrá suscribirse.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nombre'),
                TextColumn::make('price_label')->label('Precio mostrado'),
                IconColumn::make('is_active')->label('Suscripciones abiertas')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->label('Editar'),
                Action::make('verifyPrice')
                    ->label('Comprobar precio en Stripe')
                    ->action(function () {
                        try {
                            $gateway = app(SubscriptionGateway::class);
                            $inspection = $gateway->inspectPrice();
                            $valid = $inspection['problems'] === [];
                            Notification::make()->title('Price de Stripe')->body($gateway->priceSummary($inspection))
                                ->{$valid ? 'success' : 'danger'}()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title('No se pudo consultar Stripe')->body($exception->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return MailClubSetting::query()->doesntExist();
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
        return ['index' => ManageMailClubSettings::route('/')];
    }
}
