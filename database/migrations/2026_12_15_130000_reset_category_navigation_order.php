<?php

use App\Models\Category;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Las categorías vuelven a ir primero (como antes) y el menú pasa a obedecer el orden del admin. */
    public function up(): void
    {
        $parentOrder = 1;
        $childOrder = 100;

        foreach (Category::query()->whereNull('parent_id')->with('children')->orderBy('position')->orderBy('name')->get() as $parent) {
            DB::table('navigation_links')->where('key', 'category:'.$parent->getKey())->update(['sort_order' => $parentOrder++]);

            foreach ($parent->children as $child) {
                DB::table('navigation_links')->where('key', 'category:'.$child->getKey())->update(['sort_order' => $childOrder++]);
            }
        }
    }

    public function down(): void
    {
        //
    }
};
