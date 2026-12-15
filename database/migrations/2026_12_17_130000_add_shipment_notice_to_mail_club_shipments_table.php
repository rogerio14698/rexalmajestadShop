<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_club_shipments', function (Blueprint $table) {
            // Marca del administrador (checklist). El aviso al cliente sale minutos después, en cola.
            $table->timestamp('shipment_marked_at')->nullable()->after('status');
            $table->timestamp('shipment_notified_at')->nullable()->after('shipment_marked_at');
        });
    }

    public function down(): void
    {
        Schema::table('mail_club_shipments', function (Blueprint $table) {
            $table->dropColumn(['shipment_marked_at', 'shipment_notified_at']);
        });
    }
};
