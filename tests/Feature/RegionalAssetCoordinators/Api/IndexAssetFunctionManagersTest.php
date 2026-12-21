<?php

namespace Tests\Feature\RegionalAssetCoordinators\Api;

use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use Tests\TestCase;

class IndexAssetFunctionManagersTest extends TestCase
{
    public function test_authentication_is_required(): void
    {
        User::factory()->create();

        $this->getJson(route('api.asset-function-managers.index'))
            ->assertUnauthorized();
    }

    public function test_any_authenticated_user_can_view_asset_category_managers(): void
    {
        $manager = User::factory()->create([
            'first_name' => 'Function',
            'last_name' => 'Manager',
            'display_name' => 'Function Manager',
            'email' => 'afm@example.com',
            'phone' => '+212600000000',
        ]);

        Category::factory()->create(['name' => 'Laptops', 'manager_id' => $manager->id]);

        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.asset-function-managers.index'))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.manager', 'Function Manager')
            ->assertJsonPath('rows.0.category', 'Laptops')
            ->assertJsonPath('rows.0.email', 'afm@example.com')
            ->assertJsonPath('rows.0.phone', '+212600000000')
            ->assertJsonMissingPath('rows.0.username')
            ->assertJsonMissingPath('rows.0.permissions');
    }

    public function test_only_explicit_managers_of_live_asset_categories_are_listed(): void
    {
        $manager = User::factory()->create(['display_name' => 'Listed AFM']);
        $inactive = User::factory()->create(['display_name' => 'Inactive AFM', 'activated' => 0]);
        $deleted = User::factory()->create(['display_name' => 'Deleted AFM']);
        User::factory()->superuser()->create(['display_name' => 'Superuser Not Manager']);
        User::factory()->admin()->create(['display_name' => 'Admin Not Manager']);

        Category::factory()->create(['name' => 'Monitors', 'manager_id' => $manager->id]);
        Category::factory()->create(['name' => 'Cables', 'category_type' => 'accessory', 'manager_id' => $manager->id]);
        Category::factory()->create(['name' => 'Retired', 'manager_id' => $manager->id])->delete();
        Category::factory()->create(['name' => 'Printers', 'manager_id' => $inactive->id]);
        Category::factory()->create(['name' => 'Phones', 'manager_id' => $deleted->id]);
        Category::factory()->create(['name' => 'Unmanaged']);
        $deleted->delete();

        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.asset-function-managers.index'))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.manager', 'Listed AFM')
            ->assertJsonPath('rows.0.category', 'Monitors');
    }

    public function test_directory_is_cross_company_when_fmcs_is_enabled(): void
    {
        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $viewer = User::factory()->for($companyA)->create();
        $managerA = User::factory()->for($companyA)->create(['display_name' => 'Company A AFM']);
        $managerB = User::factory()->for($companyB)->create(['display_name' => 'Company B AFM']);

        Category::factory()->create(['manager_id' => $managerA->id]);
        Category::factory()->create(['manager_id' => $managerB->id]);

        $this->settings->enableMultipleFullCompanySupport();

        $this->actingAsForApi($viewer)
            ->getJson(route('api.asset-function-managers.index'))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonFragment(['manager' => 'Company A AFM'])
            ->assertJsonFragment(['manager' => 'Company B AFM']);
    }

    public function test_search_matches_manager_and_category(): void
    {
        $manager = User::factory()->create(['display_name' => 'Rabat AFM']);
        Category::factory()->create(['name' => 'Desktops', 'manager_id' => $manager->id]);

        $viewer = User::factory()->create();

        $this->actingAsForApi($viewer)
            ->getJson(route('api.asset-function-managers.index', ['search' => 'Rabat']))
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->actingAsForApi($viewer)
            ->getJson(route('api.asset-function-managers.index', ['search' => 'Desktops']))
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->actingAsForApi($viewer)
            ->getJson(route('api.asset-function-managers.index', ['search' => 'Tablets']))
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_rows_are_sorted_by_category_by_default(): void
    {
        $manager = User::factory()->create();
        Category::factory()->create(['name' => 'Zebra Printers', 'manager_id' => $manager->id]);
        Category::factory()->create(['name' => 'Access Points', 'manager_id' => $manager->id]);

        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.asset-function-managers.index'))
            ->assertOk()
            ->assertJsonPath('rows.0.category', 'Access Points')
            ->assertJsonPath('rows.1.category', 'Zebra Printers');
    }

    public function test_search_matches_full_name_of_manager_without_display_name(): void
    {
        $manager = User::factory()->create(['first_name' => 'Alice', 'last_name' => 'Smith', 'display_name' => null]);
        Category::factory()->create(['name' => 'Scopes', 'manager_id' => $manager->id]);

        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.asset-function-managers.index', ['search' => 'Alice Smith']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.manager', 'Alice Smith');
    }

    public function test_manager_sort_uses_the_displayed_name(): void
    {
        $zara = User::factory()->create(['first_name' => 'Zara', 'last_name' => 'Alami', 'display_name' => null]);
        $mona = User::factory()->create(['first_name' => 'Unused', 'last_name' => 'Unused', 'display_name' => 'Mona']);
        $adam = User::factory()->create(['first_name' => 'Adam', 'last_name' => 'Zidane', 'display_name' => null]);

        // Category names run opposite to the manager names, so a sort that
        // falls through to the category tiebreaker would fail.
        Category::factory()->create(['name' => 'A Category', 'manager_id' => $zara->id]);
        Category::factory()->create(['name' => 'B Category', 'manager_id' => $mona->id]);
        Category::factory()->create(['name' => 'C Category', 'manager_id' => $adam->id]);

        $viewer = User::factory()->create();

        $this->actingAsForApi($viewer)
            ->getJson(route('api.asset-function-managers.index', ['sort' => 'manager', 'order' => 'asc']))
            ->assertOk()
            ->assertJsonPath('rows.0.manager', 'Adam Zidane')
            ->assertJsonPath('rows.1.manager', 'Mona')
            ->assertJsonPath('rows.2.manager', 'Zara Alami');

        $this->actingAsForApi($viewer)
            ->getJson(route('api.asset-function-managers.index', ['sort' => 'manager', 'order' => 'desc']))
            ->assertOk()
            ->assertJsonPath('rows.0.manager', 'Zara Alami')
            ->assertJsonPath('rows.2.manager', 'Adam Zidane');
    }
}
