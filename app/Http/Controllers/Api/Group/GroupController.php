<?php

namespace App\Http\Controllers\Api\Group;

use App\Exceptions\GroupInactiveException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateGroupRequest;
use App\Http\Requests\UpdateGroupRequest;
use App\Http\Requests\UpdateGroupStatusRequest;
use App\Http\Requests\JoinGroupRequest;
use App\Http\Requests\UpdateLocationRequest;
use App\Http\Requests\SendSosAlertRequest;
use App\Http\Resources\GroupResource;
use App\Http\Resources\GroupMemberResource;
use App\Http\Resources\GroupLocationResource;
use App\Http\Resources\GroupSosAlertResource;
use App\Models\Group;
use App\Models\GroupMember;
use App\Services\GroupService;
use App\Utils\ApiResponse;
use App\Helpers\LangHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GroupController extends Controller
{
    protected $groupService;

    public function __construct(GroupService $groupService)
    {
        $this->groupService = $groupService;
    }

    /**
     * Get all user's groups
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            $now = now()->toDateTimeString();

            $groups = Group::whereHas('members', function($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->where('status', 'active');
            })
            ->with([
                'owner',
                'locations',
                'groupMembers' => function($query) {
                    $query->where('status', 'active')->with('user');
                },
                'activeSosAlerts.user'
            ])
            ->withCount([
                'members as active_members_count' => function($query) {
                    $query->where('status', 'active');
                },
                'outOfRangeMembers as out_of_range_count'
            ])
            ->orderByRaw(
                'CASE
                    WHEN activates_at IS NOT NULL AND activates_at > ? THEN 1
                    WHEN is_active = 1 THEN 0
                    ELSE 2
                END ASC',
                [$now]
            )
            ->orderByRaw(
                'CASE
                    WHEN activates_at IS NOT NULL AND activates_at > ? THEN activates_at
                    ELSE NULL
                END ASC',
                [$now]
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

            return ApiResponse::success(LangHelper::msg('groups_fetched'), GroupResource::collection($groups));
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('groups_fetch_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Create new group
     */
    public function store(CreateGroupRequest $request)
    {
        try {
            $group = $this->groupService->createGroup($request->validated(), $request->user()->id);

            $group->load([
                'owner',
                'groupMembers' => function($query) {
                    $query->where('status', 'active')->with('user');
                }
            ]);

            return ApiResponse::created(LangHelper::msg('group_created'), new GroupResource($group));
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_create_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Get single group details
     */
    public function show(Request $request, $id)
    {
        try {
            $user = $request->user();

            // 🔹 تحميل الجروب بكل العلاقات المطلوبة
            $group = Group::with([
                'owner',
                'groupMembers' => function ($query) {
                    $query->where('status', 'active')
                        ->with('user');
                },
                'activeSosAlerts.user'
            ])
            ->withCount([
                'members as active_members_count' => function ($query) {
                    $query->where('status', 'active');
                },
                'outOfRangeMembers as out_of_range_count'
            ])
            ->findOrFail($id);

            // 🔹 التأكد أن المستخدم عضو فعّال في الجروب
            $isMember = $group->members()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->exists();

            if (!$isMember) {
                return ApiResponse::forbidden(LangHelper::msg('group_no_permission'));
            }

            // 🔹 تحميل آخر موقع لكل عضو في المجموعة
            $group->groupMembers->load(['locations' => function ($query) use ($id) {
                $query->where('group_id', $id)
                    ->latest('updated_at')
                    ->limit(1);
            }]);

            // ✅ الآن كل عضو يحتوي على latest_location داخل GroupMemberResource
            return ApiResponse::success(
                LangHelper::msg('group_fetched'),
                new GroupResource($group)
            );

        } catch (\Exception $e) {
            return ApiResponse::error(
                LangHelper::msg('group_fetch_failed') . ': ' . $e->getMessage()
            );
        }
    }


    /**
     * Update group
     */
    public function update(UpdateGroupRequest $request, $id)
    {
        try {
            $user = $request->user();

            $group = Group::where('id', $id)
                ->where('owner_id', $user->id)
                ->firstOrFail();

            $group->update($request->validated());
            $group->load([
                'owner',
                'groupMembers' => function($query) {
                    $query->where('status', 'active')->with('user');
                }
            ]);

            return ApiResponse::success(LangHelper::msg('group_updated'), new GroupResource($group));
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_update_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Update group active status (owner only)
     */
    public function updateStatus(UpdateGroupStatusRequest $request, $id)
    {
        try {
            $group = Group::find($id);

            if (!$group) {
                return ApiResponse::send(Response::HTTP_NOT_FOUND, LangHelper::msg('group_not_found'));
            }

            if ($group->owner_id !== $request->user()->id) {
                return ApiResponse::forbidden(LangHelper::msg('group_only_owner'));
            }

            $activatesAt = $request->filled('activates_at')
                ? Carbon::parse($request->input('activates_at'))
                : null;

            if ($activatesAt !== null) {
                $group->update([
                    'is_active' => false,
                    'activates_at' => $activatesAt,
                ]);
            } elseif ($request->boolean('is_active')) {
                $group->update([
                    'is_active' => true,
                    'activates_at' => null,
                ]);
            } else {
                $group->update([
                    'is_active' => false,
                    'activates_at' => null,
                ]);
            }

            $group->load([
                'owner',
                'locations',
                'groupMembers' => function ($query) {
                    $query->where('status', 'active')->with('user');
                },
                'activeSosAlerts.user',
            ])->loadCount([
                'members as active_members_count' => function ($query) {
                    $query->where('status', 'active');
                },
                'outOfRangeMembers as out_of_range_count',
            ]);

            return ApiResponse::success(LangHelper::msg('group_status_updated'), new GroupResource($group));
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_status_update_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Delete group
     */
    public function destroy(Request $request, $id)
    {
        try {
            $user = $request->user();

            $group = Group::where('id', $id)
                ->where('owner_id', $user->id)
                ->firstOrFail();

            $group->delete();

            return ApiResponse::success(LangHelper::msg('group_deleted'));
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_delete_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Join group using invite code
     */
    public function join(JoinGroupRequest $request)
    {
        try {
            $group = $this->groupService->joinGroup(
                $request->invite_code,
                $request->user()->id
            );

            $group->load([
                'owner',
                'groupMembers' => function($query) {
                    $query->where('status', 'active')->with('user');
                }
            ]);

            return ApiResponse::success(LangHelper::msg('group_joined'), new GroupResource($group));
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_join_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Leave group
     */
    public function leave(Request $request, $id)
    {
        try {
            $this->groupService->leaveGroup($id, $request->user()->id);

            return ApiResponse::success(LangHelper::msg('group_left'));
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_leave_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Remove member from group (owner only)
     */
    public function removeMember(Request $request, $groupId, $userId)
    {
        try {
            $this->groupService->removeMember($groupId, $request->user()->id, $userId);

            return ApiResponse::success(LangHelper::msg('group_member_removed'));
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_member_remove_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Acknowledge a member's out-of-range alert (group owner only)
     */
    public function acknowledgeAlert(Request $request, $id, $userId)
    {
        try {
            $group = Group::find($id);

            if (!$group) {
                return ApiResponse::send(Response::HTTP_NOT_FOUND, LangHelper::msg('group_not_found'));
            }

            if ($group->owner_id !== $request->user()->id) {
                return ApiResponse::forbidden(LangHelper::msg('group_only_owner'));
            }

            $member = GroupMember::where('group_id', $group->id)
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->first();

            if (!$member) {
                return ApiResponse::send(Response::HTTP_NOT_FOUND, LangHelper::msg('group_member_not_found'));
            }

            $data = $this->groupService->acknowledgeAlert($group, $member);

            return ApiResponse::success(LangHelper::msg('group_alert_acknowledged'), $data);
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_alert_acknowledge_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Batch-update authenticated user's location across all active groups
     */
    public function updateLocations(UpdateLocationRequest $request)
    {
        try {
            $results = $this->groupService->updateLocationsForUser(
                $request->user()->id,
                (float) $request->latitude,
                (float) $request->longitude
            );

            return ApiResponse::success(
                LangHelper::msg('location_updated'),
                $results
            );
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('location_update_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Update member location
     */
    public function updateLocation(UpdateLocationRequest $request, $id)
    {
        try {
            $location = $this->groupService->updateLocation(
                $id,
                $request->user()->id,
                $request->latitude,
                $request->longitude
            );

            return ApiResponse::success(
                LangHelper::msg('location_updated'),
                new GroupLocationResource($location)
            );
        } catch (GroupInactiveException $e) {
            return ApiResponse::validationError($e->getMessage());
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('location_update_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Get group members with their locations
     */
    public function members(Request $request, $id)
    {
        try {
            $user = $request->user();

            $group = Group::findOrFail($id);

            // Check if user is a member
            $isMember = $group->members()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->exists();

            if (!$isMember) {
                return ApiResponse::forbidden(LangHelper::msg('group_members_no_permission'));
            }

            $members = GroupMember::where('group_id', $id)
                ->where('status', 'active')
                ->with([
                    'user',
                    'locations' => function ($query) use ($id) {
                        $query->where('group_id', $id)
                            ->latest('updated_at')
                            ->limit(1);
                    }
                ])
                ->get();

            return ApiResponse::success(
                LangHelper::msg('group_members_fetched'),
                GroupMemberResource::collection($members)
            );
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_members_fetch_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Send SOS alert
     */
    public function sendSos(SendSosAlertRequest $request, $id)
    {
        try {
            $alert = $this->groupService->sendSosAlert(
                $id,
                $request->user()->id,
                $request->latitude,
                $request->longitude,
                $request->message
            );

            $alert->load('user');

            return ApiResponse::success(
                LangHelper::msg('sos_sent'),
                new GroupSosAlertResource($alert)
            );
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('sos_send_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Resolve SOS alert
     */
    public function resolveSos(Request $request, $groupId, $alertId)
    {
        try {
            $user = $request->user();

            $group = Group::findOrFail($groupId);

            // Check if user is a member
            $isMember = $group->members()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->exists();

            if (!$isMember) {
                return ApiResponse::forbidden(LangHelper::msg('sos_no_permission'));
            }

            $alert = $group->sosAlerts()->findOrFail($alertId);
            $alert->update([
                'status' => 'resolved',
                'resolved_at' => now(),
            ]);

            return ApiResponse::success(
                LangHelper::msg('sos_resolved'),
                new GroupSosAlertResource($alert)
            );
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('sos_resolve_failed') . ': ' . $e->getMessage());
        }
    }

    /**
     * Get group invite details (for QR/code scan)
     */
    public function inviteDetails($inviteCode)
    {
        try {
            $group = Group::where('invite_code', $inviteCode)
                ->where('is_active', true)
                ->with(['owner'])
                ->withCount([
                    'members as active_members_count' => function($query) {
                        $query->where('status', 'active');
                    }
                ])
                ->firstOrFail();

            return ApiResponse::success(LangHelper::msg('group_invite_fetched'), [
                'id' => $group->id,
                'name' => $group->name,
                'description' => $group->description,
                'owner' => $group->owner->name,
                'members_count' => $group->active_members_count,
                'invite_code' => $group->invite_code,
            ]);
        } catch (\Exception $e) {
            return ApiResponse::error(LangHelper::msg('group_invite_invalid'));
        }
    }
}

