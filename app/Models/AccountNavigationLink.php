<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Request;

class AccountNavigationLink extends Model
{
    /**
     * Páginas fijas de /cuenta: clave => [etiqueta por defecto, ruta, patrón de ruta activa].
     * Se pueden mostrar/ocultar, renombrar y reordenar, pero su destino no cambia.
     */
    public const BUILT_IN = [
        'dashboard' => ['Panel', 'account.dashboard', 'account.dashboard'],
        'orders' => ['Pedidos', 'account.orders', 'account.orders*'],
        'favorites' => ['Favoritos', 'account.favorites', 'account.favorites'],
        'invoices' => ['Facturas', 'account.invoices', 'account.invoices'],
        'addresses' => ['Direcciones', 'account.addresses', 'account.addresses*'],
        'mailclub' => ['Mail Club', 'account.mailclub', 'account.mailclub*'],
        'profile' => ['Perfil y privacidad', 'profile.edit', 'profile.edit'],
    ];

    protected $fillable = ['key', 'label', 'url', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function isBuiltIn(): bool
    {
        return $this->key !== null && array_key_exists($this->key, self::BUILT_IN);
    }

    /** Crea las páginas fijas que falten sin tocar las que ya existen (conserva etiquetas y orden del administrador). */
    public static function syncBuiltIn(): void
    {
        $existing = static::query()->whereIn('key', array_keys(self::BUILT_IN))->pluck('key')->all();
        $order = 0;

        foreach (self::BUILT_IN as $key => [$label]) {
            $order += 10;

            if (! in_array($key, $existing, true)) {
                static::query()->create(['key' => $key, 'label' => $label, 'sort_order' => $order, 'is_active' => true]);
            }
        }
    }

    /** @return Collection<int, static> */
    public static function menu(): Collection
    {
        static::syncBuiltIn();

        return static::query()->active()->get();
    }

    public function isCurrent(): bool
    {
        return $this->isBuiltIn() && Request::routeIs(self::BUILT_IN[$this->key][2]);
    }

    /** Solo rutas internas o HTTPS; cualquier otro esquema (javascript:, data:) se descarta. */
    public function resolvedUrl(): string
    {
        if ($this->isBuiltIn()) {
            return route(self::BUILT_IN[$this->key][1]);
        }

        if (str_starts_with($this->url, '/') && ! str_starts_with($this->url, '//')) {
            return url($this->url);
        }

        return str_starts_with($this->url, 'https://') ? $this->url : '#';
    }
}
