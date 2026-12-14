<?php

namespace App\Models;

use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

class LegalDocument extends Model
{
    protected $fillable = ['slug', 'title', 'body', 'published_at'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (LegalDocument $document) {
            if (empty($document->published_at)) {
                $document->published_at = now();
            }
        });

        $sync = fn () => NavigationLink::syncLegalDocuments();
        static::saved($sync);
        static::deleted($sync);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /**
     * HTML seguro del texto. Admite el editor enriquecido y los textos antiguos en texto plano.
     */
    public function bodyHtml(): string
    {
        $body = trim((string) $this->body);

        if ($body === strip_tags($body)) {
            return $this->plainTextToHtml($body);
        }

        try {
            $clean = trim(Str::sanitizeHtml($body));

            return $clean === '' ? '' : RichContentRenderer::make($clean)->toHtml();
        } catch (Throwable $exception) {
            report($exception);

            return $this->plainTextToHtml(strip_tags($body));
        }
    }

    private function plainTextToHtml(string $text): string
    {
        return collect(preg_split('/\R{2,}/', $text))
            ->map(fn (string $paragraph) => trim($paragraph))
            ->filter()
            ->map(fn (string $paragraph) => '<p>'.nl2br(e($paragraph)).'</p>')
            ->implode('');
    }
}
