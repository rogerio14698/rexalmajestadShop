<?php

namespace Tests\Feature;

use App\Filament\Resources\AccountNavigationLinks\Pages\ManageAccountNavigationLinks;
use App\Models\AccountNavigationLink;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccountNavigationLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_hidden_built_in_link_is_removed_from_the_account_menu(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        AccountNavigationLink::syncBuiltIn();
        AccountNavigationLink::where('key', 'favorites')->update(['is_active' => false]);

        $this->actingAs($user)->get(route('account.dashboard'))
            ->assertOk()
            ->assertDontSee(route('account.favorites'), false)
            ->assertSee(route('account.orders'), false);
    }

    public function test_custom_links_are_shown_only_when_safe(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        AccountNavigationLink::create(['label' => 'Ayuda', 'url' => 'https://example.test/ayuda', 'sort_order' => 1, 'is_active' => true]);
        AccountNavigationLink::create(['label' => 'Peligroso', 'url' => 'javascript:alert(1)', 'sort_order' => 2, 'is_active' => true]);

        $this->actingAs($user)->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('https://example.test/ayuda', false)
            ->assertDontSee('javascript:alert(1)', false)
            ->assertSee('href="#"', false);
    }

    public function test_admin_can_load_the_account_links_page(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        Livewire::test(ManageAccountNavigationLinks::class)
            ->assertSuccessful();

        $this->assertDatabaseCount('account_navigation_links', 13);
    }

    public function test_explore_bar_links_can_be_hidden_from_the_database(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        AccountNavigationLink::syncBuiltIn();
        AccountNavigationLink::where('key', 'explore_portfolio')->update(['is_active' => false]);

        $this->actingAs($user)->get(route('account.dashboard'))
            ->assertOk()
            ->assertDontSee('>Portfolio</a>', false)
            ->assertSee('>Tienda</a>', false);
    }
}
