<?php

namespace App\Filament\Resources\NavigationLinks;

use App\Filament\Resources\NavigationLinks\Pages\ManageNavigationLinks;
use App\Models\NavigationLink;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NavigationLinkResource extends Resource
{
    protected static ?string $model = NavigationLink::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?string $navigationLabel = 'Enlaces del menú';

    protected static ?string $modelLabel = 'enlace del menú';

    protected static ?string $pluralModelLabel = 'enlaces del menú';

    protected static string|\UnitEnum|null $navigationGroup = 'Contenido';

    protected static ?int $navigationSort = 12;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->inMenu();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('label')->label('Etiqueta')->required()->maxLength(60)
                ->disabled(fn (?NavigationLink $record) => $record?->isCategory())->dehydrated()
                ->helperText(fn (?NavigationLink $record) => $record?->isCategory() ? 'El nombre de la categoría se edita en Contenido > Categorías.' : null),
            TextInput::make('url')
                ->label('Destino')
                ->required()
                ->maxLength(255)
                ->disabled(fn (?NavigationLink $record) => $record?->isManaged())
                ->dehydrated()
                ->helperText('Ruta interna (/mail-club) o URL https completa. Los enlaces fijos del menú no cambian de destino.')
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    $valid = (is_string($value) && str_starts_with($value, '/') && ! str_starts_with($value, '//'))
                        || (is_string($value) && str_starts_with($value, 'https://'));

                    if (! $valid) {
                        $fail('El destino debe empezar por / o por https://');
                    }
                }),
            TextInput::make('key')->label('Identificador')->required()->maxLength(60)->unique(ignoreRecord: true)
                ->disabled(fn (?NavigationLink $record) => $record?->isManaged())->dehydrated(),
            TextInput::make('sort_order')->label('Orden')->numeric()->default(0),
            Toggle::make('is_active')->label('Visible en la web')->default(true)
                ->helperText('Ocultar un enlace solo lo quita del menú; la página sigue existiendo y las suscripciones no se ven afectadas.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')->label('Orden')->sortable(),
                TextColumn::make('label')->label('Enlace')->searchable(),
                TextColumn::make('url')->label('Destino'),
                TextColumn::make('key')->label('Tipo')->badge()
                    ->formatStateUsing(fn ($state) => match (true) {
                        in_array($state, NavigationLink::BUILT_IN, true) => 'Fijo',
                        str_starts_with((string) $state, 'category:') => 'Categoría',
                        default => 'Personalizado',
                    }),
                ToggleColumn::make('is_active')->label('Visible'),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Eliminar')
                    ->hidden(fn (NavigationLink $record) => $record->isManaged())
                    ->modalHeading('Eliminar enlace de navegación')
                    ->modalDescription('Se eliminará el enlace del menú definitivamente. Las suscripciones y la página del Mail Club no se ven afectadas. Si solo quieres ocultarlo, desactiva «Visible».')
                    ->modalSubmitActionLabel('Sí, eliminar definitivamente'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageNavigationLinks::route('/')];
    }
}
