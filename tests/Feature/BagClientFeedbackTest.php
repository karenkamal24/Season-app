<?php

namespace Tests\Feature;

use App\Models\Bag;
use App\Models\ItemCategory;
use App\Models\User;
use App\Services\BagAnalysisService;
use App\Services\GeminiAIService;
use App\Support\BagWording;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BagClientFeedbackTest extends TestCase
{
    private User $user;
    private ItemCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2025_10_28_192221_add_last_active_at_to_users_table.php',
            '2025_10_29_190306_add_preferred_language_to_users_table.php',
            '2025_11_01_220002_create_item_categories_table.php',
            '2026_01_01_105108_create_bags_table.php',
            '2026_01_02_000000_alter_bags_table_trip_type_enum.php',
            '2026_01_01_105152_create_bag_analyses_table.php',
            '2026_12_29_010000_add_departure_time_to_bags_table.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        Schema::create('bag_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bag_id');
            $table->string('name');
            $table->decimal('weight', 8, 2)->default(0);
            $table->foreignId('item_category_id')->nullable();
            $table->boolean('essential')->default(false);
            $table->boolean('packed')->default(false);
            $table->text('notes')->nullable();
            $table->integer('quantity')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        $this->user = User::factory()->create();
        $this->category = ItemCategory::create(['name_en' => 'Other', 'name_ar' => 'أخرى', 'icon' => 'x', 'icon_color' => '#000000', 'sort_order' => 1, 'is_active' => true]);
        $this->actingAs($this->user, 'sanctum');
    }

    public function test_departure_time_is_saved_returned_and_editable(): void
    {
        $id = $this->postJson('/api/smart-bags', [
            'name' => 'Gym', 'trip_type' => 'الجيم', 'duration' => 1, 'destination' => 'Riyadh',
            'departure_date' => now()->addDay()->format('Y-m-d'), 'departure_time' => '18:30', 'max_weight' => 7,
        ])->assertCreated()->assertJsonPath('data.departure_time', '18:30')->json('data.id');

        $this->putJson("/api/smart-bags/{$id}", ['departure_time' => '07:05'])->assertOk()->assertJsonPath('data.departure_time', '07:05');
        // Older app versions do not send a time and must not erase it
        $this->putJson("/api/smart-bags/{$id}", ['name' => 'Gym 2'])->assertOk()->assertJsonPath('data.departure_time', '07:05');
        $this->putJson("/api/smart-bags/{$id}", ['departure_time' => '25:99'])->assertStatus(400);
    }

    public function test_bag_with_a_passed_date_can_be_edited_but_not_moved_into_the_past(): void
    {
        $bag = $this->bag(['departure_date' => now()->subDays(2)->format('Y-m-d')]);

        $this->putJson("/api/smart-bags/{$bag->id}", ['name' => 'New', 'departure_date' => now()->subDays(2)->format('Y-m-d')])->assertOk();
        $this->putJson("/api/smart-bags/{$bag->id}", ['departure_date' => now()->subDay()->format('Y-m-d')])->assertStatus(400);
    }

    public function test_analysis_points_to_real_items_and_drops_invented_ones(): void
    {
        $bag = $this->bag();
        $laptop = $this->item($bag, 'حاسوب محمول', 2);
        $towel = $this->item($bag, 'منشفة', 0.5);

        $analysis = $this->analyze($bag, [
            'extra_items' => [
                ['id' => 'extra_1', 'item_id_in_bag' => "item_{$laptop->id}", 'name' => 'لابتوب'],
                ['id' => 7, 'item_id_in_bag' => null, 'name' => 'منشفه'],
                ['id' => 9, 'item_id_in_bag' => 'item_9999', 'name' => 'خيمة'],
            ],
            'weight_optimization' => ['current_weight' => 99],
        ]);

        $this->assertSame([$laptop->id, $towel->id], array_column($analysis->extra_items, 'item_id'));
        $this->assertSame('حاسوب محمول', $analysis->extra_items[0]['name']);
        $this->assertEquals(2.5, $analysis->weight_optimization['current_weight']);

        $this->deleteJson("/api/smart-bags/{$bag->id}/items/{$analysis->extra_items[0]['item_id']}")->assertOk();
    }

    public function test_suggestions_stay_until_added_and_never_repeat_bag_items(): void
    {
        $bag = $this->bag();
        $this->item($bag, 'حذاء رياضي', 1);

        $first = $this->analyze($bag, ['missing_items' => [['name' => 'قارورة ماء'], ['name' => 'مناديل'], ['name' => 'حذاء رياضى']]]);
        $this->assertSame(['قارورة ماء', 'مناديل'], array_column($first->missing_items, 'name'));

        $this->item($bag, 'قارورة ماء', 1);
        $second = $this->analyze($bag->fresh(), ['missing_items' => [['name' => 'قفل']]]);
        $this->assertSame(['قفل', 'مناديل'], array_column($second->missing_items, 'name'));

        $bag->update(['trip_type' => 'عمل']);
        $third = $this->analyze($bag->fresh(), ['missing_items' => [['name' => 'بدلة']]]);
        $this->assertSame(['بدلة'], array_column($third->missing_items, 'name'));
    }

    public function test_reminder_wording_fits_the_bag_type(): void
    {
        $gym = BagWording::reminderBody('الجيم', 'نادي', 1, '30/12/2026', 'ar');
        $this->assertStringContainsString('تمرينك غدًا', $gym);
        $this->assertStringNotContainsString('سفر', $gym . BagWording::reminderTitle('الجيم', 'ar'));
        $this->assertStringContainsString('رحلتك بعد 3 أيام', BagWording::reminderBody('سياحة', 'x', 3, '-', 'ar'));
        $this->assertStringContainsString('موعدك اليوم', BagWording::reminderBody('غير معروف', 'x', 0, '-', 'ar'));
    }

    private function bag(array $overrides = []): Bag
    {
        return Bag::create(array_merge([
            'user_id' => $this->user->id, 'name' => 'Bag', 'trip_type' => 'الجيم', 'duration' => 1, 'destination' => 'Riyadh',
            'departure_date' => now()->addDays(3)->format('Y-m-d'), 'max_weight' => 7, 'status' => 'draft', 'preferences' => [],
        ], $overrides));
    }

    private function item(Bag $bag, string $name, float $weight)
    {
        return $bag->items()->create(['name' => $name, 'weight' => $weight, 'item_category_id' => $this->category->id, 'quantity' => 1]);
    }

    private function analyze(Bag $bag, array $aiAnswer)
    {
        $this->mock(GeminiAIService::class)->shouldReceive('analyzeBag')->once()->andReturn(['analysis_id' => 'x'] + $aiAnswer);

        return app(BagAnalysisService::class)->analyzeBag($bag->fresh());
    }
}
