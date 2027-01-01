<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name','email','phone','password','user_type','status','last_login_at','email_verified_at',
        'notification_preferences','must_change_password',
    ];

    protected $hidden = ['password','remember_token','two_factor_secret','two_factor_recovery_codes','two_factor_last_step'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'notification_preferences' => 'array',
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Any password change made without explicitly setting the flag (profile,
        // password reset, mobile app) means the user chose their own password.
        static::updating(function (User $user) {
            if ($user->isDirty('password') && ! $user->isDirty('must_change_password') && $user->must_change_password) {
                $user->must_change_password = false;
            }
        });

        // Every participant gets a permanent, human-readable ID, e.g. EH26-000123.
        static::saved(function (User $user) {
            if ($user->user_type === 'participant' && ! $user->participant_code) {
                $user->participant_code = sprintf('EH%s-%06d', ($user->created_at ?? now())->format('y'), $user->id);
                $user->saveQuietly();
            }
        });
    }

    /** Signing in also needs a code (authenticator app or email). */
    public function hasTwoFactor(): bool { return $this->two_factor_method !== null; }

    public function profile(): HasOne { return $this->hasOne(Profile::class); }
    public function participantIdAliases(): HasMany { return $this->hasMany(ParticipantIdAlias::class); }
    /** Phones registered by the mobile app, latest first. */
    public function appDevices(): HasMany { return $this->hasMany(ParticipantDeviceToken::class)->latest('last_seen_at'); }
    public function consents(): HasMany { return $this->hasMany(Consent::class); }
    public function goals(): HasMany { return $this->hasMany(ParticipantGoal::class); }
    public function enrolments(): HasMany { return $this->hasMany(Enrolment::class); }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')->withTimestamps();
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * Staff inherit the roles and permissions of their (active) department,
     * on top of the roles on their own account.
     */
    private function departmentAccessScope(): \Closure
    {
        $userId = $this->getKey();

        return fn ($departments) => $departments->where('departments.is_active', true)
            ->whereHas('employees', fn ($employees) => $employees->where('employees.user_id', $userId));
    }

    /** Roles on the account plus, for staff, the roles of their department. */
    public function effectiveRolesQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $userId = $this->getKey();

        return Role::query()->where(function ($query) use ($userId) {
            $query->whereHas('users', fn ($users) => $users->where('users.id', $userId));
            if ($this->isStaff()) {
                $query->orWhereHas('departments', $this->departmentAccessScope());
            }
        });
    }

    private static function matchingRoles($query, array $roles)
    {
        return $query->where(function ($query) use ($roles) {
            $query->whereIn('slug', $roles)->orWhereIn('name', $roles);
        });
    }

    public function hasRole(string|array $roles): bool
    {
        $roles = array_values(array_filter((array) $roles));
        if ($roles === []) return false;

        return self::matchingRoles($this->effectiveRolesQuery(), $roles)->exists();
    }

    public function hasAnyRole(string|array ...$roles): bool
    {
        return $this->hasRole(collect($roles)->flatten()->filter()->values()->all());
    }

    /** Administrator access only ever comes from the account itself, never from a department. */
    public function isSuperAdmin(): bool
    {
        return self::matchingRoles($this->roles(), [
            'super-administrator','super-admin','administrator',
            'Super Administrator','Super Admin','Administrator',
        ])->exists();
    }

    /** Permissions through the user's roles, their department's roles, or given to their department. */
    private function permissionQuery(array $permissions)
    {
        $roleIds = $this->effectiveRolesQuery()->select('roles.id');

        return Permission::query()
            ->where(fn ($query) => $query->whereIn('slug', $permissions)->orWhereIn('name', $permissions))
            ->where(function ($query) use ($roleIds) {
                $query->whereHas('roles', fn ($roles) => $roles->whereIn('roles.id', $roleIds));
                if ($this->isStaff()) {
                    $query->orWhereHas('departments', $this->departmentAccessScope());
                }
            });
    }

    /**
     * The permission through a working role or department. Unlike hasPermission(), being an
     * administrator does not count, so finance steps stay with the people who hold them.
     */
    public function holdsPermission(string $permission): bool
    {
        if (! $this->isActive()) return false;

        $roles = $this->effectiveRolesQuery()
            ->whereNotIn('slug', ['super-administrator', 'super-admin', 'administrator'])
            ->whereHas('permissions', fn ($permissions) => $permissions->where('slug', $permission));

        return $roles->exists() || ($this->isStaff() && Permission::query()->where('slug', $permission)
            ->whereHas('departments', $this->departmentAccessScope())->exists());
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->isActive()) return false;
        if ($this->isSuperAdmin()) return true;

        return $this->permissionQuery([$permission])->exists();
    }

    public function hasAnyPermission(string|array ...$permissions): bool
    {
        $flattened = collect($permissions)->flatten()->filter()->values();

        if ($flattened->isEmpty() || ! $this->isActive()) return false;
        if ($this->isSuperAdmin()) return true;

        return $this->permissionQuery($flattened->all())->exists();
    }

    /**
     * Branches a staff member (e.g. an instructor or trainer) works across.
     * Participants belong to a single branch through their profile.
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withTimestamps();
    }

    public function instructedCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_instructors', 'user_id', 'course_id')
            ->withPivot('is_lead')
            ->withTimestamps();
    }

    public function isStaff(): bool { return $this->user_type === 'staff'; }
    public function isParticipant(): bool { return $this->user_type === 'participant'; }

    /**
     * Participants must have at least one goal (not cancelled) before they can
     * open course lessons; until then every sign-in sends them to set one.
     */
    /** Courses a goal can be tied to: her active enrolments, by title. */
    public function goalCourses()
    {
        return Course::whereIn('id', Enrolment::active()->where('user_id', $this->id)->select('course_id'))
            ->orderBy('title')->get(['id', 'title']);
    }

    public function needsFirstGoal(): bool
    {
        return $this->isParticipant()
            && ! $this->goals()->where('status', '!=', 'cancelled')->exists();
    }
    public function isEmployer(): bool { return $this->user_type === 'employer'; }
    public function isMentor(): bool { return $this->user_type === 'mentor'; }
    public function isPartner(): bool { return in_array($this->user_type, ['employer', 'mentor'], true); }
    public function isActive(): bool { return $this->status === 'active'; }

    /** Signed link that verifies this user's email; works without being signed in. */
    public function emailVerificationUrl(): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes((int) config('auth.verification.expire', 60)),
            ['id' => $this->getKey(), 'hash' => sha1($this->getEmailForVerification())]
        );
    }

    /** Staff member holding the instructor / trainer role. */
    public function isStaffInstructor(): bool
    {
        return $this->isStaff() && $this->hasAnyRole(['instructor', 'trainer']);
    }

    /**
     * Whether the user can take part in mentorship as a mentee (find and
     * request mentors, track sessions and goals). Participants always can;
     * staff instructors / trainers can too, as can super admins.
     */
    public function canBeMentee(): bool
    {
        return $this->isParticipant()
            || $this->hasAnyRole(['participant', 'Participant'])
            || $this->isStaffInstructor()
            || $this->isSuperAdmin();
    }
}
