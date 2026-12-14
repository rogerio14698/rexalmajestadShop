<?php

use App\Models\NavigationLink;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('navigation_links')->insertOrIgnore([
            'key' => 'logout', 'label' => 'Cerrar sesión', 'url' => '/cuenta', 'sort_order' => 80,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        NavigationLink::syncCategories();
    }

    public function down(): void
    {
        DB::table('navigation_links')->where('key', 'logout')->orWhere('key', 'like', 'category:%')->delete();
    }
};
