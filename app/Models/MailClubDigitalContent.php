<?php

namespace App\Models;

use App\Enums\MailClubContentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailClubDigitalContent extends Model
{
    public const ACCESS_SUBSCRIBERS = 'subscribers';

    // Solo quienes tienen un envío de esa edición en su suscripción.
    public const ACCESS_RECIPIENTS = 'recipients';

    protected $fillable = [
        'edition_id', 'title', 'description', 'type', 'external_url', 'file_path', 'access', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return ['status' => MailClubContentStatus::class, 'sort_order' => 'integer'];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(MailClubEdition::class, 'edition_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', MailClubContentStatus::Published->value)->orderBy('sort_order')->orderBy('id');
    }
}
