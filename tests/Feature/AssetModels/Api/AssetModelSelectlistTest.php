<?php

namespace Tests\Feature\AssetModels\Api;

use App\Models\AssetModel;
use App\Models\Category;
use App\Models\User;
use Tests\TestCase;

class AssetModelSelectlistTest extends TestCase
{
    public function test_asset_creator_can_select_models_without_managing_their_categories(): void
    {
        $registrar = User::factory()->createAssets()->create();
        $model = AssetModel::factory()->create();

        $this->actingAsForApi($registrar)
            ->getJson(route('api.models.selectlist'))
            ->assertOk()
            ->assertJsonPath('results.0.id', $model->id);
    }

    public function test_non_creator_still_sees_only_models_in_managed_categories(): void
    {
        $manager = User::factory()->create();
        $managedCategory = Category::factory()->create(['manager_id' => $manager->id]);
        $managedModel = AssetModel::factory()->create(['category_id' => $managedCategory->id]);
        $otherModel = AssetModel::factory()->create();

        $response = $this->actingAsForApi($manager)
            ->getJson(route('api.models.selectlist'))
            ->assertOk();

        $this->assertSame([$managedModel->id], array_column($response->json('results'), 'id'));
        $this->assertNotEquals($managedModel->id, $otherModel->id);
    }
}
