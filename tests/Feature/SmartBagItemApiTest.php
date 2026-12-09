<?php

namespace Tests\Feature;

use App\Http\Middleware\SaveUserPreferredLanguage;
use App\Http\Middleware\UpdateUserLastActive;
use App\Models\Bag;
use App\Models\BagItem;
use App\Models\ItemCategory;
use App\Models\User;
use App\Services\GeminiAIService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SmartBagItemApiTest extends TestCase
{
    private User $user;
    private ItemCategory $category;
    private Bag $bag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureTablesExist();
        $this->withoutMiddleware([UpdateUserLastActive::class, SaveUserPreferredLanguage::class]);
        $this->user = User::create([
            'name' => 'Bag API Tester', 'email' => 'bag-api-' . uniqid() . '@example.com', 'password' => bcrypt('password'),
        ]);
        $this->category = ItemCategory::create([
            'name_en' => 'Clothing', 'name_ar' => 'ملابس', 'icon' => 'shirt', 'icon_color' => '#000000', 'sort_order' => 1, 'is_active' => true,
        ]);
        $this->actingAs($this->user, 'sanctum');
        $this->bag = $this->createBag();
    }

    private function ensureTablesExist(): void
    {
        if (!Schema::hasTable('users')) {
            (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
        }
        if (!Schema::hasTable('item_categories')) {
            (require database_path('migrations/2025_11_01_220002_create_item_categories_table.php'))->up();
        }
        if (!Schema::hasTable('bags')) {
            (require database_path('migrations/2026_01_01_105108_create_bags_table.php'))->up();
            (require database_path('migrations/2026_01_02_000000_alter_bags_table_trip_type_enum.php'))->up();
        }
        if (!Schema::hasTable('bag_items')) {
            Schema::create('bag_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bag_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->decimal('weight', 8, 2)->default(0);
                $table->foreignId('item_category_id')->nullable()->constrained('item_categories')->nullOnDelete();
                $table->boolean('essential')->default(false);
                $table->boolean('packed')->default(false);
                $table->text('notes')->nullable();
                $table->integer('quantity')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }
        if (!Schema::hasTable('bag_analyses')) {
            (require database_path('migrations/2026_01_01_105152_create_bag_analyses_table.php'))->up();
        }
    }

    private function createBag(): Bag
    {
        return Bag::create([
            'user_id' => $this->user->id, 'name' => 'Test Bag', 'trip_type' => 'الجيم', 'duration' => 2,
            'destination' => 'Cairo', 'departure_date' => now()->addDays(5)->format('Y-m-d'), 'max_weight' => 20,
            'total_weight' => 0, 'status' => 'in_progress',
        ]);
    }

    private function itemData(string $name = 'Socks', int $quantity = 1): array
    {
        return ['name' => $name, 'weight' => 0.2, 'item_category_id' => $this->category->id, 'quantity' => $quantity];
    }

    public function test_bag_status_code_is_raw_and_status_remains_translated_for_arabic_and_english(): void
    {
        $this->getJson('/api/smart-bags/' . $this->bag->id, ['Accept-Language' => 'ar'])
            ->assertOk()->assertJsonPath('data.status', 'قيد التجهيز')->assertJsonPath('data.status_code', 'in_progress');
        $this->getJson('/api/smart-bags/' . $this->bag->id, ['Accept-Language' => 'en'])
            ->assertOk()->assertJsonPath('data.status', 'In Progress')->assertJsonPath('data.status_code', 'in_progress');
    }

    public function test_partial_item_update_keeps_omitted_fields_and_recalculates_weight(): void
    {
        $item = $this->bag->items()->create($this->itemData('Socks', 2));
        $this->bag->recalculateWeight();

        $this->putJson("/api/smart-bags/{$this->bag->id}/items/{$item->id}", ['quantity' => 4])
            ->assertOk()->assertJsonPath('data.name', 'Socks')->assertJsonPath('data.weight', 0.2)
            ->assertJsonPath('data.item_category_id', $this->category->id)->assertJsonPath('data.quantity', 4);
        $this->assertEquals(0.8, (float) $this->bag->fresh()->total_weight);
        $this->putJson("/api/smart-bags/{$this->bag->id}/items/{$item->id}", ['quantity' => 0])->assertStatus(400)->assertJsonPath('status', 400);
    }

    public function test_regular_add_merges_normalized_arabic_variants_and_updates_total_weight(): void
    {
        $this->postJson("/api/smart-bags/{$this->bag->id}/items", $this->itemData('جوارب', 2))
            ->assertCreated()->assertJsonPath('data.merged', false);
        $this->postJson("/api/smart-bags/{$this->bag->id}/items", $this->itemData(' جوارِب ', 3))
            ->assertCreated()->assertJsonPath('data.merged', true)->assertJsonPath('data.quantity', 5);
        $this->assertSame(1, $this->bag->items()->count());
        $this->assertEquals(1.0, (float) $this->bag->fresh()->total_weight);

        $this->postJson("/api/smart-bags/{$this->bag->id}/items", $this->itemData('Hat'))
            ->assertCreated()->assertJsonPath('data.merged', false);
        $this->assertSame(2, $this->bag->items()->count());
    }

    public function test_ai_add_merges_duplicate_without_calling_gemini_and_accepts_optional_category(): void
    {
        $this->mock(GeminiAIService::class)->shouldNotReceive('suggestItemsForCategory');

        $this->postJson("/api/smart-bags/{$this->bag->id}/ai/add-item", [
            'item_name' => 'جوارب', 'weight' => 0.2, 'quantity' => 2, 'item_category_id' => $this->category->id,
        ])->assertCreated()->assertJsonPath('data.merged', false);
        $this->postJson("/api/smart-bags/{$this->bag->id}/ai/add-item", [
            'item_name' => ' جوارِب ', 'weight' => 0.2, 'quantity' => 3,
        ])->assertCreated()->assertJsonPath('data.merged', true)->assertJsonPath('data.item.quantity', 5);

        $this->assertSame(1, $this->bag->items()->count());
        $this->assertSame($this->category->id, $this->bag->items()->first()->item_category_id);
        $this->assertEquals(1.0, (float) $this->bag->fresh()->total_weight);
    }
}
