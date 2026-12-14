<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_settings', function (Blueprint $table) {
            $table->id();
            $table->string('profile_name', 120)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->string('description', 320)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('telephone', 32)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('country', 120)->nullable();
            $table->string('site_url', 255)->nullable();
            // Imagen para buscadores y redes: subida propia o una obra de la web (la subida tiene prioridad).
            $table->string('image')->nullable();
            $table->foreignId('image_artwork_id')->nullable()->constrained('artworks')->nullOnDelete();
            $table->timestamps();
        });

        // Una sola fila; los campos vacíos usan los valores por defecto de SEO_* (config/seo.php).
        DB::table('seo_settings')->insert(['created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_settings');
    }
};
