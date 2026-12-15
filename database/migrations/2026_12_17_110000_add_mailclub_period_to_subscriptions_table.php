<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Primera edición a la que da derecho la suscripción. Las filas anteriores quedan a null
     * (sin fecha) y se tratan como elegibles para cualquier edición, sin backfill.
     */
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->date('mailclub_period')->nullable()->index()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['mailclub_period']);
            $table->dropColumn('mailclub_period');
        });
    }
};
