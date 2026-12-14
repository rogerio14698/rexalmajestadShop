<?php

namespace App\Models;

use App\Enums\MailClubShipmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MailClubShipment extends Model
{
    protected $fillable = [
        'user_id', 'edition_id', 'subscription_id', 'address_snapshot', 'status', 'carrier', 'tracking_number',
        'prepared_at', 'shipped_at', 'delivered_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => MailClubShipmentStatus::class,
            'address_snapshot' => 'array',
            'prepared_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(MailClubEdition::class, 'edition_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(MailClubShipmentEvent::class, 'shipment_id')->orderBy('id');
    }
}
