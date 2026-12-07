<?php

namespace Tests\Feature;

use App\Http\Middleware\SaveUserPreferredLanguage;
use App\Http\Middleware\UpdateUserLastActive;
use App\Models\Bag;
use App\Models\BagAnalysis;
use App\Models\BagItem;
use App\Models\ItemCategory;
use App\Models\User;
use App\Services\BagAnalysisService;
use App\Services\GeminiAIService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BagAnalysisCacheTest extends TestCase
{
    private User $user;
    private ItemCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureTablesExist();

        $this->withoutMiddleware(UpdateUserLastActive::class);
        $this->withoutMiddleware(SaveUserPreferredLanguage::class);

        $this->user = User::create([
            'name' => 'Smart Bag Tester',
            'email' => 'bag-tester-' . uniqid() . '@example.com',
            'password' => bcrypt('password'),
        ]);

        $this->category = ItemCategory::create([
            'name_en' => 'Clothing',
            'name_ar' => 'ملابس',
            'icon' => 'shirt',
            'icon_color' => '#000000',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($this->user, 'sanctum');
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
                $table->foreignId('bag_id')->constrained()->onDelete('cascade');
                $table->string('name');
                $table->decimal('weight', 8, 2)->default(0);
                $table->foreignId('item_category_id')->nullable()->constrained('item_categories')->onDelete('set null');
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

    private function createBagWithItem(array $bagOverrides = []): Bag
    {
        $bag = Bag::create(array_merge([
            'user_id' => $this->user->id,
            'name' => 'Gym Bag',
            'trip_type' => 'الجيم',
            'duration' => 3,
            'destination' => 'Cairo',
            'departure_date' => now()->addDays(5)->format('Y-m-d'),
            'max_weight' => 15.00,
            'total_weight' => 0,
            'status' => 'in_progress',
        ], $bagOverrides));

        BagItem::create([
            'bag_id' => $bag->id,
            'name' => 'Running Shoes',
            'weight' => 0.80,
            'item_category_id' => $this->category->id,
            'essential' => true,
            'packed' => false,
            'quantity' => 1,
        ]);

        return $bag->fresh('items');
    }

    private function sampleGeminiAnalysis(string $label = 'first'): array
    {
        return [
            'missing_items' => [
                [
                    'name' => "Suggested for {$label}",
                    'priority' => 'high',
                ],
            ],
            'extra_items' => [],
            'weight_optimization' => [
                'weight_saved' => 0.5,
            ],
            'additional_suggestions' => [
                "Tip {$label}",
            ],
            'smart_alert' => [
                'severity' => 'low',
                'message' => "Alert {$label}",
            ],
            'metadata' => [
                'analysis_id' => "gemini_{$label}",
                'confidence_score' => 0.92,
                'processing_time_ms' => 120,
                'ai_model' => 'gemini-2.0-flash-exp',
                'custom_key' => $label,
            ],
        ];
    }

    public function test_analyze_twice_without_changes_returns_cached_analysis(): void
    {
        $bag = $this->createBagWithItem();

        $this->partialMock(GeminiAIService::class)
            ->shouldReceive('analyzeBag')
            ->once()
            ->andReturn($this->sampleGeminiAnalysis('gym'));

        $first = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $first->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_fresh_analysis', true)
            ->assertJsonPath('data.metadata.custom_key', 'gym');

        $expectedFingerprint = app(BagAnalysisService::class)->computeBagFingerprint($bag->fresh('items'));
        $first->assertJsonPath('data.metadata.bag_fingerprint', $expectedFingerprint);

        $second = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $second->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_fresh_analysis', false)
            ->assertJsonPath('cached', true)
            ->assertJsonPath('data.id', $first->json('data.id'));
    }

    public function test_analyze_after_updating_bag_trip_type_runs_fresh_analysis(): void
    {
        $bag = $this->createBagWithItem(['trip_type' => 'الجيم']);

        $this->partialMock(GeminiAIService::class)
            ->shouldReceive('analyzeBag')
            ->twice()
            ->andReturn(
                $this->sampleGeminiAnalysis('gym'),
                $this->sampleGeminiAnalysis('work')
            );

        $first = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $first->assertCreated()
            ->assertJsonPath('is_fresh_analysis', true)
            ->assertJsonPath('data.missing_items.0.name', 'Suggested for gym');

        $this->putJson("/api/smart-bags/{$bag->id}", [
            'trip_type' => 'عمل',
        ])->assertOk();

        $second = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $second->assertCreated()
            ->assertJsonPath('is_fresh_analysis', true)
            ->assertJsonPath('data.missing_items.0.name', 'Suggested for work');

        $this->assertNotSame($first->json('data.id'), $second->json('data.id'));
        $this->assertNotSame(
            $first->json('data.metadata.bag_fingerprint'),
            $second->json('data.metadata.bag_fingerprint')
        );
    }

    public function test_analyze_after_adding_item_runs_fresh_analysis(): void
    {
        $bag = $this->createBagWithItem();

        $this->partialMock(GeminiAIService::class)
            ->shouldReceive('analyzeBag')
            ->twice()
            ->andReturn(
                $this->sampleGeminiAnalysis('one_item'),
                $this->sampleGeminiAnalysis('two_items')
            );

        $first = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $first->assertCreated()->assertJsonPath('is_fresh_analysis', true);

        BagItem::create([
            'bag_id' => $bag->id,
            'name' => 'Laptop Charger',
            'weight' => 0.45,
            'item_category_id' => $this->category->id,
            'essential' => true,
            'packed' => false,
            'quantity' => 1,
        ]);

        $second = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $second->assertCreated()
            ->assertJsonPath('is_fresh_analysis', true)
            ->assertJsonPath('data.missing_items.0.name', 'Suggested for two_items');

        $this->assertNotSame($first->json('data.id'), $second->json('data.id'));
    }

    public function test_analyze_with_force_reanalysis_runs_fresh_analysis(): void
    {
        $bag = $this->createBagWithItem();

        $this->partialMock(GeminiAIService::class)
            ->shouldReceive('analyzeBag')
            ->twice()
            ->andReturn(
                $this->sampleGeminiAnalysis('initial'),
                $this->sampleGeminiAnalysis('forced')
            );

        $first = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $first->assertCreated()->assertJsonPath('is_fresh_analysis', true);

        $second = $this->postJson("/api/smart-bags/{$bag->id}/analyze", [
            'force_reanalysis' => true,
        ]);
        $second->assertCreated()
            ->assertJsonPath('is_fresh_analysis', true)
            ->assertJsonPath('data.missing_items.0.name', 'Suggested for forced');

        $this->assertNotSame($first->json('data.id'), $second->json('data.id'));
    }

    public function test_existing_analysis_without_bag_fingerprint_is_treated_as_stale(): void
    {
        $bag = $this->createBagWithItem();

        $legacyAnalysis = BagAnalysis::create([
            'bag_id' => $bag->id,
            'missing_items' => [['name' => 'Legacy item', 'priority' => 'high']],
            'extra_items' => [],
            'weight_optimization' => [],
            'additional_suggestions' => [],
            'smart_alert' => [],
            'metadata' => ['ai_model' => 'gemini-2.0-flash-exp'],
            'confidence_score' => 0.8,
            'processing_time_ms' => 100,
            'ai_model' => 'gemini-2.0-flash-exp',
        ]);

        $this->partialMock(GeminiAIService::class)
            ->shouldReceive('analyzeBag')
            ->once()
            ->andReturn($this->sampleGeminiAnalysis('fresh_after_legacy'));

        $response = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $response->assertCreated()
            ->assertJsonPath('is_fresh_analysis', true)
            ->assertJsonPath('data.missing_items.0.name', 'Suggested for fresh_after_legacy');

        $this->assertNotSame($legacyAnalysis->id, $response->json('data.id'));
        $this->assertNotEmpty($response->json('data.metadata.bag_fingerprint'));
    }

    public function test_connection_exception_fallback_sets_is_stale_flag_accurately(): void
    {
        $bag = $this->createBagWithItem(['trip_type' => 'الجيم']);

        $mock = $this->partialMock(GeminiAIService::class);
        $mock->shouldReceive('analyzeBag')
            ->once()
            ->andReturn($this->sampleGeminiAnalysis('baseline'));
        $mock->shouldReceive('analyzeBag')
            ->twice()
            ->andThrow(new ConnectionException('Connection timed out'));

        $baseline = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $baseline->assertCreated();

        // Unchanged bag forced to reanalyze times out -> fallback is NOT stale
        $unchangedFallback = $this->postJson("/api/smart-bags/{$bag->id}/analyze", [
            'force_reanalysis' => true,
        ]);
        $unchangedFallback->assertOk()
            ->assertJsonPath('is_fresh_analysis', false)
            ->assertJsonPath('is_stale', false)
            ->assertJsonPath('warning', 'Connection timeout - showing cached analysis')
            ->assertJsonPath('data.id', $baseline->json('data.id'));

        // Bag changes, reanalyze times out -> fallback IS stale
        $bag->update(['trip_type' => 'عمل']);

        $staleFallback = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $staleFallback->assertOk()
            ->assertJsonPath('is_fresh_analysis', false)
            ->assertJsonPath('is_stale', true)
            ->assertJsonPath('warning', 'Connection timeout - showing cached analysis')
            ->assertJsonPath('data.id', $baseline->json('data.id'));
    }

    public function test_generic_exception_fallback_sets_is_stale_when_bag_changed(): void
    {
        $bag = $this->createBagWithItem(['destination' => 'Cairo']);

        $mock = $this->partialMock(GeminiAIService::class);
        $mock->shouldReceive('analyzeBag')
            ->once()
            ->andReturn($this->sampleGeminiAnalysis('baseline'));
        $mock->shouldReceive('analyzeBag')
            ->once()
            ->andThrow(new \RuntimeException('API quota exceeded'));

        $baseline = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $baseline->assertCreated();

        $bag->update(['destination' => 'Dubai']);

        $fallback = $this->postJson("/api/smart-bags/{$bag->id}/analyze");
        $fallback->assertOk()
            ->assertJsonPath('is_fresh_analysis', false)
            ->assertJsonPath('is_stale', true)
            ->assertJsonPath('warning', 'API quota exceeded - showing cached analysis')
            ->assertJsonPath('data.id', $baseline->json('data.id'));
    }
}
