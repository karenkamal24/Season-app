<?php

namespace Tests\Feature;

use App\Services\FirebaseService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirebaseServiceTest extends TestCase
{
    public function test_firebase_omits_empty_data_and_keeps_populated_data(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'test-message'])]);

        $firebase = $this->partialMock(FirebaseService::class);
        $firebase->shouldAllowMockingProtectedMethods()
            ->shouldReceive('getAccessToken')->andReturn('test-token');

        $firebase->sendToDevice('device-token', 'Title', 'Body');
        $firebase->sendToTopic('test-topic', 'Title', 'Body', []);
        $firebase->sendCustomMessage(['token' => 'device-token', 'data' => []]);
        $firebase->sendToDevice('device-token', 'Title', 'Body', ['id' => 42]);
        $firebase->sendSafetyRadiusAlarm('device-token', 'Title', 'Body');

        Http::assertSentCount(5);
        $requests = Http::recorded();

        foreach ($requests->take(3) as [$request]) {
            $this->assertArrayNotHasKey('data', $request['message']);
        }

        $this->assertSame(['id' => '42'], $requests[3][0]['message']['data']);
        $this->assertSame(['title' => 'Title', 'body' => 'Body'], $requests[4][0]['message']['data']);
    }
}
