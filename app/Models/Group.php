<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Group extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'owner_id',
        'invite_code',
        'qr_code',
        'safety_radius',
        'notifications_enabled',
        'is_active',
        'activates_at',
    ];

    protected $casts = [
        'safety_radius' => 'integer',
        'notifications_enabled' => 'boolean',
        'is_active' => 'boolean',
        'activates_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Group $group): void {
            if ($group->activates_at !== null && $group->activates_at->isFuture()) {
                $group->is_active = false;
            }
        });
    }

    /**
     * Derived group status: deleted, scheduled, active, or inactive.
     */
    public function status(): string
    {
        if ($this->trashed()) {
            return 'deleted';
        }

        if ($this->activates_at !== null && $this->activates_at->isFuture()) {
            return 'scheduled';
        }

        if ($this->is_active) {
            return 'active';
        }

        return 'inactive';
    }

    /**
     * Accessor exposing derived status via $group->status.
     */
    public function getStatusAttribute(): string
    {
        return $this->status();
    }

    /**
     * Whole calendar days until scheduled activation (never negative), or null when not scheduled.
     */
    public function daysUntilActivation(): ?int
    {
        if ($this->status() !== 'scheduled' || $this->activates_at === null) {
            return null;
        }

        return max(
            0,
            (int) now()->startOfDay()->diffInDays($this->activates_at->copy()->startOfDay())
        );
    }

    /**
     * Group owner
     */
    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Group members (pivot table)
     */
    public function members()
    {
        return $this->belongsToMany(User::class, 'group_members')
            ->withPivot('role', 'status', 'is_within_radius', 'out_of_range_count', 'joined_at', 'last_location_update')
            ->withTimestamps();
    }

    /**
     * Active members only
     */
    public function activeMembers()
    {
        return $this->members()->wherePivot('status', 'active');
    }

    /**
     * Members out of range
     */
    public function outOfRangeMembers()
    {
        return $this->members()
            ->wherePivot('status', 'active')
            ->wherePivot('is_within_radius', false);
    }

    /**
     * Group locations history
     */
    public function locations()
    {
        return $this->hasMany(GroupLocation::class);
    }

    /**
     * Latest location for each member
     */
    public function latestLocations()
    {
        return $this->hasMany(GroupLocation::class)
            ->latest('updated_at')
            ->groupBy('user_id');
    }

    /**
     * SOS alerts
     */
    public function sosAlerts()
    {
        return $this->hasMany(GroupSosAlert::class);
    }

    /**
     * Active SOS alerts
     */
    public function activeSosAlerts()
    {
        return $this->sosAlerts()->where('status', 'active');
    }

    /**
     * Group member records
     */
    public function groupMembers()
    {
        return $this->hasMany(GroupMember::class);
    }

    /**
     * Get the owner's latest location updated_at timestamp.
     */
    public function getOwnerLocationUpdatedAt(): ?\Carbon\Carbon
    {
        if ($this->relationLoaded('locations')) {
            $ownerLocation = $this->locations
                ->where('user_id', $this->owner_id)
                ->sortByDesc('updated_at')
                ->first();

            return $ownerLocation?->updated_at;
        }

        if ($this->relationLoaded('groupMembers')) {
            $ownerMember = $this->groupMembers->firstWhere('user_id', $this->owner_id);
            if ($ownerMember && $ownerMember->relationLoaded('locations')) {
                return $ownerMember->locations
                    ->where('group_id', $this->id)
                    ->sortByDesc('updated_at')
                    ->first()?->updated_at;
            }
        }

        return $this->locations()
            ->where('user_id', $this->owner_id)
            ->latest('updated_at')
            ->first()?->updated_at;
    }
}

