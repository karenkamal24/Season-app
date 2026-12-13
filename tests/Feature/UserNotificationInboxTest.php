<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserNotification;
use App\Services\FirebaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UserNotificationInboxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2025_10_16_103521_create_personal_access_tokens_table.php',
            '2025_10_27_170719_add_fcm_token_to_users_table.php',
            '2025_10_28_192221_add_last_active_at_to_users_table.php',
            '2025_10_29_190306_add_preferred_language_to_users_table.php',
            '2026_12_13_000000_create_user_notifications_table.php',
            '2026_12_13_010001_add_incident_key_to_user_notifications_table.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
    }

    public function test_user_notifications_endpoints_require_authentication(): void
    {
        $this->getJson('/api/user-notifications')->assertUnauthorized();
        $this->getJson('/api/user-notifications/unread-count')->assertUnauthorized();
        $this->postJson('/api/user-notifications/read-all')->assertUnauthorized();
        $this->deleteJson('/api/user-notifications')->assertUnauthorized();
    }

    public function test_firebase_service_persists_user_notifications_and_injects_notification_id(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/season/messages/1'])]);

        $userA = User::factory()->create(['fcm_token' => 'token-user-a']);
        $userB = User::factory()->create(['fcm_token' => 'token-user-b']);

        $firebase = $this->partialMock(FirebaseService::class);
        $firebase->shouldAllowMockingProtectedMethods()
            ->shouldReceive('getAccessToken')->andReturn('test-token');

        $firebase->sendToDevice('token-user-a', 'Alert Title', 'Alert Body', ['type' => 'out_of_range', 'group_id' => '5']);

        $stored = UserNotification::where('user_id', $userA->id)->first();
        $this->assertNotNull($stored);
        $this->assertSame('out_of_range', $stored->type);
        $this->assertSame('Alert Title', $stored->title);
        $this->assertSame('Alert Body', $stored->body);
        $this->assertNull($stored->read_at);

        $requests = Http::recorded();
        $this->assertSame((string) $stored->id, $requests[0][0]['message']['data']['notification_id']);

        $firebase->sendToAllUsers('Broadcast', 'Hello everyone', ['type' => 'announcement']);

        $this->assertSame(2, UserNotification::where('user_id', $userA->id)->count());
        $this->assertSame(1, UserNotification::where('user_id', $userB->id)->count());
    }

    public function test_firebase_service_upserts_by_incident_key_and_supports_skipping_recording(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/season/messages/1'])]);

        $user = User::factory()->create(['fcm_token' => 'token-incident-user']);

        $firebase = $this->partialMock(FirebaseService::class);
        $firebase->shouldAllowMockingProtectedMethods()
            ->shouldReceive('getAccessToken')->andReturn('test-token');

        $incidentKey = 'oor:10:20:1700000000';

        // 1st recorded send creates the inbox row and injects notification_id + incident_key
        $firebase->sendToDevice(
            'token-incident-user',
            'Initial Title',
            'Initial Body',
            ['type' => 'out_of_range', 'group_id' => '10'],
            $user->id,
            true,
            $incidentKey
        );

        $firstRow = UserNotification::where('user_id', $user->id)
            ->where('incident_key', $incidentKey)
            ->first();
        $this->assertNotNull($firstRow);

        // Mark row as read to verify upsert does not reset read_at
        $readAt = now()->subMinute()->startOfSecond();
        $firstRow->update(['read_at' => $readAt]);

        // 2nd recorded send with same incident_key updates existing row instead of inserting
        $firebase->sendToDevice(
            'token-incident-user',
            'Updated Title',
            'Updated Body',
            ['type' => 'out_of_range', 'group_id' => '10'],
            $user->id,
            true,
            $incidentKey
        );

        $this->assertSame(1, UserNotification::where('user_id', $user->id)->count());
        $firstRow->refresh();
        $this->assertSame('Updated Title', $firstRow->title);
        $this->assertSame('Updated Body', $firstRow->body);
        $this->assertTrue($readAt->equalTo($firstRow->read_at));

        // Unrecorded data-only reminder skips inbox persistence and omits notification_id
        $firebase->sendSafetyRadiusAlarm(
            'token-incident-user',
            'Reminder Title',
            'Reminder Body',
            ['type' => 'safety_radius_reminder', 'group_id' => '10'],
            $user->id,
            false,
            $incidentKey
        );

        $this->assertSame(1, UserNotification::where('user_id', $user->id)->count());

        $requests = Http::recorded();
        $this->assertSame($incidentKey, $requests[0][0]['message']['data']['incident_key']);
        $this->assertSame((string) $firstRow->id, $requests[0][0]['message']['data']['notification_id']);
        $this->assertSame((string) $firstRow->id, $requests[1][0]['message']['data']['notification_id']);
        $this->assertSame($incidentKey, $requests[2][0]['message']['data']['incident_key']);
        $this->assertArrayNotHasKey('notification_id', $requests[2][0]['message']['data']);
        $this->assertArrayNotHasKey('notification', $requests[2][0]['message']);
    }

    public function test_inbox_list_unread_count_read_read_all_delete_and_user_isolation(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $oldUnreadA = UserNotification::create([
            'user_id' => $userA->id,
            'type' => 'reminder',
            'title' => 'Old Unread',
            'body' => 'Body 1',
            'data' => ['reminder_id' => '1'],
        ]);
        $readA = UserNotification::create([
            'user_id' => $userA->id,
            'type' => 'out_of_range',
            'title' => 'Already Read',
            'body' => 'Body 2',
            'data' => ['group_id' => '2'],
            'read_at' => now()->subHour(),
        ]);
        $newestUnreadA = UserNotification::create([
            'user_id' => $userA->id,
            'type' => 'sos_alert',
            'title' => 'Newest Unread',
            'body' => 'Body 3',
            'data' => null,
        ]);

        DB::table('user_notifications')->where('id', $oldUnreadA->id)->update(['created_at' => now()->subMinutes(30)]);
        DB::table('user_notifications')->where('id', $readA->id)->update(['created_at' => now()->subMinutes(20)]);
        DB::table('user_notifications')->where('id', $newestUnreadA->id)->update(['created_at' => now()->subMinutes(10)]);

        $notifB1 = UserNotification::create([
            'user_id' => $userB->id,
            'type' => 'general',
            'title' => 'User B Notification 1',
            'body' => 'Private B1',
        ]);
        $notifB2 = UserNotification::create([
            'user_id' => $userB->id,
            'type' => 'general',
            'title' => 'User B Notification 2',
            'body' => 'Private B2',
        ]);

        $this->withToken($userA->createToken('mobile')->plainTextToken);

        // List: newest first, isolated to User A, includes pagination & unread_count
        $listResponse = $this->getJson('/api/user-notifications?page=1')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.current_page', 1)
            ->assertJsonPath('data.last_page', 1)
            ->assertJsonPath('data.unread_count', 2);

        $itemIds = collect($listResponse->json('data.items'))->pluck('id')->all();
        $this->assertSame([$newestUnreadA->id, $readA->id, $oldUnreadA->id], $itemIds);

        // Unread count
        $this->getJson('/api/user-notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 2);

        // Mark single notification read
        $markResponse = $this->postJson("/api/user-notifications/{$newestUnreadA->id}/read")
            ->assertOk()
            ->assertJsonPath('data.id', $newestUnreadA->id);

        $this->assertNotNull($markResponse->json('data.read_at'));
        $this->assertNotNull($newestUnreadA->fresh()->read_at);

        $this->getJson('/api/user-notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 1);

        // Isolation: User A cannot mark User B's notification read
        $this->postJson("/api/user-notifications/{$notifB1->id}/read")
            ->assertNotFound();
        $this->assertNull($notifB1->fresh()->read_at);

        // Mark all read
        $this->postJson('/api/user-notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.count', 0);

        $this->assertNotNull($oldUnreadA->fresh()->read_at);
        $this->assertNull($notifB1->fresh()->read_at);

        // Isolation: User A cannot delete User B's notification
        $this->deleteJson("/api/user-notifications/{$notifB1->id}")
            ->assertNotFound();
        $this->assertNotNull($notifB1->fresh());

        // Delete single own notification
        $this->deleteJson("/api/user-notifications/{$readA->id}")
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertNull(UserNotification::find($readA->id));

        // Delete all own notifications without affecting User B
        $this->deleteJson('/api/user-notifications')
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->assertSame(0, UserNotification::where('user_id', $userA->id)->count());
        $this->assertSame(2, UserNotification::where('user_id', $userB->id)->count());
        $this->assertNotNull($notifB2->fresh());
    }
}
