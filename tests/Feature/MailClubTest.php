<?php

namespace Tests\Feature;

use App\Enums\MailClubEditionStatus;
use App\Enums\MailClubShipmentStatus;
use App\Filament\Resources\MailClubEditions\Pages\CreateMailClubEdition;
use App\Filament\Resources\MailClubEditions\Pages\EditMailClubEdition;
use App\Filament\Resources\MailClubFaqs\Pages\ManageMailClubFaqs;
use App\Filament\Resources\MailClubItems\Pages\ManageMailClubItems;
use App\Filament\Resources\NavigationLinks\Pages\ManageNavigationLinks;
use App\Jobs\SendMailClubShipmentNotice;
use App\Mail\MailClubShipped;
use App\Models\Address;
use App\Models\Category;
use App\Models\MailClubDigitalContent;
use App\Models\MailClubEdition;
use App\Models\MailClubFaq;
use App\Models\MailClubItem;
use App\Models\MailClubPayment;
use App\Models\MailClubSetting;
use App\Models\MailClubShipment;
use App\Models\NavigationLink;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\MailClub\ShipmentService;
use App\Services\MailClub\SubscriptionGateway;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MailClubTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_URL = 'https://admin.rexalmajestad.com/admin';

    // ——— Público y navegación ———

    public function test_public_mail_club_page_is_accessible_and_reflects_commercial_state(): void
    {
        MailClubSetting::current()->update(['name' => 'Club de cartas', 'price_label' => '10 € / mes', 'is_active' => false]);

        $this->get(route('mailclub.index'))
            ->assertOk()
            ->assertSee('Club de cartas')
            ->assertSee('10 € / mes')
            ->assertSee('Las suscripciones están cerradas por ahora.');

        config(['mailclub.stripe_price_id' => 'price_test_123']);
        MailClubSetting::current()->update(['is_active' => true]);

        $this->get(route('mailclub.index'))->assertSee('Inicia sesión para suscribirte');
    }

    public function test_navigation_link_is_independent_from_commercial_state(): void
    {
        $link = NavigationLink::query()->where('key', 'mail-club')->firstOrFail();
        $href = 'href="'.url('/mail-club').'"';

        $link->update(['is_active' => false]);
        $this->get(route('home'))->assertOk()->assertDontSee($href, false);

        $link->update(['is_active' => true]);
        MailClubSetting::current()->update(['is_active' => false]);
        $this->get(route('home'))->assertSee($href, false);
        $this->assertFalse(MailClubSetting::current()->is_active);
    }

    public function test_menu_follows_the_order_set_in_the_admin_module(): void
    {
        NavigationLink::query()->where('key', 'mail-club')->update(['is_active' => true, 'sort_order' => 40]);
        NavigationLink::query()->where('key', 'contact')->update(['sort_order' => 60]);

        $html = $this->get(route('home'))->getContent();
        $this->assertLessThan(strpos($html, route('contact.create')), strpos($html, url('/mail-club')), 'Mail Club (40) debe ir antes que Contacto (60).');

        NavigationLink::query()->where('key', 'contact')->update(['sort_order' => 35]);
        $html = $this->get(route('home'))->getContent();
        $this->assertLessThan(strpos($html, url('/mail-club')), strpos($html, route('contact.create')));
    }

    public function test_built_in_menu_links_can_be_hidden_and_shown_from_the_admin_module(): void
    {
        $this->get(route('home'))->assertSee('Contacto')->assertSee('Carrito');

        NavigationLink::query()->whereIn('key', ['contact', 'footer:contact'])->update(['is_active' => false]);
        NavigationLink::query()->where('key', 'cart')->update(['is_active' => false]);

        $this->get(route('home'))
            ->assertDontSee(route('contact.create'), false)
            ->assertDontSee(route('cart.show'), false)
            ->assertSee(route('shop.index'), false);

        NavigationLink::query()->where('key', 'contact')->update(['is_active' => true]);
        $this->get(route('home'))->assertSee(route('contact.create'), false);
    }

    public function test_built_in_links_cannot_be_deleted_from_the_panel(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        $builtIn = NavigationLink::query()->where('key', 'shop')->firstOrFail();

        Livewire::test(ManageNavigationLinks::class)
            ->assertActionHidden(TestAction::make('delete')->table($builtIn));
    }

    public function test_menu_categories_and_logout_can_be_hidden_from_the_admin_module(): void
    {
        $parent = Category::query()->create(['name' => 'Gráfica Test', 'slug' => 'grafica-test', 'position' => 1]);
        $child = Category::query()->create(['name' => 'Grabado Test', 'slug' => 'grabado-test', 'parent_id' => $parent->getKey(), 'position' => 1]);
        $user = User::factory()->create();

        $this->assertDatabaseHas('navigation_links', ['key' => 'category:'.$parent->getKey(), 'is_active' => true]);
        $this->assertDatabaseHas('navigation_links', ['key' => 'category:'.$child->getKey()]);
        $this->actingAs($user)->get(route('home'))->assertSee('/obras/grabado-test', false)->assertSee('Cerrar sesión');

        NavigationLink::query()->where('key', 'category:'.$child->getKey())->update(['is_active' => false]);
        NavigationLink::query()->where('key', 'logout')->update(['is_active' => false]);
        $this->actingAs($user)->get(route('home'))->assertDontSee('/obras/grabado-test', false)->assertDontSee('Cerrar sesión');

        NavigationLink::query()->where('key', 'category:'.$parent->getKey())->update(['is_active' => false]);
        $this->get(route('home'))->assertDontSee('Gráfica Test');

        $parent->update(['name' => 'Gráfica Renombrada']);
        $this->assertSame('Gráfica Renombrada', NavigationLink::query()->where('key', 'category:'.$parent->getKey())->value('label'));
        $this->assertFalse((bool) NavigationLink::query()->where('key', 'category:'.$parent->getKey())->value('is_active'), 'Sincronizar no reactiva enlaces ocultos.');

        $child->delete();
        $this->assertDatabaseMissing('navigation_links', ['key' => 'category:'.$child->getKey()]);
    }

    public function test_edition_page_offers_the_subscribe_button_only_when_subscriptions_are_open(): void
    {
        $this->edition('Con botón', 'con-boton', MailClubEditionStatus::Published);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('mailclub.edition', 'con-boton'))->assertSee('Las suscripciones están cerradas por ahora.');

        config(['mailclub.stripe_price_id' => 'price_test_123']);
        MailClubSetting::current()->update(['is_active' => true]);
        $this->actingAs($user)->get(route('mailclub.edition', 'con-boton'))->assertSee(route('mailclub.subscribe'), false);
    }

    public function test_navigation_link_rejects_dangerous_destinations(): void
    {
        $link = new NavigationLink(['url' => 'javascript:alert(1)']);
        $this->assertSame('#', $link->resolvedUrl());
        $this->assertSame('#', (new NavigationLink(['url' => '//evil.test']))->resolvedUrl());
    }

    public function test_archive_distinguishes_states_and_hides_drafts_and_future_editions(): void
    {
        $this->edition('Actual', 'actual', MailClubEditionStatus::Published, ['is_current' => true]);
        $this->edition('Pasada', 'pasada', MailClubEditionStatus::Published, ['period_on' => '2026-01-01']);
        $this->edition('Guardada', 'guardada', MailClubEditionStatus::Archived);
        $this->edition('Retirada', 'retirada', MailClubEditionStatus::Unavailable);
        $this->edition('Borrador', 'borrador', MailClubEditionStatus::Draft);
        $this->edition('Futura', 'futura', MailClubEditionStatus::Published, ['published_at' => now()->addWeek()]);

        $this->get(route('mailclub.archive'))
            ->assertOk()
            ->assertSee('Edición actual')->assertSee('Actual')
            ->assertSee('Pasada')->assertSee('Guardada')->assertSee('Retirada')
            ->assertDontSee('Borrador')->assertDontSee('Futura');

        $this->get(route('mailclub.edition', 'pasada'))->assertOk()->assertSee('Pasada');
        $this->get(route('mailclub.edition', 'borrador'))->assertNotFound();
        $this->get(route('mailclub.edition', 'futura'))->assertNotFound();
        $this->get(route('sitemap'))->assertSee('/mail-club/ediciones/pasada', false)->assertDontSee('/borrador', false);
    }

    public function test_only_one_edition_can_be_current_and_only_when_published(): void
    {
        $first = $this->edition('Primera', 'primera', MailClubEditionStatus::Published, ['is_current' => true]);
        $second = $this->edition('Segunda', 'segunda', MailClubEditionStatus::Published, ['is_current' => true]);
        $draft = $this->edition('Borrador', 'borrador', MailClubEditionStatus::Draft, ['is_current' => true]);

        $this->assertFalse($first->fresh()->is_current);
        $this->assertTrue($second->fresh()->is_current);
        $this->assertFalse($draft->fresh()->is_current);
        $this->assertSame(1, MailClubEdition::query()->where('is_current', true)->count());
    }

    // ——— Administración ———

    public function test_admin_can_create_and_publish_an_edition_and_customers_cannot_use_the_panel(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($customer)->get(self::ADMIN_URL.'/mail-club-editions')->assertForbidden();
        $this->actingAs($customer)->get(self::ADMIN_URL.'/mail-club-shipments')->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin']);
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);

        Livewire::test(CreateMailClubEdition::class)
            ->fillForm([
                'title' => 'Edición de enero',
                'slug' => 'edicion-de-enero',
                'period_on' => '2027-01-10',
                'status' => 'published',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $edition = MailClubEdition::query()->where('slug', 'edicion-de-enero')->firstOrFail();
        $this->assertNotNull($edition->published_at);
        // Publicada hace un minuto: evita la comparación de texto en SQLite con la misma marca de segundo.
        $edition->update(['published_at' => now()->subMinute()]);
        $this->get('https://rexalmajestad.com/mail-club/ediciones/edicion-de-enero')->assertOk()->assertSee('Edición de enero');

        foreach (['mail-club-settings', 'mail-club-editions', 'mail-club-items', 'mail-club-faqs', 'mail-club-subscribers', 'mail-club-shipments', 'navigation-links'] as $page) {
            $this->get(self::ADMIN_URL.'/'.$page)->assertOk();
        }
    }

    public function test_mail_club_edition_images_use_same_origin_previews_in_the_admin_panel(): void
    {
        Storage::fake('public', ['url' => 'https://shop.example.test/storage']);
        Storage::disk('public')->put('mail-club/editions/cover.jpg', UploadedFile::fake()->image('cover.jpg')->get());
        Storage::disk('public')->put('mail-club/editions/gallery.jpg', UploadedFile::fake()->image('gallery.jpg')->get());

        $edition = $this->edition('Con imágenes', 'con-imagenes', MailClubEditionStatus::Published, [
            'cover_image' => 'mail-club/editions/cover.jpg',
            'gallery' => ['mail-club/editions/gallery.jpg'],
        ]);

        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $page = Livewire::test(EditMailClubEdition::class, ['record' => $edition->getKey()]);
        $fields = $page->instance()->getSchema('form')->getFlatFields();

        $this->assertSame('/storage/mail-club/editions/cover.jpg', array_values($fields['cover_image']->getUploadedFiles())[0]['url']);
        $this->assertSame('/storage/mail-club/editions/gallery.jpg', array_values($fields['gallery']->getUploadedFiles())[0]['url']);
    }

    public function test_deleting_a_navigation_link_requires_explicit_confirmation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        $link = NavigationLink::query()->where('key', 'mail-club')->firstOrFail();

        Livewire::test(ManageNavigationLinks::class)
            ->assertActionExists(TestAction::make('delete')->table($link), function ($action) {
                return $action->isConfirmationRequired()
                    && str_contains((string) $action->getModalDescription(), 'definitivamente')
                    && $action->getModalSubmitActionLabel() === 'Sí, eliminar definitivamente';
            });

        $this->assertDatabaseHas('navigation_links', ['key' => 'mail-club']);
    }

    public function test_only_admins_can_see_subscriber_profile_phones_in_the_list(): void
    {
        [$customer] = $this->subscriber('con-telefono@example.test', 'sub_with_phone');
        $customer->update(['phone' => '+34 600 123 456']);
        $this->subscriber('sin-telefono@example.test', 'sub_without_phone');
        $url = self::ADMIN_URL.'/mail-club-subscribers';

        $this->actingAs($customer)->get($url)->assertForbidden()->assertDontSee('+34 600 123 456');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('Teléfono')
            ->assertSee('+34 600 123 456')
            ->assertSee('Sin teléfono');
    }

    // ——— Área privada ———

    public function test_account_area_requires_authentication_and_verification(): void
    {
        $this->get(route('account.mailclub'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->get(route('account.mailclub'))->assertRedirect();
        $this->actingAs(User::factory()->create())->get(route('account.mailclub'))->assertOk()->assertSee('Todavía no tienes una suscripción');
    }

    public function test_user_only_sees_their_own_subscription_and_editions(): void
    {
        [$alice, $aliceSub] = $this->subscriber('alice@example.test', 'sub_alice');
        [$bob] = $this->subscriber('bob@example.test', 'sub_bob');
        $edition = $this->edition('Mes secreto', 'mes-secreto', MailClubEditionStatus::Published);
        MailClubShipment::query()->create(['user_id' => $alice->getKey(), 'edition_id' => $edition->getKey(), 'subscription_id' => $aliceSub->getKey(), 'status' => 'pending']);

        $this->actingAs($alice)->get(route('account.mailclub.editions'))->assertOk()->assertSee('Mes secreto');
        $this->actingAs($bob)->get(route('account.mailclub.editions'))->assertOk()->assertDontSee('Mes secreto');
        $this->actingAs($bob)->get(route('account.mailclub'))->assertOk()->assertDontSee('alice@example.test');
    }

    public function test_exclusive_content_is_authorised_in_the_backend(): void
    {
        [$subscriber] = $this->subscriber('sub@example.test', 'sub_ok');
        $outsider = User::factory()->create();
        $edition = $this->edition('Con extras', 'con-extras', MailClubEditionStatus::Published);
        $content = $edition->digitalContents()->create([
            'title' => 'Vídeo privado', 'type' => 'link', 'external_url' => 'https://example.test/secret-video',
            'access' => 'subscribers', 'status' => 'published',
        ]);
        $draft = $edition->digitalContents()->create([
            'title' => 'Borrador', 'type' => 'link', 'external_url' => 'https://example.test/draft', 'status' => 'draft',
        ]);
        $recipientsOnly = $edition->digitalContents()->create([
            'title' => 'Solo destinatarios', 'type' => 'link', 'external_url' => 'https://example.test/recipients',
            'access' => MailClubDigitalContent::ACCESS_RECIPIENTS, 'status' => 'published',
        ]);

        $this->get(route('account.mailclub.content', $content))->assertRedirect(route('login'));
        $this->actingAs($outsider)->get(route('account.mailclub.content', $content))->assertForbidden();
        $this->actingAs($subscriber)->get(route('account.mailclub.content', $content))->assertRedirect('https://example.test/secret-video');
        $this->actingAs($subscriber)->get(route('account.mailclub.content', $draft))->assertForbidden();
        $this->actingAs($subscriber)->get(route('account.mailclub.content', $recipientsOnly))->assertForbidden();

        MailClubShipment::query()->create([
            'user_id' => $subscriber->getKey(), 'edition_id' => $edition->getKey(),
            'subscription_id' => $subscriber->mailClubSubscription()->getKey(), 'status' => 'pending',
        ]);
        $this->actingAs($subscriber)->get(route('account.mailclub.content', $recipientsOnly))->assertRedirect('https://example.test/recipients');
        $this->actingAs($subscriber)->get(route('account.mailclub.editions'))->assertDontSee('https://example.test/secret-video', false);
    }

    public function test_private_files_are_served_only_to_authorised_users(): void
    {
        \Storage::fake('local');
        \Storage::disk('local')->put('mail-club/carta.pdf', 'contenido');
        [$subscriber] = $this->subscriber('file@example.test', 'sub_file');
        $edition = $this->edition('Archivos', 'archivos', MailClubEditionStatus::Published);
        $file = $edition->digitalContents()->create(['title' => 'Carta', 'type' => 'document', 'file_path' => 'mail-club/carta.pdf', 'status' => 'published']);
        $escape = $edition->digitalContents()->create(['title' => 'Intento', 'type' => 'document', 'file_path' => 'mail-club/../../.env', 'status' => 'published']);

        $this->actingAs(User::factory()->create())->get(route('account.mailclub.content', $file))->assertForbidden();
        $this->actingAs($subscriber)->get(route('account.mailclub.content', $file))->assertOk();
        $this->actingAs($subscriber)->get(route('account.mailclub.content', $escape))->assertNotFound();
    }

    public function test_address_updates_only_affect_the_owner_and_keep_shipment_snapshots(): void
    {
        [$alice, $aliceSub] = $this->subscriber('alice2@example.test', 'sub_a2');
        [$bob] = $this->subscriber('bob2@example.test', 'sub_b2');
        $edition = $this->edition('Historia', 'historia', MailClubEditionStatus::Published);
        app(ShipmentService::class)->generateForEdition($edition, null);
        $payload = [
            'recipient' => 'Alice Nueva', 'line_1' => 'Calle Nueva 2', 'city' => 'Sevilla', 'region_code' => 'SE',
            'postal_code' => '41001', 'country_code' => 'es', 'phone' => '+34 600 000 000',
        ];

        $this->actingAs($alice)->put(route('account.mailclub.address.update'), $payload)->assertRedirect(route('account.mailclub'));
        $this->actingAs($alice)->put(route('account.mailclub.address.update'), ['recipient' => ''] + $payload)->assertSessionHasErrors('recipient');
        $this->actingAs($alice)->put(route('account.mailclub.address.update'), ['phone' => '<script>'] + $payload)->assertSessionHasErrors('phone');

        $this->assertSame('Sevilla', $alice->defaultShippingAddress()->city);
        $this->assertSame('ES', $alice->defaultShippingAddress()->country_code);
        $this->assertSame('Madrid', $bob->defaultShippingAddress()->city);
        $this->assertSame('Madrid', $aliceSub->shipments()->firstOrFail()->address_snapshot['city']);
    }

    // ——— Checkout simulado ———

    public function test_subscribe_checkout_uses_stripe_through_the_gateway_without_real_calls(): void
    {
        $user = User::factory()->create();
        MailClubSetting::current()->update(['is_active' => true]);
        // El mock se registra antes de la primera petición: el router cachea el controlador entre peticiones.
        $gateway = $this->mock(SubscriptionGateway::class);
        $gateway->shouldReceive('checkoutUrl')->once()
            ->with(\Mockery::on(fn ($arg) => $arg->is($user)))
            ->andReturn('https://checkout.stripe.com/c/pay/cs_test_sub');

        $this->post(route('mailclub.subscribe'))->assertRedirect(route('login'));

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertSessionHasErrors('subscription');

        config(['mailclub.stripe_price_id' => 'price_test_123']);
        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertRedirect(route('account.mailclub.address'));

        Address::query()->create($this->address($user));

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_sub');
        $this->assertFalse($user->hasActiveMailClubSubscription(), 'Volver del checkout no concede la suscripción.');
    }

    public function test_the_real_gateway_refuses_to_call_stripe_without_configuration(): void
    {
        $user = User::factory()->create();

        $this->expectException(\RuntimeException::class);
        app(SubscriptionGateway::class)->checkoutUrl($user);
    }

    public function test_price_id_is_only_accepted_from_server_configuration_in_price_format(): void
    {
        config(['mailclub.stripe_price_id' => 'prod_wrong']);
        $this->assertNull(MailClubSetting::priceId());

        config(['mailclub.stripe_price_id' => 'price_abc']);
        MailClubSetting::current()->update(['is_active' => true, 'price_label' => '1 € / mes']);
        $this->assertTrue(MailClubSetting::current()->acceptsSubscriptions());
    }

    public function test_deleting_faqs_and_items_requires_confirmation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        $faq = MailClubFaq::query()->create(['question' => '¿Algo?', 'answer' => 'Sí']);
        $item = MailClubItem::query()->create(['title' => 'Cartas']);

        Livewire::test(ManageMailClubFaqs::class)
            ->assertActionExists(TestAction::make('delete')->table($faq), fn ($action) => $action->isConfirmationRequired());
        Livewire::test(ManageMailClubItems::class)
            ->assertActionExists(TestAction::make('delete')->table($item), fn ($action) => $action->isConfirmationRequired());
    }

    public function test_an_active_subscriber_is_not_sent_to_checkout_again(): void
    {
        [$user] = $this->subscriber('dup@example.test', 'sub_dup');
        config(['mailclub.stripe_price_id' => 'price_test_123']);
        MailClubSetting::current()->update(['is_active' => true]);
        $this->mock(SubscriptionGateway::class)->shouldNotReceive('checkoutUrl');

        $this->actingAs($user)->post(route('mailclub.subscribe'), ['accept_terms' => 1])->assertRedirect(route('account.mailclub'));
    }

    public function test_cancelled_subscription_in_grace_period_can_be_resumed_through_stripe_only(): void
    {
        [$user, $subscription] = $this->subscriber('grace@example.test', 'sub_grace');
        $subscription->update(['ends_at' => now()->addDays(10)]);
        $this->mock(SubscriptionGateway::class)->shouldReceive('resume')->once();

        $this->actingAs($user)->post(route('account.mailclub.resume'))->assertSessionHas('status');

        [$other] = $this->subscriber('active@example.test', 'sub_active');
        $this->actingAs($other)->post(route('account.mailclub.resume'))->assertSessionHasErrors('subscription');
    }

    // ——— Webhooks ———

    public function test_unsigned_subscription_webhooks_are_rejected_and_change_nothing(): void
    {
        config(['cashier.webhook.secret' => 'whsec_test']);
        $user = User::factory()->create(['stripe_id' => 'cus_unsigned']);

        $this->call('POST', route('payments.stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1=bad',
        ], json_encode($this->subscriptionEvent('evt_x', 'cus_unsigned', 'sub_x', 'active')))->assertStatus(400);

        $this->assertNull($user->mailClubSubscription());
    }

    public function test_subscription_lifecycle_is_synchronised_only_from_verified_events(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_life']);
        $end = now()->addDays(20)->timestamp;

        $this->stripeEvent($this->subscriptionEvent('evt_1', 'cus_life', 'sub_life', 'active', ['current_period_end' => $end], created: 1000))->assertOk();
        $subscription = $user->mailClubSubscription();
        $this->assertSame('active', $subscription->stripe_status);
        $this->assertSame('mail-club', $subscription->type);
        $this->assertSame('price_test_123', $subscription->stripe_price);
        $this->assertSame($end, $subscription->current_period_end->timestamp);
        $this->assertTrue($user->hasActiveMailClubSubscription());

        // Cancelación al final del periodo: sigue activa en periodo de gracia.
        $this->stripeEvent($this->subscriptionEvent('evt_2', 'cus_life', 'sub_life', 'active', ['cancel_at_period_end' => true, 'current_period_end' => $end], created: 2000))->assertOk();
        $subscription = $user->mailClubSubscription()->fresh();
        $this->assertTrue($subscription->onGracePeriod());
        $this->assertSame($end, $subscription->ends_at->timestamp);
        $this->assertTrue($user->hasActiveMailClubSubscription());

        // Un evento anterior llegando tarde no pisa el estado más reciente.
        $this->stripeEvent($this->subscriptionEvent('evt_old', 'cus_life', 'sub_life', 'active', ['current_period_end' => $end], created: 1500))->assertOk();
        $this->assertTrue($user->mailClubSubscription()->fresh()->onGracePeriod());

        // Reactivación.
        $this->stripeEvent($this->subscriptionEvent('evt_3', 'cus_life', 'sub_life', 'active', ['current_period_end' => $end], created: 3000))->assertOk();
        $this->assertNull($user->mailClubSubscription()->fresh()->ends_at);

        // Fallo de renovación.
        $this->stripeEvent($this->subscriptionEvent('evt_4', 'cus_life', 'sub_life', 'past_due', created: 4000))->assertOk();
        $this->assertFalse($user->hasActiveMailClubSubscription());
        $this->assertSame('Pago pendiente', $user->mailClubSubscription()->fresh()->statusLabel());

        // Eliminación definitiva.
        $this->stripeEvent($this->subscriptionEvent('evt_5', 'cus_life', 'sub_life', 'canceled', ['ended_at' => now()->subMinute()->timestamp], created: 5000, type: 'customer.subscription.deleted'))->assertOk();
        $this->assertFalse($user->hasActiveMailClubSubscription());
        $this->assertSame('canceled', $user->mailClubSubscription()->fresh()->stripe_status);
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_duplicate_stripe_events_are_processed_once(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_dup']);
        $event = $this->subscriptionEvent('evt_dup', 'cus_dup', 'sub_dup', 'active', created: 1000);

        $this->stripeEvent($event)->assertOk();
        // Mismo evento, pero la suscripción se cambia a mano: el duplicado no debe volver a procesarse.
        Subscription::query()->update(['stripe_status' => 'past_due']);
        $this->stripeEvent($event)->assertOk();

        $this->assertSame('past_due', $user->mailClubSubscription()->stripe_status);
        $this->assertSame(1, WebhookEvent::query()->where('event_id', 'evt_dup')->count());
        $this->assertNotNull(WebhookEvent::query()->where('event_id', 'evt_dup')->first()->processed_at);
    }

    public function test_events_for_other_subscription_types_or_unknown_customers_are_ignored(): void
    {
        User::factory()->create(['stripe_id' => 'cus_known']);

        $this->stripeEvent($this->subscriptionEvent('evt_unknown', 'cus_nobody', 'sub_1', 'active'))->assertOk();
        $this->stripeEvent($this->subscriptionEvent('evt_other', 'cus_known', 'sub_2', 'active', ['metadata' => ['type' => 'otra-cosa']]))->assertOk();

        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_invoice_events_record_payments_and_a_late_failure_never_downgrades_a_paid_invoice(): void
    {
        $user = User::factory()->create(['stripe_id' => 'cus_inv']);
        $invoice = fn (string $status, array $extra = []) => $extra + [
            'id' => 'in_1', 'customer' => 'cus_inv', 'subscription' => 'sub_inv', 'currency' => 'eur',
            'amount_paid' => 1000, 'amount_due' => 1000, 'attempt_count' => 1, 'hosted_invoice_url' => 'https://invoice.stripe.com/i/test',
            'status_transitions' => ['paid_at' => 1700000000],
        ];

        $this->stripeEvent($this->event('evt_f', 'invoice.payment_failed', $invoice('failed')))->assertOk();
        $this->assertSame('failed', MailClubPayment::query()->firstOrFail()->status);

        $this->stripeEvent($this->event('evt_p', 'invoice.paid', $invoice('paid')))->assertOk();
        $payment = MailClubPayment::query()->firstOrFail();
        $this->assertSame('paid', $payment->status);
        $this->assertSame(1000, $payment->amount_cents);
        $this->assertSame($user->getKey(), $payment->user_id);

        $this->stripeEvent($this->event('evt_f2', 'invoice.payment_failed', $invoice('failed')))->assertOk();
        $this->assertSame('paid', MailClubPayment::query()->firstOrFail()->status);
        $this->assertSame(1, MailClubPayment::query()->count());

        $this->stripeEvent($this->event('evt_other', 'invoice.paid', ['id' => 'in_loose', 'customer' => 'cus_inv']))->assertOk();
        $this->assertSame(1, MailClubPayment::query()->count(), 'Las facturas sin suscripción se ignoran.');
    }

    public function test_subscription_checkout_session_completion_is_acknowledged_without_touching_orders(): void
    {
        $this->stripeEvent($this->event('evt_cs', 'checkout.session.completed', [
            'id' => 'cs_test_sub', 'mode' => 'subscription', 'payment_status' => 'paid', 'metadata' => [],
        ]))->assertOk()->assertJson(['received' => true]);
    }

    // ——— Envíos ———

    public function test_shipments_are_generated_for_review_without_duplicates_and_follow_a_controlled_flow(): void
    {
        [$alice, $aliceSub] = $this->subscriber('s1@example.test', 'sub_s1');
        [, $pastDue] = $this->subscriber('s2@example.test', 'sub_s2', 'past_due');
        [, $cancelled] = $this->subscriber('s3@example.test', 'sub_s3', 'canceled');
        $edition = $this->edition('Mayo', 'mayo', MailClubEditionStatus::Published);
        $service = app(ShipmentService::class);

        $this->assertSame(1, $service->generateForEdition($edition, null));
        $this->assertSame(0, $service->generateForEdition($edition, null), 'No se duplican envíos de la misma edición y suscripción.');

        $shipment = MailClubShipment::query()->firstOrFail();
        $this->assertSame(MailClubShipmentStatus::Pending, $shipment->status);
        $this->assertNull($shipment->shipped_at);
        $this->assertSame($aliceSub->getKey(), $shipment->subscription_id);

        $admin = User::factory()->create(['role' => 'admin']);

        try {
            $service->transition($shipment, MailClubShipmentStatus::Shipped, $admin);
            $this->fail('No se puede enviar sin preparar.');
        } catch (ValidationException) {
        }

        $service->transition($shipment, MailClubShipmentStatus::Prepared, $admin);
        $service->transition($shipment, MailClubShipmentStatus::Shipped, $admin, ['carrier' => 'Correos', 'tracking_number' => 'ABC123']);
        $service->transition($shipment, MailClubShipmentStatus::Delivered, $admin);

        $shipment->refresh();
        $this->assertSame(MailClubShipmentStatus::Delivered, $shipment->status);
        $this->assertSame('ABC123', $shipment->tracking_number);
        $this->assertNotNull($shipment->shipped_at);
        $this->assertSame(['pending', 'prepared', 'shipped', 'delivered'], $shipment->events->pluck('to_status')->all());

        $this->actingAs($alice)->get(route('account.mailclub.editions'))->assertSee('Entregado')->assertSee('ABC123');
    }

    public function test_a_shipment_cannot_be_prepared_without_an_address(): void
    {
        [$user, $subscription] = $this->subscriber('noaddr@example.test', 'sub_na');
        Address::query()->where('user_id', $user->getKey())->delete();
        $edition = $this->edition('Junio', 'junio', MailClubEditionStatus::Published);
        app(ShipmentService::class)->generateForEdition($edition, null);

        $this->expectException(ValidationException::class);
        app(ShipmentService::class)->transition($subscription->shipments()->firstOrFail(), MailClubShipmentStatus::Prepared, null);
    }

    public function test_shipments_use_the_last_paid_order_address_when_the_address_book_is_empty(): void
    {
        [$user, $subscription] = $this->subscriber('orderaddr@example.test', 'sub_oa');
        Address::query()->where('user_id', $user->getKey())->delete();
        \App\Models\Order::query()->create([
            'user_id' => $user->getKey(),
            'number' => 'RMA-TEST-0099',
            'email' => $user->email,
            'status' => \App\Enums\OrderStatus::Paid,
            'currency' => 'EUR',
            'subtotal_cents' => 1000,
            'shipping_cents' => 0,
            'tax_cents' => 0,
            'total_cents' => 1000,
            'shipping_address_snapshot' => ['recipient' => 'Cliente Tienda', 'line_1' => 'Calle Mayor 1', 'city' => 'Madrid', 'region_code' => 'M', 'postal_code' => '28001', 'country_code' => 'ES', 'tax_id' => 'X'],
            'billing_address_snapshot' => ['recipient' => 'Cliente Tienda'],
        ]);
        $edition = $this->edition('Agosto', 'agosto', MailClubEditionStatus::Published);

        app(ShipmentService::class)->generateForEdition($edition, null);

        $snapshot = $subscription->shipments()->firstOrFail()->address_snapshot;
        $this->assertSame('Calle Mayor 1', $snapshot['line_1']);
        $this->assertArrayNotHasKey('tax_id', $snapshot);
    }

    public function test_deleting_an_edition_with_shipments_is_blocked_at_database_level(): void
    {
        [, $subscription] = $this->subscriber('fk@example.test', 'sub_fk');
        $edition = $this->edition('Julio', 'julio', MailClubEditionStatus::Published);
        app(ShipmentService::class)->generateForEdition($edition, null);
        $this->assertSame(1, $subscription->shipments()->count());

        $this->expectException(QueryException::class);
        $edition->delete();
    }

    public function test_marking_a_shipment_queues_a_delayed_notice_and_unmarking_cancels_it_before_it_is_sent(): void
    {
        Bus::fake([SendMailClubShipmentNotice::class]);
        [, $subscription] = $this->subscriber('mark@example.test', 'sub_mark');
        $edition = $this->edition('Diciembre', 'diciembre', MailClubEditionStatus::Published);
        $service = app(ShipmentService::class);
        $admin = User::factory()->create(['role' => 'admin']);

        $shipment = $service->setShipmentMark($subscription, $edition, $admin, true);
        $this->assertNotNull($shipment->fresh()->shipment_marked_at);
        Bus::assertDispatched(SendMailClubShipmentNotice::class, fn ($job) => $job->shipmentId === $shipment->getKey());

        $service->setShipmentMark($subscription, $edition, $admin, false);
        $this->assertNull($shipment->fresh()->shipment_marked_at, 'Desmarcar retira la marca antes del aviso.');
    }

    public function test_notice_job_sends_only_when_the_mark_is_still_current_and_is_not_sent_twice(): void
    {
        Mail::fake();
        Bus::fake();
        [$user, $subscription] = $this->subscriber('notice@example.test', 'sub_notice');
        $edition = $this->edition('Enero', 'enero', MailClubEditionStatus::Published);
        $service = app(ShipmentService::class);
        $shipment = $service->setShipmentMark($subscription, $edition, null, true);
        $markedAt = $shipment->fresh()->shipment_marked_at->getTimestamp();

        (new SendMailClubShipmentNotice($shipment->getKey(), $markedAt - 60))->handle($service);
        Mail::assertNothingSent();

        (new SendMailClubShipmentNotice($shipment->getKey(), $markedAt))->handle($service);
        (new SendMailClubShipmentNotice($shipment->getKey(), $markedAt))->handle($service);
        Mail::assertSentCount(1);
        Mail::assertSent(MailClubShipped::class, fn ($mail) => $mail->hasTo($user->email));
        $this->assertSame(MailClubShipmentStatus::Shipped, $shipment->fresh()->status);
    }

    public function test_the_shipping_notice_job_is_rate_limited_to_five_per_minute(): void
    {
        $limit = RateLimiter::limiter('mailclub-shipping');
        $this->assertNotNull($limit);
        $this->assertSame(5, $limit(new \stdClass)->maxAttempts);
    }

    public function test_cutoff_switches_edition_at_midnight_madrid_time(): void
    {
        $settings = MailClubSetting::current();
        $settings->update(['cutoff_day' => 15]);

        // 14 dic 23:59 Madrid (22:59 UTC): aún es la edición de diciembre.
        $this->assertSame('2026-12-01', $settings->targetPeriod(CarbonImmutable::parse('2026-12-14 22:59:00', 'UTC'))->toDateString());
        // 15 dic 00:00 Madrid (23:00 UTC): ya es la de enero.
        $this->assertSame('2027-01-01', $settings->targetPeriod(CarbonImmutable::parse('2026-12-14 23:00:00', 'UTC'))->toDateString());
    }

    public function test_shipments_skip_editions_that_the_subscription_is_not_entitled_to(): void
    {
        [, $subscription] = $this->subscriber('period@example.test', 'sub_period');
        $subscription->update(['mailclub_period' => '2027-01-01']);
        $december = $this->edition('Diciembre', 'dic-period', MailClubEditionStatus::Published, ['period_on' => '2026-12-01']);
        $january = $this->edition('Enero', 'ene-period', MailClubEditionStatus::Published, ['period_on' => '2027-01-01']);
        $service = app(ShipmentService::class);

        $this->assertSame(0, $service->eligibleSubscriptions($december)->count());
        $this->assertSame(1, $service->eligibleSubscriptions($january)->count());
    }

    // ——— Helpers ———

    /**
     * @return array{0: User, 1: Subscription}
     */
    private function subscriber(string $email, string $stripeSubscriptionId, string $status = 'active'): array
    {
        $user = User::factory()->create(['email' => $email, 'stripe_id' => 'cus_'.$stripeSubscriptionId]);
        Address::query()->create($this->address($user));
        $subscription = Subscription::query()->create([
            'user_id' => $user->getKey(), 'type' => 'mail-club', 'stripe_id' => $stripeSubscriptionId,
            'stripe_status' => $status, 'stripe_price' => 'price_test_123',
        ]);
        // Sin periodo, la suscripción da derecho a cualquier edición (igual que las anteriores al cambio de corte).
        $subscription->update(['mailclub_period' => null]);

        return [$user, $subscription];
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
     * @param  array<string, mixed>  $attributes
     */
    private function edition(string $title, string $slug, MailClubEditionStatus $status, array $attributes = []): MailClubEdition
    {
        return MailClubEdition::query()->create($attributes + [
            'title' => $title, 'slug' => $slug, 'period_on' => '2026-12-01', 'status' => $status,
            'published_at' => $status === MailClubEditionStatus::Draft ? null : now()->subDay(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function subscriptionEvent(string $id, string $customer, string $subscriptionId, string $status, array $overrides = [], int $created = 1000, string $type = 'customer.subscription.updated'): array
    {
        $object = $overrides + [
            'id' => $subscriptionId, 'object' => 'subscription', 'customer' => $customer, 'status' => $status,
            'metadata' => ['type' => 'mail-club', 'name' => 'mail-club'],
            'cancel_at_period_end' => false,
            'items' => ['object' => 'list', 'data' => [[
                'id' => 'si_'.$subscriptionId, 'quantity' => 1,
                'price' => ['id' => 'price_test_123', 'product' => 'prod_test'],
            ]]],
        ];

        return $this->event($id, $type, $object, $created);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    private function event(string $id, string $type, array $object, int $created = 1000): array
    {
        return [
            'id' => $id, 'object' => 'event', 'api_version' => '2025-03-31.basil', 'created' => 1_800_000_000 + $created,
            'data' => ['object' => $object], 'livemode' => false, 'pending_webhooks' => 1, 'type' => $type,
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function stripeEvent(array $event): TestResponse
    {
        config(['cashier.webhook.secret' => 'whsec_test']);
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

        return $this->call('POST', route('payments.stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }
}
