<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\HrLeaveBalance;
use App\Support\RolePermissionCatalog;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** User-management lists exclude system accounts, including for superadmins. */
    public function scopeForUserDirectory(Builder $query): Builder
    {
        return $query->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', 'superadmin'));
    }

    public function attendanceSchedules(): HasMany
    {
        return $this->hasMany(HrAttendanceSchedule::class);
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes {
        HasRoles::hasPermissionTo as protected inheritedHasPermissionTo;
        HasRoles::getPermissionsViaRoles as protected inheritedPermissionsViaRoles;
    }

    public function hasPermissionTo($permission, $guardName = null): bool
    {
        if ($this->hasFullReadOnlyAccess()) {
            $name = is_string($permission) ? $permission : ($permission->name ?? null);

            return $name === 'system.full_read_only' || in_array($name, RolePermissionCatalog::readOnlyNames(), true);
        }

        // Migrated accounts use only their own grants; legacy/bootstrap records
        // retain compatibility until UserPermissions initializes their snapshot.
        return $this->individual_permissions
            ? $this->hasDirectPermission($this->filterPermission($permission, $guardName))
            : $this->inheritedHasPermissionTo($permission, $guardName);
    }

    public function hasFullReadOnlyAccess(): bool
    {
        return ! $this->hasAnyRole(['superadmin', 'client_admin', 'client_user'])
            && $this->getAllPermissions()->contains('name', 'system.full_read_only');
    }

    public function getPermissionsViaRoles(): Collection
    {
        return $this->individual_permissions ? collect() : $this->inheritedPermissionsViaRoles();
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'job_title',
        'avatar_data',
        'avatar_mime',
        'signature_data',
        'signature_mime',
        'password',
        'is_active',
        'has_employment_contract',
        'supervisor_id',
        'last_seen_at',
        'dashboard_tasks_seen_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'attendance_last_started_at',
        'attendance_last_finished_at',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'password',
        'remember_token',
        'avatar_data',
        'signature_data',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'individual_permissions' => 'boolean',
            'has_employment_contract' => 'boolean',
            'last_seen_at' => 'datetime',
            'security_activity_at' => 'datetime',
            'security_blocked_at' => 'datetime',
            'login_locked_until' => 'datetime',
            'failed_login_at' => 'datetime',
            'document_limit_bytes' => 'integer',
            'session_version' => 'integer',
            'dashboard_tasks_seen_id' => 'integer',
            'hr_vehicle_columns' => 'array',
        ];
    }

    public function initials(): string
    {
        $nameParts = preg_split('/\s+/u', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($nameParts === []) {
            return '?';
        }

        $firstInitial = mb_substr($nameParts[0], 0, 1);
        $lastInitial = count($nameParts) > 1
            ? mb_substr($nameParts[array_key_last($nameParts)], 0, 1)
            : '';

        return mb_strtoupper($firstInitial.$lastInitial);
    }

    public function avatarDataUri(): ?string
    {
        if (! $this->avatar_data) {
            return null;
        }

        return 'data:'.($this->avatar_mime ?: 'image/jpeg').';base64,'.$this->avatar_data;
    }

    public function signatureDataUri(): ?string
    {
        return $this->signature_data
            ? 'data:'.($this->signature_mime ?: 'image/png').';base64,'.$this->signature_data
            : null;
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)
            ->withPivot('is_admin', 'deleted_at')
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    public function allCompanies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)
            ->withPivot('is_admin', 'deleted_at')
            ->withTimestamps();
    }

    public function assignedOffers(): HasMany
    {
        return $this->hasMany(Offer::class, 'assigned_user_id');
    }

    public function createdOffers(): HasMany
    {
        return $this->hasMany(Offer::class, 'created_by_id');
    }

    public function auditorCompanyAccesses(): HasMany
    {
        return $this->hasMany(AuditorCompanyAccess::class, 'auditor_id');
    }

    public function auditorDocumentAccesses(): HasMany
    {
        return $this->hasMany(AuditorDocumentAccess::class);
    }

    public function relatedCrmOpportunities(): BelongsToMany
    {
        return $this->belongsToMany(CrmOpportunity::class, 'crm_opportunity_user')->withTimestamps();
    }

    public function leaveEntitlements(): HasMany
    {
        return $this->hasMany(HrLeaveEntitlement::class);
    }

    public function hrLeaves(): HasMany
    {
        return $this->hasMany(HrLeave::class);
    }

    public function supervisors(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'hr_user_supervisors', 'user_id', 'supervisor_id');
    }

    public function supervisorIds(): array
    {
        return $this->supervisors->pluck('id')->push($this->supervisor_id)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supervisor_id');
    }

    public function annualLeaveUsedDays(int $year): int
    {
        return $this->hrLeaves()->whereIn('approval_status', ['legacy', 'approved'])->whereIn('type', ['annual', 'on_demand'])
            ->whereYear('start_date', '<=', $year)->whereYear('end_date', '>=', $year)->get()
            ->sum(function (HrLeave $leave) use ($year): int {
                $date = $leave->start_date->copy();
                $used = 0;
                while ($date->lte($leave->end_date)) {
                    if ($date->year === $year && ($leave->include_weekends || $date->isWeekday())) {
                        $used++;
                    }
                    $date->addDay();
                }

                return $used;
            });
    }

    public function annualLeaveBalance(int $year): array
    {
        return app(HrLeaveBalance::class)->balance($this, $year);
    }
}
