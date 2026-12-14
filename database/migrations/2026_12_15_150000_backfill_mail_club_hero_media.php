<?php

use App\Models\MailClubSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Genera las versiones optimizadas de una imagen de hero ya subida antes de existir las conversiones. */
    public function up(): void
    {
        try {
            MailClubSetting::query()->first()?->syncHeroMedia();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function down(): void
    {
        //
    }
};
