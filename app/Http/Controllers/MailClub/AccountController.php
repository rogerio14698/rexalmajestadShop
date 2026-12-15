<?php

namespace App\Http\Controllers\MailClub;

use App\Exceptions\AlreadySubscribedException;
use App\Exceptions\CommerceConfigurationException;
use App\Http\Controllers\Controller;
use App\Models\MailClubDigitalContent;
use App\Models\MailClubEdition;
use App\Models\MailClubConsent;
use App\Models\MailClubPayment;
use App\Models\MailClubSetting;
use App\Models\LegalDocument;
use App\Models\Subscription;
use App\Services\MailClub\SubscriptionGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;

class AccountController extends Controller
{
    public function __construct(private readonly SubscriptionGateway $gateway) {}

    public function summary(Request $request): View
    {
        $user = $request->user();
        $subscription = $user->mailClubSubscription();
        $currentEdition = MailClubEdition::query()->current()->first();

        return view('users.mail-club.summary', [
            'settings' => MailClubSetting::current(),
            'subscription' => $subscription,
            'payments' => MailClubPayment::query()->where('user_id', $user->getKey())->latest('id')->limit(12)->get(),
            'nextShipment' => $currentEdition && $subscription
                ? $user->mailClubShipments()->where('edition_id', $currentEdition->getKey())->where('subscription_id', $subscription->getKey())->first()
                : null,
            'currentEdition' => $currentEdition,
            'address' => $user->defaultShippingAddress(),
            'checkoutReturned' => $request->query('checkout') === 'success',
        ]);
    }

    public function subscribe(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! MailClubSetting::current()->acceptsSubscriptions()) {
            return redirect()->route('mailclub.index')->withErrors(['subscription' => 'Las suscripciones al Mail Club no están abiertas ahora mismo.']);
        }

        // Bloqueo por usuario: dos pestañas o un doble clic no pueden abrir dos altas a la vez.
        $lock = Cache::lock('mailclub-subscribe:'.$user->getKey(), 30);

        if (! $lock->get()) {
            return back()->withErrors(['subscription' => 'Ya hay un alta en curso. Espera unos segundos.']);
        }

        try {
            if ($live = $user->liveMailClubSubscription()) {
                return $this->redirectForExistingSubscription($live);
            }

            if (! $user->defaultShippingAddress()) {
                return redirect()->route('account.mailclub.address')->with('status', 'Añade tu dirección de envío antes de suscribirte.');
            }

            $request->validate([
                'accept_terms' => ['accepted'],
            ], [
                'accept_terms.accepted' => 'Debes aceptar las condiciones de envío y de compra para suscribirte.',
            ]);

            $this->recordTermsAcceptance($request);

            return Redirect::away($this->gateway->checkoutUrl($user));
        } catch (AlreadySubscribedException $exception) {
            return redirect()->route('account.mailclub')
                ->with('status', 'Stripe ya tiene una suscripción activa para tu cuenta. Puede tardar unos minutos en aparecer aquí; no hace falta suscribirte otra vez.');
        } catch (CommerceConfigurationException $exception) {
            report($exception);

            return back()->withErrors(['subscription' => 'La suscripción no está disponible temporalmente por un problema de configuración. Ya hemos sido avisados.']);
        } catch (RuntimeException|ApiErrorException $exception) {
            report($exception);

            return back()->withErrors(['subscription' => 'No se pudo iniciar la suscripción. Inténtalo de nuevo en unos minutos.']);
        } finally {
            $lock->release();
        }
    }

    private function redirectForExistingSubscription(Subscription $subscription): RedirectResponse
    {
        $redirect = redirect()->route('account.mailclub');

        return match (true) {
            $subscription->onGracePeriod() => $redirect->with('status', 'Tu suscripción está programada para cancelarse el '.$subscription->ends_at->format('d/m/Y').'. No necesitas suscribirte otra vez: puedes reactivarla desde aquí.'),
            $subscription->valid() => $redirect->with('status', 'Ya tienes una suscripción al Mail Club.'),
            default => $redirect->withErrors(['subscription' => 'Ya tienes una suscripción con un pago pendiente. Actualiza tu método de pago desde el portal de facturación en lugar de crear otra.']),
        };
    }

    /** Guarda la aceptación de las condiciones con la versión publicada de cada documento. */
    private function recordTermsAcceptance(Request $request): void
    {
        $documents = LegalDocument::query()
            ->whereIn('slug', MailClubConsent::REQUIRED_DOCUMENTS)
            ->get()
            ->mapWithKeys(fn (LegalDocument $document) => [$document->slug => $document->published_at?->toIso8601String()])
            ->all();

        MailClubConsent::query()->create([
            'user_id' => $request->user()->getKey(),
            'accepted_at' => now(),
            'ip_address' => $request->ip(),
            'documents' => $documents,
        ]);
    }

    public function portal(Request $request): RedirectResponse
    {
        try {
            $url = $this->gateway->portalUrl($request->user());
        } catch (RuntimeException|ApiErrorException $exception) {
            report($exception);

            return back()->withErrors(['subscription' => 'No se pudo abrir el portal de facturación.']);
        }

        abort_unless(str_starts_with($url, 'https://billing.stripe.com/'), 502);

        return Redirect::away($url);
    }

    public function resume(Request $request): RedirectResponse
    {
        $subscription = $request->user()->mailClubSubscription();

        if (! $subscription?->onGracePeriod()) {
            throw ValidationException::withMessages(['subscription' => 'Esta suscripción no se puede reactivar.']);
        }

        try {
            $this->gateway->resume($subscription);
        } catch (ApiErrorException|RuntimeException $exception) {
            report($exception);

            return back()->withErrors(['subscription' => 'Stripe no pudo reactivar la suscripción.']);
        }

        return back()->with('status', 'Tu suscripción se ha reactivado.');
    }

    public function address(Request $request): View
    {
        return view('users.mail-club.address', ['address' => $request->user()->defaultShippingAddress()]);
    }

    public function updateAddress(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'recipient' => ['required', 'string', 'max:255'],
            'line_1' => ['required', 'string', 'max:255'],
            'line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'region_code' => ['required', 'string', 'max:32'],
            'postal_code' => ['required', 'string', 'max:20'],
            'country_code' => ['required', 'string', 'size:2'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\\-\\s.]*$/'],
        ]);
        $data['country_code'] = strtoupper($data['country_code']);
        $user = $request->user();
        $address = $user->defaultShippingAddress() ?? $user->addresses()->make(['type' => 'shipping']);

        $user->addresses()->where('type', 'shipping')->whereKeyNot($address->getKey() ?? 0)->update(['is_default' => false]);
        $address->fill($data + ['is_default' => true])->save();

        return redirect()->route('account.mailclub')->with('status', 'Dirección de envío guardada. Las ediciones ya preparadas conservan la dirección con la que se prepararon.');
    }

    public function editions(Request $request): View
    {
        $shipments = $request->user()->mailClubShipments()->with('edition.digitalContents')->latest('id')->get();

        return view('users.mail-club.editions', [
            'shipments' => $shipments,
            'contentsFor' => fn (MailClubEdition $edition) => $edition->digitalContents()->published()->get()
                ->filter(fn (MailClubDigitalContent $content) => Gate::forUser($request->user())->allows('view', $content)),
        ]);
    }

    public function content(Request $request, MailClubDigitalContent $content): Response
    {
        Gate::authorize('view', $content);

        if ($content->file_path) {
            abort_unless(str_starts_with($content->file_path, 'mail-club/') && ! str_contains($content->file_path, '..'), 404);
            abort_unless(Storage::disk('local')->exists($content->file_path), 404);

            return response()->file(Storage::disk('local')->path($content->file_path), [
                'Cache-Control' => 'private, no-store',
                'Content-Disposition' => 'inline',
            ]);
        }

        abort_unless($content->external_url && str_starts_with($content->external_url, 'https://'), 404);

        return Redirect::away($content->external_url)->withHeaders(['Cache-Control' => 'private, no-store']);
    }
}
