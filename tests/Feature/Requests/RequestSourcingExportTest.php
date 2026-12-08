<?php

namespace Tests\Feature\Requests;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CheckoutRequest;
use App\Models\Category;
use App\Models\Company;
use App\Models\Discipline;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\User;
use Database\Seeders\ReuseWorkflowDemoSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class RequestSourcingExportTest extends TestCase
{
    public function test_demo_export_includes_seeded_rfq_and_anonymized_other_projects(): void
    {
        Notification::fake();
        Storage::fake('public');
        $this->seed(ReuseWorkflowDemoSeeder::class);
        $this->assertSame(0, Asset::where('asset_tag', 'like', 'DEMO-RF-%')->whereNull('project_id')->count());
        $this->assertFalse((bool) Project::where('name', 'DEMO - BDU')->firstOrFail()->is_rfq);
        $this->assertFalse((bool) Project::where('name', 'DEMO - VCU1')->firstOrFail()->is_rfq);
        $this->assertTrue((bool) Project::where('name', 'DEMO - C1A')->firstOrFail()->is_rfq);
        $this->assertSame('DEMO - BDU', Asset::where('asset_tag', 'DEMO-RF-VN-004')->firstOrFail()->project->name);
        $this->assertSame('DEMO - VCU1', Asset::where('asset_tag', 'DEMO-RF-VN-006')->firstOrFail()->project->name);
        $this->assertSame('DEMO - C1A', Asset::where('asset_tag', 'DEMO-RF-VN-005')->firstOrFail()->project->name);
        $requester = User::where('username', 'demo-REQUESTER')->firstOrFail();
        $project = Project::where('name', 'DEMO - BCM')->firstOrFail();
        $model = AssetModel::where('name', 'VN1630A')->firstOrFail();
        $request = CheckoutRequest::factory()->forAssetModel()->create([
            'user_id' => $requester->id, 'requestable_id' => $model->id,
            'project_id' => $project->id, 'needed_by_date' => now()->addDays(30),
        ]);

        $book = $this->workbook($this->actingAs($requester)->get(route('requests.submission-sourcing-export', $request)));
        $rows = collect(array_slice($book->getActiveSheet()->toArray(null, true, false), 1));
        $this->assertSame(1, $rows->where(0, 'Due Back')->where(1, 'Other projects / RFQs')->sum(4));
        $this->assertSame(1, $rows->where(0, 'In Use')->where(1, 'Other projects / RFQs')->sum(4));
        $this->assertSame(1, $rows->where(0, 'Reserved for Other RFQs')->where(1, 'Other projects / RFQs')->sum(4));
        $this->assertFalse($rows->pluck(1)->contains('DEMO - C1A'));
        $this->assertFalse($rows->pluck(1)->contains('No Project / RFQ'));
        $this->assertFalse($rows->pluck(1)->contains('Project Missing'));
        $book->disconnectWorksheets();

        $power = AssetModel::where('name', 'E36313A')->firstOrFail();
        $powerRequest = CheckoutRequest::factory()->forAssetModel()->create([
            'user_id' => $requester->id, 'requestable_id' => $power->id,
            'project_id' => $project->id, 'needed_by_date' => now()->addDays(30),
        ]);
        $book = $this->workbook($this->get(route('requests.submission-sourcing-export', $powerRequest)));
        $rows = collect(array_slice($book->getActiveSheet()->toArray(null, true, false), 1));
        $this->assertNotEmpty($rows);
        $this->assertEqualsCanonicalizing(['DEMO - BCM'], $rows->pluck(1)->unique()->values()->all());
        $book->disconnectWorksheets();
    }

    private function workbook($response)
    {
        $response->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'sourcing-test-');
        try {
            file_put_contents($path, $response->streamedContent());
            return IOFactory::load($path);
        } finally { unlink($path); }
    }

    private function seedRequest()
    {
        $admin = User::factory()->superuser()->create(['username' => 'admin']);
        $requester = User::factory()->viewAssets()->create(['username' => 'le-qa-requester']);
        $coordinator = User::factory()->viewAssets()->create(['username' => 'le-qa-coordinator']);
        User::factory()->viewAssets()->create(['username' => 'le-qa-outsider']);
        $site = Company::factory()->create(['name' => 'IEC']);
        $otherSite = Company::factory()->create();
        $discipline = Discipline::firstOrCreate(['name' => 'Export validation'], ['created_by' => $admin->id]);
        $rfq = Project::factory()->create(['name' => 'Request RFQ', 'is_rfq' => true, 'rfq_needed_by_date' => now()->addDays(14)]);
        $other = Project::factory()->create(['name' => 'Other Project']);
        $third = Project::factory()->create(['name' => 'Third Project']);
        $otherRfq = Project::factory()->create(['name' => 'Other RFQ', 'is_rfq' => true, 'rfq_needed_by_date' => now()->addDays(14)]);
        $anotherRfq = Project::factory()->create(['name' => 'Another RFQ', 'is_rfq' => true, 'rfq_needed_by_date' => now()->addDays(30)]);
        $model = AssetModel::factory()->create(['name' => 'VN1630A', 'reference_price' => 1200]);
        $assignedModel = AssetModel::factory()->create(['name' => 'LA-3080', 'reference_price' => 800]);
        $emptyModel = AssetModel::factory()->create(['name' => 'SM660-AR-11', 'reference_price' => 1900]);
        $ready = Statuslabel::factory()->rtd()->create();
        $reserved = Statuslabel::factory()->rtd()->create();
        $unavailable = Statuslabel::factory()->archived()->create();
        $settings = Setting::getSettings();
        $settings->forceFill(['default_currency' => 'EUR', 'full_multiple_companies_support' => 0, 'rfq_reserved_statuslabel_id' => $reserved->id])->save();
        Setting::$_cache = $settings->fresh();
        $neededBy = now()->addDays(14)->toDateString();
        $batch = 'cdd03130-26f8-4ab4-80f9-8da078114621';
        foreach ([$model, $assignedModel, $emptyModel] as $requestedModel) {
            $request = CheckoutRequest::factory()->forAssetModel()->create([
                'user_id' => $requester->id, 'requestable_id' => $requestedModel->id,
                'project_id' => $rfq->id, 'company_id' => $site->id,
                'submission_batch_id' => $batch, 'needed_by_date' => $neededBy, 'quantity' => 4,
            ]);
            if ($requestedModel->is($model)) {
                $request->coordinatorTargets()->create(['user_id' => $coordinator->id, 'company_id' => $site->id, 'discipline_id' => $discipline->id]);
                $mainRequest = $request;
            }
        }
        $base = ['model_id' => $model->id, 'company_id' => $site->id, 'status_id' => $ready->id];
        Asset::factory()->create($base + ['project_id' => $other->id]);
        foreach ([$other, $third] as $project) {
            Asset::factory()->assignedToUser()->create($base + ['project_id' => $project->id, 'expected_checkin' => now()->addDays(7)]);
        }
        foreach (range(1, 6) as $index) {
            Asset::factory()->assignedToUser()->create($base + [
                'asset_tag' => $index === 1 ? 'LE-QA-OTHER' : 'export-use-'.$index,
                'project_id' => $index === 2 ? null : $other->id,
            ]);
        }
        foreach ([$rfq, $otherRfq, $anotherRfq, $otherRfq] as $project) {
            Asset::factory()->create(array_merge($base, ['status_id' => $reserved->id, 'project_id' => $project->id]));
        }
        Asset::factory()->count(3)->create(array_merge($base, ['status_id' => $unavailable->id]));
        foreach ([$site, $otherSite] as $company) {
            Asset::factory()->assignedToUser()->create(['model_id' => $assignedModel->id, 'status_id' => $ready->id, 'company_id' => $company->id, 'project_id' => $other->id]);
        }
        return $mainRequest;
    }

    public function test_single_model_export_has_only_the_requested_columns_and_all_groups(): void
    {
        $request = $this->seedRequest();
        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin)->get(route('hardware.index', ['request_id' => $request->id, 'request_bucket' => 'reusable_now']))
            ->assertOk()->assertSee('Export Sourcing Breakdown');
        $response = $this->get(route('hardware.requests.sourcing-export', [
            'checkoutRequest' => $request->id, 'search' => 'unmatched', 'request_bucket' => 'reusable_now', 'limit' => 1,
        ]));
        $response->assertDownload('request-'.$request->id.'-sourcing-breakdown.xlsx');
        $book = $this->workbook($response);
        $this->assertSame(1, $book->getSheetCount());
        $sheet = $book->getActiveSheet();
        $this->assertSame('E', $sheet->getHighestColumn());
        $rows = collect($sheet->toArray(null, true, false));
        $this->assertSame(['Sourcing Group', 'Project / RFQ', 'Total Reference Price', 'Model', 'Quantity'], $rows->shift());
        $this->assertSame(19200.0, (float) $rows->sum(2));
        foreach (['Available Now' => 1200, 'Due Back' => 2400, 'In Use' => 7200,
            'Reserved for This RFQ' => 1200, 'Reserved for Other RFQs' => 3600, 'Unavailable' => 3600] as $group => $value) {
            $this->assertSame((float) $value, (float) $rows->where(0, $group)->sum(2));
        }
        $this->assertCount(2, $rows->where(0, 'Due Back'));
        $this->assertSame(1, $rows->where(0, 'Reserved for This RFQ')->sum(4));
        $this->assertSame(3, $rows->where(0, 'Reserved for Other RFQs')->sum(4));
        $this->assertSame($request->project->name, $rows->where(0, 'Reserved for This RFQ')->first()[1]);
        $this->assertTrue($rows->pluck(1)->contains('Project Missing'));
        $this->assertSame('n', $sheet->getCell('C2')->getDataType());
        $this->assertStringContainsString('EUR', $sheet->getStyle('C2')->getNumberFormat()->getFormatCode());
        $book->disconnectWorksheets();
    }

    public function test_submission_export_deduplicates_assets_across_repeated_model_lines(): void
    {
        $request = $this->seedRequest();
        CheckoutRequest::factory()->forAssetModel()->create([
            'user_id' => $request->user_id, 'submission_batch_id' => $request->submission_batch_id,
            'requestable_id' => $request->requestable_id, 'project_id' => $request->project_id,
            'needed_by_date' => $request->needed_by_date, 'quantity' => 3,
        ]);
        CheckoutRequest::factory()->forAssetModel()->create(['submission_batch_id' => $request->submission_batch_id]);
        $admin = User::where('username', 'admin')->firstOrFail();
        $book = $this->workbook($this->actingAs($admin)->get(route('requests.submission-sourcing-export', $request)));
        $this->assertSame(1, $book->getSheetCount());
        $rows = collect(array_slice($book->getActiveSheet()->toArray(null, true, false), 1));
        $this->assertSame(20800.0, (float) $rows->sum(2));
        $this->assertSame(18, $rows->sum(4));
        $this->assertCount(2, $rows->pluck(3)->unique());
        $this->assertSame(8800.0, (float) $rows->where(0, 'In Use')->sum(2));
        $book->disconnectWorksheets();
    }

    public function test_missing_prices_are_explicit_and_zero_is_not_missing(): void
    {
        $request = $this->seedRequest();
        AssetModel::where('name', 'LA-3080')->firstOrFail()->update(['reference_price' => null]);
        AssetModel::where('name', 'VN1630A')->firstOrFail()->update(['reference_price' => 0]);
        $admin = User::where('username', 'admin')->firstOrFail();
        $book = $this->workbook($this->actingAs($admin)->get(route('requests.submission-sourcing-export', $request)));
        $rows = collect(array_slice($book->getActiveSheet()->toArray(null, true, false), 1));
        $this->assertTrue($rows->where(0, 'In Use')->pluck(2)->contains('Unpriced'));
        $this->assertSame(0.0, (float) $rows->where(0, 'Available Now')->first()[2]);
        $book->disconnectWorksheets();
    }

    public function test_export_checks_all_line_permissions_and_shared_context(): void
    {
        $request = $this->seedRequest();
        foreach (['le-qa-requester', 'le-qa-outsider'] as $name) {
            $this->flushSession();
            $this->actingAs(User::where('username', $name)->firstOrFail())
                ->get(route('hardware.requests.sourcing-export', $request))->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::where('username', 'le-qa-coordinator')->firstOrFail())
            ->get(route('requests.submission-sourcing-export', $request))->assertForbidden();
        $other = CheckoutRequest::where('submission_batch_id', $request->submission_batch_id)->where('id', '!=', $request->id)->firstOrFail();
        $other->update(['needed_by_date' => now()->addDays(40)]);
        $this->flushSession();
        $this->actingAs(User::where('username', 'admin')->firstOrFail())
            ->get(route('requests.submission-sourcing-export', $request))->assertStatus(422);
        $other->forceFill(['needed_by_date' => $request->needed_by_date, 'canceled_at' => now()])->save();
        $book = $this->workbook($this->get(route('requests.submission-sourcing-export', $request)));
        $this->assertSame(19200.0, (float) collect(array_slice($book->getActiveSheet()->toArray(null, true, false), 1))->sum(2));
        $book->disconnectWorksheets();
    }

    public function test_export_respects_company_visibility_and_preserves_literal_project_names(): void
    {
        $request = $this->seedRequest();
        $asset = Asset::where('asset_tag', 'LE-QA-OTHER')->firstOrFail();
        $asset->project->update(['name' => '=UNTRUSTED()']);
        $settings = Setting::getSettings();
        $settings->full_multiple_companies_support = 1;
        $settings->save();
        Setting::$_cache = $settings->fresh();
        $coordinator = User::where('username', 'le-qa-coordinator')->firstOrFail();
        $coordinator->update(['company_id' => Company::withoutGlobalScopes()->where('name', 'IEC')->firstOrFail()->id]);
        $book = $this->workbook($this->actingAs($coordinator->fresh())->get(route('hardware.requests.sourcing-export', $request)));
        $sheet = $book->getActiveSheet();
        $visibleCount = Asset::visibleTo($coordinator->fresh())->where('assets.model_id', $request->requestable_id)->count();
        $rows = collect(array_slice($sheet->toArray(null, true, false), 1));
        $this->assertSame($visibleCount * 1200.0, (float) $rows->sum(2));
        foreach ($rows->values() as $i => $row) {
            if ($row[1] === '=UNTRUSTED()') { $this->assertSame('s', $sheet->getCell('B'.($i + 2))->getDataType()); }
        }
        $this->assertTrue($rows->pluck(1)->contains('=UNTRUSTED()'));
        $book->disconnectWorksheets();
    }

    public function test_family_manager_export_classifies_visible_cross_site_assets(): void
    {
        $request = $this->seedRequest();
        $manager = User::where('username', 'le-qa-coordinator')->firstOrFail();
        $model = AssetModel::findOrFail($request->requestable_id);
        $model->category->update(['manager_id' => $manager->id]);
        $manager->update(['company_id' => Company::where('name', 'IEC')->firstOrFail()->id]);
        $otherSite = Company::factory()->create();
        $project = Project::factory()->create(['name' => 'Cross-site export case']);
        $ready = Statuslabel::factory()->rtd()->create();
        Asset::factory()->create(['model_id' => $model->id, 'company_id' => $otherSite->id, 'project_id' => $project->id, 'status_id' => $ready->id]);
        Asset::factory()->assignedToUser()->create(['model_id' => $model->id, 'company_id' => $otherSite->id, 'project_id' => $project->id, 'status_id' => $ready->id, 'expected_checkin' => now()->addDays(7)]);
        $settings = Setting::getSettings();
        $settings->full_multiple_companies_support = 1;
        $settings->save();
        Setting::$_cache = $settings->fresh();

        $book = $this->workbook($this->actingAs($manager->fresh())->get(route('hardware.requests.sourcing-export', $request)));
        $rows = collect(array_slice($book->getActiveSheet()->toArray(null, true, false), 1))->where(1, $project->name);
        $this->assertSame(1, $rows->where(0, 'Available Now')->sum(4));
        $this->assertSame(1, $rows->where(0, 'Due Back')->sum(4));
        $this->assertSame(0, $rows->where(0, 'Unavailable')->sum(4));
        $book->disconnectWorksheets();
    }

    public function test_zero_inventory_export_contains_only_headers(): void
    {
        $this->seedRequest();
        $request = CheckoutRequest::where('requestable_id', AssetModel::where('name', 'SM660-AR-11')->firstOrFail()->id)->firstOrFail();
        $admin = User::where('username', 'admin')->firstOrFail();
        $book = $this->workbook($this->actingAs($admin)->get(route('hardware.requests.sourcing-export', $request)));
        $this->assertSame(1, $book->getSheetCount());
        $this->assertSame(1, $book->getActiveSheet()->getHighestRow());
        $book->disconnectWorksheets();
    }
    public function test_requester_can_export_own_submission_without_asset_view_and_without_other_project_names(): void
    {
        $request = $this->seedRequest();
        $owner = User::where('username', 'le-qa-requester')->firstOrFail();
        $owner->forceFill(['permissions' => json_encode(['models.request' => '1']), 'company_id' => $request->company_id])->save();
        Category::factory()->forAssets()->create(['manager_id' => $owner->id]);
        $settings = Setting::getSettings();
        $settings->full_multiple_companies_support = 1;
        $settings->save();
        Setting::$_cache = $settings->fresh();

        $this->actingAs($owner->fresh())->get(route('requests.index', ['submission_batch_id' => $request->submission_batch_id]))
            ->assertOk()->assertSee('Export Submission Sourcing');
        $book = $this->workbook($this->get(route('requests.submission-sourcing-export', $request)));
        $rows = collect(array_slice($book->getActiveSheet()->toArray(null, true, false), 1));
        $this->assertSame(18, $rows->sum(4));
        $this->assertSame(20800.0, (float) $rows->sum(2));
        $this->assertSame(8, $rows->where(0, 'In Use')->sum(4));
        $response = $this->actingAsForApi($owner->fresh())->getJson(route('api.requests.index', ['submission_batch_id' => $request->submission_batch_id]))->assertOk();
        foreach ($response->json('rows') as $line) {
            $this->assertSame($rows->where(0, 'In Use')->where(3, $line['name'])->sum(4), $line['assigned_candidates_count']);
            $this->assertNull($line['assigned_candidates_url']);
        }
        $this->assertCount(3, $response->json('rows'));
        $this->getJson(route('api.assets.index', ['request_id' => $request->id, 'request_bucket' => 'assigned_candidates']))->assertForbidden();
        $this->assertTrue($rows->pluck(1)->contains('Other projects / RFQs'));
        $this->assertFalse($rows->pluck(1)->contains('Other Project'));
        $this->assertFalse($rows->pluck(1)->contains('Other RFQ'));
        $this->assertTrue($rows->pluck(1)->contains('Request RFQ'));
        $book->disconnectWorksheets();
    }

    public function test_requester_export_requires_ownership_and_current_request_permission(): void
    {
        $request = $this->seedRequest();
        $owner = User::where('username', 'le-qa-requester')->firstOrFail();
        $other = User::where('username', 'le-qa-outsider')->firstOrFail();
        $owner->forceFill(['permissions' => json_encode(['models.request' => '1'])])->save();
        $other->forceFill(['permissions' => json_encode(['models.request' => '1'])])->save();
        $this->actingAs($other)->get(route('requests.submission-sourcing-export', $request))->assertForbidden();
        $owner->forceFill(['permissions' => '{}'])->save();
        $this->actingAs($owner->fresh())->get(route('requests.submission-sourcing-export', $request))->assertForbidden();
    }

}
