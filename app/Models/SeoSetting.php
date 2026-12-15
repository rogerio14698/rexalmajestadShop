<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SeoSetting extends Model
{
    protected $fillable = [
        'profile_name', 'job_title', 'description', 'email', 'telephone', 'city', 'region', 'country',
        'site_url', 'image', 'image_artwork_id', 'logo', 'favicon',
    ];

    public function imageArtwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class, 'image_artwork_id');
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([]);
    }

    /**
     * Valores efectivos del panel, sus URLs de marca y los valores por defecto de config/seo.php.
     *
     * @return array<string, ?string>
     */
    public static function resolved(): array
    {
        $setting = Schema::hasTable('seo_settings') ? static::query()->first() : null;
        $stored = $setting?->only(array_keys(config('seo'))) ?? [];

        return collect(config('seo'))
            ->map(fn ($default, string $key) => filled($stored[$key] ?? null) ? $stored[$key] : (filled($default) ? $default : null))
            ->all() + [
                'logo_url' => filled($setting?->logo) ? Storage::disk('public')->url($setting->logo) : null,
                'favicon_url' => filled($setting?->favicon) ? Storage::disk('public')->url($setting->favicon) : null,
            ];
    }

    /** URL absoluta de la imagen para buscadores y redes (og:image). */
    public static function imageUrl(): ?string
    {
        $setting = Schema::hasTable('seo_settings') ? static::query()->with('imageArtwork')->first() : null;

        $url = match (true) {
            filled($setting?->image) => Storage::disk('public')->url($setting->image),
            $setting?->imageArtwork !== null => $setting->imageArtwork->getFirstMediaUrl('artwork', 'webp')
                ?: $setting->imageArtwork->getFirstMediaUrl('artwork'),
            default => config('seo.image'),
        };

        if (blank($url)) {
            return null;
        }

        return str_starts_with($url, '/') ? url($url) : $url;
    }

    /**
     * Datos estructurados schema.org (Person) del sitio.
     *
     * @return array<string, mixed>
     */
    public static function personSchema(): array
    {
        $seo = static::resolved();
        $social = SocialLink::query()->active()->pluck('url')
            ->filter(fn (string $url) => str_starts_with($url, 'https://'))->values()->all()
            ?: ['https://www.instagram.com/rexalmajestad/'];

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Person',
            'name' => $seo['profile_name'] ?? 'Rexalmajestad',
            'jobTitle' => $seo['job_title'],
            'description' => $seo['description'],
            'url' => $seo['site_url'] ?? route('home'),
            'image' => static::imageUrl(),
            'email' => $seo['email'],
            'telephone' => $seo['telephone'],
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'addressLocality' => $seo['city'],
                'addressRegion' => $seo['region'],
                'addressCountry' => $seo['country'],
            ]),
            'sameAs' => $social,
        ];

        // Un PostalAddress sin ningún dato no aporta nada.
        if (count($schema['address']) === 1) {
            unset($schema['address']);
        }

        return array_filter($schema, fn ($value) => filled($value));
    }
}
