<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('public.auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:254', 'unique:users,email', 'confirmed'],
            'password' => ['required', 'confirmed', Rules\Password::min(12)->letters()->numbers()],
        ]);

        $user = User::query()->create($data);
        $mailFailed = false;

        try {
            event(new Registered($user));
        } catch (TransportExceptionInterface $exception) {
            // El alta no debe romperse si el SMTP falla: se avisa y el usuario puede pedir el reenvío.
            report($exception);
            $mailFailed = true;
        }

        Auth::login($user);
        $request->session()->regenerate();

        $redirect = $user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail()
            ? redirect()->route('verification.notice')
            : redirect()->route('account.dashboard');

        return $mailFailed
            ? $redirect->with('status', 'Tu cuenta se ha creado, pero no hemos podido enviar el correo de verificación. Pulsa «reenviar» en unos minutos.')
            : $redirect;
    }
}
