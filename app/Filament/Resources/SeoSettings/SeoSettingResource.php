<?php

namespace App\Filament\Resources\SeoSettings;

use App\Filament\Resources\SeoSettings\Pages\ManageSeoSettings;
use App\Models\Artwork;
use App\Models\SeoSetting;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

/** Datos de perfil para buscadores y redes (JSON-LD, og:image). Lo vacío usa los valores SEO_* del .env. */
class SeoSettingResource extends Resource
{
    protected static ?string $model = SeoSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?string $navigationLabel = 'Perfil y buscadores';

    protected static ?string $modelLabel = 'perfil SEO';

    protected static ?string $pluralModelLabel = 'perfil SEO';

    protected static string|\UnitEnum|null $navigationGroup = 'SEO';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('profile_name')->label('Nombre del perfil')->maxLength(120)
                ->placeholder(config('seo.profile_name'))
                ->helperText('Nombre con el que apareces en Google y al compartir enlaces.'),
            TextInput::make('job_title')->label('Profesión')->maxLength(120)
                ->placeholder(config('seo.job_title') ?: 'Artista visual'),
            Textarea::make('description')->label('Descripción')->rows(3)->maxLength(320)
                ->placeholder(config('seo.description'))
                ->helperText('Hasta 320 caracteres. Se usa como descripción por defecto de las páginas que no tienen la suya.')
                ->columnSpanFull(),
            TextInput::make('email')->label('Correo de contacto')->email()->maxLength(254)
                ->placeholder(config('seo.email'))
                ->helperText('Se publica en los datos estructurados de la web; usa un correo que quieras hacer público.'),
            TextInput::make('telephone')->label('Teléfono')->tel()->maxLength(32)
                ->regex('/^[0-9+()\-\s.]*$/')->validationMessages(['regex' => 'Usa solo números, espacios, +, paréntesis y guiones.'])
                ->placeholder(config('seo.telephone')),
            TextInput::make('city')->label('Ciudad')->maxLength(120)->placeholder(config('seo.city')),
            TextInput::make('region')->label('Provincia o región')->maxLength(120)->placeholder(config('seo.region')),
            TextInput::make('country')->label('País')->maxLength(120)->placeholder(config('seo.country') ?: 'ES')
                ->helperText('Código ISO de dos letras (ES) o el nombre del país.'),
            TextInput::make('site_url')->label('URL principal del sitio')->url()->maxLength(255)
                ->rule(fn () => fn (string $attribute, mixed $value, \Closure $fail) => ! $value || str_starts_with($value, 'https://') || $fail('La URL debe empezar por https://'))
                ->placeholder(config('seo.site_url') ?: 'https://rexalmajestad.com/'),
            self::publicImageUpload('image')->label('Imagen propia')->maxSize(4096)
                ->helperText('JPG, PNG o WebP; hasta 4 MB. Se recomiendan 1200 × 630 px. Si la subes, tiene prioridad sobre la obra elegida.'),
            Select::make('image_artwork_id')->label('…o una obra de la web')->searchable()
                ->options(fn () => Artwork::query()->published()->orderBy('id')->get()
                    ->mapWithKeys(fn (Artwork $artwork) => [$artwork->getKey() => $artwork->getTranslation('title', 'es')])->all())
                ->helperText('Se usará la primera imagen de esa obra al compartir la web en redes y buscadores.'),
            self::publicImageUpload('logo')->label('Logo de la web')->maxSize(2048)
                ->helperText('Aparece en la cabecera de la web pública. JPG, PNG o WebP; hasta 2 MB.'),
            self::publicImageUpload('favicon')->label('Favicon')->acceptedFileTypes(['image/png'])->maxSize(256)
                ->rule(Rule::dimensions()->ratio(1))
                ->validationMessages(['dimensions' => 'El favicon debe ser una imagen cuadrada.'])
                ->helperText('Icono de la pestaña del navegador. PNG cuadrado, hasta 256 KB; se recomiendan 48 × 48 px.'),
        ])->columns(2);
    }

    private static function publicImageUpload(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->disk('public')->directory('seo')->visibility('public')
            ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->preventFilePathTampering()
            ->getUploadedFileUsing(static function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                $upload = $component->getUploadedFile($file, $storedFileNames);

                if ($upload === null) {
                    return null;
                }

                // FilePond descarga la imagen desde el panel, no desde el dominio público de APP_URL.
                $path = parse_url($upload['url'], PHP_URL_PATH);

                return is_string($path) && str_starts_with($path, '/') ? [...$upload, 'url' => $path] : null;
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('profile_name')->label('Perfil')->placeholder('(por defecto)'),
                TextColumn::make('city')->label('Ciudad')->placeholder('—'),
                TextColumn::make('site_url')->label('URL')->placeholder('—'),
            ])
            ->recordActions([EditAction::make()->label('Editar')]);
    }

    public static function canCreate(): bool
    {
        return SeoSetting::query()->doesntExist();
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
        return ['index' => ManageSeoSettings::route('/')];
    }
}
