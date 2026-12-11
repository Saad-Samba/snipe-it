<?php

namespace Tests\Feature\Requests;

use App\Actions\CheckoutRequests\ResolveCheckoutRequestCoordinatorsAction;
use App\Models\Asset;
use App\Models\CheckoutRequest;
use App\Models\Discipline;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\ReuseWorkflowDemoSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoRacAvailabilityTest extends TestCase
{
    private function demoRequest(): CheckoutRequest
    {
        Notification::fake();
        Storage::fake('public');
        $this->seed(ReuseWorkflowDemoSeeder::class);
        $asset = Asset::where('asset_tag', 'DEMO-RF-VN-001')->firstOrFail();
        $request = CheckoutRequest::factory()->forAssetModel()->create([
            'user_id' => User::where('username', 'demo-REQUESTER')->firstOrFail()->id,
            'requestable_id' => $asset->model_id,
            'company_id' => $asset->company_id,
            'requested_discipline_id' => Discipline::where('name', 'HARDWARE')->firstOrFail()->id,
            'project_id' => Project::where('name', 'DEMO - BCM')->firstOrFail()->id,
            'quantity' => 5, 'needed_by_date' => now()->addDays(30),
        ]);
        ResolveCheckoutRequestCoordinatorsAction::run($request, false);
        return $request;
    }

    public function test_allocations_reduce_estimate_without_counting_a_due_back_allocation_twice(): void
    {
        $request = $this->demoRequest();
        $ids = Asset::whereIn('asset_tag', ['DEMO-RF-VN-001', 'DEMO-RF-VN-002', 'DEMO-RF-VN-003'])->pluck('id');
        Asset::whereIn('id', $ids)->update([
            'status_id' => Setting::rfqReservedStatusId(), 'project_id' => $request->project_id,
            'assigned_to' => $request->user_id, 'assigned_type' => User::class,
        ]);
        $request->allocatedAssets()->attach($ids->all());
        $this->assertSame(3, $request->fresh()->reservedAssetsCount());
        $this->assertSame(1, $request->fresh()->liveDueBackBeforeNeededByQuantity());
        $this->assertSame(1, $request->fresh()->liveProcurementShortfall());

        // An allocated asset with a due date must not reduce the estimate twice.
        $dueAsset = Asset::where('asset_tag', 'DEMO-RF-VN-004')->firstOrFail();
        $request->allocatedAssets()->attach($dueAsset->id);
        $this->assertSame(0, $request->fresh()->liveDueBackBeforeNeededByQuantity());
        $this->assertSame(1, $request->fresh()->liveProcurementShortfall());
        $this->actingAsForApi($request->user)->getJson(route('api.requests.index'))
            ->assertOk()->assertJsonPath('rows.0.procurement_shortfall', 1);
        $admin = User::withoutGlobalScopes()->where('username', 'demo-GSA')->firstOrFail();
        $this->actingAsForApi($admin)->getJson(route('api.requests.index', [
            'project_id' => $request->project_id, 'project_overview' => 1, 'overview' => 'grouped',
        ]))->assertOk()->assertJsonPath('rows.0.shortfall', 1);
    }

    public function test_each_rac_only_sees_and_can_allocate_assets_in_their_routed_scope(): void
    {
        $request = $this->demoRequest();
        $hardware = User::where('username', 'demo-RAC-RABAT-HARDWARE')->firstOrFail();
        $systems = User::where('username', 'demo-RAC-RABAT-SYSTEMS')->firstOrFail();
        $hardwareAsset = Asset::where('asset_tag', 'DEMO-RF-VN-001')->firstOrFail();
        $systemsAsset = Asset::where('asset_tag', 'DEMO-RF-VN-002')->firstOrFail();
        $api = route('api.assets.index', ['request_id' => $request->id, 'request_bucket' => 'reusable_now']);

        $this->actingAsForApi($hardware)->getJson($api)->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.id', $hardwareAsset->id);
        $this->actingAsForApi($systems)->getJson($api)->assertOk()->assertJsonPath('total', 2)
            ->assertJsonFragment(['id' => $systemsAsset->id]);
        $this->actingAs($hardware, 'web')->post(route('hardware.bulkcheckout.store'), [
            'request_id' => $request->id, 'selected_assets' => [$systemsAsset->id],
            'checkout_to_type' => 'user', 'assigned_user' => $request->user_id,
            'project_id' => $request->project_id, 'discipline_id' => $request->requested_discipline_id,
            'status_id' => Setting::rfqReservedStatusId(),
        ])->assertSessionHasErrors('selected_assets');
        $this->assertNull($systemsAsset->fresh()->assigned_to);
        $request->update(['quantity' => 1]);
        $this->post(route('hardware.bulkcheckout.store'), [
            'request_id' => $request->id, 'selected_assets' => [$hardwareAsset->id, $systemsAsset->id],
            'checkout_to_type' => 'user', 'assigned_user' => $request->user_id,
            'project_id' => $request->project_id, 'discipline_id' => $request->requested_discipline_id,
            'status_id' => Setting::rfqReservedStatusId(),
        ])->assertSessionHasErrors('selected_assets');
        $request->update(['quantity' => 5]);

        $valls = Company::withoutGlobalScopes()->where('name', 'Valls')->firstOrFail();
        $systemsDiscipline = Discipline::where('name', 'SYSTEMS')->firstOrFail();
        $request->coordinatorTargets()->create([
            'user_id' => $hardware->id, 'company_id' => $valls->id, 'discipline_id' => $systemsDiscipline->id,
        ]);
        $crossPair = Asset::factory()->create([
            'model_id' => $hardwareAsset->model_id, 'status_id' => $hardwareAsset->status_id,
            'company_id' => $valls->id, 'discipline_id' => $hardwareAsset->discipline_id,
        ]);
        $this->assertFalse($request->scopeAssetsToCoordinator(Asset::whereKey($crossPair->id), $hardware)->exists());

        $systemsAsset->update(['status_id' => Setting::rfqReservedStatusId()]);
        Asset::where('asset_tag', 'DEMO-RF-VN-003')->update(['status_id' => Setting::rfqReservedStatusId()]);
        $this->actingAsForApi($systems)->getJson($api)->assertOk()->assertJsonPath('total', 0);
        $this->getJson(route('api.rac-requests.index'))->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.scoped_available_count', 0);
    }

    public function test_group_estimate_uses_remaining_requests_deadline(): void
    {
        $request = $this->demoRequest();
        $request->update(['quantity' => 1, 'needed_by_date' => now()->addDay()]);
        $allocated = Asset::where('asset_tag', 'DEMO-RF-VN-001')->firstOrFail();
        Asset::whereIn('asset_tag', ['DEMO-RF-VN-001', 'DEMO-RF-VN-002', 'DEMO-RF-VN-003'])
            ->update(['status_id' => Setting::rfqReservedStatusId()]);
        $request->allocatedAssets()->attach($allocated->id);
        CheckoutRequest::factory()->forAssetModel()->create([
            'user_id' => $request->user_id, 'requestable_id' => $request->requestable_id,
            'project_id' => $request->project_id, 'company_id' => $request->company_id,
            'requested_discipline_id' => $request->requested_discipline_id,
            'quantity' => 1, 'needed_by_date' => now()->addDays(30),
        ]);
        $admin = User::where('username', 'demo-GSA')->firstOrFail();
        $this->actingAsForApi($admin)->getJson(route('api.requests.index', [
            'project_id' => $request->project_id, 'project_overview' => 1, 'overview' => 'grouped',
        ]))->assertOk()->assertJsonPath('rows.0.total_needed', 2)->assertJsonPath('rows.0.shortfall', 0);
    }

    public function test_group_estimate_matches_due_back_stock_to_each_deadline_once(): void
    {
        $request = $this->demoRequest();
        $request->update(['quantity' => 1, 'needed_by_date' => now()->addDay()]);
        Asset::whereIn('asset_tag', ['DEMO-RF-VN-001', 'DEMO-RF-VN-002', 'DEMO-RF-VN-003'])
            ->update(['status_id' => Setting::rfqReservedStatusId()]);
        CheckoutRequest::factory()->forAssetModel()->create([
            'user_id' => $request->user_id, 'requestable_id' => $request->requestable_id,
            'project_id' => $request->project_id, 'company_id' => $request->company_id,
            'requested_discipline_id' => $request->requested_discipline_id,
            'quantity' => 1, 'needed_by_date' => now()->addDays(30),
        ]);
        $admin = User::where('username', 'demo-GSA')->firstOrFail();
        $this->actingAsForApi($admin)->getJson(route('api.requests.index', [
            'project_id' => $request->project_id, 'project_overview' => 1, 'overview' => 'grouped',
        ]))->assertOk()->assertJsonPath('rows.0.total_needed', 2)->assertJsonPath('rows.0.shortfall', 1);
    }
}
