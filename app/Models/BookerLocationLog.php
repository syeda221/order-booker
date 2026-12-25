<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookerLocationLog extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'accuracy' => 'float',
        'speed' => 'float',
        'heading' => 'float',
        'battery' => 'integer',
        'is_charging' => 'boolean',
        'is_mock' => 'boolean',
        'is_rejected' => 'boolean',
        'recorded_at' => 'datetime',
        'device_time' => 'datetime',
    ];

    public function distributor()
    {
        return $this->belongsTo(Distributor::class);
    }

    public function booker()
    {
        return $this->belongsTo(User::class, 'booker_user_id');
    }
}
