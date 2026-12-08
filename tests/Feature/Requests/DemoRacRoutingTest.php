<?php

namespace Tests\Feature\Requests;

use App\Actions\CheckoutRequests\ResolveCheckoutRequestCoordinatorsAction;
use App\Models\AssetModel;
use App\Models\Asset;
use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\Discipline;
use App\Models\User;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Statuslabel;
use Database\Seeders\ReuseWorkflowDemoSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoRacRoutingTest extends TestCase
{
    public function test_seeded_rfq_reservation_is_selected_and_counted_after_checkout(): void
    {
        Notification::fake();
        Storage::fake('public');
        $this->seed(ReuseWorkflowDemoSeeder::class);

        $requester = User::where('username', 'demo-REQUESTER')->firstOrFail();
        $rac = User::where('username', 'demo-RAC-RABAT-HARDWARE')->firstOrFail();
        $asset = Asset::where('asset_tag', 'DEMO-RF-VN-001')->firstOrFail();
        $project = Project::where('name', 'DEMO - BCM')->firstOrFail();
        $discipline = Discipline::where('name', 'HARDWARE')->firstOrFail();
        $statusId = Setting::rfqReservedStatusId();
        $this->assertSame(0, (int) Statuslabel::findOrFail($statusId)->deployable);
        $request = CheckoutRequest::factory()->forAssetModel()->create([
            'user_id' => $requester->id, 'requestable_id' => $asset->model_id,
            'project_id' => $project->id, 'company_id' => $asset->company_id,
            'requested_discipline_id' => $discipline->id, 'quantity' => 1,
        ]);
        ResolveCheckoutRequestCoordinatorsAction::run($request, false);

        $form = $this->actingAs($rac)->get(route('hardware.bulkcheckout.show', ['request_id' => $request->id]))->assertOk();
        $form->assertSee('Reserved for RFQ');
        $form->assertSee('value="'.$statusId.'" selected', false);
        $unrelatedPending = Statuslabel::factory()->create(['deployable' => 0, 'pending' => 1]);
        $checkout = [
            'selected_assets' => [$asset->id], 'checkout_to_type' => 'user',
            'assigned_user' => $requester->id, 'project_id' => $project->id,
            'discipline_id' => $discipline->id,
        ];
        $this->post(route('hardware.bulkcheckout.store'), $checkout + ['status_id' => $statusId])
            ->assertSessionHasErrors('status_id');
        $this->post(route('hardware.bulkcheckout.store'), $checkout + ['request_id' => $request->id, 'status_id' => $unrelatedPending->id])
            ->assertSessionHasErrors('status_id');
        $otherProject = Project::where('name', 'DEMO - C1A')->firstOrFail();
        $this->post(route('hardware.bulkcheckout.store'), array_replace($checkout, [
            'request_id' => $request->id, 'status_id' => $statusId, 'project_id' => $otherProject->id,
        ]))->assertSessionHasErrors('status_id');
        $this->post(route('hardware.bulkcheckout.store'), array_replace($checkout, [
            'request_id' => $request->id, 'status_id' => $statusId, 'assigned_user' => $rac->id,
        ]))->assertSessionHasErrors('status_id');
        $this->post(route('hardware.checkout.store', $asset), array_replace($checkout, [
            'request_id' => $request->id, 'status_id' => $statusId,
        ]))->assertSessionHasErrors('status_id');
        $this->post(route('hardware.bulkcheckout.store'), [
            'request_id' => $request->id, 'selected_assets' => [$asset->id],
            'checkout_to_type' => 'user', 'assigned_user' => $requester->id,
            'project_id' => $project->id, 'discipline_id' => $discipline->id,
            'status_id' => $statusId,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('assets', [
            'id' => $asset->id, 'project_id' => $project->id,
            'status_id' => $statusId, 'assigned_to' => $requester->id,
        ]);
        $this->assertSame(1, $request->fresh()->reservedAssetsCount());
        $this->actingAsForApi($requester)->getJson(route('api.requests.index'))
            ->assertOk()->assertJsonPath('rows.0.reserved_count', 1);
    }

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
                $targets = $request->coordinatorTargets()->pluck('user_id')->all();
                $this->assertNotContains($rabatSoftware->id, $targets);
                $this->assertContains(User::where('username', 'demo-RAC-RABAT-HARDWARE')->firstOrFail()->id, $targets);
                $this->assertContains(User::where('username', 'demo-RAC-RABAT-SYSTEMS')->firstOrFail()->id, $targets);
                $this->actingAsForApi($requester)->getJson(route('api.requests.index'))
                    ->assertOk()->assertJsonPath('rows.0.assigned_candidates_count', 1)
                    ->assertJsonPath('rows.0.assigned_candidates_url', null);
            }
        }
    }
}
