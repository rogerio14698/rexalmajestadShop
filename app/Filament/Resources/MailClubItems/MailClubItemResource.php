<?php

namespace App\Filament\Resources\MailClubItems;

use App\Filament\Resources\MailClubItems\Pages\ManageMailClubItems;
use App\Models\MailClubItem;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class MailClubItemResource extends Resource
{
    protected static ?string $model = MailClubItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?string $navigationLabel = '¿Qué incluye?';

    protected static ?string $modelLabel = 'elemento';

    protected static ?string $pluralModelLabel = 'elementos incluidos';

    protected static string|\UnitEnum|null $navigationGroup = 'Mail Club';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Título')->required()->maxLength(255),
            Textarea::make('description')->label('Descripción')->rows(3)->maxLength(1000),
            FileUpload::make('image')->label('Imagen')->image()->disk('public')->directory('mail-club/items')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)
                ->getUploadedFileUsing(static function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                    $upload = $component->getUploadedFile($file, $storedFileNames);

                    if ($upload === null) {
                        return null;
                    }

                    // FilePond descarga la imagen desde el panel, no desde el dominio público de APP_URL (evita CORS).
                    $path = parse_url($upload['url'], PHP_URL_PATH);

                    return is_string($path) && str_starts_with($path, '/') ? [...$upload, 'url' => $path] : null;
                }),
            TextInput::make('sort_order')->label('Orden')->numeric()->default(0),
            Toggle::make('is_active')->label('Visible')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')->label('Orden')->sortable(),
                TextColumn::make('title')->label('Título')->searchable(),
                ToggleColumn::make('is_active')->label('Visible'),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Eliminar')->modalDescription('Se eliminará este elemento de la página pública.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMailClubItems::route('/')];
    }
}
