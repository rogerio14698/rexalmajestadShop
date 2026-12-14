<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_club_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Mail Club');
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();
            $table->text('intro_text')->nullable();
            $table->string('hero_image')->nullable();
            $table->string('price_label', 60)->default('10 € / mes');
            $table->text('how_it_works')->nullable();
            $table->text('shipping_info')->nullable();
            $table->string('cutoff_info')->nullable();
            $table->string('billing_info')->nullable();
            $table->text('cancellation_info')->nullable();
            // Estado comercial: independiente de la visibilidad del enlace de navegación.
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('mail_club_items', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('mail_club_faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question');
            $table->text('answer');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('mail_club_editions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->date('period_on')->index();
            $table->text('summary')->nullable();
            $table->text('description')->nullable();
            $table->json('contents')->nullable();
            $table->string('cover_image')->nullable();
            $table->json('gallery')->nullable();
            $table->string('video_url')->nullable();
            $table->string('shipping_estimate')->nullable();
            $table->text('extra_info')->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->boolean('is_current')->default(false);
            // Solo vale 1 en la edición actual; NULL en el resto. El índice único impide dos ediciones actuales.
            $table->unsignedTinyInteger('current_marker')->nullable()->unique();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mail_club_digital_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('edition_id')->constrained('mail_club_editions')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type', 16)->default('link');
            $table->string('external_url')->nullable();
            $table->string('file_path')->nullable();
            $table->string('access', 16)->default('subscribers');
            $table->string('status', 16)->default('draft')->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('mail_club_shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('edition_id')->constrained('mail_club_editions')->restrictOnDelete();
            $table->unsignedBigInteger('subscription_id');
            $table->json('address_snapshot')->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->string('carrier', 80)->nullable();
            $table->string('tracking_number', 120)->nullable();
            $table->timestamp('prepared_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['subscription_id', 'edition_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('mail_club_shipment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('mail_club_shipments')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('mail_club_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stripe_invoice_id')->unique();
            $table->string('stripe_subscription_id')->nullable()->index();
            $table->string('status', 16);
            $table->unsignedBigInteger('amount_cents')->default(0);
            $table->char('currency', 3)->default('EUR');
            $table->string('hosted_invoice_url', 500)->nullable();
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamps();
        });

        Schema::create('navigation_links', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('label', 60);
            $table->string('url', 255);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        if (Schema::hasTable('addresses') && ! Schema::hasColumn('addresses', 'phone')) {
            Schema::table('addresses', fn (Blueprint $table) => $table->string('phone', 32)->nullable()->after('country_code'));
        }

        if (Schema::hasTable('subscriptions') && ! Schema::hasColumn('subscriptions', 'current_period_end')) {
            Schema::table('subscriptions', function (Blueprint $table) {
                $table->timestamp('current_period_end')->nullable();
                // Evita que un evento de Stripe antiguo y tardío pise un estado más reciente.
                $table->timestamp('last_stripe_event_at')->nullable();
            });
        }

        DB::table('mail_club_settings')->insert([
            'name' => 'Mail Club',
            'price_label' => '10 € / mes',
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('navigation_links')->insert([
            'key' => 'mail-club',
            'label' => 'Mail Club',
            'url' => '/mail-club',
            'sort_order' => 50,
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('subscriptions', 'current_period_end')) {
            Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn(['current_period_end', 'last_stripe_event_at']));
        }

        if (Schema::hasColumn('addresses', 'phone')) {
            Schema::table('addresses', fn (Blueprint $table) => $table->dropColumn('phone'));
        }

        foreach (['navigation_links', 'mail_club_payments', 'mail_club_shipment_events', 'mail_club_shipments', 'mail_club_digital_contents', 'mail_club_editions', 'mail_club_faqs', 'mail_club_items', 'mail_club_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
