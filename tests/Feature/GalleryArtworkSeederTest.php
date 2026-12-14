<?php

namespace Tests\Feature;

use App\Models\Artwork;
use App\Models\Gallery;
use Database\Seeders\GalleryArtworkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GalleryArtworkSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_a_single_artwork_with_the_generated_test_image(): void
    {
        Storage::fake('public');

        $this->seed(GalleryArtworkSeeder::class);
        $this->seed(GalleryArtworkSeeder::class); // idempotente

        $this->assertSame(1, Artwork::count());
        $this->assertSame(1, Gallery::count());

        $artwork = Artwork::query()->firstOrFail();
        $this->assertCount(1, $artwork->getMedia('artwork'));
        $this->assertSame('imagen-de-prueba.jpg', $artwork->getFirstMedia('artwork')->file_name);
    }
}
