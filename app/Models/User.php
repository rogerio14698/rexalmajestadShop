<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Laravel\Cashier\Billable;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, MustVerifyEmailTrait, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'role',
        'google_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function favorites(): BelongsToMany
    {
        return $this->belongsToMany(Artwork::class, 'favorites')->withTimestamps();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function privacyRequests(): HasMany
    {
        return $this->hasMany(PrivacyRequest::class);
    }

    public function mailClubShipments(): HasMany
    {
        return $this->hasMany(MailClubShipment::class);
    }

    /** Última suscripción al Mail Club; si hay varias, prevalece la que da acceso. */
    public function mailClubSubscription(): ?Subscription
    {
        $all = $this->subscriptions()
            ->where('type', config('mailclub.subscription_type'))
            ->latest('id')
            ->get();

        return $all->first(fn (Subscription $subscription) => $subscription->valid()) ?? $all->first();
    }

    /** Suscripción válida según el estado sincronizado desde Stripe (activa, en prueba o en periodo de gracia). */
    public function hasActiveMailClubSubscription(): bool
    {
        return (bool) $this->mailClubSubscription()?->valid();
    }

    /**
     * Suscripción aún viva en Stripe aunque no sea "válida" para dar acceso (p. ej. past_due o impagada),
     * incluida la que tiene la cancelación programada para el final del periodo (cancel_at_period_end).
     * Impide crear una segunda suscripción que cobraría dos veces.
     */
    public function liveMailClubSubscription(): ?Subscription
    {
        return $this->subscriptions()
            ->where('type', config('mailclub.subscription_type'))
            ->whereNotIn('stripe_status', ['canceled', 'incomplete', 'incomplete_expired'])
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->latest('id')
            ->first();
    }

    public function hasLiveMailClubSubscription(): bool
    {
        return $this->liveMailClubSubscription() !== null;
    }

    public function defaultShippingAddress(): ?Address
    {
        return $this->addresses()->where('type', 'shipping')->orderByDesc('is_default')->latest('id')->first();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->role === 'admin' && $this->hasVerifiedEmail();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
