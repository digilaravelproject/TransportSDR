<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceToken extends Model
{
    protected $fillable = ['tenant_id', 'user_id', 'token', 'platform', 'device_id', 'is_active', 'last_used_at'];
    protected $hidden = ['token'];
    protected $casts = ['is_active' => 'boolean', 'last_used_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
}
