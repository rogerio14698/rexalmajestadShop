<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class NavigationLink extends Model
{
    /** Enlaces fijos del menú: solo se pueden mostrar/ocultar y renombrar. */
    public const BUILT_IN = ['bio', 'contact', 'shop', 'account', 'cart', 'logout'];

    /** Enlaces fijos del pie de página. */
    public const FOOTER_BUILT_IN = ['footer:shop', 'footer:bio', 'footer:exhibitions', 'footer:contact'];

    protected $fillable = ['key', 'placement', 'label', 'url', 'sort_order', 'is_active'];

    public function scopeInMenu(Builder $query): Builder
    {
        return $query->where('placement', 'menu');
    }

    public function scopeInFooter(Builder $query): Builder
    {
        return $query->where('placement', 'footer');
    }

    public function isBuiltIn(): bool
    {
        return in_array($this->key, [...self::BUILT_IN, ...self::FOOTER_BUILT_IN], true);
    }

    /** Las categorías del menú se reflejan aquí para poder mostrarlas u ocultarlas; su contenido se edita en Categorías. */
    public function isCategory(): bool
    {
        return str_starts_with($this->key, 'category:');
    }

    /** Documentos legales del pie: su título y texto se editan en Documentos legales. */
    public function isLegalDocument(): bool
    {
        return str_starts_with($this->key, 'footer:legal:');
    }

    public function isManaged(): bool
    {
        return $this->isBuiltIn() || $this->isCategory() || $this->isLegalDocument();
    }

    public static function syncLegalDocuments(): void
    {
        if (! Schema::hasTable('navigation_links') || ! Schema::hasTable('legal_documents')
            || ! Schema::hasColumn('navigation_links', 'placement')) {
            return;
        }

        $keys = [];
        $order = 100;

        foreach (LegalDocument::query()->published()->orderBy('id')->get() as $document) {
            $keys[] = $key = 'footer:legal:'.$document->getKey();
            $link = static::query()->firstOrNew(['key' => $key]);
            $link->fill(['placement' => 'footer', 'label' => mb_substr($document->title, 0, 60), 'url' => '/legal/'.$document->slug]);

            if (! $link->exists) {
                $link->is_active = true;
                $link->sort_order = $order++;
            }

            $link->save();
        }

        static::query()->where('key', 'like', 'footer:legal:%')->whereNotIn('key', $keys)->delete();
    }

    public static function syncCategories(): void
    {
        if (! Schema::hasTable('navigation_links') || ! Schema::hasTable('categories')) {
            return;
        }

        $keys = [];
        $parentOrder = 1;
        $childOrder = 100;
        $parents = Category::query()->whereNull('parent_id')->with('children')->orderBy('position')->orderBy('name')->get();

        foreach ($parents as $parent) {
            foreach ([[$parent, $parent->name], ...$parent->children->map(fn ($child) => [$child, $parent->name.' › '.$child->name])->all()] as [$category, $label]) {
                $keys[] = $key = 'category:'.$category->getKey();
                $link = static::query()->firstOrNew(['key' => $key]);
                $link->fill(['label' => mb_substr($label, 0, 60), 'url' => '/obras/'.$category->slug]);

                // El orden solo se asigna al crear la fila: después lo gobierna el administrador.
                if (! $link->exists) {
                    $link->is_active = true;
                    $link->sort_order = $category->parent_id ? $childOrder++ : $parentOrder++;
                }

                $link->save();
            }
        }

        static::query()->where('key', 'like', 'category:%')->whereNotIn('key', $keys)->delete();
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /** Solo rutas internas o HTTPS; cualquier otro esquema (javascript:, data:) se descarta. */
    public function resolvedUrl(): string
    {
        if (str_starts_with($this->url, '/') && ! str_starts_with($this->url, '//')) {
            return url($this->url);
        }

        return str_starts_with($this->url, 'https://') ? $this->url : '#';
    }
}
