<?php

namespace App\Filament\Resources\MailClubEditions;

use App\Enums\MailClubEditionStatus;
use App\Filament\Resources\MailClubEditions\Pages\CreateMailClubEdition;
use App\Filament\Resources\MailClubEditions\Pages\EditMailClubEdition;
use App\Filament\Resources\MailClubEditions\Pages\ListMailClubEditions;
use App\Filament\Resources\MailClubEditions\RelationManagers\DigitalContentsRelationManager;
use App\Filament\Support\SameOriginFileUploadPreview;
use App\Models\MailClubEdition;
use App\Services\MailClub\ShipmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class MailClubEditionResource extends Resource
{
    protected static ?string $model = MailClubEdition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?string $navigationLabel = 'Ediciones';

    protected static ?string $modelLabel = 'edición';

    protected static ?string $pluralModelLabel = 'ediciones';

    protected static string|\UnitEnum|null $navigationGroup = 'Mail Club';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Nombre de la edición')->required()->maxLength(255)
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, callable $set, ?string $operation) {
                    if ($operation === 'create') {
                        $set('slug', Str::slug((string) $state));
                    }
                }),
            TextInput::make('slug')->label('URL')->required()->maxLength(255)->unique(ignoreRecord: true)
                ->alphaDash(),
            DatePicker::make('period_on')->label('Mes y año')->required()->native(false)
                ->helperText('Elige cualquier día del mes al que corresponde la edición.'),
            Textarea::make('summary')->label('Resumen')->rows(2)->maxLength(500),
            Textarea::make('description')->label('Descripción')->rows(6)->maxLength(5000),
            Repeater::make('contents')->label('Contenido incluido')
                ->schema([
                    TextInput::make('title')->label('Elemento')->required()->maxLength(120),
                    TextInput::make('description')->label('Detalle')->maxLength(255),
                ])
                ->defaultItems(0)->columnSpanFull(),
            FileUpload::make('cover_image')->label('Imagen de portada')->image()->disk('public')->directory('mail-club/editions')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(6144)
                ->getUploadedFileUsing(SameOriginFileUploadPreview::callback()),
            FileUpload::make('gallery')->label('Galería')->image()->multiple()->reorderable()->disk('public')->directory('mail-club/editions')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(6144)
                ->getUploadedFileUsing(SameOriginFileUploadPreview::callback())->columnSpanFull(),
            TextInput::make('video_url')->label('Vídeo público (URL https)')->url()->maxLength(255)
                ->rule(fn () => fn (string $attribute, mixed $value, \Closure $fail) => ! $value || str_starts_with($value, 'https://') || $fail('La URL debe empezar por https://'))
                ->helperText('Acepta enlaces https de iCloud (en Fotos/iCloud Drive: Compartir > Copiar enlace de iCloud), YouTube o Vimeo. Se abre en una pestaña nueva; iCloud no permite reproducirlo incrustado. Cualquiera con el enlace podrá verlo: para vídeos solo para suscriptores usa «Contenido digital».'),
            TextInput::make('shipping_estimate')->label('Información estimada de envío')->maxLength(255)
                ->helperText('Texto libre; si lo dejas vacío la web mostrará «fecha por definir».'),
            Textarea::make('extra_info')->label('Información adicional')->rows(3)->maxLength(2000),
            Select::make('status')->label('Estado de la edición')
                ->options(collect(MailClubEditionStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()]))
                ->default('draft')->required(),
            DateTimePicker::make('published_at')->label('Publicada desde')
                ->helperText('Se rellena al publicar. Una fecha futura la mantiene oculta hasta entonces.'),
            Toggle::make('is_current')->label('Edición actual')
                ->helperText('Solo puede haber una. Al marcar esta, la anterior deja de ser la actual. Solo las ediciones publicadas pueden ser la actual.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('period_on')->label('Mes')->date('F Y')->sortable(),
                TextColumn::make('title')->label('Edición')->searchable(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => $state instanceof MailClubEditionStatus ? $state->label() : (string) $state),
                IconColumn::make('is_current')->label('Actual')->boolean(),
                TextColumn::make('shipments_count')->label('Envíos')->counts('shipments'),
            ])
            ->defaultSort('period_on', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Estado')
                    ->options(collect(MailClubEditionStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])),
            ])
            ->recordActions([
                EditAction::make()->label('Editar'),
                Action::make('publish')->label('Publicar')
                    ->visible(fn (MailClubEdition $record) => $record->status !== MailClubEditionStatus::Published)
                    ->requiresConfirmation()
                    ->action(fn (MailClubEdition $record) => $record->update(['status' => MailClubEditionStatus::Published])),
                Action::make('unpublish')->label('Despublicar')
                    ->visible(fn (MailClubEdition $record) => $record->status === MailClubEditionStatus::Published)
                    ->requiresConfirmation()
                    ->action(fn (MailClubEdition $record) => $record->update(['status' => MailClubEditionStatus::Draft])),
                Action::make('archive')->label('Archivar')
                    ->visible(fn (MailClubEdition $record) => $record->status !== MailClubEditionStatus::Archived)
                    ->requiresConfirmation()
                    ->action(fn (MailClubEdition $record) => $record->update(['status' => MailClubEditionStatus::Archived])),
                Action::make('makeCurrent')->label('Marcar como actual')
                    ->visible(fn (MailClubEdition $record) => $record->status === MailClubEditionStatus::Published && ! $record->is_current)
                    ->requiresConfirmation()
                    ->modalDescription('La edición actual anterior dejará de serlo.')
                    ->action(fn (MailClubEdition $record) => $record->update(['is_current' => true])),
                Action::make('generateShipments')->label('Generar envíos para revisar')
                    ->icon(Heroicon::OutlinedTruck)
                    ->requiresConfirmation()
                    ->modalDescription(fn (MailClubEdition $record) => 'Se crearán envíos en estado «Pendiente de preparar» para '
                        .app(ShipmentService::class)->eligibleSubscriptions($record)->count()
                        .' suscripciones al corriente de pago que aún no tienen esta edición. No se marca nada como enviado; podrás revisarlos en Envíos.')
                    ->action(function (MailClubEdition $record) {
                        $created = app(ShipmentService::class)->generateForEdition($record, auth()->user());
                        Notification::make()->title("Envíos generados: {$created}")->success()->send();
                    }),
                DeleteAction::make()->label('Eliminar')
                    ->hidden(fn (MailClubEdition $record) => $record->shipments()->exists())
                    ->modalHeading('Eliminar edición')
                    ->modalDescription('Se eliminará la edición y su contenido digital definitivamente. Las ediciones con envíos no se pueden eliminar: archívalas.')
                    ->modalSubmitActionLabel('Sí, eliminar definitivamente'),
            ]);
    }

    public static function getRelations(): array
    {
        return [DigitalContentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMailClubEditions::route('/'),
            'create' => CreateMailClubEdition::route('/create'),
            'edit' => EditMailClubEdition::route('/{record}/edit'),
        ];
    }
}
