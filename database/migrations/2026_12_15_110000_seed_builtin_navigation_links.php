<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            ['bio', 'Bio', '/portfolio', 10],
            ['contact', 'Contacto', '/contacto', 20],
            ['shop', 'Tienda', '/tienda', 30],
            ['account', 'Mi cuenta / Login', '/cuenta', 60],
            ['cart', 'Carrito', '/carrito', 70],
        ] as [$key, $label, $url, $order]) {
            DB::table('navigation_links')->insertOrIgnore([
                'key' => $key, 'label' => $label, 'url' => $url, 'sort_order' => $order,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('navigation_links')->whereIn('key', ['bio', 'contact', 'shop', 'account', 'cart'])->delete();
    }
};
