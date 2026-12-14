<?php

use App\Models\NavigationLink;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('navigation_links', 'placement')) {
            Schema::table('navigation_links', function (Blueprint $table) {
                // 'menu' (menú principal) o 'footer' (pie de página).
                $table->string('placement', 10)->default('menu')->after('key')->index();
            });
        }

        // El pie conserva su visibilidad actual: antes dependía de las mismas claves que el menú.
        $state = DB::table('navigation_links')->whereIn('key', ['shop', 'bio', 'contact'])->pluck('is_active', 'key');

        foreach ([
            ['footer:shop', 'Tienda', '/tienda', 10, $state['shop'] ?? true],
            ['footer:bio', 'Bio', '/portfolio', 20, $state['bio'] ?? true],
            ['footer:exhibitions', 'Exposiciones', '/exposiciones', 30, true],
            ['footer:contact', 'Contacto', '/contacto', 40, $state['contact'] ?? true],
        ] as [$key, $label, $url, $order, $active]) {
            DB::table('navigation_links')->insertOrIgnore([
                'key' => $key, 'placement' => 'footer', 'label' => $label, 'url' => $url, 'sort_order' => $order,
                'is_active' => (bool) $active, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        NavigationLink::syncLegalDocuments();
    }

    public function down(): void
    {
        DB::table('navigation_links')->where('placement', 'footer')->delete();

        if (Schema::hasColumn('navigation_links', 'placement')) {
            Schema::table('navigation_links', fn (Blueprint $table) => $table->dropColumn('placement'));
        }
    }
};
