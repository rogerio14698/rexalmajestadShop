<?php

namespace Tests\Feature;

use App\Filament\Resources\FooterLinks\FooterLinkResource;
use App\Filament\Resources\FooterLinks\Pages\ManageFooterLinks;
use App\Filament\Resources\NavigationLinks\NavigationLinkResource;
use App\Models\LegalDocument;
use App\Models\MailClubSetting;
use App\Models\NavigationLink;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ContentLinksAndHeroTest extends TestCase
{
    use RefreshDatabase;

    private function footerHtml(): string
    {
        $html = $this->get(route('home'))->getContent();

        return substr($html, strpos($html, '<footer'), strpos($html, '</footer>') - strpos($html, '<footer'));
    }

    public function test_footer_links_are_independent_from_the_menu_and_follow_their_own_order(): void
    {
        $this->assertStringContainsString(route('contact.create'), $this->footerHtml());

        NavigationLink::query()->where('key', 'footer:contact')->update(['is_active' => false]);
        $this->assertStringNotContainsString(route('contact.create'), $this->footerHtml());
        $this->get(route('home'))->assertSee(route('contact.create'), false); // el menú sigue mostrándolo

        NavigationLink::query()->where('key', 'contact')->update(['is_active' => false]);
        NavigationLink::query()->where('key', 'footer:contact')->update(['is_active' => true]);
        $this->assertStringContainsString(route('contact.create'), $this->footerHtml());

        NavigationLink::query()->where('key', 'footer:exhibitions')->update(['sort_order' => 5]);
        $footer = $this->footerHtml();
        $this->assertLessThan(strpos($footer, route('shop.index')), strpos($footer, route('exhibitions.index')));
    }

    public function test_footer_and_menu_lists_are_separate_in_the_admin(): void
    {
        $this->assertSame(0, NavigationLinkResource::getEloquentQuery()->where('placement', 'footer')->count());
        $this->assertSame(0, FooterLinkResource::getEloquentQuery()->where('placement', 'menu')->count());
        $this->assertGreaterThanOrEqual(4, FooterLinkResource::getEloquentQuery()->count());

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('https://admin.rexalmajestad.com/admin/footer-links')->assertOk()->assertSee('Enlaces del pie');
    }

    public function test_published_legal_documents_become_manageable_footer_links(): void
    {
        $document = LegalDocument::query()->create(['slug' => 'privacidad', 'title' => 'Política de privacidad', 'body' => 'Texto']);
        $key = 'footer:legal:'.$document->getKey();

        $this->assertDatabaseHas('navigation_links', ['key' => $key, 'placement' => 'footer', 'is_active' => true]);
        $this->assertStringContainsString(route('legal.page', 'privacidad'), $this->footerHtml());

        NavigationLink::query()->where('key', $key)->update(['is_active' => false]);
        $this->assertStringNotContainsString(route('legal.page', 'privacidad'), $this->footerHtml());

        $document->update(['title' => 'Privacidad y datos']);
        $this->assertSame('Privacidad y datos', NavigationLink::query()->where('key', $key)->value('label'));
        $this->assertFalse((bool) NavigationLink::query()->where('key', $key)->value('is_active'), 'Sincronizar no reactiva enlaces ocultos.');

        $document->delete();
        $this->assertDatabaseMissing('navigation_links', ['key' => $key]);
    }

    public function test_footer_fixed_and_legal_links_cannot_be_deleted_but_custom_ones_need_confirmation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        $fixed = NavigationLink::query()->where('key', 'footer:shop')->firstOrFail();
        $custom = NavigationLink::query()->create(['key' => 'footer:custom:abc', 'placement' => 'footer', 'label' => 'Prensa', 'url' => '/prensa', 'sort_order' => 300]);

        Livewire::test(ManageFooterLinks::class)
            ->assertActionHidden(TestAction::make('delete')->table($fixed))
            ->assertActionExists(TestAction::make('delete')->table($custom), fn ($action) => $action->isConfirmationRequired());

        $this->assertStringContainsString('/prensa', $this->footerHtml());
    }

    public function test_legal_rich_text_is_rendered_styled_and_sanitised_and_plain_text_still_works(): void
    {
        LegalDocument::query()->create([
            'slug' => 'aviso-legal', 'title' => 'Aviso legal',
            'body' => '<h2>1. Titular</h2><p>Datos del <strong>titular</strong>.</p><ul><li>Uno</li></ul><script>alert(1)</script><p onclick="x()">Texto</p>',
        ]);
        LegalDocument::query()->create(['slug' => 'cookies', 'title' => 'Cookies', 'body' => "Primer párrafo.\n\nSegundo párrafo con salto\nde línea."]);

        $rich = $this->get(route('legal.page', 'aviso-legal'))->assertOk();
        $rich->assertSee('<h2>1. Titular</h2>', false)->assertSee('<strong>titular</strong>', false)->assertSee('<li>Uno</li>', false)
            ->assertDontSee('<script>', false)->assertDontSee('onclick', false);
        $rich->assertSee('class="legal-document"', false);

        $plain = $this->get(route('legal.page', 'cookies'))->assertOk();
        $plain->assertSee('<p>Primer párrafo.</p>', false)->assertSee('Segundo párrafo con salto<br />', false);
    }

    public function test_hero_image_is_converted_to_webp_with_a_responsive_srcset_and_relative_urls(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(2400, 1400);

        foreach (range(1, 400) as $i) {
            imagefilledrectangle($image, random_int(0, 2300), random_int(0, 1300), random_int(0, 2400), random_int(0, 1400), imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }

        ob_start();
        imagejpeg($image, null, 95);
        Storage::disk('public')->put('mail-club/hero-test.jpg', ob_get_clean());

        $settings = MailClubSetting::current();
        $settings->update(['hero_image' => 'mail-club/hero-test.jpg']);

        $media = $settings->fresh()->getFirstMedia('hero');
        $this->assertNotNull($media, 'Se crea el medio al guardar.');
        $this->assertTrue($media->hasGeneratedConversion('webp'));
        $this->assertTrue($media->hasResponsiveImages('webp'));

        $hero = $settings->fresh()->heroImage();
        $this->assertStringEndsWith('.webp', $hero['src']);
        $this->assertStringStartsWith('/', $hero['src'], 'URL relativa al host.');
        $this->assertMatchesRegularExpression('#^/[^\s,]+ \d+w(, /[^\s,]+ \d+w)*$#', $hero['srcset']);
        $this->assertStringNotContainsString('http', $hero['srcset']);
        $this->assertStringNotContainsString('data:', $hero['srcset']);

        // Guardar otra vez no regenera la imagen.
        $before = $media->id;
        $settings->fresh()->update(['tagline' => 'Nueva frase']);
        $this->assertSame($before, $settings->fresh()->getFirstMedia('hero')->id);

        $this->get(route('mailclub.index'))->assertOk()->assertSee('srcset="', false)->assertSee('sizes="', false)->assertSee($hero['src'], false);
    }

    public function test_csp_allows_images_from_the_configured_app_origin(): void
    {
        config(['app.url' => 'http://127.0.0.1:8000']);

        $csp = $this->get(route('home'))->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("img-src 'self' data: https: http://127.0.0.1:8000", $csp);
    }
}
