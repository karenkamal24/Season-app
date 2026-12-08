<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ProfileFcmTokenTest extends TestCase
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
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    public function test_auth_profile_requires_sanctum_authentication(): void
    {
        $this->putJson('/api/auth/profile', ['fcm_token' => 'new-token'])
            ->assertUnauthorized();
    }

    public function test_auth_profile_put_accepts_a_token_only_request(): void
    {
        $user = $this->authenticateUser();

        $this->putJson('/api/auth/profile', ['fcm_token' => 'new-token'])->assertOk();

        $this->assertSame('new-token', $user->fresh()->fcm_token);
    }

    public function test_mobile_form_post_syncs_the_token_and_clears_it_on_logout(): void
    {
        $user = $this->authenticateUser();

        $this->post('/api/auth/profile', ['_method' => 'PUT', 'fcm_token' => 'new-token'])->assertOk();
        $this->assertSame('new-token', $user->fresh()->fcm_token);

        $this->post('/api/auth/profile', ['_method' => 'PUT', 'fcm_token' => ''])->assertOk();
        $this->assertNull($user->fresh()->fcm_token);
    }

    public function test_mobile_json_post_can_override_the_method(): void
    {
        $user = $this->authenticateUser();

        $this->postJson('/api/auth/profile', ['fcm_token' => 'new-token'])->assertMethodNotAllowed();
        $this->assertSame('old-token', $user->fresh()->fcm_token);

        $this->postJson('/api/auth/profile', ['_method' => 'PUT', 'fcm_token' => 'new-token'])->assertOk();
        $this->assertSame('new-token', $user->fresh()->fcm_token);
    }

    public function test_auth_profile_only_changes_the_token_when_it_is_present(): void
    {
        $user = $this->authenticateUser();

        $this->putJson('/api/auth/profile', ['name' => 'Ignored'], ['Accept-Language' => 'en'])->assertOk();
        $user->refresh();
        $this->assertSame('old-token', $user->fcm_token);
        $this->assertSame('ar', $user->preferred_language);

        $this->putJson('/api/auth/profile', ['fcm_token' => null, 'name' => 'Ignored'])->assertOk();

        $user->refresh();
        $this->assertNull($user->fcm_token);
        $this->assertSame('Original Name', $user->name);
    }

    public function test_profile_update_persists_the_token_alongside_profile_fields(): void
    {
        $user = $this->authenticateUser();

        $this->putJson('/api/profile', ['name' => 'Updated Name', 'fcm_token' => 'new-token'])
            ->assertOk()->assertJsonPath('data.name', 'Updated Name');
        $this->assertSame('new-token', $user->fresh()->fcm_token);

        $this->putJson('/api/profile', ['name' => 'Another Name'])
            ->assertOk()->assertJsonPath('data.name', 'Another Name');
        $this->assertSame('new-token', $user->fresh()->fcm_token);

        $this->putJson('/api/profile', ['fcm_token' => ''])->assertOk();
        $this->assertNull($user->fresh()->fcm_token);
    }

    private function authenticateUser(): User
    {
        $user = User::factory()->create(['name' => 'Original Name', 'fcm_token' => 'old-token']);
        $this->withToken($user->createToken('mobile')->plainTextToken);

        return $user;
    }
}
