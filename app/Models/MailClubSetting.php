<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class MailClubSetting extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $fillable = [
        'name', 'tagline', 'description', 'intro_text', 'hero_image', 'price_label', 'how_it_works',
        'shipping_info', 'cutoff_info', 'billing_info', 'cancellation_info', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // La imagen subida en el panel se convierte en versiones optimizadas; un fallo no bloquea el guardado.
        static::saved(function (MailClubSetting $setting) {
            try {
                $setting->syncHeroMedia();
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::query()->create([]);
    }

    public static function priceId(): ?string
    {
        $price = config('mailclub.stripe_price_id');

        return is_string($price) && str_starts_with($price, 'price_') ? $price : null;
    }

    /** Se puede vender solo con el club activo y un Price de Stripe configurado en el servidor. */
    public function acceptsSubscriptions(): bool
    {
        return $this->is_active && static::priceId() !== null;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('hero')->singleFile()->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // WebP máx. 2000 px más una escalera de anchos (según el peso) para srcset. Síncrono: no depende de un worker.
        $this->addMediaConversion('webp')
            ->format('webp')
            ->width(2000)
            ->withResponsiveImages()
            ->performOnCollections('hero')
            ->nonQueued();
    }

    /** Genera las versiones optimizadas de la imagen subida (idempotente). */
    public function syncHeroMedia(): void
    {
        $path = $this->hero_image;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return;
        }

        if ($this->getFirstMedia('hero')?->getCustomProperty('source') === $path) {
            return;
        }

        $this->addMediaFromDisk($path, 'public')
            ->preservingOriginal()
            ->withCustomProperties(['source' => $path])
            ->toMediaCollection('hero');
    }

    /**
     * @return array{src: string, srcset: ?string}|null
     */
    public function heroImage(): ?array
    {
        $media = $this->getFirstMedia('hero');

        if ($media && $media->hasGeneratedConversion('webp')) {
            // Se construye el srcset sin el placeholder base64 de Spatie (contiene comas y no aporta nada aquí).
            $srcset = $media->hasResponsiveImages('webp')
                ? $media->responsiveImages('webp')->files
                    ->map(fn ($file) => self::relative($file->url()).' '.$file->width().'w')
                    ->implode(', ')
                : null;

            return [
                'src' => self::relative($media->getUrl('webp')),
                'srcset' => $srcset ?: null,
            ];
        }

        return $this->hero_image
            ? ['src' => self::relative(Storage::disk('public')->url($this->hero_image)), 'srcset' => null]
            : null;
    }

    public function heroImageUrl(): ?string
    {
        return $this->heroImage()['src'] ?? null;
    }

    /** Ruta sin origen: la imagen carga igual desde cualquier host (www, admin, local) sin depender de APP_URL. */
    private static function relative(string $url): string
    {
        return preg_replace('#^https?://[^/\s]+#', '', $url) ?? $url;
    }
}
