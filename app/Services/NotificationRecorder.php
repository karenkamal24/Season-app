<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Log;

class NotificationRecorder
{
    /**
     * Persist a notification row for a single recipient resolved via user ID or FCM token.
     * When an incident key is provided, upserts by (user_id, incident_key) without resetting read_at.
     */
    public function recordForToken(
        string $fcmToken,
        string $title,
        string $body,
        array $data = [],
        ?int $userId = null,
        ?string $incidentKey = null
    ): ?UserNotification {
        try {
            $recipientId = $userId ?? User::where('fcm_token', $fcmToken)->value('id');

            if (!$recipientId) {
                return null;
            }

            $type = (string) ($data['type'] ?? $data['notification_type'] ?? 'general');
            $resolvedIncidentKey = $incidentKey
                ?? (isset($data['incident_key']) && $data['incident_key'] !== '' ? (string) $data['incident_key'] : null);
            $payload = empty($data) ? null : $data;

            if ($resolvedIncidentKey !== null) {
                $existing = UserNotification::where('user_id', $recipientId)
                    ->where('incident_key', $resolvedIncidentKey)
                    ->first();

                if ($existing) {
                    $existing->type = $type;
                    $existing->title = $title;
                    $existing->body = $body;
                    $existing->data = $payload;
                    $existing->updated_at = now();
                    $existing->save();

                    return $existing;
                }

                return UserNotification::create([
                    'user_id' => $recipientId,
                    'incident_key' => $resolvedIncidentKey,
                    'type' => $type,
                    'title' => $title,
                    'body' => $body,
                    'data' => $payload,
                ]);
            }

            return UserNotification::create([
                'user_id' => $recipientId,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => $payload,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to persist user notification', [
                'error' => $e->getMessage(),
                'user_id' => $userId,
            ]);

            return null;
        }
    }

    /**
     * Persist a notification row for all users (used for broadcast/topic sends).
     */
    public function recordForAllUsers(string $title, string $body, array $data = []): int
    {
        try {
            $type = (string) ($data['type'] ?? $data['notification_type'] ?? 'general');
            $encodedData = empty($data) ? null : json_encode($data, JSON_UNESCAPED_UNICODE);
            $now = now();
            $inserted = 0;

            User::query()
                ->select('id')
                ->chunkById(500, function ($users) use ($type, $title, $body, $encodedData, $now, &$inserted): void {
                    $rows = [];
                    foreach ($users as $user) {
                        $rows[] = [
                            'user_id' => $user->id,
                            'type' => $type,
                            'title' => $title,
                            'body' => $body,
                            'data' => $encodedData,
                            'read_at' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if (!empty($rows)) {
                        UserNotification::insert($rows);
                        $inserted += count($rows);
                    }
                });

            return $inserted;
        } catch (\Throwable $e) {
            Log::warning('Failed to persist broadcast user notifications', [
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }
}
