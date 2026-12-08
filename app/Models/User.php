<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'phone_number',
        'referral_code',
        'referred_by',
        'wallet_balance',
        'password',
        'role',
        'is_active',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'is_active'         => 'boolean',
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
        'wallet_balance'    => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (!$user->referral_code) {
                do {
                    $code = 'TRANS' . random_int(10000, 99999);
                } while (self::where('referral_code', $code)->exists());
                $user->referral_code = $code;
            }
        });
    }

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }
    public function staff()
    {
        return $this->hasOne(Staff::class);
    }
    public function referrer() { return $this->belongsTo(self::class, 'referred_by'); }
    public function referrals() { return $this->hasMany(self::class, 'referred_by'); }
    public function referralRewards() { return $this->hasMany(ReferralReward::class, 'referrer_id'); }
    public function deviceTokens() { return $this->hasMany(DeviceToken::class); }

    // Role helpers
    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
    public function isDriver(): bool
    {
        return $this->role === 'driver';
    }
    public function isAccountant(): bool
    {
        return $this->role === 'accountant';
    }
    public function hasRole(array $roles): bool
    {
        return in_array($this->role, $roles);
    }
}
