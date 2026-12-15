<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\Artwork;
use App\Models\MailClubConsent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ShippingZone;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CustomerUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('CustomerUsersSeeder crea cuentas de demostración: no se puede ejecutar en producción.');
        }

        $customers = [
            [
                'name' => 'Lucía Martín',
                'email' => 'lucia.martin@example.test',
                'phone' => '+34 600 111 222',
                'address' => ['line_1' => 'Calle de Alcalá, 42', 'line_2' => '2º B', 'city' => 'Madrid', 'region_code' => 'M', 'postal_code' => '28014'],
                'order' => 'ORD-DEMO-2026-001',
            ],
            [
                'name' => 'Carlos Pérez',
                'email' => 'carlos.perez@example.test',
                'phone' => '+34 600 333 444',
                'address' => ['line_1' => 'Carrer de Mallorca, 210', 'line_2' => null, 'city' => 'Barcelona', 'region_code' => 'B', 'postal_code' => '08008'],
                'order' => 'ORD-DEMO-2026-002',
            ],
        ];

        $artworks = Artwork::query()->published()->forSale()->orderBy('id')->take(2)->get()->values();
        $zone = ShippingZone::query()->first();

        foreach ($customers as $index => $data) {
            $user = User::query()->updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make('password'),
                    'role' => 'customer',
                    'phone' => $data['phone'],
                    'email_verified_at' => now(),
                ],
            );

            $address = Address::query()->updateOrCreate(
                ['user_id' => $user->id, 'type' => 'shipping'],
                $data['address'] + [
                    'recipient' => $user->name,
                    'country_code' => 'ES',
                    'phone' => $data['phone'],
                    'is_default' => true,
                ],
            );

            // Suscripción de demostración: ids ficticios, no existe en Stripe.
            MailClubConsent::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['accepted_at' => now(), 'ip_address' => '127.0.0.1', 'documents' => MailClubConsent::REQUIRED_DOCUMENTS],
            );

            Subscription::query()->updateOrCreate(
                ['stripe_id' => 'sub_demo_mailclub_'.($index + 1)],
                [
                    'user_id' => $user->id,
                    'type' => config('mailclub.subscription_type'),
                    'stripe_status' => 'active',
                    'stripe_price' => 'price_demo_mailclub',
                    'quantity' => 1,
                    'current_period_end' => now()->addMonth(),
                ],
            );

            $artwork = $artworks[$index] ?? $artworks->first();

            if (! $artwork) {
                continue;
            }

            $snapshot = collect($address->only(['recipient', 'line_1', 'line_2', 'city', 'region_code', 'postal_code', 'country_code', 'tax_id']))->all();

            $order = Order::query()->firstOrCreate(
                ['number' => $data['order']],
                [
                    'user_id' => $user->id,
                    'shipping_zone_id' => $zone?->id,
                    'email' => $user->email,
                    'status' => OrderStatus::Paid,
                    'currency' => 'EUR',
                    'subtotal_cents' => $artwork->price_cents,
                    'shipping_cents' => 1500,
                    'tax_cents' => 0,
                    'total_cents' => $artwork->price_cents + 1500,
                    'shipping_address_snapshot' => $snapshot,
                    'billing_address_snapshot' => $snapshot,
                    'paid_at' => now(),
                ],
            );

            OrderItem::query()->firstOrCreate(
                ['order_id' => $order->id, 'artwork_id' => $artwork->id],
                [
                    'title' => $artwork->title,
                    'slug' => $artwork->slug,
                    'quantity' => 1,
                    'unit_price_cents' => $artwork->price_cents,
                    'net_cents' => $artwork->price_cents,
                    'tax_cents' => 0,
                    'total_cents' => $artwork->price_cents,
                    'tax_rate_basis_points' => 0,
                    'tax_class' => 'standard',
                    'tax_country_code' => 'ES',
                    'weight_grams' => $artwork->weight_grams ?? 500,
                ],
            );
        }
    }
}
