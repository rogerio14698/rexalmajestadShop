<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Request;

class AccountNavigationLink extends Model
{
    /** Secciones: 'account' = menú de /cuenta; 'explore' = barra «Explorar sitio» de /cuenta. */
    public const SECTIONS = [
        'account' => 'Menú de mi cuenta',
        'explore' => 'Explorar sitio',
    ];

    /**
     * Páginas fijas: clave => [etiqueta por defecto, ruta, patrón de ruta activa, sección].
     * Se pueden mostrar/ocultar, renombrar y reordenar, pero su destino no cambia.
     */
    public const BUILT_IN = [
        'dashboard' => ['Panel', 'account.dashboard', 'account.dashboard', 'account'],
        'orders' => ['Pedidos', 'account.orders', 'account.orders*', 'account'],
        'favorites' => ['Favoritos', 'account.favorites', 'account.favorites', 'account'],
        'invoices' => ['Facturas', 'account.invoices', 'account.invoices', 'account'],
        'addresses' => ['Direcciones', 'account.addresses', 'account.addresses*', 'account'],
        'mailclub' => ['Mail Club', 'account.mailclub', 'account.mailclub*', 'account'],
        'profile' => ['Perfil y privacidad', 'profile.edit', 'profile.edit', 'account'],
        'explore_shop' => ['Tienda', 'shop.index', 'shop.index', 'explore'],
        'explore_portfolio' => ['Portfolio', 'portfolio', 'portfolio', 'explore'],
        'explore_exhibitions' => ['Exposiciones', 'exhibitions.index', 'exhibitions.index', 'explore'],
        'explore_about' => ['Sobre mí', 'about', 'about', 'explore'],
        'explore_contact' => ['Contacto', 'contact.create', 'contact.create', 'explore'],
        'explore_cart' => ['Carrito', 'cart.show', 'cart.show', 'explore'],
    ];

    protected $fillable = ['key', 'section', 'label', 'url', 'sort_order', 'is_active'];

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

        foreach (self::BUILT_IN as $key => [$label, , , $section]) {
            $order += 10;

            if (! in_array($key, $existing, true)) {
                static::query()->create(['key' => $key, 'section' => $section, 'label' => $label, 'sort_order' => $order, 'is_active' => true]);
            }
        }
    }

    /** @return Collection<int, static> */
    public static function menu(string $section = 'account'): Collection
    {
        static::syncBuiltIn();

        return static::query()->where('section', $section)->active()->get();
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
