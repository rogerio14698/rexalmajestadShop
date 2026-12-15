<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\MailClubSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\MailClub\SubscriptionGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeStripeClient;
use Tests\TestCase;

class MailClubSubscriptionGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mailclub.stripe_price_id' => 'price_fake', 'cashier.secret' => 'sk_test_fake', 'cashier.webhook.secret' => 'whsec_test']);
        MailClubSetting::current()->update(['is_active' => true]);
    }

    public function test_a_scheduled_cancellation_from_the_portal_blocks_a_second_subscription_and_offers_resuming(): void
    {
        $user = $this->customer('cus_sched');
        $this->webhook('evt_c1', 'customer.subscription.created', $this->stripeSubscription('sub_sched', 'cus_sched'), 1000);
        $end = now()->addDays(20)->timestamp;
        // Lo que envía Stripe al programar la cancelación desde el portal.
        $this->webhook('evt_c2', 'customer.subscription.updated', $this->stripeSubscription('sub_sched', 'cus_sched', [
            'cancel_at_period_end' => true, 'cancel_at' => $end, 'canceled_at' => time(),
        ]), 2000);
        $subscription = Subscription::query()->where('stripe_id', 'sub_sched')->firstOrFail();
        $this->assertTrue($subscription->onGracePeriod());
        $this->mock(SubscriptionGateway::class)->shouldNotReceive('checkoutUrl');

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])
            ->assertRedirect(route('account.mailclub'))
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'programada para cancelarse'));

        $this->actingAs($user)->get(route('mailclub.index'))
            ->assertSee('Reanudar o gestionar mi suscripción')
            ->assertDontSee(route('mailclub.subscribe'), false);
        $this->actingAs($user)->get(route('account.mailclub'))->assertSee('Reactivar suscripción');
        $this->assertSame(1, Subscription::query()->where('user_id', $user->getKey())->count());
    }

    public function test_after_resuming_the_subscription_is_still_blocked_and_after_it_ends_a_new_one_is_allowed(): void
    {
        $user = $this->customer('cus_life');
        $this->webhook('evt_l1', 'customer.subscription.created', $this->stripeSubscription('sub_life', 'cus_life'), 1000);
        $gateway = $this->mock(SubscriptionGateway::class);
        $gateway->shouldReceive('checkoutUrl')->once()->andReturn('https://checkout.stripe.com/c/pay/cs_test_new');

        // Reanudada: sin cancelación programada.
        $this->webhook('evt_l2', 'customer.subscription.updated', $this->stripeSubscription('sub_life', 'cus_life', ['cancel_at_period_end' => false]), 2000);
        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertRedirect(route('account.mailclub'));

        // Terminada definitivamente: ahora sí puede suscribirse de nuevo.
        $this->webhook('evt_l3', 'customer.subscription.deleted', $this->stripeSubscription('sub_life', 'cus_life', ['status' => 'canceled', 'ended_at' => now()->subMinute()->timestamp]), 3000);
        $this->assertFalse($user->fresh()->hasLiveMailClubSubscription());
        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_new');
    }

    public function test_an_expired_period_allows_a_new_subscription_even_if_the_status_has_not_arrived_yet(): void
    {
        $user = $this->customer('cus_exp');
        Subscription::query()->create([
            'user_id' => $user->getKey(), 'type' => 'mail-club', 'stripe_id' => 'sub_exp', 'stripe_status' => 'active', 'ends_at' => now()->subHour(),
        ]);
        $this->mock(SubscriptionGateway::class)->shouldReceive('checkoutUrl')->once()->andReturn('https://checkout.stripe.com/c/pay/cs_test_again');

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_again');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function liveStatuses(): array
    {
        return ['activa' => ['active'], 'en prueba' => ['trialing'], 'pago pendiente' => ['past_due'], 'impagada' => ['unpaid'], 'pausada' => ['paused']];
    }

    #[DataProvider('liveStatuses')]
    public function test_any_subscription_still_alive_in_stripe_blocks_a_new_checkout(string $status): void
    {
        $user = $this->customer('cus_'.$status);
        Subscription::query()->create(['user_id' => $user->getKey(), 'type' => 'mail-club', 'stripe_id' => 'sub_'.$status, 'stripe_status' => $status]);
        $this->mock(SubscriptionGateway::class)->shouldNotReceive('checkoutUrl');

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertRedirect(route('account.mailclub'));
    }

    public function test_stripe_is_the_source_of_truth_when_the_webhook_has_not_arrived_yet(): void
    {
        $stripe = (new FakeStripeClient)->install($this->app);
        $stripe->liveStatuses = ['canceled', 'active'];
        $user = $this->customer('cus_lag');
        $this->assertFalse($user->hasLiveMailClubSubscription(), 'La BD local todavía no sabe nada.');

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])
            ->assertRedirect(route('account.mailclub'))
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'Stripe ya tiene una suscripción'));

        $this->assertSame([], $stripe->sessionsCreated, 'No se creó ningún Checkout.');
        $this->assertSame(1, $stripe->subscriptionListings);
    }

    public function test_only_ended_subscriptions_in_stripe_do_not_block(): void
    {
        $stripe = (new FakeStripeClient)->install($this->app);
        $stripe->liveStatuses = ['canceled', 'incomplete_expired'];
        $user = $this->customer('cus_old');

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_fake_1');
        $this->assertCount(1, $stripe->sessionsCreated);
    }

    public function test_a_second_attempt_while_a_checkout_is_open_reuses_it_instead_of_creating_another(): void
    {
        $stripe = (new FakeStripeClient)->install($this->app);
        $user = User::factory()->create();
        Address::query()->create($this->address($user));

        $first = $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1]);
        $second = $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1]);

        $first->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_fake_1');
        $second->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_fake_1');
        $this->assertCount(1, $stripe->sessionsCreated);

        // Al llegar la suscripción creada, el Checkout pendiente deja de reutilizarse.
        $this->webhook('evt_reuse', 'customer.subscription.created', $this->stripeSubscription('sub_reuse', $user->fresh()->stripe_id), 1000);
        $this->assertFalse(Cache::has(SubscriptionGateway::pendingCheckoutKey($user)));
    }

    public function test_concurrent_attempts_are_serialised_per_user(): void
    {
        $user = $this->customer('cus_race');
        $this->mock(SubscriptionGateway::class)->shouldNotReceive('checkoutUrl');
        $held = Cache::lock('mailclub-subscribe:'.$user->getKey(), 30);
        $this->assertTrue($held->get());

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])
            ->assertSessionHasErrors('subscription');

        $held->release();
    }

    public function test_a_duplicate_live_subscription_arriving_by_webhook_is_flagged_for_manual_review(): void
    {
        Log::spy();
        $this->customer('cus_dup');
        $this->webhook('evt_d1', 'customer.subscription.created', $this->stripeSubscription('sub_first', 'cus_dup'), 1000);
        $this->webhook('evt_d2', 'customer.subscription.created', $this->stripeSubscription('sub_second', 'cus_dup'), 2000);

        Log::shouldHaveReceived('critical')->once()->withArgs(fn ($message, $context) => str_contains($message, 'duplicada')
            && $context['new_subscription'] === 'sub_second' && $context['existing_subscription'] === 'sub_first');
    }

    public function test_the_subscription_that_grants_access_prevails_when_a_user_has_several(): void
    {
        $user = $this->customer('cus_many');
        Subscription::query()->create(['user_id' => $user->getKey(), 'type' => 'mail-club', 'stripe_id' => 'sub_ok', 'stripe_status' => 'active']);
        Subscription::query()->create(['user_id' => $user->getKey(), 'type' => 'mail-club', 'stripe_id' => 'sub_later_canceled', 'stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);

        $this->assertSame('sub_ok', $user->mailClubSubscription()->stripe_id);
        $this->assertTrue($user->hasActiveMailClubSubscription());
    }

    // ——— Helpers ———

    private function customer(string $stripeId): User
    {
        $user = User::factory()->create(['stripe_id' => $stripeId]);
        Address::query()->create($this->address($user));

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function address(User $user): array
    {
        return [
            'user_id' => $user->getKey(), 'type' => 'shipping', 'recipient' => 'Persona', 'line_1' => 'Calle 1',
            'city' => 'Madrid', 'region_code' => 'MD', 'postal_code' => '28001', 'country_code' => 'ES', 'is_default' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function stripeSubscription(string $id, string $customer, array $overrides = []): array
    {
        return $overrides + [
            'id' => $id, 'object' => 'subscription', 'customer' => $customer, 'status' => 'active',
            'metadata' => ['type' => 'mail-club'], 'cancel_at_period_end' => false,
            'items' => ['object' => 'list', 'data' => [[
                'id' => 'si_'.$id, 'quantity' => 1, 'current_period_end' => now()->addMonth()->timestamp,
                'price' => ['id' => 'price_fake', 'product' => 'prod_fake'],
            ]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function webhook(string $id, string $type, array $object, int $created): void
    {
        $payload = json_encode([
            'id' => $id, 'object' => 'event', 'api_version' => '2025-03-31.basil', 'created' => 1_800_000_000 + $created,
            'data' => ['object' => $object], 'livemode' => false, 'pending_webhooks' => 1, 'type' => $type,
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        $this->call('POST', route('payments.stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload)->assertOk();
    }
}
