<?php

namespace App\Console\Commands;

use App\Models\Group;
use App\Models\GroupMember;
use App\Services\FirebaseService;
use App\Services\NotificationRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ActivateScheduledGroups extends Command
{
    protected $signature = 'groups:activate-scheduled';

    protected $description = 'Activate scheduled groups whose activation time has arrived and notify active members';

    public function handle(): int
    {
        $now = now();

        $groups = Group::query()
            ->where('is_active', false)
            ->whereNotNull('activates_at')
            ->where('activates_at', '<=', $now)
            ->with([
                'owner',
                'groupMembers' => fn ($query) => $query->where('status', 'active')->with('user'),
            ])
            ->get();

        if ($groups->isEmpty()) {
            $this->info('No scheduled groups due for activation.');

            return self::SUCCESS;
        }

        $firebaseService = app(FirebaseService::class);
        $notificationRecorder = app(NotificationRecorder::class);

        $activatedCount = 0;
        $notifiedCount = 0;

        foreach ($groups as $group) {
            $updated = Group::whereKey($group->id)
                ->where('is_active', false)
                ->whereNotNull('activates_at')
                ->where('activates_at', '<=', $now)
                ->update([
                    'is_active' => true,
                    'activates_at' => null,
                    'updated_at' => $now,
                ]);

            if ($updated === 0) {
                continue;
            }

            $group->is_active = true;
            $group->activates_at = null;
            $activatedCount++;

            $recipients = $group->groupMembers
                ->map(fn (GroupMember $member) => $member->user)
                ->filter()
                ->keyBy('id');

            if ($group->owner && !$recipients->has($group->owner_id)) {
                $recipients->put($group->owner_id, $group->owner);
            }

            foreach ($recipients as $recipient) {
                try {
                    $lang = $recipient->preferred_language ?? 'ar';

                    if ($lang === 'en') {
                        $title = "Group {$group->name} is now active";
                        $body = "Group {$group->name} is now active. Location tracking is enabled.";
                    } else {
                        $title = "تم تفعيل المجموعة {$group->name}";
                        $body = "تم تفعيل المجموعة {$group->name} وهي نشطة الآن.";
                    }

                    $data = [
                        'type' => 'group_activated',
                        'notification_type' => 'group_activated',
                        'group_id' => (string) $group->id,
                        'group_name' => $group->name,
                        'timestamp' => $now->toIso8601String(),
                    ];

                    if ($recipient->fcm_token) {
                        $firebaseService->sendToDevice(
                            $recipient->fcm_token,
                            $title,
                            $body,
                            $data,
                            $recipient->id,
                            true
                        );
                    } else {
                        $notificationRecorder->recordForToken(
                            '',
                            $title,
                            $body,
                            $data,
                            $recipient->id
                        );
                    }

                    $notifiedCount++;
                } catch (\Throwable $e) {
                    Log::error('Failed to send group activation notification', [
                        'group_id' => $group->id,
                        'user_id' => $recipient->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $this->info("Activated {$activatedCount} scheduled group(s) and notified {$notifiedCount} member(s).");

        return self::SUCCESS;
    }
}
