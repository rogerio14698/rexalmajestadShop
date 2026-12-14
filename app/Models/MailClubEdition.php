<?php

namespace App\Models;

use App\Enums\MailClubEditionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MailClubEdition extends Model
{
    protected $fillable = [
        'title', 'slug', 'period_on', 'summary', 'description', 'contents', 'cover_image', 'gallery',
        'video_url', 'shipping_estimate', 'extra_info', 'status', 'is_current', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => MailClubEditionStatus::class,
            'period_on' => 'date',
            'contents' => 'array',
            'gallery' => 'array',
            'is_current' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (MailClubEdition $edition) {
            if (blank($edition->slug)) {
                $edition->slug = Str::slug($edition->title.' '.$edition->period_on?->format('Y-m'));
            }

            if ($edition->status !== MailClubEditionStatus::Draft && $edition->published_at === null) {
                $edition->published_at = now();
            }

            // Solo una edición publicada puede ser la actual; el índice único de current_marker lo garantiza en BD.
            if ($edition->status !== MailClubEditionStatus::Published) {
                $edition->is_current = false;
            }

            $edition->current_marker = $edition->is_current ? 1 : null;

            if ($edition->is_current) {
                static::query()
                    ->where('current_marker', 1)
                    ->when($edition->exists, fn (Builder $query) => $query->whereKeyNot($edition->getKey()))
                    ->update(['is_current' => false, 'current_marker' => null]);
            }
        });
    }

    public function digitalContents(): HasMany
    {
        return $this->hasMany(MailClubDigitalContent::class, 'edition_id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(MailClubShipment::class, 'edition_id');
    }

    /** Ediciones visibles en la web: nunca borradores ni fechas de publicación futuras. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('status', '<>', MailClubEditionStatus::Draft->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->visible()->where('is_current', true)->where('status', MailClubEditionStatus::Published->value);
    }

    public function periodLabel(): string
    {
        return ucfirst($this->period_on->translatedFormat('F Y'));
    }

    public function coverUrl(): ?string
    {
        return $this->cover_image ? Storage::disk('public')->url($this->cover_image) : null;
    }

    /** @return list<string> */
    public function galleryUrls(): array
    {
        return collect($this->gallery ?? [])->map(fn (string $path) => Storage::disk('public')->url($path))->all();
    }

    public function safeVideoUrl(): ?string
    {
        return $this->video_url && str_starts_with($this->video_url, 'https://') ? $this->video_url : null;
    }
}
