<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // updateOrCreate sobre cuentas reales con contraseñas por defecto: nunca en producción.
        if (app()->isProduction()) {
            throw new \RuntimeException('DatabaseSeeder no se puede ejecutar en producción: restablecería las contraseñas del administrador. Usa seeders concretos (p. ej. --class=MailClubSeeder).');
        }

        User::query()->updateOrCreate(
            ['email' => 'rexalmajestad@gmail.com'],
            [
                'name' => 'Rexalmajestad',
                'password' => Hash::make(env('SEED_ADMIN_PASSWORD')),
                'role' => 'admin',
                'email_verified_at' => now(),
            ],
        );

        $this->call([
            GalleryArtworkSeeder::class,
            ExhibitionSeeder::class,
            LegalDocumentSeeder::class,
            PortfolioSeeder::class,
            CustomerExampleSeeder::class,
            SiteSettingSeeder::class,
            SocialLinkSeeder::class,
        ]);
    }
}
