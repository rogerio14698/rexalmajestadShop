<?php

namespace Tests\Feature;

use App\Models\Artwork;
use App\Models\SeoSetting;
use App\Models\SocialLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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

    public function test_only_admins_reach_the_seo_section_in_the_panel(): void
    {
        $url = 'https://admin.rexalmajestad.com/admin/seo-settings';

        $this->actingAs(User::factory()->create(['role' => 'customer']))->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get($url)->assertOk()->assertSee('Perfil y buscadores');
    }
}
