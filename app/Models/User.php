<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, \App\Models\Concerns\LogsActivity;

    public const ROLES = [
        'super_admin' => 'Super Admin',
        'acad' => 'Academic Office (ACAD)',
        'vc' => 'Vice Chancellor',
        'dept_admin' => 'Dean / Head / Coordinator',
    ];

    protected $fillable = ['name', 'email', 'password', 'role', 'designation', 'phone', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class)->orderBy('departments.code'); // A–Z everywhere
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isAcad(): bool
    {
        return $this->role === 'acad';
    }

    public function isVc(): bool
    {
        return $this->role === 'vc';
    }

    public function isDeptAdmin(): bool
    {
        return $this->role === 'dept_admin';
    }

    /** Super admin and ACAD can act on every department. */
    public function hasGlobalAccess(): bool
    {
        return in_array($this->role, ['super_admin', 'acad'], true);
    }

    /** @return int[] */
    public function managedDepartmentIds(): array
    {
        if ($this->hasGlobalAccess()) {
            return Department::pluck('id')->all();
        }
        if ($this->isDeptAdmin()) {
            return $this->departments->pluck('id')->all();
        }
        return [];
    }

    public function canManageDepartment(?int $departmentId): bool
    {
        return $departmentId !== null && in_array($departmentId, $this->managedDepartmentIds(), true);
    }

    public function canEditSchedules(): bool
    {
        return $this->hasGlobalAccess() || $this->isDeptAdmin();
    }

    public function activityLabel(): string
    {
        return $this->name.' ('.$this->email.', '.$this->roleLabel().')';
    }
}
