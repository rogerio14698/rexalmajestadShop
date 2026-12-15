<?php

namespace App\Filament\Resources\AccountNavigationLinks;

use App\Filament\Resources\AccountNavigationLinks\Pages\ManageAccountNavigationLinks;
use App\Models\AccountNavigationLink;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class AccountNavigationLinkResource extends Resource
{
    protected static ?string $model = AccountNavigationLink::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static ?string $navigationLabel = 'Enlaces de cuenta';

    protected static ?string $modelLabel = 'enlace de cuenta';

    protected static ?string $pluralModelLabel = 'enlaces de cuenta';

    protected static string|\UnitEnum|null $navigationGroup = 'Contenido';

    protected static ?int $navigationSort = 13;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('label')->label('Etiqueta')->required()->maxLength(60),
            Select::make('section')->label('Dónde aparece')
                ->options(AccountNavigationLink::SECTIONS)
                ->default('account')
                ->required()
                ->disabled(fn (?AccountNavigationLink $record) => $record?->isBuiltIn())
                ->helperText('«Menú de mi cuenta» son las secciones de /cuenta; «Explorar sitio» es la barra superior con enlaces al sitio público.'),
            TextInput::make('url')
                ->label('Destino')
                ->maxLength(255)
                ->hidden(fn (?AccountNavigationLink $record) => $record?->isBuiltIn())
                ->required(fn (?AccountNavigationLink $record) => ! $record?->isBuiltIn())
                ->helperText('Ruta interna (/mail-club) o URL https completa.')
                ->rule(fn (?AccountNavigationLink $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record) {
                    if ($record?->isBuiltIn()) {
                        return;
                    }

                    $valid = (is_string($value) && str_starts_with($value, '/') && ! str_starts_with($value, '//'))
                        || (is_string($value) && str_starts_with($value, 'https://'));

                    if (! $valid) {
                        $fail('El destino debe empezar por / o por https://');
                    }
                }),
            TextInput::make('sort_order')->label('Orden')->numeric()->default(0)
                ->helperText('Menor número se muestra primero'),
            Toggle::make('is_active')->label('Visible en mi cuenta')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')->label('Orden')->sortable(),
                TextColumn::make('section')->label('Sección')->badge()
                    ->formatStateUsing(fn ($state) => AccountNavigationLink::SECTIONS[$state] ?? $state),
                TextColumn::make('label')->label('Enlace')->searchable(),
                TextColumn::make('url')->label('Destino')
                    ->formatStateUsing(fn ($state, AccountNavigationLink $record) => $record->isBuiltIn() ? 'Página de la cuenta' : $state),
                TextColumn::make('key')->label('Tipo')->badge()
                    ->formatStateUsing(fn ($state) => $state === null ? 'Personalizado' : 'Fijo'),
                ToggleColumn::make('is_active')->label('Visible'),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Eliminar')
                    ->hidden(fn (AccountNavigationLink $record) => $record->isBuiltIn())
                    ->modalDescription('Se eliminará el enlace de Mi cuenta. Si solo quieres ocultarlo, desactiva «Visible».'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAccountNavigationLinks::route('/')];
    }
}
