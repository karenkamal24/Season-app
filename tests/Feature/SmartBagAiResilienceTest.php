<?php

namespace Tests\Feature;

use App\Http\Middleware\CompressResponse;
use App\Http\Middleware\UpdateUserLastActive;
use App\Models\AiResponseBackup;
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
        $items = $response->json('data.items');
        $this->assertIsArray($items);
        $this->assertNotEmpty($items);
        $this->assertArrayHasKey('name', $items[0]);
        $this->assertArrayHasKey('weight', $items[0]);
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
}
