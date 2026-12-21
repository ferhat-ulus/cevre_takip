<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'username',
        'role',
        'active',
        'must_change',
        'sess_ver',
        'cal_token',
        'can_be_consultant',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
            'active' => 'boolean',
            'must_change' => 'boolean',
            'can_be_consultant' => 'boolean',
        ];
    }

    public function scopeConsultantCapable(Builder $query): Builder
    {
        return $query->where('can_be_consultant', true);
    }

    public function scopeActiveConsultants(Builder $query): Builder
    {
        return $query->consultantCapable()->where('active', true);
    }

    public function scopeActiveModuleConsultants(Builder $query, string $moduleKey, array $roles = [AppModule::ROLE_ADVISOR]): Builder
    {
        return $query->consultantCapable()
            ->where('active', true)
            ->where(function (Builder $user) use ($moduleKey, $roles): void {
                $user->where('role', 'admin')
                    ->orWhere(function (Builder $employee) use ($moduleKey, $roles): void {
                        $employee->where('role', 'employee')
                            ->whereHas('moduleAccesses', fn (Builder $access) => $access
                                ->whereIn('role', $roles)
                                ->whereHas('module', fn (Builder $module) => $module
                                    ->where('key', $moduleKey)
                                    ->where('is_active', true)));
                    });
            });
    }

    public function isConsultantCapable(): bool
    {
        return (bool) $this->can_be_consultant;
    }

    public function moduleAccesses(): HasMany
    {
        return $this->hasMany(ModuleUserAccess::class, 'user_id');
    }

    public function personalWorkPlans(): HasMany
    {
        return $this->hasMany(PersonalWorkPlan::class);
    }
}
