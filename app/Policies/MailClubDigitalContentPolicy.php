<?php

namespace App\Policies;

use App\Models\MailClubDigitalContent;
use App\Models\User;

class MailClubDigitalContentPolicy
{
    /**
     * El acceso se decide siempre en servidor: contenido publicado, edición visible y suscripción válida.
     */
    public function view(User $user, MailClubDigitalContent $content): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $edition = $content->edition;

        if ($content->status->value !== 'published' || ! $edition || $edition->status->value === 'draft'
            || $edition->published_at === null || $edition->published_at->isFuture()) {
            return false;
        }

        if (! $user->hasActiveMailClubSubscription()) {
            return false;
        }

        if ($content->access === MailClubDigitalContent::ACCESS_RECIPIENTS) {
            return $user->mailClubShipments()
                ->where('edition_id', $content->edition_id)
                ->where('status', '<>', 'cancelled')
                ->exists();
        }

        return true;
    }
}
