<?php

namespace App\Models;

use App\Http\Middleware\EnforceRoutePermission;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\CountsTowardsPlan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use CountsTowardsPlan;

    protected function planLimit(): string
    {
        return 'users';
    }

    use Auditable;

    /** Audited events (rule 10). */
    protected static array $auditEvents = ['created', 'updated', 'deleted'];

    use HasFactory, Notifiable;

    protected $table = 'auth_users';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'username',
        'password',
        'status',
        'password_changed_at',
        'password_expires_at',
        'failed_login_attempts',
        'locked_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_last_step',
        'recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_changed_at' => 'datetime',
            'password_expires_at' => 'datetime',
            'locked_at' => 'datetime',
            'last_login_at' => 'datetime',
            'signed_out_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'recovery_codes' => 'encrypted:array',
        ];
    }

    /**
     * Get the roles assigned to the user.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'auth_user_roles', 'user_id', 'role_id')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    /** Where this person works; one of them is home. */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withPivot('is_home')->withTimestamps();
    }

    /**
     * Check if user has a specific role
     */
    public function hasRole(string $roleName): bool
    {
        return $this->roles()->where('name', $roleName)->exists();
    }

    /**
     * Check if user has any of the specified roles
     */
    public function hasAnyRole(array $roles): bool
    {
        return $this->roles()->whereIn('name', $roles)->exists();
    }

    /**
     * Assign a role to the user
     */
    public function assignRole(string $roleName, ?int $assignedBy = null): void
    {
        $role = Role::where('name', $roleName)->first();
        if ($role && ! $this->hasRole($roleName)) {
            $this->roles()->attach($role->id, [
                'assigned_by' => $assignedBy,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Remove a role from the user
     */
    public function removeRole(string $roleName): void
    {
        $role = Role::where('name', $roleName)->first();
        if ($role) {
            $this->roles()->detach($role->id);
        }
    }

    /**
     * Scope for active users
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Get the employee profile for this user
     */
    public function employee()
    {
        return $this->hasOne(Employee::class);
    }

    /** As hasRouteAccess(), but open while permissions are not set up yet (same rule as the middleware). */
    public function mayUse(string $routeName): bool
    {
        return ! EnforceRoutePermission::enforcementActive() || $this->hasRouteAccess($routeName);
    }

    /**
     * Check if user has access to a specific route
     */
    public function hasRouteAccess(string $routeName): bool
    {
        // Superuser has access to everything
        if ($this->hasRole('Superuser')) {
            return true;
        }

        // Check if any of the user's roles has access to this route
        foreach ($this->roles as $role) {
            if ($role->hasRouteAccess($routeName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get all accessible routes for this user
     */
    public function getAccessibleRoutes(): array
    {
        if ($this->hasRole('Superuser')) {
            return SystemRoute::pluck('name')->toArray();
        }

        $routes = [];
        foreach ($this->roles as $role) {
            $routes = array_merge($routes, $role->systemRoutes->pluck('name')->toArray());
        }

        return array_unique($routes);
    }
}
