<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Trampa para bots en formularios públicos: un campo señuelo que una persona nunca rellena
 * y un token cifrado con la hora en que se mostró el formulario (los bots envían al instante o con tokens viejos).
 */
class FormTrap
{
    public const TOKEN_FIELD = '_form_token';

    public const HONEYPOT_FIELD = 'website';

    /** Un envío más rápido es de un bot (el autorrelleno del navegador tarda más). */
    public const MIN_SECONDS = 2;

    /** Pasadas 12 horas hay que recargar el formulario. */
    public const MAX_SECONDS = 43200;

    public static function issue(?CarbonInterface $at = null): string
    {
        return Crypt::encryptString((string) ($at ?? now())->getTimestamp());
    }

    public static function passes(Request $request): bool
    {
        if (filled($request->input(self::HONEYPOT_FIELD))) {
            return false;
        }

        $token = $request->input(self::TOKEN_FIELD);

        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $issuedAt = (int) Crypt::decryptString($token);
        } catch (Throwable) {
            return false;
        }

        $age = now()->getTimestamp() - $issuedAt;

        return $age >= self::MIN_SECONDS && $age <= self::MAX_SECONDS;
    }
}
