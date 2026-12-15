<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_club_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('cutoff_day')->default(15)->after('cutoff_info');
        });
    }

    public function down(): void
    {
        Schema::table('mail_club_settings', function (Blueprint $table) {
            $table->dropColumn('cutoff_day');
        });
    }
};
