<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupLocation;
use App\Models\GroupMember;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\FirebaseService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GroupClientFeedbackTest extends TestCase
{
    private User $owner;
    private User $member;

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

        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'])]);
        $firebase = $this->partialMock(FirebaseService::class);
        $firebase->shouldAllowMockingProtectedMethods()->shouldReceive('getAccessToken')->andReturn('test-token');

        $this->owner = User::factory()->create(['name' => 'Owner', 'fcm_token' => 'owner-token', 'preferred_language' => 'ar']);
        $this->member = User::factory()->create(['name' => 'Member', 'fcm_token' => 'member-token', 'preferred_language' => 'ar']);
    }

    public function test_new_group_is_active_in_the_creation_response(): void
    {
        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/groups', ['name' => 'Umrah'])
            ->assertCreated()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_deleted_group_stays_listed_for_member_until_removed(): void
    {
        $group = $this->group();
        GroupLocation::create(['group_id' => $group->id, 'user_id' => $this->member->id, 'latitude' => 24, 'longitude' => 46]);

        $this->actingAs($this->owner, 'sanctum')->deleteJson("/api/groups/{$group->id}")->assertOk();
        $this->assertSame(['member-token'], $this->sentTokens('group_deleted'));
        $this->assertSame(0, GroupLocation::count());
        $this->getJson('/api/groups')->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($this->member, 'sanctum');
        $this->getJson('/api/groups')->assertOk()
            ->assertJsonPath('data.0.status', 'deleted')
            ->assertJsonPath('data.0.is_active', false);
        $this->getJson("/api/groups/{$group->id}")->assertOk()->assertJsonPath('data.status', 'deleted');
        $this->postJson('/api/groups/locations', ['latitude' => 24, 'longitude' => 46])->assertOk()->assertJsonCount(0, 'data');

        $this->postJson("/api/groups/{$group->id}/leave")->assertOk();
        $this->postJson("/api/groups/{$group->id}/leave")->assertOk();
        $this->getJson('/api/groups')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame([], $this->sentTokens('member_left'));
    }

    public function test_missing_group_returns_404_without_technical_text(): void
    {
        $response = $this->actingAs($this->member, 'sanctum')->getJson('/api/groups/999')->assertNotFound();
        $this->assertStringNotContainsString('App\\Models', $response->json('message'));
        $this->deleteJson('/api/groups/999')->assertNotFound();
    }

    public function test_only_the_owner_can_delete(): void
    {
        $group = $this->group();
        $this->actingAs($this->member, 'sanctum')->deleteJson("/api/groups/{$group->id}")->assertNotFound();
        $this->assertNotNull(Group::find($group->id));
    }

    public function test_owner_is_notified_once_when_member_leaves(): void
    {
        $group = $this->group();
        $this->actingAs($this->member, 'sanctum');
        $this->postJson("/api/groups/{$group->id}/leave")->assertOk();
        $this->postJson("/api/groups/{$group->id}/leave")->assertOk();

        $this->assertSame(['owner-token'], $this->sentTokens('member_left'));
        $this->assertSame(1, UserNotification::where('user_id', $this->owner->id)->where('type', 'member_left')->count());
    }

    public function test_removed_member_is_notified(): void
    {
        $group = $this->group();
        $this->actingAs($this->owner, 'sanctum')
            ->deleteJson("/api/groups/{$group->id}/members/{$this->member->id}")->assertOk();
        $this->assertSame(['member-token'], $this->sentTokens('member_removed'));
    }

    public function test_out_of_range_alerts_owner_visibly_on_ios_and_the_member(): void
    {
        $group = $this->group();
        $this->locate($this->owner, 24.7136);
        $this->locate($this->member, 24.7236);

        $this->assertSame(['member-token'], $this->sentTokens('self_out_of_range'));
        $alarm = $this->sent('safety_radius_alert')[0];
        $this->assertSame('owner-token', $alarm['token']);
        $this->assertArrayNotHasKey('notification', $alarm);
        $this->assertNotEmpty($alarm['apns']['payload']['aps']['alert']['body']);
        $this->assertSame('time-sensitive', $alarm['apns']['payload']['aps']['interruption-level']);
        $this->assertSame("safety_radius_{$group->id}_{$this->member->id}", $alarm['apns']['headers']['apns-collapse-id']);
    }

    public function test_member_returns_in_range_when_the_owner_moves_to_them(): void
    {
        $group = $this->group();
        $this->locate($this->owner, 24.7136);
        $this->locate($this->member, 24.7236);
        $this->assertFalse($this->membership($group)->is_within_radius);

        $this->locate($this->owner, 24.7236);
        $this->assertTrue($this->membership($group)->is_within_radius);
    }

    public function test_recalculation_ignores_and_does_not_refresh_old_member_positions(): void
    {
        $group = $this->group();
        $this->locate($this->owner, 24.7136);
        $this->locate($this->member, 24.7136);

        $this->travel(5)->minutes();
        $this->locate($this->owner, 24.7137);
        $this->travel(6)->minutes();
        $this->locate($this->owner, 24.8136);

        $this->assertTrue($this->membership($group)->is_within_radius);
    }

    public function test_gps_error_is_allowed_for_up_to_the_cap(): void
    {
        $group = $this->group(50);
        $this->locate($this->owner, 24.7136);
        // ~67 m away
        $this->locate($this->member, 24.7142, 25);
        $this->assertTrue($this->membership($group)->is_within_radius);

        // ~111 m away: a very poor fix must not hide a real exit
        $this->locate($this->member, 24.7146, 500);
        $this->assertFalse($this->membership($group)->is_within_radius);
    }

    private function group(int $radius = 100): Group
    {
        $group = Group::create([
            'name' => 'Umrah', 'owner_id' => $this->owner->id, 'invite_code' => 'SEASON-' . uniqid(),
            'safety_radius' => $radius, 'notifications_enabled' => true, 'is_active' => true,
        ]);
        foreach ([[$this->owner, 'owner'], [$this->member, 'member']] as [$user, $role]) {
            GroupMember::create(['group_id' => $group->id, 'user_id' => $user->id, 'role' => $role, 'status' => 'active', 'is_within_radius' => true]);
        }

        return $group;
    }

    private function locate(User $user, float $latitude, ?float $accuracy = null): void
    {
        $this->actingAs($user, 'sanctum')->postJson('/api/groups/locations', array_filter([
            'latitude' => $latitude, 'longitude' => 46.6753, 'accuracy' => $accuracy,
        ]))->assertOk();
    }

    private function membership(Group $group): GroupMember
    {
        return GroupMember::where('group_id', $group->id)->where('user_id', $this->member->id)->first();
    }

    private function sent(string $type): array
    {
        return Http::recorded()
            ->map(fn ($pair) => $pair[0]['message'])
            ->filter(fn ($message) => ($message['data']['type'] ?? null) === $type)
            ->values()->all();
    }

    private function sentTokens(string $type): array
    {
        return array_column($this->sent($type), 'token');
    }
}
