<?php

namespace App\Filament\Resources\MailClubFaqs;

use App\Filament\Resources\MailClubFaqs\Pages\ManageMailClubFaqs;
use App\Models\MailClubFaq;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class MailClubFaqResource extends Resource
{
    protected static ?string $model = MailClubFaq::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?string $navigationLabel = 'Preguntas frecuentes';

    protected static ?string $modelLabel = 'pregunta';

    protected static ?string $pluralModelLabel = 'preguntas frecuentes';

    protected static string|\UnitEnum|null $navigationGroup = 'Mail Club';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('question')->label('Pregunta')->required()->maxLength(255),
            Textarea::make('answer')->label('Respuesta')->required()->rows(5)->maxLength(3000),
            TextInput::make('sort_order')->label('Orden')->numeric()->default(0),
            Toggle::make('is_active')->label('Visible')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sort_order')->label('Orden')->sortable(),
                TextColumn::make('question')->label('Pregunta')->searchable()->limit(70),
                ToggleColumn::make('is_active')->label('Visible'),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Eliminar')->modalDescription('Se eliminará esta pregunta de la página pública.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMailClubFaqs::route('/')];
    }
}
