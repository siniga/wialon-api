<?php

namespace Database\Seeders;

use App\Models\Geofence;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class GeofenceSeeder extends Seeder
{
    public function run(): void
    {
        // Create sample geofences
        $geofence1 = Geofence::create([
            'name' => 'Downtown Office Zone',
            'description' => 'Main office area downtown',
            'coordinates' => [
                [-6.7924, 39.2083],
                [-6.7924, 39.2183],
                [-6.8024, 39.2183],
                [-6.8024, 39.2083],
                [-6.7924, 39.2083]
            ],
            'color' => '#FF0000',
            'is_active' => true
        ]);

        $geofence2 = Geofence::create([
            'name' => 'Warehouse Zone',
            'description' => 'Storage and logistics area',
            'coordinates' => [
                [-6.8124, 39.2283],
                [-6.8124, 39.2383],
                [-6.8224, 39.2383],
                [-6.8224, 39.2283],
                [-6.8124, 39.2283]
            ],
            'color' => '#00FF00',
            'is_active' => true
        ]);

        // Create sample units
        $unit1 = Unit::create([
            'wialon_unit_id' => 12345,
            'name' => 'Vehicle 001',
            'latitude' => -6.7974,
            'longitude' => 39.2133,
            'last_position_time' => now(),
            'unit_details' => ['speed' => 0, 'fuel' => 80],
            'is_active' => true
        ]);

        $unit2 = Unit::create([
            'wialon_unit_id' => 12346,
            'name' => 'Vehicle 002',
            'latitude' => -6.8174,
            'longitude' => 39.2333,
            'last_position_time' => now(),
            'unit_details' => ['speed' => 25, 'fuel' => 60],
            'is_active' => true
        ]);

        // Assign units to geofences (manually for testing)
        $geofence1->unitsInside()->attach($unit1->id);
        $geofence2->unitsInside()->attach($unit2->id);
    }
}