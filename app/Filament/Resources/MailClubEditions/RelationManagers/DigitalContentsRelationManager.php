<?php

namespace App\Filament\Resources\MailClubEditions\RelationManagers;

use App\Enums\MailClubContentStatus;
use App\Models\MailClubDigitalContent;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DigitalContentsRelationManager extends RelationManager
{
    protected static string $relationship = 'digitalContents';

    protected static ?string $title = 'Contenido digital exclusivo';

    protected static ?string $modelLabel = 'contenido digital';

    protected static ?string $pluralModelLabel = 'contenidos digitales';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Título')->required()->maxLength(255),
            Textarea::make('description')->label('Descripción')->rows(2)->maxLength(500),
            Select::make('type')->label('Tipo')->options(['video' => 'Vídeo', 'link' => 'Enlace privado', 'document' => 'Documento'])->default('link')->required(),
            TextInput::make('external_url')->label('Enlace privado (https)')->url()->maxLength(255)
                ->rule(fn () => fn (string $attribute, mixed $value, \Closure $fail) => ! $value || str_starts_with($value, 'https://') || $fail('La URL debe empezar por https://'))
                ->helperText('El enlace no se publica: se entrega solo tras comprobar la suscripción.'),
            // Disco privado: nunca se sirve por una URL pública.
            FileUpload::make('file_path')->label('Archivo privado')->disk('local')->directory('mail-club')->visibility('private')
                ->acceptedFileTypes(['video/mp4', 'application/pdf', 'image/jpeg', 'image/png', 'image/webp'])->maxSize(204800),
            Select::make('access')->label('Quién puede verlo')->options([
                MailClubDigitalContent::ACCESS_SUBSCRIBERS => 'Cualquier suscriptor activo',
                MailClubDigitalContent::ACCESS_RECIPIENTS => 'Solo suscriptores con envío de esta edición',
            ])->default(MailClubDigitalContent::ACCESS_SUBSCRIBERS)->required(),
            Select::make('status')->label('Estado')
                ->options(collect(MailClubContentStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()]))
                ->default('draft')->required(),
            TextInput::make('sort_order')->label('Orden')->numeric()->default(0),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->columns([
                TextColumn::make('title')->label('Título'),
                TextColumn::make('type')->label('Tipo')->badge(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn ($state) => $state instanceof MailClubContentStatus ? $state->label() : (string) $state),
            ])
            ->headerActions([CreateAction::make()->label('Añadir contenido')])
            ->recordActions([
                EditAction::make()->label('Editar'),
                DeleteAction::make()->label('Eliminar')->modalDescription('Los suscriptores dejarán de ver este contenido.'),
            ]);
    }
}
