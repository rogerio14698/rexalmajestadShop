<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailClubShipmentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['shipment_id', 'actor_id', 'from_status', 'to_status', 'note'];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(MailClubShipment::class, 'shipment_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
