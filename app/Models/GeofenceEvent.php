<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GeofenceEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'unit_id',
        'geofence_id', 
        'event_type',
        'event_time',
        'latitude',
        'longitude',
        'unit_data'
    ];

    protected $casts = [
        'event_time' => 'datetime',
        'unit_data' => 'array'
    ];

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function geofence()
    {
        return $this->belongsTo(Geofence::class);
    }
}