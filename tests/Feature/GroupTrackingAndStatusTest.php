<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupLocation;
use App\Models\GroupMember;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\FirebaseService;
use App\Services\GroupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GroupTrackingAndStatusTest extends TestCase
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

    public function test_single_inbox_row_per_incident_across_repeated_out_of_range_updates(): void
    {
        $this->freezeSecond();
        $this->fakeFirebaseHttp();

        $owner = User::factory()->create([
            'name' => 'Owner User',
            'fcm_token' => 'owner-fcm-token',
            'preferred_language' => 'ar',
        ]);
        $memberA = User::factory()->create([
            'name' => 'Member A',
            'fcm_token' => 'member-a-fcm-token',
            'preferred_language' => 'en',
        ]);
        $memberB = User::factory()->create([
            'name' => 'Member B',
            'fcm_token' => 'member-b-fcm-token',
            'preferred_language' => 'en',
        ]);

        $group = $this->createGroupWithMembers($owner, [$memberA, $memberB], ['safety_radius' => 100]);
        $this->setFreshOwnerCenter($group, $owner, 24.7136, 46.6753);

        $this->withToken($memberA->createToken('mobile')->plainTextToken);

        // 1st out-of-range update (~1.6 km away) -> 1 alarm to owner + 1 out_of_range to memberB + 1 self_out_of_range to memberA
        $startedAt = now()->copy();
        $expectedIncidentKey = GroupService::outOfRangeIncidentKey($group->id, $memberA->id, $startedAt);

        $this->postJson("/api/groups/{$group->id}/location", [
            'latitude' => 24.7280,
            'longitude' => 46.6753,
        ])->assertOk();

        Http::assertSentCount(3);

        $memberRecord = GroupMember::where('group_id', $group->id)
            ->where('user_id', $memberA->id)
            ->firstOrFail();

        $this->assertFalse($memberRecord->is_within_radius);
        $this->assertTrue($startedAt->equalTo($memberRecord->out_of_range_since));
        $this->assertNull($memberRecord->alert_acknowledged_at);
        $this->assertTrue($startedAt->equalTo($memberRecord->last_notification_sent_at));

        $ownerInbox = UserNotification::where('user_id', $owner->id)->get();
        $memberBInbox = UserNotification::where('user_id', $memberB->id)->get();
        $this->assertCount(1, $ownerInbox);
        $this->assertCount(1, $memberBInbox);
        $this->assertSame(
            ['self_out_of_range'],
            UserNotification::where('user_id', $memberA->id)->pluck('type')->all()
        );

        $ownerRow = $ownerInbox->first();
        $memberBRow = $memberBInbox->first();
        $this->assertSame($expectedIncidentKey, $ownerRow->incident_key);
        $this->assertSame('safety_radius_alert', $ownerRow->type);
        $this->assertStringContainsString('1.6 كم', $ownerRow->body);
        $this->assertSame($expectedIncidentKey, $memberBRow->incident_key);
        $this->assertSame('out_of_range', $memberBRow->type);
        $this->assertStringContainsString('1.6 km', $memberBRow->body);

        // Mark memberB's row read to verify later updates never reset read_at
        $readAt = now()->copy();
        $memberBRow->update(['read_at' => $readAt]);
        $initialUpdatedAt = $ownerRow->updated_at->copy();

        // 2 minutes later: still out of range, moved further (~3.2 km away)
        $this->travel(2)->minutes();
        $this->refreshOwnerCenterTimestamp($group, $owner);

        $this->postJson("/api/groups/{$group->id}/location", [
            'latitude' => 24.7424,
            'longitude' => 46.6753,
        ])->assertOk();

        // Still only the initial 3 pushes (no repeat push to anyone)
        Http::assertSentCount(3);

        // Still 1 row per recipient (same IDs), bodies updated, updated_at touched, read_at preserved
        $this->assertSame(1, UserNotification::where('user_id', $owner->id)->count());
        $this->assertSame(1, UserNotification::where('user_id', $memberB->id)->count());

        $ownerRow->refresh();
        $memberBRow->refresh();

        $this->assertStringContainsString('3.2 كم', $ownerRow->body);
        $this->assertTrue($ownerRow->updated_at->greaterThan($initialUpdatedAt));
        $this->assertNull($ownerRow->read_at);

        $this->assertStringContainsString('3.2 km', $memberBRow->body);
        $this->assertTrue($readAt->equalTo($memberBRow->read_at));
    }

    public function test_reminder_sent_only_to_owner_after_five_minutes_and_not_recorded_in_inbox(): void
    {
        $this->freezeSecond();
        $this->fakeFirebaseHttp();

        $owner = User::factory()->create([
            'name' => 'Owner User',
            'fcm_token' => 'owner-fcm-token',
            'preferred_language' => 'en',
        ]);
        $memberA = User::factory()->create([
            'name' => 'Member A',
            'fcm_token' => 'member-a-fcm-token',
            'preferred_language' => 'en',
        ]);
        $memberB = User::factory()->create([
            'name' => 'Member B',
            'fcm_token' => 'member-b-fcm-token',
            'preferred_language' => 'en',
        ]);

        $group = $this->createGroupWithMembers($owner, [$memberA, $memberB], ['safety_radius' => 100]);
        $this->setFreshOwnerCenter($group, $owner, 24.7136, 46.6753);

        $this->withToken($memberA->createToken('mobile')->plainTextToken);

        $startedAt = now()->copy();
        $expectedIncidentKey = GroupService::outOfRangeIncidentKey($group->id, $memberA->id, $startedAt);

        // Initial in -> out transition
        $this->postJson("/api/groups/{$group->id}/location", [
            'latitude' => 24.7280,
            'longitude' => 46.6753,
        ])->assertOk();

        Http::assertSentCount(3);
        $this->assertSame(1, UserNotification::where('user_id', $owner->id)->count());
        $this->assertSame(1, UserNotification::where('user_id', $memberB->id)->count());

        // After 4 minutes (< 5 min) -> NO reminder yet
        $this->travel(4)->minutes();
        $this->refreshOwnerCenterTimestamp($group, $owner);

        $this->postJson("/api/groups/{$group->id}/location", [
            'latitude' => 24.7280,
            'longitude' => 46.6753,
        ])->assertOk();

        Http::assertSentCount(3);

        // After 1 more minute (5 minutes total) -> owner-only DATA-ONLY reminder, NOT recorded in inbox
        $this->travel(1)->minutes();
        $this->refreshOwnerCenterTimestamp($group, $owner);

        $this->postJson("/api/groups/{$group->id}/location", [
            'latitude' => 24.7350,
            'longitude' => 46.6753,
        ])->assertOk();

        Http::assertSentCount(4);

        $requests = Http::recorded();
        $reminderMessage = $requests[3][0]['message'];

        $this->assertSame('owner-fcm-token', $reminderMessage['token']);
        $this->assertArrayNotHasKey('notification', $reminderMessage);
        $this->assertSame('safety_radius_reminder', $reminderMessage['data']['type']);
        $this->assertSame($expectedIncidentKey, $reminderMessage['data']['incident_key']);
        $this->assertSame((string) $group->id, $reminderMessage['data']['group_id']);
        $this->assertSame((string) $memberA->id, $reminderMessage['data']['user_id']);
        $this->assertSame('Member A', $reminderMessage['data']['user_name']);
        $this->assertSame('100', $reminderMessage['data']['safety_radius']);
        $this->assertSame($group->name, $reminderMessage['data']['group_name']);
        $this->assertTrue(ctype_digit((string) $reminderMessage['data']['distance']));
        $this->assertArrayNotHasKey('notification_id', $reminderMessage['data']);

        // Reminder must NOT create a new inbox row
        $this->assertSame(1, UserNotification::where('user_id', $owner->id)->count());
        $this->assertSame(1, UserNotification::where('user_id', $memberB->id)->count());

        $memberRecord = GroupMember::where('group_id', $group->id)
            ->where('user_id', $memberA->id)
            ->firstOrFail();
        $this->assertTrue(now()->equalTo($memberRecord->last_notification_sent_at));

        // 3 minutes after reminder -> still within cooldown, no new reminder
        $this->travel(3)->minutes();
        $this->refreshOwnerCenterTimestamp($group, $owner);

        $this->postJson("/api/groups/{$group->id}/location", [
            'latitude' => 24.7350,
            'longitude' => 46.6753,
        ])->assertOk();

        Http::assertSentCount(4);
    }

    public function test_acknowledge_endpoint_is_owner_only_marks_owner_inbox_read_and_stops_reminders(): void
    {
        $this->freezeSecond();
        $this->fakeFirebaseHttp();

        $owner = User::factory()->create(['fcm_token' => 'owner-fcm-token', 'preferred_language' => 'en']);
        $memberA = User::factory()->create(['fcm_token' => 'member-a-fcm-token', 'preferred_language' => 'en']);
        $memberB = User::factory()->create(['fcm_token' => 'member-b-fcm-token', 'preferred_language' => 'en']);
        $outsider = User::factory()->create(['fcm_token' => 'outsider-fcm-token']);

        $group = $this->createGroupWithMembers($owner, [$memberA, $memberB], ['safety_radius' => 100]);
        $this->setFreshOwnerCenter($group, $owner, 24.7136, 46.6753);

        // Member A goes out of range
        $this->withToken($memberA->createToken('mobile')->plainTextToken)
            ->postJson("/api/groups/{$group->id}/location", [
                'latitude' => 24.7280,
                'longitude' => 46.6753,
            ])->assertOk();

        Http::assertSentCount(3);

        $ownerRow = UserNotification::where('user_id', $owner->id)->firstOrFail();
        $memberBRow = UserNotification::where('user_id', $memberB->id)->firstOrFail();
        $this->assertNull($ownerRow->read_at);
        $this->assertNull($memberBRow->read_at);

        // Non-owner cannot acknowledge -> 403
        $this->withToken($memberB->createToken('mobile')->plainTextToken)
            ->postJson("/api/groups/{$group->id}/members/{$memberA->id}/acknowledge-alert")
            ->assertForbidden();

        // Owner acknowledging a non-member -> 404
        $ownerToken = $owner->createToken('mobile')->plainTextToken;
        $this->withToken($ownerToken)
            ->postJson("/api/groups/{$group->id}/members/{$outsider->id}/acknowledge-alert")
            ->assertNotFound();

        // Owner acknowledges memberA -> 200, sets alert_acknowledged_at, marks owner's inbox row read
        $this->withToken($ownerToken)
            ->postJson("/api/groups/{$group->id}/members/{$memberA->id}/acknowledge-alert")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.group_id', $group->id)
            ->assertJsonPath('data.user_id', $memberA->id)
            ->assertJsonPath('data.incident_key', $ownerRow->incident_key);

        $memberRecord = GroupMember::where('group_id', $group->id)
            ->where('user_id', $memberA->id)
            ->firstOrFail();
        $this->assertNotNull($memberRecord->alert_acknowledged_at);
        $this->assertNotNull($ownerRow->fresh()->read_at);
        $this->assertNull($memberBRow->fresh()->read_at);

        // 6 minutes later, member A still out of range -> NO reminder sent because alert was acknowledged
        $this->travel(6)->minutes();
        $this->refreshOwnerCenterTimestamp($group, $owner);

        $this->withToken($memberA->createToken('mobile')->plainTextToken)
            ->postJson("/api/groups/{$group->id}/location", [
                'latitude' => 24.7300,
                'longitude' => 46.6753,
            ])->assertOk();

        Http::assertSentCount(3);
        $this->assertNotNull($ownerRow->fresh()->read_at);
    }

    public function test_back_in_range_notifies_owner_and_members_and_clears_incident_state(): void
    {
        $this->freezeSecond();
        $this->fakeFirebaseHttp();

        $owner = User::factory()->create(['fcm_token' => 'owner-fcm-token', 'preferred_language' => 'en']);
        $memberA = User::factory()->create(['name' => 'Member A', 'fcm_token' => 'member-a-fcm-token']);
        $memberB = User::factory()->create(['fcm_token' => 'member-b-fcm-token', 'preferred_language' => 'ar']);

        $group = $this->createGroupWithMembers($owner, [$memberA, $memberB], ['safety_radius' => 100]);
        $this->setFreshOwnerCenter($group, $owner, 24.7136, 46.6753);

        $memberToken = $memberA->createToken('mobile')->plainTextToken;

        // 1. Go out of range
        $this->withToken($memberToken)
            ->postJson("/api/groups/{$group->id}/location", [
                'latitude' => 24.7280,
                'longitude' => 46.6753,
            ])->assertOk();

        // Owner acknowledges
        $this->withToken($owner->createToken('mobile')->plainTextToken)
            ->postJson("/api/groups/{$group->id}/members/{$memberA->id}/acknowledge-alert")
            ->assertOk();

        Http::assertSentCount(3);

        // 2. Return back within safety radius
        $this->travel(2)->minutes();
        $this->refreshOwnerCenterTimestamp($group, $owner);
        $returnedAt = now()->copy();
        $expectedBackKey = GroupService::backInRangeIncidentKey($group->id, $memberA->id, $returnedAt);

        $this->withToken($memberToken)
            ->postJson("/api/groups/{$group->id}/location", [
                'latitude' => 24.7137,
                'longitude' => 46.6753,
            ])->assertOk();

        // 3 initial pushes + 2 back_in_range pushes (owner + memberB)
        Http::assertSentCount(5);

        $backRequests = collect(Http::recorded())->slice(3)->values();
        $backTokens = $backRequests->map(fn ($entry) => $entry[0]['message']['token'])->sort()->values()->all();
        $this->assertSame(['member-b-fcm-token', 'owner-fcm-token'], $backTokens);

        foreach ($backRequests as [$request]) {
            $data = $request['message']['data'];
            $this->assertSame('back_in_range', $data['type']);
            $this->assertSame((string) $group->id, $data['group_id']);
            $this->assertSame((string) $memberA->id, $data['user_id']);
            $this->assertSame($expectedBackKey, $data['incident_key']);
            $this->assertArrayHasKey('notification_id', $data);
        }

        // Each recipient has 1 back_in_range inbox row with its own incident_key
        $this->assertSame(1, UserNotification::where('user_id', $owner->id)->where('incident_key', $expectedBackKey)->count());
        $this->assertSame(1, UserNotification::where('user_id', $memberB->id)->where('incident_key', $expectedBackKey)->count());

        // Member incident tracking state is completely cleared
        $memberRecord = GroupMember::where('group_id', $group->id)
            ->where('user_id', $memberA->id)
            ->firstOrFail();

        $this->assertTrue($memberRecord->is_within_radius);
        $this->assertNull($memberRecord->out_of_range_since);
        $this->assertNull($memberRecord->alert_acknowledged_at);
        $this->assertNull($memberRecord->last_notification_sent_at);
    }

    public function test_batch_locations_endpoint_updates_active_groups_and_skips_inactive_and_left_groups(): void
    {
        $this->freezeSecond();
        $this->fakeFirebaseHttp();

        $user = User::factory()->create(['name' => 'Traveler', 'fcm_token' => 'traveler-token']);
        $ownerInRange = User::factory()->create(['fcm_token' => 'owner-in-token']);
        $ownerOutOfRange = User::factory()->create(['fcm_token' => 'owner-out-token']);
        $ownerStale = User::factory()->create(['fcm_token' => 'owner-stale-token']);
        $ownerInactive = User::factory()->create(['fcm_token' => 'owner-inactive-token']);
        $ownerLeft = User::factory()->create(['fcm_token' => 'owner-left-token']);

        // Group 1: active, fresh center near user -> within radius
        $activeInRange = $this->createGroupWithMembers($ownerInRange, [$user], ['safety_radius' => 200]);
        $this->setFreshOwnerCenter($activeInRange, $ownerInRange, 24.7136, 46.6753);

        // Group 2: active, fresh center far from user -> out of range (triggers alert)
        $activeOutOfRange = $this->createGroupWithMembers($ownerOutOfRange, [$user], ['safety_radius' => 100]);
        $this->setFreshOwnerCenter($activeOutOfRange, $ownerOutOfRange, 24.7300, 46.6753);

        // Group 3: active, stale owner center -> center_stale = true, distance = null
        $activeStale = $this->createGroupWithMembers($ownerStale, [$user], ['safety_radius' => 150]);
        $staleLocation = GroupLocation::create([
            'group_id' => $activeStale->id,
            'user_id' => $ownerStale->id,
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'distance_from_center' => 0,
            'is_within_radius' => true,
        ]);
        DB::table('group_locations')
            ->where('id', $staleLocation->id)
            ->update(['updated_at' => now()->subMinutes(GroupService::CENTER_STALE_MINUTES + 3)]);

        // Group 4: active, user is owner -> distance = 0, within radius, center_stale = false
        $ownedActive = $this->createGroupWithMembers($user, [], ['safety_radius' => 250]);

        // Group 5: inactive -> must be skipped completely
        $inactiveGroup = $this->createGroupWithMembers($ownerInactive, [$user], ['is_active' => false]);
        $this->setFreshOwnerCenter($inactiveGroup, $ownerInactive, 24.7300, 46.6753);

        // Group 6: active, user left -> must be skipped completely
        $leftGroup = $this->createGroupWithMembers($ownerLeft, [$user], ['is_active' => true]);
        GroupMember::where('group_id', $leftGroup->id)
            ->where('user_id', $user->id)
            ->update(['status' => 'left']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->postJson('/api/groups/locations', [
                'latitude' => 24.7137,
                'longitude' => 46.6753,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $itemsByGroup = collect($response->json('data'))->keyBy('group_id');

        $this->assertCount(4, $itemsByGroup);
        $this->assertTrue($itemsByGroup->has($activeInRange->id));
        $this->assertTrue($itemsByGroup->has($activeOutOfRange->id));
        $this->assertTrue($itemsByGroup->has($activeStale->id));
        $this->assertTrue($itemsByGroup->has($ownedActive->id));
        $this->assertFalse($itemsByGroup->has($inactiveGroup->id));
        $this->assertFalse($itemsByGroup->has($leftGroup->id));

        // Verify per-group payload fields
        $this->assertTrue($itemsByGroup[$activeInRange->id]['is_within_radius']);
        $this->assertNotNull($itemsByGroup[$activeInRange->id]['distance_from_center']);
        $this->assertSame(200, $itemsByGroup[$activeInRange->id]['safety_radius']);
        $this->assertFalse($itemsByGroup[$activeInRange->id]['center_stale']);

        $this->assertFalse($itemsByGroup[$activeOutOfRange->id]['is_within_radius']);
        $this->assertGreaterThan(100, $itemsByGroup[$activeOutOfRange->id]['distance_from_center']);
        $this->assertSame(100, $itemsByGroup[$activeOutOfRange->id]['safety_radius']);
        $this->assertFalse($itemsByGroup[$activeOutOfRange->id]['center_stale']);

        $this->assertTrue($itemsByGroup[$activeStale->id]['is_within_radius']);
        $this->assertNull($itemsByGroup[$activeStale->id]['distance_from_center']);
        $this->assertSame(150, $itemsByGroup[$activeStale->id]['safety_radius']);
        $this->assertTrue($itemsByGroup[$activeStale->id]['center_stale']);

        $this->assertTrue($itemsByGroup[$ownedActive->id]['is_within_radius']);
        $this->assertEquals(0, $itemsByGroup[$ownedActive->id]['distance_from_center']);
        $this->assertSame(250, $itemsByGroup[$ownedActive->id]['safety_radius']);
        $this->assertFalse($itemsByGroup[$ownedActive->id]['center_stale']);

        // Inactive and left groups have no location rows written for this user
        $this->assertSame(0, GroupLocation::where('group_id', $inactiveGroup->id)->where('user_id', $user->id)->count());
        $this->assertSame(0, GroupLocation::where('group_id', $leftGroup->id)->where('user_id', $user->id)->count());

        // Only activeOutOfRange's owner and the member who left its range were alerted
        Http::assertSentCount(2);
        $tokens = collect(Http::recorded())->map(fn ($entry) => $entry[0]['message']['token']);
        $this->assertContains('owner-out-token', $tokens);

        // Validation error on invalid coordinates
        $this->postJson('/api/groups/locations', [
            'latitude' => 200,
            'longitude' => 46.6753,
        ])->assertUnprocessable();
    }

    public function test_stale_center_preserves_previous_member_status_and_skips_notifications(): void
    {
        $owner = User::factory()->create(['fcm_token' => 'owner-fcm-token']);
        $member = User::factory()->create(['fcm_token' => 'member-fcm-token']);

        $group = $this->createGroupWithMembers($owner, [$member], ['safety_radius' => 100]);

        $memberRecord = GroupMember::where('group_id', $group->id)
            ->where('user_id', $member->id)
            ->firstOrFail();

        $previousSentAt = now()->subMinutes(5)->startOfSecond();
        $previousOutSince = now()->subMinutes(10)->startOfSecond();
        $memberRecord->update([
            'is_within_radius' => false,
            'out_of_range_count' => 3,
            'last_notification_sent_at' => $previousSentAt,
            'out_of_range_since' => $previousOutSince,
            'alert_acknowledged_at' => null,
        ]);

        // Owner location is older than CENTER_STALE_MINUTES
        $staleAt = now()->subMinutes(GroupService::CENTER_STALE_MINUTES + 2)->startOfSecond();
        $ownerLocation = GroupLocation::create([
            'group_id' => $group->id,
            'user_id' => $owner->id,
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'distance_from_center' => 0,
            'is_within_radius' => true,
        ]);
        DB::table('group_locations')
            ->where('id', $ownerLocation->id)
            ->update(['updated_at' => $staleAt]);

        $firebase = $this->mock(FirebaseService::class);
        $firebase->shouldNotReceive('sendSafetyRadiusAlarm');
        $firebase->shouldNotReceive('sendToDevice');

        $this->withToken($member->createToken('mobile')->plainTextToken);

        $this->postJson("/api/groups/{$group->id}/location", [
            'latitude' => 24.7136,
            'longitude' => 46.6753,
        ])->assertOk();

        $memberRecord->refresh();
        $this->assertFalse($memberRecord->is_within_radius);
        $this->assertSame(3, $memberRecord->out_of_range_count);
        $this->assertTrue($previousSentAt->equalTo($memberRecord->last_notification_sent_at));
        $this->assertTrue($previousOutSince->equalTo($memberRecord->out_of_range_since));
        $this->assertNull($memberRecord->alert_acknowledged_at);

        // Verify GroupResource exposes freshness metadata and invite_url
        $this->getJson("/api/groups/{$group->id}")
            ->assertOk()
            ->assertJsonPath('data.center_stale', true)
            ->assertJsonPath('data.owner_location_updated_at', $staleAt->toIso8601String())
            ->assertJsonPath('data.invite_url', 'https://seasonksa.com/join/' . $group->invite_code);
    }

    public function test_stationary_owner_location_update_refreshes_updated_at_and_prevents_stale_center(): void
    {
        $this->freezeSecond();
        $this->fakeFirebaseHttp();

        $owner = User::factory()->create(['fcm_token' => 'owner-fcm-token', 'preferred_language' => 'en']);
        $member = User::factory()->create(['name' => 'Member A', 'fcm_token' => 'member-fcm-token', 'preferred_language' => 'en']);

        $group = $this->createGroupWithMembers($owner, [$member], ['safety_radius' => 100]);

        $ownerToken = $owner->createToken('mobile')->plainTextToken;
        $memberToken = $member->createToken('mobile')->plainTextToken;

        // Owner posts initial coordinates at t0
        $this->withToken($ownerToken)
            ->postJson("/api/groups/{$group->id}/location", [
                'latitude' => 24.7136,
                'longitude' => 46.6753,
            ])->assertOk();

        $initialUpdatedAt = GroupLocation::where('group_id', $group->id)
            ->where('user_id', $owner->id)
            ->firstOrFail()
            ->updated_at
            ->copy();

        // Advance past the 10-minute staleness threshold and re-post identical coordinates
        $this->travel(11)->minutes();

        $this->withToken($ownerToken)
            ->postJson("/api/groups/{$group->id}/location", [
                'latitude' => 24.7136,
                'longitude' => 46.6753,
            ])->assertOk();

        $refreshedOwnerLocation = GroupLocation::where('group_id', $group->id)
            ->where('user_id', $owner->id)
            ->firstOrFail();

        $this->assertTrue($refreshedOwnerLocation->updated_at->greaterThan($initialUpdatedAt));

        // Member posts from >100m away (~1.6 km) -> centre must not be stale, member marked out of range with distance set
        $this->withToken($memberToken)
            ->postJson("/api/groups/{$group->id}/location", [
                'latitude' => 24.7280,
                'longitude' => 46.6753,
            ])->assertOk();

        $memberLocation = GroupLocation::where('group_id', $group->id)
            ->where('user_id', $member->id)
            ->firstOrFail();

        $memberRecord = GroupMember::where('group_id', $group->id)
            ->where('user_id', $member->id)
            ->firstOrFail();

        $this->assertFalse($memberRecord->is_within_radius);
        $this->assertFalse($memberLocation->is_within_radius);
        $this->assertNotNull($memberLocation->distance_from_center);
        $this->assertGreaterThan(100, $memberLocation->distance_from_center);

        $this->withToken($ownerToken)
            ->getJson("/api/groups/{$group->id}")
            ->assertOk()
            ->assertJsonPath('data.center_stale', false);
    }

    public function test_status_endpoint_allows_owner_and_forbids_non_owner(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $group = $this->createGroupWithMembers($owner, [$member]);

        // Non-owner receives 403
        $this->withToken($member->createToken('mobile')->plainTextToken)
            ->patchJson("/api/groups/{$group->id}/status", ['is_active' => false])
            ->assertForbidden();

        $this->assertTrue($group->fresh()->is_active);

        // Owner can deactivate and reactivate
        $this->withToken($owner->createToken('mobile')->plainTextToken)
            ->patchJson("/api/groups/{$group->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertFalse($group->fresh()->is_active);

        $this->withToken($owner->createToken('mobile')->plainTextToken)
            ->patchJson("/api/groups/{$group->id}/status", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertTrue($group->fresh()->is_active);
    }

    public function test_inactive_group_blocks_location_updates_and_sends_no_notifications(): void
    {
        $owner = User::factory()->create(['fcm_token' => 'owner-fcm-token']);
        $member = User::factory()->create(['fcm_token' => 'member-fcm-token']);
        $group = $this->createGroupWithMembers($owner, [$member], ['is_active' => false]);

        $firebase = $this->mock(FirebaseService::class);
        $firebase->shouldNotReceive('sendSafetyRadiusAlarm');
        $firebase->shouldNotReceive('sendToDevice');

        $this->withToken($member->createToken('mobile')->plainTextToken)
            ->postJson("/api/groups/{$group->id}/location", [
                'latitude' => 24.7280,
                'longitude' => 46.6753,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame(0, GroupLocation::where('group_id', $group->id)->count());
    }

    public function test_groups_index_returns_active_first_then_inactive_newest_first(): void
    {
        $owner = User::factory()->create();

        $olderActive = $this->createGroupWithMembers($owner, [], ['name' => 'Older Active', 'is_active' => true]);
        $newerActive = $this->createGroupWithMembers($owner, [], ['name' => 'Newer Active', 'is_active' => true]);
        $olderInactive = $this->createGroupWithMembers($owner, [], ['name' => 'Older Inactive', 'is_active' => false]);
        $newerInactive = $this->createGroupWithMembers($owner, [], ['name' => 'Newer Inactive', 'is_active' => false]);

        DB::table('groups')->where('id', $olderActive->id)->update(['created_at' => now()->subDays(4)]);
        DB::table('groups')->where('id', $newerActive->id)->update(['created_at' => now()->subDays(2)]);
        DB::table('groups')->where('id', $olderInactive->id)->update(['created_at' => now()->subDays(3)]);
        DB::table('groups')->where('id', $newerInactive->id)->update(['created_at' => now()->subDay()]);

        $response = $this->withToken($owner->createToken('mobile')->plainTextToken)
            ->getJson('/api/groups')
            ->assertOk();

        $returnedIds = collect($response->json('data'))->pluck('id')->all();

        $this->assertSame(
            [$newerActive->id, $olderActive->id, $newerInactive->id, $olderInactive->id],
            $returnedIds
        );
    }

    private function fakeFirebaseHttp(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/season/messages/1'])]);

        $firebase = $this->partialMock(FirebaseService::class);
        $firebase->shouldAllowMockingProtectedMethods()
            ->shouldReceive('getAccessToken')
            ->andReturn('test-token');
    }

    private function setFreshOwnerCenter(Group $group, User $owner, float $lat, float $lng): GroupLocation
    {
        return GroupLocation::create([
            'group_id' => $group->id,
            'user_id' => $owner->id,
            'latitude' => $lat,
            'longitude' => $lng,
            'distance_from_center' => 0,
            'is_within_radius' => true,
        ]);
    }

    private function refreshOwnerCenterTimestamp(Group $group, User $owner): void
    {
        DB::table('group_locations')
            ->where('group_id', $group->id)
            ->where('user_id', $owner->id)
            ->update(['updated_at' => now()]);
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
