<?php

namespace Tests\Feature\Requests;

use App\Actions\CheckoutRequests\ResolveCheckoutRequestCoordinatorsAction;
use App\Models\AssetModel;
use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\Discipline;
use App\Models\User;
use App\Models\Project;
use Database\Seeders\ReuseWorkflowDemoSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoRacRoutingTest extends TestCase
{
    public function test_demo_requests_route_without_missing_coordinator_assignments(): void
    {
        Notification::fake();
        Storage::fake('public');
        $this->seed(ReuseWorkflowDemoSeeder::class);
        $this->seed(ReuseWorkflowDemoSeeder::class);

        $requester = User::withoutGlobalScopes()->where('username', 'demo-REQUESTER')->firstOrFail();
        $rabat = Company::withoutGlobalScopes()->where('name', 'Rabat')->firstOrFail();
        $software = Discipline::where('name', 'SOFTWARE')->firstOrFail();
        $rabatSoftware = User::withoutGlobalScopes()->where('username', 'demo-RAC-RABAT-SOFTWARE')->firstOrFail();
        $this->assertDatabaseHas('regional_asset_coordinator_assignments', [
            'company_id' => $rabat->id,
            'discipline_id' => $software->id,
            'user_id' => $rabatSoftware->id,
        ]);

        foreach (['VN1630A', 'E36313A'] as $modelName) {
            $model = AssetModel::withoutGlobalScopes()->where('name', $modelName)->firstOrFail();
            $request = CheckoutRequest::factory()->create([
                'requestable_id' => $model->id,
                'requestable_type' => AssetModel::class,
                'user_id' => $requester->id,
                'company_id' => $rabat->id,
                'project_id' => Project::where('name', 'DEMO - BCM')->firstOrFail()->id,
                'needed_by_date' => now()->addDays(30)->toDateString(),
            ]);
            $result = ResolveCheckoutRequestCoordinatorsAction::run($request, false);
            $this->assertSame(CheckoutRequest::RAC_ROUTING_ROUTED, $result->status, $modelName);
            $this->assertEmpty($result->unroutedScopes, $modelName);
            if ($modelName === 'VN1630A') {
                $this->actingAsForApi($requester)->getJson(route('api.requests.index'))
                    ->assertOk()->assertJsonPath('rows.0.assigned_candidates_count', 1)
                    ->assertJsonPath('rows.0.assigned_candidates_url', null);
            }
        }
    }
}
