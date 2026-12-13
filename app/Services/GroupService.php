<?php

namespace App\Services;

use App\Exceptions\GroupInactiveException;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupLocation;
use App\Models\GroupSosAlert;
use App\Models\User;
use App\Models\UserNotification;
use App\Helpers\LangHelper;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class GroupService
{
    public const CENTER_STALE_MINUTES = 10;
    public const REMINDER_INTERVAL_MINUTES = 5;

    /**
     * Build the incident key for an out-of-range incident.
     */
    public static function outOfRangeIncidentKey(int $groupId, int $memberUserId, CarbonInterface $outOfRangeSince): string
    {
        return "oor:{$groupId}:{$memberUserId}:{$outOfRangeSince->timestamp}";
    }

    /**
     * Build the incident key for a back-in-range notification.
     */
    public static function backInRangeIncidentKey(int $groupId, int $memberUserId, CarbonInterface $returnedAt): string
    {
        return "back:{$groupId}:{$memberUserId}:{$returnedAt->timestamp}";
    }

    /**
     * Check whether the group center timestamp is missing or older than the freshness threshold.
     */
    public static function isCenterStale(?CarbonInterface $updatedAt): bool
    {
        if (!$updatedAt) {
            return true;
        }

        return $updatedAt->diffInMinutes(now()) > self::CENTER_STALE_MINUTES;
    }

    /**
     * Format distance in meters into a human-readable string in Arabic or English.
     */
    public static function formatDistance(float $meters, string $lang = 'ar'): string
    {
        $roundedMeters = (int) round($meters);

        if ($roundedMeters < 1000) {
            return $lang === 'en'
                ? "{$roundedMeters} m"
                : "{$roundedMeters} متر";
        }

        $km = number_format($meters / 1000, 1, '.', '');

        return $lang === 'en'
            ? "{$km} km"
            : "{$km} كم";
    }
    /**
     * Generate unique invite code
     */
    public function generateInviteCode()
    {
        do {
            $code = 'SEASON-' . strtoupper(Str::random(6));
        } while (Group::where('invite_code', $code)->exists());

        return $code;
    }

    /**
     * Generate QR code for group invitation
     */
    public function generateQRCode($inviteCode)
    {
        try {
            // Use SVG format instead of PNG (doesn't require imagick)
            $qrCode = QrCode::format('svg')
                ->size(300)
                ->errorCorrection('H')
                ->generate($inviteCode);

            return base64_encode($qrCode);
        } catch (\Exception $e) {
            // If QR generation fails, return null (invite code still works)
            Log::warning('Failed to generate QR code: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Create new group
     */
    public function createGroup($data, $userId)
    {
        $inviteCode = $this->generateInviteCode();

        $group = Group::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'owner_id' => $userId,
            'invite_code' => $inviteCode,
            'qr_code' => $this->generateQRCode($inviteCode),
            'safety_radius' => $data['safety_radius'] ?? 100,
            'notifications_enabled' => $data['notifications_enabled'] ?? true,
        ]);

        // Add owner as member
        GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $userId,
            'role' => 'owner',
            'status' => 'active',
        ]);

        return $group;
    }

    /**
     * Join group using invite code
     */
    public function joinGroup($inviteCode, $userId)
    {
        $group = Group::where('invite_code', $inviteCode)
            ->where('is_active', true)
            ->firstOrFail();

        // Check if already a member
        $existing = GroupMember::where('group_id', $group->id)
            ->where('user_id', $userId)
            ->first();

        if ($existing) {
            if ($existing->status === 'active') {
                throw new \Exception(LangHelper::msg('group_already_member'));
            }
            // Rejoin if previously left
            $existing->update(['status' => 'active', 'joined_at' => now()]);
            return $group;
        }

        // Add as new member
        GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $userId,
            'role' => 'member',
            'status' => 'active',
        ]);

        return $group;
    }

    /**
     * Update member location for a single group.
     * Calculates distance between user and group owner/admin
     * Takes action if distance exceeds safety radius
     */
    public function updateLocation($groupId, $userId, $latitude, $longitude)
    {
        $group = Group::with('owner')->findOrFail($groupId);

        if (!$group->is_active || $group->status() !== 'active') {
            throw new GroupInactiveException(LangHelper::msg('group_inactive'));
        }

        $member = GroupMember::where('group_id', $groupId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->with('user')
            ->firstOrFail();

        $result = $this->applyLocationUpdate($group, $member, (float) $latitude, (float) $longitude);

        return $result['location'];
    }

    /**
     * Batch-update a user's location across all active groups where they are an active member.
     *
     * @return array<int, array{group_id: int, is_within_radius: bool, distance_from_center: float|null, safety_radius: int, center_stale: bool}>
     */
    public function updateLocationsForUser(int $userId, float $latitude, float $longitude): array
    {
        $memberships = GroupMember::where('user_id', $userId)
            ->where('status', 'active')
            ->whereHas('group', fn ($query) => $query
                ->where('is_active', true)
                ->where(fn ($q) => $q
                    ->whereNull('activates_at')
                    ->orWhere('activates_at', '<=', now()))
            )
            ->with(['group.owner', 'user'])
            ->get();

        if ($memberships->isEmpty()) {
            return [];
        }

        $nonOwnerMemberships = $memberships->filter(
            fn (GroupMember $membership) => $membership->role !== 'owner'
                && $membership->user_id !== $membership->group->owner_id
        );

        $ownerLocationsByGroup = collect();
        if ($nonOwnerMemberships->isNotEmpty()) {
            $groupIds = $nonOwnerMemberships->pluck('group_id')->unique()->values();
            $ownerIds = $nonOwnerMemberships->pluck('group.owner_id')->unique()->values();

            $ownerLocationsByGroup = GroupLocation::whereIn('group_id', $groupIds)
                ->whereIn('user_id', $ownerIds)
                ->orderByDesc('updated_at')
                ->get()
                ->groupBy('group_id');
        }

        $results = [];

        foreach ($memberships as $membership) {
            $group = $membership->group;
            $isOwner = $membership->role === 'owner' || $membership->user_id === $group->owner_id;
            $ownerLocation = null;

            if (!$isOwner) {
                $ownerLocation = $ownerLocationsByGroup
                    ->get($group->id)
                    ?->firstWhere('user_id', $group->owner_id);
            }

            $result = $this->applyLocationUpdate(
                $group,
                $membership,
                $latitude,
                $longitude,
                $ownerLocation,
                true
            );

            $results[] = [
                'group_id' => (int) $group->id,
                'is_within_radius' => (bool) $result['is_within_radius'],
                'distance_from_center' => $result['distance_from_center'],
                'safety_radius' => (int) $group->safety_radius,
                'center_stale' => (bool) $result['center_stale'],
            ];
        }

        return $results;
    }

    /**
     * Acknowledge an out-of-range alert for a member (owner action).
     * Stops further reminders and marks the owner's inbox row for the current incident as read.
     */
    public function acknowledgeAlert(Group $group, GroupMember $member): array
    {
        $now = now();
        $incidentKey = $member->out_of_range_since
            ? self::outOfRangeIncidentKey($group->id, $member->user_id, $member->out_of_range_since)
            : null;

        $member->update([
            'alert_acknowledged_at' => $now,
        ]);

        if ($incidentKey !== null) {
            UserNotification::forUser($group->owner_id)
                ->where('incident_key', $incidentKey)
                ->unread()
                ->update(['read_at' => $now]);
        }

        return [
            'group_id' => (int) $group->id,
            'user_id' => (int) $member->user_id,
            'alert_acknowledged_at' => $now->toIso8601String(),
            'incident_key' => $incidentKey,
        ];
    }

    /**
     * Shared per-group location update and incident state machine.
     *
     * @return array{location: GroupLocation, is_within_radius: bool, distance_from_center: float|null, center_stale: bool}
     */
    protected function applyLocationUpdate(
        Group $group,
        GroupMember $member,
        float $latitude,
        float $longitude,
        ?GroupLocation $preloadedOwnerLocation = null,
        bool $hasPreloadedOwnerLocation = false
    ): array {
        $groupId = $group->id;
        $userId = $member->user_id;
        $now = now();

        // Check if user is the owner/admin
        $isOwner = $member->role === 'owner' || $userId === $group->owner_id;
        $hasFreshCenter = false;

        // Owner/Admin is always the center - distance is always 0, always within radius
        if ($isOwner) {
            $distance = 0.0;
            $isWithinRadius = true;

            Log::info('Owner/Admin location updated', [
                'group_id' => $groupId,
                'user_id' => $userId,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'distance' => 0,
                'is_within_radius' => true,
            ]);
        } else {
            // Calculate distance from group center (owner/admin's location)
            $centerLocation = $hasPreloadedOwnerLocation
                ? $this->extractFreshCenter($preloadedOwnerLocation)
                : $this->getGroupCenterForGroup($group);

            if (!$centerLocation) {
                // Owner/admin location is missing or stale; keep member's previous status unchanged
                Log::warning('Member location updated but owner/admin location is missing or stale', [
                    'group_id' => $groupId,
                    'member_id' => $userId,
                    'member_name' => $member->user->name ?? 'Unknown',
                    'previous_is_within_radius' => $member->is_within_radius,
                ]);
                $distance = null;
                $isWithinRadius = (bool) $member->is_within_radius;
            } else {
                $hasFreshCenter = true;

                // Calculate distance between member and owner/admin using Haversine formula
                $distance = $this->calculateDistance(
                    $centerLocation['latitude'],
                    $centerLocation['longitude'],
                    $latitude,
                    $longitude
                );

                // Check if distance exceeds safety radius
                $isWithinRadius = $distance <= $group->safety_radius;

                Log::info('Member location updated - distance calculated', [
                    'group_id' => $groupId,
                    'member_id' => $userId,
                    'member_name' => $member->user->name ?? 'Unknown',
                    'member_location' => ['lat' => $latitude, 'lng' => $longitude],
                    'owner_location' => $centerLocation,
                    'distance_meters' => $distance,
                    'safety_radius_meters' => $group->safety_radius,
                    'is_within_radius' => $isWithinRadius,
                    'exceeds_radius' => $distance > $group->safety_radius,
                ]);
            }
        }

        // Update or Create location record (one row per user per group)
        $location = GroupLocation::updateOrCreate(
            [
                'group_id' => $groupId,
                'user_id' => $userId,
            ],
            [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'distance_from_center' => $distance,
                'is_within_radius' => $isWithinRadius,
            ]
        );

        if (!$location->wasChanged() && !$location->wasRecentlyCreated) {
            $location->touch();
        }

        // Update member status
        $updateData = [
            'last_location_update' => $now,
        ];

        // Owner/Admin never goes out of range, so skip notification logic
        if ($isOwner) {
            // Owner/Admin: always within radius, reset notification tracking
            $updateData['is_within_radius'] = true;
            $updateData['out_of_range_count'] = 0;
            $updateData['last_notification_sent_at'] = null;
            $updateData['out_of_range_since'] = null;
            $updateData['alert_acknowledged_at'] = null;
        } elseif ($hasFreshCenter) {
            $updateData['is_within_radius'] = $isWithinRadius;

            // Track previous state to detect transition
            $wasInRange = $member->is_within_radius === true;
            $isNowInRange = $isWithinRadius;

            // Update out of range count only for non-owners
            $updateData['out_of_range_count'] = !$isWithinRadius ? $member->out_of_range_count + 1 : $member->out_of_range_count;

            if ($wasInRange && !$isNowInRange) {
                // Transition: in -> out
                $updateData['out_of_range_since'] = $now;
                $updateData['alert_acknowledged_at'] = null;

                $incidentKey = self::outOfRangeIncidentKey($groupId, $userId, $now);

                if ($group->notifications_enabled) {
                    Log::info('Member exceeded safety radius - sending initial incident alerts', [
                        'group_id' => $groupId,
                        'member_id' => $userId,
                        'member_name' => $member->user->name ?? 'Unknown',
                        'distance' => $distance,
                        'safety_radius' => $group->safety_radius,
                        'incident_key' => $incidentKey,
                    ]);

                    $this->sendSafetyRadiusAlarm($group, $member, $distance, $incidentKey, false);
                    $this->sendOutOfRangeNotification($group, $member->user, $distance, $incidentKey);
                    $updateData['last_notification_sent_at'] = $now;
                }
            } elseif (!$wasInRange && !$isNowInRange) {
                // Still out of range: update existing inbox rows in place; never re-push other members
                $outOfRangeSince = $member->out_of_range_since ?? $member->last_notification_sent_at ?? $now;
                if ($member->out_of_range_since === null) {
                    $updateData['out_of_range_since'] = $outOfRangeSince;
                }

                $incidentKey = self::outOfRangeIncidentKey($groupId, $userId, $outOfRangeSince);
                $this->updateOutOfRangeInboxRows($group, $member, $distance, $incidentKey);

                // Owner-only data-only reminder if unacknowledged and >= 5 minutes since last notification
                if (
                    $group->notifications_enabled
                    && $member->alert_acknowledged_at === null
                    && $member->last_notification_sent_at !== null
                    && $member->last_notification_sent_at->diffInMinutes($now) >= self::REMINDER_INTERVAL_MINUTES
                ) {
                    Log::info('Sending safety radius reminder to group owner', [
                        'group_id' => $groupId,
                        'member_id' => $userId,
                        'member_name' => $member->user->name ?? 'Unknown',
                        'distance' => $distance,
                        'incident_key' => $incidentKey,
                    ]);

                    $this->sendSafetyRadiusAlarm($group, $member, $distance, $incidentKey, true);
                    $updateData['last_notification_sent_at'] = $now;
                }
            } elseif (!$wasInRange && $isNowInRange) {
                // Transition: out -> in
                Log::info('Member returned within safety radius', [
                    'group_id' => $groupId,
                    'member_id' => $userId,
                    'member_name' => $member->user->name ?? 'Unknown',
                    'distance' => $distance,
                    'safety_radius' => $group->safety_radius,
                ]);

                $updateData['out_of_range_since'] = null;
                $updateData['alert_acknowledged_at'] = null;
                $updateData['last_notification_sent_at'] = null;

                if ($group->notifications_enabled) {
                    $backIncidentKey = self::backInRangeIncidentKey($groupId, $userId, $now);
                    $this->sendBackInRangeNotification($group, $member, $distance, $backIncidentKey);
                }
            }
        }

        $member->update($updateData);

        return [
            'location' => $location,
            'is_within_radius' => $isWithinRadius,
            'distance_from_center' => $distance,
            'center_stale' => !$isOwner && !$hasFreshCenter,
        ];
    }

    /**
     * Get group center point (owner's location)
     */
    protected function getGroupCenter($groupId)
    {
        return $this->getGroupCenterForGroup(Group::findOrFail($groupId));
    }

    /**
     * Get group center point from an already-loaded Group model.
     */
    protected function getGroupCenterForGroup(Group $group): ?array
    {
        $ownerLocation = GroupLocation::where('group_id', $group->id)
            ->where('user_id', $group->owner_id)
            ->latest('updated_at')
            ->first();

        return $this->extractFreshCenter($ownerLocation);
    }

    /**
     * Extract fresh coordinates from an owner's GroupLocation or return null if missing/stale.
     */
    protected function extractFreshCenter(?GroupLocation $ownerLocation): ?array
    {
        if (!$ownerLocation || self::isCenterStale($ownerLocation->updated_at)) {
            return null;
        }

        return [
            'latitude' => $ownerLocation->latitude,
            'longitude' => $ownerLocation->longitude,
        ];
    }

    /**
     * Calculate distance between two coordinates (Haversine formula)
     */
    protected function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371000; // meters

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat/2) * sin($dLat/2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon/2) * sin($dLon/2);

        $c = 2 * atan2(sqrt($a), sqrt(1-$a));

        $distance = $earthRadius * $c;

        return round($distance, 2);
    }

    /**
     * Format the body for the owner's safety radius alert/reminder.
     */
    protected function formatSafetyRadiusAlertBody(string $memberName, string $formattedDistance, string $lang): string
    {
        return $lang === 'en'
            ? "{$memberName} is outside the safety radius ({$formattedDistance})!"
            : "{$memberName} خارج نطاق الأمان ({$formattedDistance})!";
    }

    /**
     * Format the body for other members' out-of-range notification.
     */
    protected function formatOutOfRangeBody(
        string $memberName,
        string $formattedDistance,
        string $formattedRadius,
        string $lang
    ): string {
        return $lang === 'en'
            ? "{$memberName} is out of range - Distance: {$formattedDistance} (Safe radius: {$formattedRadius})"
            : "{$memberName} خارج النطاق - المسافة: {$formattedDistance} (النطاق الآمن: {$formattedRadius})";
    }

    /**
     * Update existing inbox rows for an ongoing out-of-range incident with the latest distance.
     * Never inserts new rows and never resets read_at.
     */
    protected function updateOutOfRangeInboxRows(
        Group $group,
        GroupMember $outOfRangeMember,
        float $distance,
        string $incidentKey
    ): void {
        $notifications = UserNotification::where('incident_key', $incidentKey)
            ->with('user:id,preferred_language')
            ->get();

        if ($notifications->isEmpty()) {
            return;
        }

        $roundedDistance = (int) round($distance);
        $memberName = $outOfRangeMember->user->name ?? '';
        $now = now();

        foreach ($notifications as $notification) {
            $lang = $notification->user?->preferred_language ?? 'ar';
            $formattedDistance = self::formatDistance($distance, $lang);

            if ($notification->type === 'safety_radius_alert') {
                $body = $this->formatSafetyRadiusAlertBody($memberName, $formattedDistance, $lang);
            } else {
                $formattedRadius = self::formatDistance((float) $group->safety_radius, $lang);
                $body = $this->formatOutOfRangeBody($memberName, $formattedDistance, $formattedRadius, $lang);
            }

            $data = is_array($notification->data) ? $notification->data : [];
            $data['distance'] = (string) $roundedDistance;
            $data['timestamp'] = $now->toIso8601String();

            $notification->body = $body;
            $notification->data = $data;
            $notification->updated_at = $now;
            $notification->save();
        }
    }

    /**
     * Send safety radius alarm or unrecorded reminder notification to group owner/admin only.
     */
    protected function sendSafetyRadiusAlarm(
        $group,
        $outOfRangeMember,
        $distance,
        ?string $incidentKey = null,
        bool $isReminder = false
    ) {
        $owner = $group->owner;

        if (!$owner || !$owner->fcm_token) {
            // Owner doesn't have FCM token registered
            Log::warning('Cannot send safety radius alarm: Owner has no FCM token', [
                'group_id' => $group->id,
                'owner_id' => $owner?->id,
            ]);
            return;
        }

        $firebaseService = app(FirebaseService::class);

        try {
            // Get owner's preferred language
            $ownerLang = $owner->preferred_language ?? 'ar';

            // Prepare notification content based on language
            $roundedDistance = (int) round($distance);
            $formattedDistance = self::formatDistance($distance, $ownerLang);
            $type = $isReminder ? 'safety_radius_reminder' : 'safety_radius_alert';

            $title = $ownerLang === 'en'
                ? '🚨 Safety Alert'
                : '🚨 تنبيه أمان';

            $body = $this->formatSafetyRadiusAlertBody(
                $outOfRangeMember->user->name,
                $formattedDistance,
                $ownerLang
            );

            // Prepare data payload according to requirements
            $data = [
                'type' => $type,
                'notification_type' => $type,
                'group_id' => (string) $group->id,
                'user_id' => (string) $outOfRangeMember->user_id,
                'user_name' => $outOfRangeMember->user->name,
                'member_id' => (string) $outOfRangeMember->id,
                'member_name' => $outOfRangeMember->user->name,
                'is_admin' => 'true',
                'is_owner' => 'true',
                'for_admin' => 'true',
                'distance' => (string) $roundedDistance,
                'safety_radius' => (string) $group->safety_radius,
                'group_name' => $group->name,
                'timestamp' => now()->toIso8601String(),
            ];

            if ($incidentKey !== null) {
                $data['incident_key'] = $incidentKey;
            }

            $firebaseService->sendSafetyRadiusAlarm(
                $owner->fcm_token,
                $title,
                $body,
                $data,
                $owner->id,
                !$isReminder,
                $incidentKey
            );

            Log::info($isReminder ? 'Safety radius reminder sent to group owner' : 'Safety radius alarm sent to group owner', [
                'group_id' => $group->id,
                'owner_id' => $owner->id,
                'member_id' => $outOfRangeMember->id,
                'member_name' => $outOfRangeMember->user->name,
                'distance' => $distance,
                'incident_key' => $incidentKey,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to send safety radius alarm: ' . $e->getMessage(), [
                'group_id' => $group->id,
                'owner_id' => $owner->id,
                'member_id' => $outOfRangeMember->id,
            ]);
        }
    }

    /**
     * Send out of range notification to other active non-owner members (initial incident only).
     */
    protected function sendOutOfRangeNotification($group, $user, $distance, ?string $incidentKey = null)
    {
        $members = GroupMember::where('group_id', $group->id)
            ->where('user_id', '!=', $user->id)
            ->where('user_id', '!=', $group->owner_id)
            ->where('status', 'active')
            ->with('user')
            ->get();

        $firebaseService = app(FirebaseService::class);

        foreach ($members as $member) {
            if ($member->user && $member->user->fcm_token) {
                try {
                    // Get member's preferred language
                    $memberLang = $member->user->preferred_language ?? 'ar';

                    // Prepare notification content based on language
                    $roundedDistance = (int) round($distance);
                    $formattedDistance = self::formatDistance($distance, $memberLang);
                    $formattedRadius = self::formatDistance((float) $group->safety_radius, $memberLang);

                    $title = $memberLang === 'en'
                        ? 'Warning: Member Out of Range'
                        : 'تنبيه: عضو خارج النطاق';

                    $body = $this->formatOutOfRangeBody(
                        $user->name,
                        $formattedDistance,
                        $formattedRadius,
                        $memberLang
                    );

                    $data = [
                        'type' => 'out_of_range',
                        'group_id' => (string) $group->id,
                        'user_id' => (string) $user->id,
                        'user_name' => $user->name,
                        'distance' => (string) $roundedDistance,
                        'safety_radius' => (string) $group->safety_radius,
                        'group_name' => $group->name,
                        'timestamp' => now()->toIso8601String(),
                    ];

                    if ($incidentKey !== null) {
                        $data['incident_key'] = $incidentKey;
                    }

                    $firebaseService->sendToDevice(
                        $member->user->fcm_token,
                        $title,
                        $body,
                        $data,
                        $member->user_id,
                        true,
                        $incidentKey
                    );
                } catch (\Exception $e) {
                    Log::error('Failed to send out of range notification: ' . $e->getMessage());
                }
            }
        }
    }

    /**
     * Send back-in-range notification to the owner and all other active members.
     */
    protected function sendBackInRangeNotification(
        Group $group,
        GroupMember $returningMember,
        float $distance,
        string $incidentKey
    ): void {
        $members = GroupMember::where('group_id', $group->id)
            ->where('user_id', '!=', $returningMember->user_id)
            ->where('status', 'active')
            ->with('user')
            ->get();

        $recipients = $members
            ->map(fn (GroupMember $groupMember) => $groupMember->user)
            ->filter()
            ->keyBy('id');

        if ($group->owner && $group->owner_id !== $returningMember->user_id && !$recipients->has($group->owner_id)) {
            $recipients->put($group->owner_id, $group->owner);
        }

        $firebaseService = app(FirebaseService::class);
        $roundedDistance = (int) round($distance);
        $memberName = $returningMember->user->name ?? '';

        foreach ($recipients as $recipient) {
            if ($recipient->fcm_token) {
                try {
                    $recipientLang = $recipient->preferred_language ?? 'ar';

                    $title = $recipientLang === 'en'
                        ? 'Member Back in Range'
                        : 'عودة عضو إلى النطاق الآمن';

                    $body = $recipientLang === 'en'
                        ? "{$memberName} is back within the safety radius."
                        : "{$memberName} عاد إلى داخل نطاق الأمان.";

                    $data = [
                        'type' => 'back_in_range',
                        'notification_type' => 'back_in_range',
                        'incident_key' => $incidentKey,
                        'group_id' => (string) $group->id,
                        'group_name' => $group->name,
                        'user_id' => (string) $returningMember->user_id,
                        'user_name' => $memberName,
                        'member_id' => (string) $returningMember->id,
                        'distance' => (string) $roundedDistance,
                        'safety_radius' => (string) $group->safety_radius,
                        'timestamp' => now()->toIso8601String(),
                    ];

                    $firebaseService->sendToDevice(
                        $recipient->fcm_token,
                        $title,
                        $body,
                        $data,
                        $recipient->id,
                        true,
                        $incidentKey
                    );
                } catch (\Exception $e) {
                    Log::error('Failed to send back in range notification: ' . $e->getMessage());
                }
            }
        }
    }

    /**
     * Send SOS alert
     */
    public function sendSosAlert($groupId, $userId, $latitude, $longitude, $message = null)
    {
        $group = Group::findOrFail($groupId);
        $user = User::findOrFail($userId);

        // Create SOS alert
        $alert = GroupSosAlert::create([
            'group_id' => $groupId,
            'user_id' => $userId,
            'message' => $message ?? 'إشارة SOS - طوارئ',
            'latitude' => $latitude,
            'longitude' => $longitude,
            'status' => 'active',
        ]);

        // Send notifications to all group members
        $members = GroupMember::where('group_id', $groupId)
            ->where('user_id', '!=', $userId)
            ->where('status', 'active')
            ->with('user')
            ->get();

        $firebaseService = app(FirebaseService::class);

        foreach ($members as $member) {
            if ($member->user->fcm_token) {
                try {
                    // Get member's preferred language
                    $memberLang = $member->user->preferred_language ?? 'ar';

                    // Prepare notification content based on language
                    $title = $memberLang === 'en'
                        ? '🚨 SOS Alert - Emergency'
                        : '🚨 إشارة SOS - طوارئ';

                    $body = $memberLang === 'en'
                        ? "{$user->name} needs help! {$message}"
                        : "{$user->name} يحتاج المساعدة! {$message}";

                    $firebaseService->sendToDevice(
                        $member->user->fcm_token,
                        $title,
                        $body,
                        [
                            'type' => 'sos_alert',
                            'group_id' => (string) $group->id,
                            'group_name' => $group->name,
                            'alert_id' => (string) $alert->id,
                            'user_id' => (string) $user->id,
                            'user_name' => $user->name,
                            'latitude' => (string) $latitude,
                            'longitude' => (string) $longitude,
                            'message' => $message ?? ($memberLang === 'en' ? 'Emergency' : 'طوارئ'),
                            'timestamp' => now()->toIso8601String(),
                            'priority' => 'urgent',
                        ]
                    );
                } catch (\Exception $e) {
                    Log::error('Failed to send SOS notification: ' . $e->getMessage());
                }
            }
        }

        return $alert;
    }

    /**
     * Leave group
     */
    public function leaveGroup($groupId, $userId)
    {
        $member = GroupMember::where('group_id', $groupId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->firstOrFail();

        if ($member->role === 'owner') {
            throw new \Exception(LangHelper::msg('group_owner_cannot_leave'));
        }

        $member->update(['status' => 'left']);

        return true;
    }

    /**
     * Remove member from group
     */
    public function removeMember($groupId, $ownerId, $memberUserId)
    {
        $group = Group::where('id', $groupId)
            ->where('owner_id', $ownerId)
            ->firstOrFail();

        $member = GroupMember::where('group_id', $groupId)
            ->where('user_id', $memberUserId)
            ->where('status', 'active')
            ->firstOrFail();

        if ($member->role === 'owner') {
            throw new \Exception(LangHelper::msg('group_cannot_remove_owner'));
        }

        $member->update(['status' => 'removed']);

        return true;
    }
}

