<?php

namespace Tests\Feature;

use App\Filament\Resources\SeoSettings\Pages\ManageSeoSettings;
use App\Models\Artwork;
use App\Models\SeoSetting;
use App\Models\SocialLink;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class SeoSettingsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function jsonLd(): array
    {
        $html = $this->get(route('home'))->assertOk()->getContent();
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_defaults_come_from_the_env_configuration_when_the_panel_is_empty(): void
    {
        config(['seo.city' => 'Sevilla', 'seo.job_title' => 'Pintor', 'seo.email' => 'hola@example.test', 'seo.site_url' => 'https://rexalmajestad.com/']);

        $schema = $this->jsonLd();

        $this->assertSame('Person', $schema['@type']);
        $this->assertSame('Rexalmajestad', $schema['name']);
        $this->assertSame('Pintor', $schema['jobTitle']);
        $this->assertSame('hola@example.test', $schema['email']);
        $this->assertSame('https://rexalmajestad.com/', $schema['url']);
        $this->assertSame('Sevilla', $schema['address']['addressLocality']);
        $this->assertArrayNotHasKey('telephone', $schema, 'Los campos vacíos no se publican.');
    }

    public function test_values_saved_in_the_panel_take_priority_over_the_env_defaults(): void
    {
        config(['seo.city' => 'Sevilla', 'seo.profile_name' => 'Nombre del env']);
        SeoSetting::current()->update([
            'profile_name' => 'Rex Almajestad', 'city' => 'Madrid', 'region' => 'Comunidad de Madrid', 'country' => 'ES',
            'telephone' => '+34 600 000 000', 'description' => 'Pintor y grabador.',
        ]);
        SocialLink::query()->create(['platform' => 'instagram', 'name' => 'Instagram', 'url' => 'https://instagram.com/rex', 'is_active' => true]);

        $schema = $this->jsonLd();

        $this->assertSame('Rex Almajestad', $schema['name']);
        $this->assertSame('Madrid', $schema['address']['addressLocality']);
        $this->assertSame('ES', $schema['address']['addressCountry']);
        $this->assertSame('+34 600 000 000', $schema['telephone']);
        $this->assertSame(['https://instagram.com/rex'], $schema['sameAs']);
        $this->get(route('legal.page', 'privacidad'))->assertSee('content="Pintor y grabador."', false)->assertSee('og:site_name" content="Rex Almajestad"', false);
    }

    public function test_structured_data_cannot_break_out_of_the_script_tag(): void
    {
        SeoSetting::current()->update(['description' => '</script><script>alert(1)</script>']);

        $html = $this->get(route('home'))->getContent();

        $this->assertStringNotContainsString('</script><script>alert(1)', $html);
        $this->assertSame('</script><script>alert(1)</script>', $this->jsonLd()['description']);
    }

    public function test_social_image_prefers_the_upload_then_the_chosen_artwork_and_is_absolute(): void
    {
        Storage::fake('public');
        $this->get(route('home'))->assertDontSee('og:image', false);

        $image = imagecreatetruecolor(600, 400);
        ob_start();
        imagejpeg($image);
        Storage::disk('public')->put('seo-test/own.jpg', ob_get_clean());
        Storage::disk('public')->put('seo-test/work.jpg', Storage::disk('public')->get('seo-test/own.jpg'));
        $artwork = Artwork::factory()->create();
        $artwork->addMediaFromDisk('seo-test/work.jpg', 'public')->preservingOriginal()->toMediaCollection('artwork');

        SeoSetting::current()->update(['image_artwork_id' => $artwork->getKey()]);
        $fromArtwork = SeoSetting::imageUrl();
        $this->assertStringStartsWith('http', $fromArtwork);
        $this->get(route('home'))->assertSee('property="og:image" content="'.$fromArtwork.'"', false)->assertSee('summary_large_image', false);

        SeoSetting::current()->update(['image' => 'seo-test/own.jpg']);
        $this->assertStringContainsString('seo-test/own.jpg', SeoSetting::imageUrl());
        $this->assertStringStartsWith('http', SeoSetting::imageUrl());
    }

    public function test_pages_with_their_own_description_keep_it(): void
    {
        SeoSetting::current()->update(['description' => 'Descripción global']);

        $this->get(route('contact.create'))->assertSee('Escribe a Rexalmajestad para consultas', false)->assertDontSee('Descripción global');
    }

    public function test_saved_social_image_uses_a_same_origin_preview_in_the_admin_panel(): void
    {
        Storage::fake('public', ['url' => 'https://shop.example.test/storage']);
        Storage::disk('public')->put('seo/social.png', UploadedFile::fake()->image('social.png')->get());
        $settings = SeoSetting::current();
        $settings->update(['image' => 'seo/social.png']);

        $page = $this->editSeoSettings($settings);
        $component = $page->instance();
        $field = $component->getSchema($component->getMountedActionSchemaName())->getFlatFields()['image'];
        $uploads = $field->getUploadedFiles();

        $this->assertCount(1, $uploads);
        $this->assertSame('/storage/seo/social.png', array_values($uploads)[0]['url']);
        $this->assertSame('https://shop.example.test/storage/seo/social.png', SeoSetting::imageUrl());
    }

    public function test_admin_can_upload_logo_and_square_favicon_without_replacing_the_social_image(): void
    {
        Storage::fake('public', ['url' => 'https://shop.example.test/storage']);
        $settings = SeoSetting::current();
        $settings->update(['image' => 'seo/social.jpg']);
        Storage::disk('public')->put('seo/social.jpg', UploadedFile::fake()->image('social.jpg')->get());

        $this->get(route('home'))->assertDontSee('class="site-brand"', false)->assertDontSee('rel="icon"', false);

        $this->editSeoSettings($settings)
            ->set('mountedActions.0.data.logo.logo-upload', UploadedFile::fake()->image('logo.webp', 300, 100))
            ->set('mountedActions.0.data.favicon.icon-upload', UploadedFile::fake()->image('favicon.png', 96, 48))
            ->call('callMountedAction')
            ->assertHasFormErrors(['favicon'])
            ->set('mountedActions.0.data.favicon.icon-upload', UploadedFile::fake()->image('favicon.png', 48, 48))
            ->call('callMountedAction')
            ->assertHasNoFormErrors();

        $settings->refresh();
        Storage::disk('public')->assertExists([$settings->logo, $settings->favicon]);
        $this->get(route('home'))->assertOk()
            ->assertSee('rel="icon" type="image/png" href="https://shop.example.test/storage/'.$settings->favicon.'"', false)
            ->assertSee('src="https://shop.example.test/storage/'.$settings->logo.'" alt="Rexalmajestad"', false)
            ->assertSee('property="og:image" content="https://shop.example.test/storage/seo/social.jpg"', false);
    }

    public function test_only_admins_reach_the_seo_section_in_the_panel(): void
    {
        $url = 'https://admin.rexalmajestad.com/admin/seo-settings';

        $this->actingAs(User::factory()->create(['role' => 'customer']))->get($url)->assertForbidden();
        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))->get($url)
            ->assertOk()->assertSee('Perfil y buscadores');
        $this->assertMatchesRegularExpression('/img-src [^;]*\bblob:/', $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("worker-src 'self' blob:", $response->headers->get('Content-Security-Policy'));
    }

    private function editSeoSettings(SeoSetting $settings): Testable
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        return Livewire::test(ManageSeoSettings::class)
            ->mountAction(TestAction::make('edit')->table($settings));
    }
}
