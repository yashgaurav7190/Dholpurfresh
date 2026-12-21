<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\UniqueUserId;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\LaravelPasskeys\Models\Concerns\HasPasskeys;
use Spatie\LaravelPasskeys\Models\Concerns\InteractsWithPasskeys;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $unique_id
 * @property Role $role
 * @property string|null $vendor_id
 * @property string|null $supervisor_id
 * @property string|null $route
 * @property int|null $onboarded_by
 * @property int|null $supervisor_user_id
 * @property bool $disabled
 * @property bool $deleted
 */
class User extends Authenticatable implements HasPasskeys
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, InteractsWithPasskeys, Notifiable;

    protected string $guard_name = 'web';

    /**
     * `unique_id`, `role`, `onboarded_by`, `supervisor_user_id`, OTP and password columns are deliberately not
     * mass assignable: they are only set by the services that own them, so a
     * request can never change a user's role or owner.
     */
    protected $fillable = [
        'name', 'nick_name', 'email', 'phone_no', 'vendor_id', 'supervisor_id',
        'route', 'address_line', 'city', 'state', 'pincode',
    ];

    protected $hidden = [
        'password', 'otp_hash', 'password_otp_hash', 'remember_token',
        'two_factor_secret', 'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'password' => 'hashed',
            'disabled' => 'boolean',
            'deleted' => 'boolean',
            'enabled_at' => 'datetime',
            'otp_sent_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'password_otp_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Every account gets its public ID however it is created; moving a
        // supervisor or vendor updates the team codes inside the ID.
        static::saving(function (User $user) {
            if ($user->unique_id === null || $user->isDirty('role')) {
                $user->unique_id = UniqueUserId::generate($user);
            } elseif ($user->isDirty(['onboarded_by', 'supervisor_user_id'])) {
                $user->unique_id = UniqueUserId::withCurrentParents($user);
            }
        });

        // Restarts the time a vendor has to send milk (VendorActivityService).
        static::updating(function (User $user) {
            if ($user->isDirty('disabled') && ! $user->disabled) {
                $user->setAttribute('enabled_at', now());
            }
        });

        // Keep the Spatie role in step with the account type column.
        static::saved(function (User $user) {
            if ($user->wasChanged('role') || $user->wasRecentlyCreated) {
                $user->syncRoles([$user->role->value]);
            }
        });
    }

    /** Authenticator-app two-factor authentication is set up and confirmed. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function onboardedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'onboarded_by');
    }

    /** Vendor: the supervisor it sits under. */
    public function assignedSupervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_user_id');
    }

    /** Supervisor: the vendors linked to them. */
    public function assignedVendors(): HasMany
    {
        return $this->hasMany(User::class, 'supervisor_user_id');
    }

    /** Sub Admin: one or more zones of the master list. */
    public function zones(): BelongsToMany
    {
        return $this->belongsToMany(Zone::class, 'sub_admin_zone')->orderBy('zones.name');
    }

    /** "1, 2" — the zones as one text, or null for other roles. */
    public function zoneNames(): ?string
    {
        return $this->role === Role::SubAdmin ? ($this->zones->pluck('name')->implode(', ') ?: null) : null;
    }

    public function supervisorRoutes(): HasMany
    {
        return $this->hasMany(SupervisorRoute::class)->orderBy('position');
    }

    /** @return list<string> */
    public function supervisorRouteValues(): array
    {
        return $this->supervisorRoutes->pluck('route')->all();
    }

    public function scopeOfRole(Builder $query, Role ...$roles): Builder
    {
        return $query->whereIn('role', array_map(fn (Role $r) => $r->value, $roles));
    }

    public function scopeOnboardedBy(Builder $query, int $userId): Builder
    {
        return $query->where('onboarded_by', $userId);
    }

    public function hasAccountRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isActive(): bool
    {
        return ! $this->disabled && ! $this->deleted;
    }
}
