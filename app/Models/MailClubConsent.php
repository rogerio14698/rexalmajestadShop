<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailClubConsent extends Model
{
    /** Documentos legales que el suscriptor debe aceptar (slugs de /admin/legal-documents). */
    public const REQUIRED_DOCUMENTS = ['envios', 'compra-y-devoluciones'];

    protected $fillable = ['user_id', 'accepted_at', 'ip_address', 'documents'];

    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
            'documents' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
