<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Geofence extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'coordinates',
        'color',
        'is_active'
    ];

    protected $casts = [
        'coordinates' => 'array',
        'is_active' => 'boolean'
    ];

    // Get units currently inside this geofence
    public function unitsInside()
    {
        return $this->belongsToMany(Unit::class, 'geofence_units');
    }
}