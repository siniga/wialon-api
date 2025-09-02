<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use HasFactory;

    protected $fillable = [
        'wialon_unit_id',
        'name',
        'latitude',
        'longitude',
        'last_position_time',
        'unit_details',
        'is_active'
    ];

    protected $casts = [
        'unit_details' => 'array',
        'last_position_time' => 'datetime',
        'is_active' => 'boolean'
    ];

    // Get geofences this unit is inside
    public function geofences()
    {
        return $this->belongsToMany(Geofence::class, 'geofence_units');
    }
}