<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupLocation;
use App\Models\GroupMember;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\FirebaseService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GroupScheduledActivationTest extends TestCase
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
            '2025_10_27_191340_create_groups_table.php',
            '2025_10_27_191341_create_group_members_table.php',
            '2025_10_27_191342_create_group_locations_table.php',
            '2025_10_27_191357_create_group_sos_alerts_table.php',
            '2025_10_28_185024_add_last_notification_sent_at_to_group_members_table.php',
            '2026_12_13_000000_create_user_notifications_table.php',
            '2026_12_13_010000_add_incident_fields_to_group_members_table.php',
            '2026_12_13_010001_add_incident_key_to_user_notifications_table.php',
            '2026_12_13_020000_add_activates_at_to_groups_table.php',
            '2026_12_29_000000_add_soft_deletes_and_location_accuracy_to_groups.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
    }

    public function test_activate_scheduled_command_activates_due_groups_only_and_sends_group_activated(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 10:00:00'));
        $this->fakeFirebaseHttp();

        $owner = User::factory()->create([
            'name' => 'Owner Ar',
            'fcm_token' => 'owner-fcm-token',
            'preferred_language' => 'ar',
        ]);
        $activeMemberEn = User::factory()->create([
            'name' => 'Member En',
            'fcm_token' => 'member-en-fcm-token',
            'preferred_language' => 'en',
        ]);
        $memberNoToken = User::factory()->create([
            'name' => 'Member No Token',
            'fcm_token' => null,
            'preferred_language' => 'ar',
        ]);
        $leftMember = User::factory()->create([
            'name' => 'Left Member',
            'fcm_token' => 'left-member-fcm-token',
            'preferred_language' => 'en',
        ]);

        // Due group: activates_at <= now, is_active = false -> should activate & notify
        $dueGroup = $this->createGroupWithMembers($owner, [$activeMemberEn, $memberNoToken, $leftMember], [
            'name' => 'Makkah Trip',
            'is_active' => false,
            'activates_at' => now()->subMinute(),
        ]);
        GroupMember::where('group_id', $dueGroup->id)
            ->where('user_id', $leftMember->id)
            ->update(['status' => 'left']);

        // Future scheduled group: should NOT activate
        $futureAt = now()->addHours(3);
        $futureGroup = $this->createGroupWithMembers($owner, [$activeMemberEn], [
            'name' => 'Future Trip',
            'is_active' => false,
            'activates_at' => $futureAt,
        ]);

        // Already active group: should NOT notify
        $activeGroup = $this->createGroupWithMembers($owner, [$activeMemberEn], [
            'name' => 'Active Trip',
            'is_active' => true,
            'activates_at' => null,
        ]);

        // Inactive group with no schedule: should NOT activate
        $inactiveGroup = $this->createGroupWithMembers($owner, [$activeMemberEn], [
            'name' => 'Inactive Trip',
            'is_active' => false,
            'activates_at' => null,
        ]);

        $this->artisan('groups:activate-scheduled')->assertSuccessful();

        $dueGroup->refresh();
        $futureGroup->refresh();
        $activeGroup->refresh();
        $inactiveGroup->refresh();

        $this->assertTrue($dueGroup->is_active);
        $this->assertNull($dueGroup->activates_at);
        $this->assertSame('active', $dueGroup->status());

        $this->assertFalse($futureGroup->is_active);
        $this->assertTrue($futureAt->equalTo($futureGroup->activates_at));
        $this->assertSame('scheduled', $futureGroup->status());

        $this->assertTrue($activeGroup->is_active);
        $this->assertNull($activeGroup->activates_at);

        $this->assertFalse($inactiveGroup->is_active);
        $this->assertNull($inactiveGroup->activates_at);
        $this->assertSame('inactive', $inactiveGroup->status());

        // Exactly 2 FCM pushes: owner + activeMemberEn (leftMember skipped, memberNoToken has no token)
        Http::assertSentCount(2);

        $messagesByToken = collect(Http::recorded())
            ->map(fn ($entry) => $entry[0]['message'])
            ->keyBy('token');

        $this->assertTrue($messagesByToken->has('owner-fcm-token'));
        $this->assertTrue($messagesByToken->has('member-en-fcm-token'));
        $this->assertFalse($messagesByToken->has('left-member-fcm-token'));

        $ownerMessage = $messagesByToken->get('owner-fcm-token');
        $this->assertSame('group_activated', $ownerMessage['data']['type']);
        $this->assertSame((string) $dueGroup->id, $ownerMessage['data']['group_id']);
        $this->assertSame('Makkah Trip', $ownerMessage['data']['group_name']);
        $this->assertArrayHasKey('notification_id', $ownerMessage['data']);
        $this->assertStringContainsString('تم تفعيل المجموعة Makkah Trip', $ownerMessage['notification']['title']);

        $memberMessage = $messagesByToken->get('member-en-fcm-token');
        $this->assertSame('group_activated', $memberMessage['data']['type']);
        $this->assertSame((string) $dueGroup->id, $memberMessage['data']['group_id']);
        $this->assertSame('Makkah Trip', $memberMessage['data']['group_name']);
        $this->assertArrayHasKey('notification_id', $memberMessage['data']);
        $this->assertStringContainsString('Group Makkah Trip is now active', $memberMessage['notification']['title']);

        // Inbox rows recorded for all active members (owner, activeMemberEn, memberNoToken), not leftMember
        $ownerInbox = UserNotification::where('user_id', $owner->id)->get();
        $memberEnInbox = UserNotification::where('user_id', $activeMemberEn->id)->get();
        $memberNoTokenInbox = UserNotification::where('user_id', $memberNoToken->id)->get();

        $this->assertCount(1, $ownerInbox);
        $this->assertSame('group_activated', $ownerInbox->first()->type);
        $this->assertSame((string) $dueGroup->id, $ownerInbox->first()->data['group_id']);
        $this->assertSame('Makkah Trip', $ownerInbox->first()->data['group_name']);

        $this->assertCount(1, $memberEnInbox);
        $this->assertSame('group_activated', $memberEnInbox->first()->type);

        $this->assertCount(1, $memberNoTokenInbox);
        $this->assertSame('group_activated', $memberNoTokenInbox->first()->type);

        $this->assertSame(0, UserNotification::where('user_id', $leftMember->id)->count());

        // Re-running command is a no-op (no duplicate pushes)
        $this->artisan('groups:activate-scheduled')->assertSuccessful();
        Http::assertSentCount(2);
    }

    public function test_scheduled_group_forces_inactive_and_rejects_location_updates_with_422(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 10:00:00'));

        $owner = User::factory()->create(['fcm_token' => 'owner-fcm-token']);
        $member = User::factory()->create(['fcm_token' => 'member-fcm-token']);

        // Passing is_active=true with a future activates_at must still force is_active=false
        $scheduledGroup = $this->createGroupWithMembers($owner, [$member], [
            'is_active' => true,
            'activates_at' => now()->addDays(2),
        ]);

        $this->assertFalse($scheduledGroup->fresh()->is_active);
        $this->assertSame('scheduled', $scheduledGroup->fresh()->status());

        $firebase = $this->mock(FirebaseService::class);
        $firebase->shouldNotReceive('sendSafetyRadiusAlarm');
        $firebase->shouldNotReceive('sendToDevice');

        $memberToken = $member->createToken('mobile')->plainTextToken;

        // Single-group location update rejected with 422
        $this->withToken($memberToken)
            ->postJson("/api/groups/{$scheduledGroup->id}/location", [
                'latitude' => 24.7280,
                'longitude' => 46.6753,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        // Batch location update skips scheduled group
        $this->withToken($memberToken)
            ->postJson('/api/groups/locations', [
                'latitude' => 24.7280,
                'longitude' => 46.6753,
            ])
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertSame(0, GroupLocation::where('group_id', $scheduledGroup->id)->count());
    }

    public function test_status_endpoint_sets_and_clears_activates_at(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 10:00:00'));

        $owner = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->createGroupWithMembers($owner, [$member], ['is_active' => true]);

        $ownerToken = $owner->createToken('mobile')->plainTextToken;
        $memberToken = $member->createToken('mobile')->plainTextToken;

        // Non-owner forbidden
        $this->withToken($memberToken)
            ->patchJson("/api/groups/{$group->id}/status", [
                'activates_at' => now()->addDays(2)->toIso8601String(),
            ])
            ->assertForbidden();

        // Past activates_at rejected
        $this->withToken($ownerToken)
            ->patchJson("/api/groups/{$group->id}/status", [
                'activates_at' => now()->subMinute()->toIso8601String(),
            ])
            ->assertBadRequest();

        // Empty payload rejected
        $this->withToken($ownerToken)
            ->patchJson("/api/groups/{$group->id}/status", [])
            ->assertBadRequest();

        // Schedule with activates_at -> forces is_active=false, sets activates_at
        $scheduledAt = now()->addDays(3)->startOfSecond();
        $this->withToken($ownerToken)
            ->patchJson("/api/groups/{$group->id}/status", [
                'activates_at' => $scheduledAt->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.activates_at', $scheduledAt->toIso8601String())
            ->assertJsonPath('data.days_until_activation', 3);

        $group->refresh();
        $this->assertFalse($group->is_active);
        $this->assertTrue($scheduledAt->equalTo($group->activates_at));

        // Activate immediately (is_active=true) -> clears activates_at
        $this->withToken($ownerToken)
            ->patchJson("/api/groups/{$group->id}/status", [
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.activates_at', null)
            ->assertJsonPath('data.days_until_activation', null);

        $group->refresh();
        $this->assertTrue($group->is_active);
        $this->assertNull($group->activates_at);

        // Schedule again then deactivate without activates_at -> clears activates_at
        $secondSchedule = now()->addDays(5)->startOfSecond();
        $this->withToken($ownerToken)
            ->patchJson("/api/groups/{$group->id}/status", [
                'is_active' => false,
                'activates_at' => $secondSchedule->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.days_until_activation', 5);

        $this->withToken($ownerToken)
            ->patchJson("/api/groups/{$group->id}/status", [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.status', 'inactive')
            ->assertJsonPath('data.activates_at', null)
            ->assertJsonPath('data.days_until_activation', null);

        $group->refresh();
        $this->assertFalse($group->is_active);
        $this->assertNull($group->activates_at);
    }

    public function test_group_resource_fields_and_groups_index_ordering(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 10:00:00'));

        $owner = User::factory()->create();

        $inactiveGroup = $this->createGroupWithMembers($owner, [], [
            'name' => 'Inactive Group',
            'is_active' => false,
            'activates_at' => null,
        ]);
        $scheduledLater = $this->createGroupWithMembers($owner, [], [
            'name' => 'Scheduled Later',
            'is_active' => false,
            'activates_at' => now()->addDays(4)->startOfSecond(),
        ]);
        $scheduledToday = $this->createGroupWithMembers($owner, [], [
            'name' => 'Scheduled Today',
            'is_active' => false,
            'activates_at' => now()->addHours(2)->startOfSecond(),
        ]);
        $activeGroup = $this->createGroupWithMembers($owner, [], [
            'name' => 'Active Group',
            'is_active' => true,
            'activates_at' => null,
        ]);

        $response = $this->withToken($owner->createToken('mobile')->plainTextToken)
            ->getJson('/api/groups')
            ->assertOk();

        $data = collect($response->json('data'));

        // Order: active first, then scheduled (soonest first), then inactive
        $this->assertSame(
            [$activeGroup->id, $scheduledToday->id, $scheduledLater->id, $inactiveGroup->id],
            $data->pluck('id')->all()
        );

        $byId = $data->keyBy('id');

        // Active resource fields
        $this->assertSame('active', $byId[$activeGroup->id]['status']);
        $this->assertNull($byId[$activeGroup->id]['activates_at']);
        $this->assertNull($byId[$activeGroup->id]['days_until_activation']);

        // Scheduled today -> 0 whole calendar days (never negative)
        $this->assertSame('scheduled', $byId[$scheduledToday->id]['status']);
        $this->assertSame($scheduledToday->activates_at->toIso8601String(), $byId[$scheduledToday->id]['activates_at']);
        $this->assertSame(0, $byId[$scheduledToday->id]['days_until_activation']);

        // Scheduled 4 days from now -> 4 whole calendar days
        $this->assertSame('scheduled', $byId[$scheduledLater->id]['status']);
        $this->assertSame($scheduledLater->activates_at->toIso8601String(), $byId[$scheduledLater->id]['activates_at']);
        $this->assertSame(4, $byId[$scheduledLater->id]['days_until_activation']);

        // Inactive resource fields
        $this->assertSame('inactive', $byId[$inactiveGroup->id]['status']);
        $this->assertNull($byId[$inactiveGroup->id]['activates_at']);
        $this->assertNull($byId[$inactiveGroup->id]['days_until_activation']);
    }

    private function fakeFirebaseHttp(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/season/messages/1'])]);

        $firebase = $this->partialMock(FirebaseService::class);
        $firebase->shouldAllowMockingProtectedMethods()
            ->shouldReceive('getAccessToken')
            ->andReturn('test-token');
    }

    private function createGroupWithMembers(User $owner, array $members = [], array $overrides = []): Group
    {
        $group = Group::create(array_merge([
            'name' => 'Test Group',
            'description' => 'Trip',
            'owner_id' => $owner->id,
            'invite_code' => 'SEASON-' . strtoupper(substr(md5(uniqid('', true)), 0, 6)),
            'safety_radius' => 100,
            'notifications_enabled' => true,
            'is_active' => true,
        ], $overrides));

        GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
            'is_within_radius' => true,
        ]);

        foreach ($members as $member) {
            GroupMember::create([
                'group_id' => $group->id,
                'user_id' => $member->id,
                'role' => 'member',
                'status' => 'active',
                'is_within_radius' => true,
            ]);
        }

        return $group;
    }
}
