<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $fillable = ['tenant_id','user_id','type','title','message','data','is_read','priority','delivery','event_key'];

    protected $casts = [
        'data' => 'array',
        'is_read' => 'boolean',
        'delivery' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
