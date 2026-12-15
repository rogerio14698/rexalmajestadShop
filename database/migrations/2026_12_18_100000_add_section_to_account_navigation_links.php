<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_navigation_links', function (Blueprint $table) {
            $table->string('section', 20)->default('account')->after('key');
        });
    }

    public function down(): void
    {
        Schema::table('account_navigation_links', function (Blueprint $table) {
            $table->dropColumn('section');
        });
    }
};
