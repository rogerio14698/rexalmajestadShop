<?php

namespace App\Filament\Resources\FooterLinks;

use App\Filament\Resources\FooterLinks\Pages\ManageFooterLinks;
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

/** Enlaces del pie de página: misma tabla que el menú, separados por `placement`. */
class FooterLinkResource extends Resource
{
    protected static ?string $model = NavigationLink::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Enlaces del pie';

    protected static ?string $modelLabel = 'enlace del pie';

    protected static ?string $pluralModelLabel = 'enlaces del pie de página';

    protected static string|\UnitEnum|null $navigationGroup = 'Contenido';

    protected static ?int $navigationSort = 13;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->inFooter();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('label')->label('Etiqueta')->required()->maxLength(60)
                ->disabled(fn (?NavigationLink $record) => $record?->isLegalDocument())->dehydrated()
                ->helperText(fn (?NavigationLink $record) => $record?->isLegalDocument() ? 'El título se edita en Contenido > Documentos legales.' : null),
            TextInput::make('url')->label('Destino')->required()->maxLength(255)
                ->disabled(fn (?NavigationLink $record) => $record?->isManaged())->dehydrated()
                ->helperText('Ruta interna (/contacto) o URL https completa. Los enlaces fijos y los documentos legales no cambian de destino.')
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    $valid = (is_string($value) && str_starts_with($value, '/') && ! str_starts_with($value, '//'))
                        || (is_string($value) && str_starts_with($value, 'https://'));

                    if (! $valid) {
                        $fail('El destino debe empezar por / o por https://');
                    }
                }),
            TextInput::make('sort_order')->label('Orden')->numeric()->default(200)
                ->helperText('Menor número, antes en el pie.'),
            Toggle::make('is_active')->label('Visible en el pie')->default(true),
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
                        in_array($state, NavigationLink::FOOTER_BUILT_IN, true) => 'Fijo',
                        str_starts_with((string) $state, 'footer:legal:') => 'Documento legal',
                        default => 'Personalizado',
                    }),
                ToggleColumn::make('is_active')->label('Visible'),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Eliminar')
                    ->hidden(fn (NavigationLink $record) => $record->isManaged())
                    ->modalHeading('Eliminar enlace del pie')
                    ->modalDescription('Se eliminará el enlace del pie de página definitivamente. Si solo quieres ocultarlo, desactiva «Visible».')
                    ->modalSubmitActionLabel('Sí, eliminar definitivamente'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageFooterLinks::route('/')];
    }
}
