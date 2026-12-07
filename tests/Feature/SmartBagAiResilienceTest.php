<?php

namespace Tests\Feature;

use App\Http\Middleware\CompressResponse;
use App\Http\Middleware\UpdateUserLastActive;
use App\Models\AiResponseBackup;
use App\Models\ItemCategory;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class SmartBagAiResilienceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->withoutMiddleware(UpdateUserLastActive::class);
        $this->actingAs(new User(['name' => 'Resilience Tester']));
    }

    public function test_suggest_items_timeout_never_returns_empty_list(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection timed out'));

        $response = $this->getJson('/api/smart-bags/ai/suggest-items?category=Electronics&language=en');

        $response->assertOk()->assertJsonPath('data.source', 'fallback');
        $this->assertFalse(Cache::has('smart_bag_ai_cooldown'));
        $items = $response->json('data.items');
        $this->assertIsArray($items);
        $this->assertNotEmpty($items);
        $this->assertArrayHasKey('name', $items[0]);
        $this->assertArrayHasKey('weight', $items[0]);
    }

    public function test_suggest_items_timeout_does_not_set_cooldown_and_retries_ai(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;
            if ($attempts === 1) {
                throw new ConnectionException('Connection timed out');
            }

            return Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '[{"name":"Power Bank","weight":250}]']]]]],
            ]);
        });

        $this->getJson('/api/smart-bags/ai/suggest-items?category=Electronics&language=en')
            ->assertOk()
            ->assertJsonPath('data.source', 'fallback');

        $this->assertFalse(Cache::has('smart_bag_ai_cooldown'));

        $this->getJson('/api/smart-bags/ai/suggest-items?category=Electronics&language=en')
            ->assertOk()
            ->assertJsonPath('data.source', 'ai')
            ->assertJsonPath('data.items.0.name', 'Power Bank');

        $this->assertSame(2, $attempts);
    }

    public function test_suggest_items_rate_limit_sets_cooldown_and_skips_next_ai_request(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => 'RESOURCE_EXHAUSTED'], 429)]);

        $this->getJson('/api/smart-bags/ai/suggest-items?category=Electronics&language=en')
            ->assertOk()
            ->assertJsonPath('data.source', 'fallback');

        $this->assertTrue(Cache::has('smart_bag_ai_cooldown'));

        $this->getJson('/api/smart-bags/ai/suggest-items?category=Electronics&language=en')
            ->assertOk()
            ->assertJsonPath('data.source', 'fallback');

        Http::assertSentCount(1);
    }

    public function test_suggest_items_persists_db_backup_and_serves_it_after_cache_clear(): void
    {
        if (!Schema::hasTable('ai_response_backups')) {
            Schema::create('ai_response_backups', function (Blueprint $table) {
                $table->id();
                $table->string('cache_key')->unique();
                $table->string('feature', 64)->index();
                $table->string('locale', 10)->default('ar');
                $table->json('payload');
                $table->string('source', 32)->default('ai');
                $table->timestamp('last_succeeded_at')->nullable();
                $table->timestamps();
            });
        }

        Http::fakeSequence()
            ->push([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => '[{"name":"Custom Travel Item","weight":350}]',
                        ]],
                    ],
                ]],
            ], 200)
            ->push(['error' => 'quota exceeded'], 429);

        $first = $this->getJson('/api/smart-bags/ai/suggest-items?category=Clothing&language=en');
        $first->assertOk()
            ->assertJsonPath('data.source', 'ai')
            ->assertJsonPath('data.items.0.name', 'Custom Travel Item')
            ->assertJsonPath('data.items.0.weight', 0.35);

        $this->assertNotNull(AiResponseBackup::getBackup('category_items:en:' . md5('clothing')));

        Cache::flush();

        $second = $this->getJson('/api/smart-bags/ai/suggest-items?category=Clothing&language=en');
        $second->assertOk()
            ->assertJsonPath('data.source', 'db_backup')
            ->assertJsonPath('data.items.0.name', 'Custom Travel Item')
            ->assertJsonPath('data.items.0.weight', 0.35);
    }

    public function test_compress_response_middleware_gzips_large_json_payloads(): void
    {
        $middleware = new CompressResponse();
        $request = Request::create('/api/test', 'GET', [], [], [], [
            'HTTP_ACCEPT_ENCODING' => 'gzip, deflate',
        ]);

        $largePayload = ['data' => str_repeat('season-app-performance-', 80)];
        $response = $middleware->handle($request, fn () => response()->json($largePayload));

        $this->assertSame('gzip', $response->headers->get('Content-Encoding'));
        $this->assertSame('Accept-Encoding', $response->headers->get('Vary'));

        $decoded = json_decode(gzdecode((string) $response->getContent()), true);
        $this->assertSame($largePayload, $decoded);
    }

    public function test_language_dependent_endpoint_sets_private_cache_and_appends_vary(): void
    {
        if (!Schema::hasTable('item_categories')) {
            Schema::create('item_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name_en');
                $table->string('name_ar')->nullable();
                $table->string('icon')->nullable();
                $table->string('icon_color')->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        for ($i = 1; $i <= 12; $i++) {
            ItemCategory::create([
                'name_en' => "Travel Category {$i} " . str_repeat('item ', 10),
                'name_ar' => "فئة السفر {$i}",
                'icon' => 'bag',
                'icon_color' => '#000000',
                'sort_order' => $i,
                'is_active' => true,
            ]);
        }

        $response = $this->withHeaders([
            'Accept-Language' => 'en',
            'Accept-Encoding' => 'gzip',
        ])->getJson('/api/item-categories');

        $response->assertOk();
        $this->assertSame('gzip', $response->headers->get('Content-Encoding'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));

        $vary = (string) $response->headers->get('Vary');
        $this->assertStringContainsString('Accept-Language', $vary);
        $this->assertStringContainsString('Accept-Encoding', $vary);
    }
}
