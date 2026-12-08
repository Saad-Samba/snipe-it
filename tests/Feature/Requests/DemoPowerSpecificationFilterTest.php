<?php

namespace Tests\Feature\Requests;

use App\Models\Category;
use App\Models\CustomField;
use App\Models\User;
use Database\Seeders\ReuseWorkflowDemoSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoPowerSpecificationFilterTest extends TestCase
{
    public function test_seeded_power_ratings_support_numeric_catalogue_filters(): void
    {
        Storage::fake('public');
        $this->seed(ReuseWorkflowDemoSeeder::class);

        $category = Category::withoutGlobalScopes()->where('name', 'Power Electronics Lab Equipment')->firstOrFail();
        $requester = User::withoutGlobalScopes()->where('username', 'demo-REQUESTER')->firstOrFail();
        $fields = CustomField::whereIn('name', [
            'Maximum output voltage (V)',
            'Maximum output current (A)',
            'Maximum output power (W)',
        ])->get()->keyBy('name');
        $this->assertCount(3, $fields);
        foreach ($fields as $field) {
            $this->assertSame('NUMERIC', $field->format);
            $this->assertTrue((bool) $field->show_in_requestable_list);
        }

        $this->actingAs($requester);
        foreach ([
            ['Maximum output voltage (V)', '>=', '50', 'PS 9080-60', 'E36313A'],
            ['Maximum output current (A)', '<=', '10', 'E36313A', 'PS 9080-60'],
            ['Maximum output power (W)', '>=', '1000', 'PS 9080-60', 'E36313A'],
        ] as [$name, $operator, $value, $included, $excluded]) {
            $this->get(route('requestable-assets', [
                'category_id' => $category->id,
                'specifications' => [['field_id' => $fields[$name]->id, 'operator' => $operator, 'value' => $value]],
            ]))->assertOk()->assertViewHas('models', fn ($models) => $models->total() === 1)
                ->assertSeeText($included)->assertDontSeeText($excluded);
        }
    }
}
