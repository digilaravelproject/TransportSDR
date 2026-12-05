<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferralReward extends Model
{
    protected $fillable = [
        'referrer_id', 'referred_user_id', 'subscription_id', 'reward_sequence',
        'subscription_amount', 'reward_percentage', 'reward_amount', 'status', 'credited_at',
    ];

    protected $casts = [
        'subscription_amount' => 'decimal:2',
        'reward_percentage' => 'decimal:2',
        'reward_amount' => 'decimal:2',
        'credited_at' => 'datetime',
    ];

    public function referrer() { return $this->belongsTo(User::class, 'referrer_id'); }
    public function referredUser() { return $this->belongsTo(User::class, 'referred_user_id'); }
    public function subscription() { return $this->belongsTo(Subscription::class); }
}
