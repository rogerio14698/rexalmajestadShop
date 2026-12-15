<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_club_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('accepted_at');
            $table->string('ip_address', 45)->nullable();
            // Slug del documento legal => fecha de publicación de la versión aceptada.
            $table->json('documents');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_club_consents');
    }
};
